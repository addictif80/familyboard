<?php
namespace App\Core;

use App\Models\Event;

/**
 * Import unique d'un fichier .ics (Google Agenda, Apple, Outlook, FamilyWall, Cozi…) dans le calendrier de la famille.
 * Différent de l'abonnement CalDAV / ICS (CalDAVSource), qui suit un lien en lecture seule : ici les événements deviennent des événements FamilyBoard ordinaires,
 * modifiables, qui ne dépendent plus de l'application d'origine.
 *
 * - parse() n'écrit rien : il sert à l'aperçu. import() écrit, après confirmation de l'utilisateur.
 * - Heures : UTC (« Z ») et fuseaux nommés (TZID) sont convertis dans le fuseau de la famille ; une heure « flottante » est gardée telle quelle ;
 *   un fuseau inconnu est traité comme flottant et signalé.
 * - Journée entière : DTEND est exclusive en iCalendar ; FamilyBoard enregistre le DERNIER jour (comme le flux ICS qui ajoute +1), on retire donc un jour.
 * - Récurrence : seules les règles simples (tous les jours / semaines / mois / ans, intervalle 1, avec UNTIL ou COUNT) sont reprises ; les autres sont importées
 *   comme un seul événement et comptées dans le résumé. EXDATE et les occurrences modifiées (RECURRENCE-ID) ne sont pas reprises : signalées.
 * - Garde-fous : 2 Mo, 2000 événements, titres et descriptions tronqués, caractères de contrôle retirés ; les doublons (même titre, même début, même fin) sont ignorés,
 *   donc un second import du même fichier ne crée rien.
 */
class IcsImport
{
    public const MAX_BYTES = 2097152;
    public const MAX_EVENTS = 2000;

    /** Noms de fuseaux Windows (Outlook) les plus courants → fuseaux IANA. */
    private const WINDOWS_TZ = [
        'Romance Standard Time' => 'Europe/Paris', 'W. Europe Standard Time' => 'Europe/Berlin', 'Central Europe Standard Time' => 'Europe/Budapest',
        'Central European Standard Time' => 'Europe/Warsaw', 'GMT Standard Time' => 'Europe/London', 'Greenwich Standard Time' => 'Atlantic/Reykjavik',
        'E. Europe Standard Time' => 'Europe/Chisinau', 'FLE Standard Time' => 'Europe/Kiev', 'GTB Standard Time' => 'Europe/Bucharest', 'Russian Standard Time' => 'Europe/Moscow',
        'Eastern Standard Time' => 'America/New_York', 'Central Standard Time' => 'America/Chicago', 'Mountain Standard Time' => 'America/Denver',
        'Pacific Standard Time' => 'America/Los_Angeles', 'Atlantic Standard Time' => 'America/Halifax', 'Canada Central Standard Time' => 'America/Regina',
        'Romance Daylight Time' => 'Europe/Paris', 'UTC' => 'UTC', 'Tunisia Standard Time' => 'Africa/Tunis', 'Morocco Standard Time' => 'Africa/Casablanca',
        'W. Central Africa Standard Time' => 'Africa/Lagos', 'Arabian Standard Time' => 'Asia/Dubai', 'India Standard Time' => 'Asia/Kolkata', 'China Standard Time' => 'Asia/Shanghai',
        'Tokyo Standard Time' => 'Asia/Tokyo', 'AUS Eastern Standard Time' => 'Australia/Sydney', 'New Zealand Standard Time' => 'Pacific/Auckland',
        'SA Pacific Standard Time' => 'America/Bogota', 'E. South America Standard Time' => 'America/Sao_Paulo', 'Argentina Standard Time' => 'America/Argentina/Buenos_Aires',
        'Reunion Standard Time' => 'Indian/Reunion', 'SE Asia Standard Time' => 'Asia/Bangkok',
    ];

