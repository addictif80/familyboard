<?php
namespace App\Models;

use App\Core\Database;
use App\Core\ValidationException;

/**
 * Étapes de développement d'un bébé. Le catalogue donne des REPÈRES D'ÂGE INDICATIFS (en mois) : ce ne sont ni des normes ni un outil de diagnostic.
 * FamilyBoard n'affiche jamais de « retard » ni d'alerte : il enregistre ce que la famille note, avec la date et l'âge de l'enfant ce jour-là.
 * Fourchettes : fenêtres d'acquisition de l'OMS (étude multicentrique sur les courbes de croissance, motricité) arrondies, et repères courants du carnet de santé.
 */
class BabyMilestone
{
    public const DOMAINS = ['motor' => 'Motricité', 'language' => 'Langage', 'social' => 'Éveil et relations', 'daily' => 'Vie quotidienne'];

    /** code => [libellé, domaine, mois « souvent », mois « jusqu'à »] */
    public const CATALOG = [
        'social_smile'    => ['Premier sourire en réponse', 'social', 1, 3],
        'head_up'         => ['Tient sa tête', 'motor', 2, 5],
        'grasp_object'    => ['Attrape un objet', 'motor', 3, 6],
        'roll_over'       => ['Se retourne', 'motor', 4, 7],
        'sit_alone'       => ['Tient assis sans appui', 'motor', 4, 9],
        'babble'          => ['Babille (« ba-ba », « ma-ma »)', 'language', 6, 10],
        'first_tooth'     => ['Première dent', 'daily', 4, 12],
        'crawl'           => ['Se déplace à quatre pattes', 'motor', 5, 13],
        'pull_to_stand'   => ['Se met debout en s\'agrippant', 'motor', 5, 12],
        'pincer_grasp'    => ['Prend de petits objets entre le pouce et l\'index', 'motor', 8, 12],
        'wave_bye'        => ['Fait « au revoir » de la main', 'social', 9, 13],
        'walk_support'    => ['Marche en se tenant', 'motor', 6, 14],
        'stand_alone'     => ['Tient debout seul', 'motor', 7, 17],
        'first_words'     => ['Premiers mots', 'language', 10, 16],
        'walk_alone'      => ['Premiers pas seul', 'motor', 8, 18],
        'drink_cup'       => ['Boit seul au verre', 'daily', 12, 24],
        'two_words'       => ['Associe deux mots', 'language', 18, 24],
        'jump_feet'       => ['Saute à pieds joints', 'motor', 24, 36],
        'day_clean'       => ['Propre le jour', 'daily', 24, 42],
        'dress_help'      => ['S\'habille avec de l\'aide', 'daily', 24, 42],
    ];

    /** @return list<array<string,mixed>> */
    public static function forBaby(int $babyId, int $familyId): array
    {
        return Database::fetchAll('SELECT * FROM baby_milestones WHERE baby_id = ? AND family_id = ? ORDER BY achieved_on, id', [$babyId, $familyId]);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM baby_milestones WHERE id = ?', [$id]);
    }

    /** Âge en mois entiers à la date de l'étape, ou null si la naissance est inconnue. */
    public static function ageMonths(?string $birth, string $on): ?int
    {
        if (!$birth) return null;
        try { $d = (new \DateTime($birth))->diff(new \DateTime($on)); } catch (\Throwable) { return null; }
        return $d->invert ? null : $d->y * 12 + $d->m;
    }

    /**
     * Note une étape. Un code du catalogue ne peut être noté qu'une fois par bébé (la date se corrige en la remplaçant) ; sans code, c'est une étape personnelle.
     * @throws ValidationException
     */
    public static function record(array $baby, ?int $userId, ?string $code, string $label, string $date, ?string $note): int
    {
        $code = $code !== null && $code !== '' ? $code : null;
        if ($code !== null) {
            if (!isset(self::CATALOG[$code])) throw new ValidationException('Étape inconnue.', ['code']);
            $label = self::CATALOG[$code][0];
        } else {
            $label = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', $label) ?? '') ?? '');
            if ($label === '') throw new ValidationException('Donnez un nom à cette étape.', ['label']);
            if (mb_strlen($label) > 150) throw new ValidationException('Nom trop long (150 caractères au plus).', ['label']);
        }
        $dt = \DateTime::createFromFormat('!Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) throw new ValidationException('Date invalide.', ['achieved_on']);
        if ($date > date('Y-m-d')) throw new ValidationException('La date ne peut pas être dans le futur.', ['achieved_on']);
        if (!empty($baby['birth_date']) && $date < $baby['birth_date']) throw new ValidationException('La date est antérieure à la naissance.', ['achieved_on']);
        $note = $note !== null ? trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $note) ?? '') : null;
        if ($note !== null && mb_strlen($note) > 500) throw new ValidationException('Remarque trop longue (500 caractères au plus).', ['note']);
        $note = $note === '' ? null : $note;

        if ($code !== null) {
            Database::execute('DELETE FROM baby_milestones WHERE baby_id = ? AND code = ?', [$baby['id'], $code]);
        }
        return Database::insert(
            'INSERT INTO baby_milestones (baby_id, family_id, code, label, achieved_on, note, created_by) VALUES (?,?,?,?,?,?,?)',
            [$baby['id'], $baby['family_id'], $code, $label, $date, $note, $userId]
        );
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM baby_milestones WHERE id = ?', [$id]);
    }

    /** Catalogue prêt à afficher, avec l'étape notée le cas échéant, plus les étapes personnelles. */
    public static function overview(array $baby): array
    {
        $rows = self::forBaby((int)$baby['id'], (int)$baby['family_id']);
        $byCode = []; $custom = [];
        foreach ($rows as $r) {
            $r['age_months'] = self::ageMonths($baby['birth_date'] ?? null, $r['achieved_on']);
            if ($r['code'] !== null) $byCode[$r['code']] = $r; else $custom[] = $r;
        }
        $catalog = [];
        foreach (self::CATALOG as $code => [$label, $domain, $from, $to]) {
            $catalog[] = ['code' => $code, 'label' => $label, 'domain' => $domain, 'from_months' => $from, 'to_months' => $to, 'recorded' => $byCode[$code] ?? null];
        }
        return ['domains' => self::DOMAINS, 'catalog' => $catalog, 'custom' => $custom, 'age_months' => self::ageMonths($baby['birth_date'] ?? null, date('Y-m-d'))];
    }
}