    /**
     * Analyse le contenu d'un fichier .ics. N'écrit rien.
     * @return array{events:list<array<string,mixed>>, stats:array<string,int>, error:?string}
     */
    public static function parse(string $ics, ?string $appTz = null): array
    {
        $stats = ['vevent' => 0, 'cancelled' => 0, 'overrides_ignored' => 0, 'recurring_simplified' => 0, 'recurring_complex' => 0, 'exdate_ignored' => 0, 'unknown_tz' => 0, 'invalid' => 0];
        if (strlen($ics) > self::MAX_BYTES) return ['events' => [], 'stats' => $stats, 'error' => 'Fichier trop volumineux (2 Mo au plus).'];
        $ics = preg_replace('/^\xEF\xBB\xBF/', '', $ics) ?? $ics;
        if (!mb_check_encoding($ics, 'UTF-8')) $ics = mb_convert_encoding($ics, 'UTF-8', 'Windows-1252');   // anciens exports Outlook
        if (!preg_match('/^\s*BEGIN:VCALENDAR/i', $ics)) return ['events' => [], 'stats' => $stats, 'error' => 'Ce fichier n\'est pas un calendrier iCalendar (.ics).'];
        $tz = new \DateTimeZone($appTz ?: (date_default_timezone_get() ?: 'Europe/Paris'));

        $ics = preg_replace('/\r?\n[ \t]/', '', $ics);   // dépliage des lignes (RFC 5545)
        $events = [];
        $cur = null;
        foreach (preg_split('/\r\n|\n|\r/', (string)$ics) as $raw) {
            $line = rtrim($raw);
            if ($line === '') continue;
            $u = strtoupper($line);
            if ($u === 'BEGIN:VEVENT') { $cur = []; continue; }
            if ($u === 'END:VEVENT' && $cur !== null) {
                $stats['vevent']++;
                $ev = self::finish($cur, $tz, $stats);
                if ($ev !== null) $events[] = $ev;
                $cur = null;
                continue;
            }
            if ($cur === null) continue;
            if (str_starts_with($u, 'BEGIN:VALARM')) { $cur['_in_alarm'] = true; continue; }
            if (str_starts_with($u, 'END:VALARM')) { unset($cur['_in_alarm']); continue; }
            if (!empty($cur['_in_alarm'])) continue;
            $pos = strpos($line, ':');
            if ($pos === false) continue;
            $head = substr($line, 0, $pos);
            $value = substr($line, $pos + 1);
            $name = strtoupper(explode(';', $head)[0]);
            if (in_array($name, ['SUMMARY', 'DESCRIPTION', 'LOCATION', 'STATUS', 'RRULE', 'DURATION'], true)) $cur[$name] = $value;
            elseif (in_array($name, ['DTSTART', 'DTEND'], true)) { $cur[$name] = $value; $cur[$name . '_P'] = $head; }
            elseif ($name === 'EXDATE') $cur['EXDATE'] = true;
            elseif ($name === 'RECURRENCE-ID') $cur['RECURRENCE-ID'] = true;
            if (count($events) > self::MAX_EVENTS) return ['events' => [], 'stats' => $stats, 'error' => 'Trop d\'événements (' . self::MAX_EVENTS . ' au plus) : exportez une période plus courte.'];
        }
        if (count($events) > self::MAX_EVENTS) return ['events' => [], 'stats' => $stats, 'error' => 'Trop d\'événements (' . self::MAX_EVENTS . ' au plus) : exportez une période plus courte.'];
        return ['events' => $events, 'stats' => $stats, 'error' => null];
    }

    /** @return array<string,mixed>|null */
    private static function finish(array $c, \DateTimeZone $tz, array &$stats): ?array
    {
        if (isset($c['RECURRENCE-ID'])) { $stats['overrides_ignored']++; return null; }   // occurrence modifiée d'une série : non reprise
        if (strtoupper((string)($c['STATUS'] ?? '')) === 'CANCELLED') { $stats['cancelled']++; return null; }
        $title = self::clean(self::unescape((string)($c['SUMMARY'] ?? '')), 255);
        if ($title === '') $title = '(sans titre)';
        if (!isset($c['DTSTART'])) { $stats['invalid']++; return null; }
        [$start, $allDay, $unk1] = self::parseDt($c['DTSTART'], (string)$c['DTSTART_P'], $tz);
        if ($start === null) { $stats['invalid']++; return null; }
        $end = null; $unk2 = false;
        if (isset($c['DTEND'])) [$end, , $unk2] = self::parseDt($c['DTEND'], (string)$c['DTEND_P'], $tz);
        if ($end === null && isset($c['DURATION'])) {
            try { $end = (clone $start)->add(new \DateInterval(strtoupper(ltrim($c['DURATION'], '+')))); } catch (\Throwable) { $end = null; }
        }
        if ($unk1 || $unk2) $stats['unknown_tz']++;
        if ($allDay) {
            // DTEND exclusive → dernier jour inclus ; une journée sans DTEND dure ce jour-là.
            $endDay = $end !== null ? (clone $end)->modify('-1 day') : clone $start;
            if ($endDay < $start) $endDay = clone $start;
            $startStr = $start->format('Y-m-d') . ' 00:00:00';
            $endStr = $endDay->format('Y-m-d') . ' 00:00:00';
        } else {
            if ($end === null || $end < $start) $end = (clone $start)->modify('+1 hour');
            $startStr = $start->format('Y-m-d H:i:s');
            $endStr = $end->format('Y-m-d H:i:s');
        }
        $recurrence = null; $recEnd = null;
        if (!empty($c['RRULE'])) {
            [$recurrence, $recEnd, $complex] = self::mapRrule((string)$c['RRULE'], $start, $tz);
            if ($complex) $stats['recurring_complex']++;
            elseif ($recurrence !== null) $stats['recurring_simplified']++;
            if (isset($c['EXDATE']) && ($recurrence !== null || $complex)) $stats['exdate_ignored']++;
        }
        return [
            'title' => $title, 'description' => self::clean(self::unescape((string)($c['DESCRIPTION'] ?? '')), 5000, true) ?: null,
            'location' => self::clean(self::unescape((string)($c['LOCATION'] ?? '')), 255) ?: null,
            'start_datetime' => $startStr, 'end_datetime' => $endStr, 'is_all_day' => $allDay ? 1 : 0,
            'recurrence' => $recurrence, 'recurrence_end' => $recEnd,
        ];
    }

    /** @return array{0:?\DateTimeImmutable|?\DateTime,1:bool,2:bool} [date/heure dans le fuseau de la famille, journée entière, fuseau inconnu] */
    private static function parseDt(string $value, string $head, \DateTimeZone $appTz): array
    {
        $value = trim($value);
        if (str_contains(strtoupper($head), 'VALUE=DATE') && !str_contains(strtoupper($head), 'DATE-TIME') || (strlen($value) === 8 && ctype_digit($value))) {
            $d = \DateTime::createFromFormat('!Ymd', substr($value, 0, 8), $appTz);
            return [$d ?: null, true, false];
        }
        $unknown = false;
        $isUtc = str_ends_with($value, 'Z');
        $src = $appTz;
        if (!$isUtc && preg_match('/TZID=("?)([^;:"]+)\1/i', $head, $m)) {
            $name = self::WINDOWS_TZ[$m[2]] ?? $m[2];
            try { $src = new \DateTimeZone($name); } catch (\Throwable) { $unknown = true; }
        }
        $clean = rtrim($value, 'Zz');
        $d = \DateTime::createFromFormat('!Ymd\THis', $clean, $isUtc ? new \DateTimeZone('UTC') : $src)
            ?: \DateTime::createFromFormat('!Ymd\THi', $clean, $isUtc ? new \DateTimeZone('UTC') : $src);
        if (!$d) return [null, false, false];
        $d->setTimezone($appTz);
        return [$d, false, $unknown];
    }

    /**
     * Règle RRULE → récurrence FamilyBoard (daily|weekly|monthly|yearly) si elle est simple.
     * @return array{0:?string,1:?string,2:bool} [récurrence, date de fin (Y-m-d) ou null, règle complexe non reprise]
     */
    private static function mapRrule(string $rule, \DateTimeInterface $start, \DateTimeZone $tz): array
    {
        $p = [];
        foreach (explode(';', $rule) as $part) { if (str_contains($part, '=')) { [$k, $v] = explode('=', $part, 2); $p[strtoupper(trim($k))] = strtoupper(trim($v)); } }
        $map = ['DAILY' => 'daily', 'WEEKLY' => 'weekly', 'MONTHLY' => 'monthly', 'YEARLY' => 'yearly'];
        $freq = $p['FREQ'] ?? '';
        if (!isset($map[$freq])) return [null, null, true];
        if ((int)($p['INTERVAL'] ?? 1) !== 1) return [null, null, true];
        foreach (array_keys($p) as $k) if (!in_array($k, ['FREQ', 'INTERVAL', 'UNTIL', 'COUNT', 'WKST', 'BYDAY', 'BYMONTHDAY', 'BYMONTH'], true)) return [null, null, true];
        $dow = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'][(int)$start->format('N') - 1];
        if (isset($p['BYDAY'])) { if ($freq !== 'WEEKLY' || $p['BYDAY'] !== $dow) return [null, null, true]; }
        if (isset($p['BYMONTHDAY'])) { if ($freq !== 'MONTHLY' || (int)$p['BYMONTHDAY'] !== (int)$start->format('j')) return [null, null, true]; }
        if (isset($p['BYMONTH'])) { if ($freq !== 'YEARLY' || (int)$p['BYMONTH'] !== (int)$start->format('n')) return [null, null, true]; }
        $until = null;
        if (isset($p['UNTIL'])) {
            [$u] = self::parseDt($p['UNTIL'], '', $tz);
            if ($u === null) return [null, null, true];
            $until = $u->format('Y-m-d');
        } elseif (isset($p['COUNT'])) {
            $n = (int)$p['COUNT'];
            if ($n < 1 || $n > 1000) return [null, null, true];
            $unit = ['DAILY' => 'days', 'WEEKLY' => 'weeks', 'MONTHLY' => 'months', 'YEARLY' => 'years'][$freq];
            $last = \DateTimeImmutable::createFromInterface($start)->modify('+' . ($n - 1) . ' ' . $unit);
            $until = $last->format('Y-m-d');
        }
        return [$map[$freq], $until, false];
    }

    private static function unescape(string $v): string
    {
        return str_replace(['\\N', '\\n', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $v);
    }

    /** Retire les caractères de contrôle (sauf retours à la ligne si demandé) et tronque. */
    private static function clean(string $v, int $max, bool $keepNewlines = false): string
    {
        $v = preg_replace($keepNewlines ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $keepNewlines ? '' : ' ', $v) ?? '';
        return trim(mb_substr($v, 0, $max));
    }

    /**
     * Écrit les événements analysés pour la famille, hors doublons. À n'appeler qu'après confirmation.
     * @param list<array<string,mixed>> $events
     * @return array{created:int, duplicates:int}
     */
    public static function import(int $familyId, int $userId, array $events, string $color = '#4A90D9'): array
    {
        if (!$events) return ['created' => 0, 'duplicates' => 0];
        $existing = self::existingKeys($familyId, $events);
        $created = 0; $dup = 0;
        foreach ($events as $e) {
            $key = self::key($e);
            if (isset($existing[$key])) { $dup++; continue; }
            Event::create([
                'family_id' => $familyId, 'user_id' => $userId, 'title' => $e['title'], 'description' => $e['description'] ?? null,
                'start_datetime' => $e['start_datetime'], 'end_datetime' => $e['end_datetime'], 'is_all_day' => $e['is_all_day'] ? 1 : 0, 'color' => $color,
                'recurrence' => $e['recurrence'] ?? null, 'recurrence_end' => $e['recurrence_end'] ?? null, 'location' => $e['location'] ?? null,
            ]);
            $existing[$key] = true;   // doublon à l'intérieur du fichier lui-même
            $created++;
        }
        return ['created' => $created, 'duplicates' => $dup];
    }

    /** Nombre d'événements qui seraient ignorés comme doublons (aperçu). */
    public static function countDuplicates(int $familyId, array $events): int
    {
        $existing = self::existingKeys($familyId, $events);
        $seen = []; $dup = 0;
        foreach ($events as $e) { $k = self::key($e); if (isset($existing[$k]) || isset($seen[$k])) $dup++; $seen[$k] = true; }
        return $dup;
    }

    private static function key(array $e): string
    {
        return mb_strtolower($e['title']) . '|' . $e['start_datetime'] . '|' . $e['end_datetime'];
    }

    /** @return array<string,true> */
    private static function existingKeys(int $familyId, array $events): array
    {
        $min = min(array_column($events, 'start_datetime')); $max = max(array_column($events, 'start_datetime'));
        $rows = Database::fetchAll('SELECT title, start_datetime, end_datetime FROM events WHERE family_id = ? AND start_datetime BETWEEN ? AND ?', [$familyId, $min, $max]);
        $out = [];
        foreach ($rows as $r) $out[mb_strtolower($r['title']) . '|' . $r['start_datetime'] . '|' . $r['end_datetime']] = true;
        return $out;
    }
}
