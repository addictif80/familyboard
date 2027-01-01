<?php
namespace App\Core;

use App\Models\SmtpSettings;
use App\Models\EmailLog;

/**
 * Envoi d'e-mails par un client SMTP maison (aucune dépendance).
 *
 * Ce que fait le client, et pourquoi :
 *  - session unique (openSession) pour l'envoi, le test d'envoi et le test de connexion : connexion, EHLO (capacités
 *    lues), STARTTLS, authentification ;
 *  - authentification FACULTATIVE : sans identifiant configuré (relais local, Postfix sur 127.0.0.1…), aucune authentification
 *    n'est tentée ; sinon AUTH PLAIN quand le serveur l'annonce, AUTH LOGIN sinon ;
 *  - message conforme (buildMessage) : Date, Message-ID, MIME multipart/alternative (texte brut + HTML), corps en
 *    quoted-printable (aucun octet 8 bits, lignes ≤ 76), noms et sujet encodés RFC 2047. Sans cela, certains serveurs
 *    refusaient ou classaient en indésirable les messages (pas de Date/Message-ID, pas de version texte, UTF-8 brut).
 */
class Mail
{
    /**
     * $attachments : liste de ['filename' => string, 'content' => string (données brutes,
     * pas encore encodées), 'mime' => string].
     * $extraHeaders : en-têtes supplémentaires ['Nom' => 'valeur'] (ex. List-Unsubscribe pour une lettre d'information).
     */
    public static function send(
        int $familyId,
        string $to,
        string $toName,
        string $subject,
        string $htmlBody,
        string $type = 'manual',
        ?int $sentBy = null,
        array $attachments = [],
        array $extraHeaders = []
    ): bool {
        // Préférence de l'utilisateur (Paramètres › Notifications) : seuls certains types de rappels et de
        // résumés sont désactivables ; sécurité, facturation, invitations… passent toujours.
        if (\App\Models\NotificationPreference::emailSuppressed($to, $type)) {
            return false;
        }
        $settings = SmtpSettings::get();
        if (!$settings) {
            EmailLog::add($familyId, $sentBy, $to, $toName, $subject, $htmlBody, $type, false, 'Configuration SMTP manquante.');
            return false;
        }

        // $toName (et $subject/$to par défense en profondeur) atterrissent dans les en-têtes bruts du client SMTP
        // maison ci-dessous : un \r\n non filtré permettrait d'y injecter des en-têtes arbitraires (ex. Bcc:) —
        // $toName en particulier peut provenir d'un champ libre saisi par un utilisateur (ex. nom d'un invité
        // externe à une addition).
        $to      = self::stripHeaderInjection($to);
        $toName  = self::stripHeaderInjection($toName);
        $subject = self::stripHeaderInjection($subject);

        [$ok, $error] = self::sendViaSMTP($settings, $to, $toName, $subject, $htmlBody, $attachments, $extraHeaders);
        EmailLog::add($familyId, $sentBy, $to, $toName, $subject, $htmlBody, $type, $ok, $error);
        return $ok;
    }

    /** Retire tout caractère de saut de ligne (CR/LF) — jamais valide dans un en-tête e-mail,
     *  toujours suspect d'injection d'en-tête si présent dans un champ censé tenir sur une ligne. */
    private static function stripHeaderInjection(string $value): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    }

    // ── Construction du message ──────────────────────────────────────────────────────────────────────────────────────

    /** Normalise les fins de ligne en CRLF (RFC 5322). */
    private static function crlf(string $text): string
    {
        return str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $text));
    }

    /** Valeur d'en-tête encodée RFC 2047 si elle contient autre chose que de l'ASCII imprimable. */
    private static function encodeHeader(string $value, int $headerNameLength = 0): string
    {
        $value = self::stripHeaderInjection($value);
        if (preg_match('/^[\x20-\x7e]*$/', $value)) return $value;
        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n", $headerNameLength);
    }

    /** « Nom <adresse> » : nom ASCII entre guillemets, sinon encodé RFC 2047 ; sans nom, l'adresse seule. */
    private static function addressHeader(string $name, string $email, string $headerName): string
    {
        $name = self::stripHeaderInjection($name);
        $email = self::stripHeaderInjection($email);
        if ($name === '') return $email;
        if (preg_match('/^[\x20-\x7e]*$/', $name)) {
            return '"' . addcslashes($name, '"\\') . '" <' . $email . '>';
        }
        return mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n", strlen($headerName) + 2) . ' <' . $email . '>';
    }

    /** Version texte brut d'un corps HTML (partie text/plain de multipart/alternative). */
    public static function htmlToText(string $html): string
    {
        $t = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        // liens : « texte (adresse) » quand le texte n'est pas déjà l'adresse
        $t = preg_replace_callback('#<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', function ($m) {
            $label = trim(strip_tags($m[2]));
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($label === '' || $label === $url || !preg_match('#^(https?://|mailto:)#i', $url)) return $label !== '' ? $label : $url;
            return $label . ' (' . $url . ')';
        }, $t) ?? $t;
        $t = preg_replace('#<br\s*/?>#i', "\n", $t) ?? $t;
        $t = preg_replace('#<li\b[^>]*>#i', "\n- ", $t) ?? $t;
        $t = preg_replace('#</(p|div|tr|h[1-6]|ul|ol|table|blockquote)>#i', "\n\n", $t) ?? $t;
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace("/[ \t\xC2\xA0]+/u", ' ', $t) ?? $t;            // espaces (y compris insécables)
        $t = preg_replace("/ *\n */", "\n", $t) ?? $t;
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
        return trim($t) . "\n";
    }

    /**
     * Message complet (en-têtes + corps), fins de ligne CRLF, sans le point final ni le « dot-stuffing » (voir dotStuff()).
     * Public pour être testé (tests/MailMessageTest.php).
     */
    public static function buildMessage(array $s, string $to, string $toName, string $subject, string $htmlBody, array $attachments = [], array $extraHeaders = []): string
    {
        $fromEmail = self::stripHeaderInjection((string)($s['from_email'] ?? ''));
        $fromName  = (string)($s['from_name'] ?? '');
        $domain = str_contains($fromEmail, '@') ? substr(strrchr($fromEmail, '@'), 1) : 'localhost';
        $headers = [
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . ($domain !== '' ? $domain : 'localhost') . '>',
            'MIME-Version: 1.0',
            'From: ' . self::addressHeader($fromName, $fromEmail, 'From'),
            'To: ' . self::addressHeader($toName, $to, 'To'),
            'Subject: ' . self::encodeHeader($subject, strlen('Subject: ')),
            'X-Mailer: FamilyBoard',
        ];
        foreach ($extraHeaders as $name => $value) {
            if (is_string($name) && preg_match('/^[A-Za-z][A-Za-z0-9-]*$/', $name)) {
                $headers[] = $name . ': ' . self::stripHeaderInjection((string)$value);
            }
        }

        $alt = 'fbalt_' . bin2hex(random_bytes(8));
        $altEntity = 'Content-Type: multipart/alternative; boundary="' . $alt . '"' . "\r\n\r\n"
            . "--{$alt}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(self::crlf(self::htmlToText($htmlBody))) . "\r\n"
            . "--{$alt}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(self::crlf($htmlBody)) . "\r\n"
            . "--{$alt}--\r\n";

        if (!$attachments) {
            return implode("\r\n", $headers) . "\r\n" . $altEntity;
        }

        $mix = 'fbmix_' . bin2hex(random_bytes(12));
        $body = "--{$mix}\r\n" . $altEntity;
        foreach ($attachments as $att) {
            $raw = str_replace(["\r", "\n", '"', '\\'], '_', (string)($att['filename'] ?? 'piece-jointe'));
            $ascii = preg_replace('/[^\x20-\x7e]/', '_', $raw);
            $body .= "--{$mix}\r\n"
                . 'Content-Type: ' . ($att['mime'] ?? 'application/octet-stream') . '; name="' . $ascii . '"' . "\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($raw) . "\r\n\r\n"
                . chunk_split(base64_encode((string)$att['content']), 76, "\r\n");
        }
        $body .= "--{$mix}--\r\n";
        return implode("\r\n", $headers) . "\r\n" . 'Content-Type: multipart/mixed; boundary="' . $mix . '"' . "\r\n\r\n" . $body;
    }

    /** Protocole SMTP : une ligne qui commence par « . » doit être doublée (sinon elle terminerait le message). */
    public static function dotStuff(string $message): string
    {
        return preg_replace('/^\./m', '..', $message) ?? $message;
    }

    // ── Session SMTP ─────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Connexion, EHLO, STARTTLS (si configuré) et authentification (si un identifiant est configuré).
     * $steps reçoit le détail de chaque étape (écran de test de /admin).
     * @return array{0: resource|null, 1: string} [socket prêt pour MAIL FROM, ou null] et le message d'erreur
     */
    private static function openSession(array $s, int $timeout, array &$steps)
    {
        $port   = (int)$s['port'];
        $host   = $s['host'];
        $prefix = $s['encryption'] === 'ssl' ? 'ssl://' : '';

        // Vérification TLS activée par défaut : la désactiver exposerait les identifiants SMTP à une
        // interception réseau (MITM) sur CHAQUE e-mail envoyé.
        $ctx = stream_context_create(['ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ]]);

        $errno = 0; $errstr = '';
        $socket = @stream_socket_client("{$prefix}{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$socket) {
            $steps[] = ['label' => 'Connexion', 'ok' => false, 'detail' => "{$host}:{$port} – {$errstr}"];
            return [null, "Connexion impossible à {$host}:{$port} – {$errstr} (errno {$errno})"];
        }
        stream_set_timeout($socket, $timeout);

        $banner = fgets($socket, 512);
        $bannerOk = (bool)$banner && str_starts_with($banner, '220');
        $steps[] = ['label' => 'Connexion', 'ok' => $bannerOk, 'detail' => trim((string)$banner)];
        if (!$bannerOk) {
            fclose($socket);
            return [null, 'Bannière SMTP inattendue : ' . trim((string)$banner)];
        }

        [$ehloOk, $caps, $ehloLast] = self::ehlo($socket);
        $steps[] = ['label' => 'EHLO', 'ok' => $ehloOk, 'detail' => $ehloLast];

        if ($s['encryption'] === 'tls') {
            $tlsR = self::cmd($socket, 'STARTTLS');
            $tlsOk = str_starts_with($tlsR, '220');
            $steps[] = ['label' => 'STARTTLS', 'ok' => $tlsOk, 'detail' => trim($tlsR)];
            if (!$tlsOk) {
                fclose($socket);
                return [null, 'STARTTLS refusé : ' . trim($tlsR)];
            }
            $cryptoOk = (bool)stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $steps[] = ['label' => 'Handshake TLS', 'ok' => $cryptoOk, 'detail' => $cryptoOk ? 'OK' : 'Échec'];
            if (!$cryptoOk) {
                fclose($socket);
                return [null, 'Négociation TLS échouée (certificat ou protocole incompatible)'];
            }
            [, $caps] = self::ehlo($socket);   // les capacités (AUTH…) changent après STARTTLS
        }

        $authError = self::authenticate($socket, $s, $caps, $steps);
        if ($authError !== null) {
            fclose($socket);
            return [null, $authError];
        }
        return [$socket, ''];
    }

    /** EHLO ; renvoie [succès, capacités (NOM => paramètres), dernière ligne]. */
    private static function ehlo($socket): array
    {
        self::raw($socket, 'EHLO ' . (gethostname() ?: 'localhost') . "\r\n");
        $caps = []; $last = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $last = rtrim($line, "\r\n");
            $text = strtoupper(substr($last, 4));
            if ($text !== '') {
                $parts = explode(' ', $text, 2);
                $caps[$parts[0]] = $parts[1] ?? '';
            }
            if (strlen($last) < 4 || $last[3] === ' ') break;
        }
        return [str_starts_with($last, '250'), $caps, $last];
    }

    /** null si l'authentification a réussi (ou n'est pas demandée), sinon le message d'erreur. */
    private static function authenticate($socket, array $s, array $caps, array &$steps): ?string
    {
        $user = (string)($s['username'] ?? '');
        $pass = (string)($s['password'] ?? '');
        if ($user === '') {
            // Relais local ou serveur de confiance sans authentification : on n'en tente aucune.
            $steps[] = ['label' => 'Authentification', 'ok' => true, 'detail' => 'Sans authentification (aucun identifiant configuré)'];
            return null;
        }

        $mechanisms = preg_split('/\s+/', $caps['AUTH'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (in_array('PLAIN', $mechanisms, true)) {
            self::raw($socket, 'AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass) . "\r\n");
            $r = fgets($socket, 512);
            $ok = (bool)$r && str_starts_with($r, '235');
            $steps[] = ['label' => 'AUTH PLAIN', 'ok' => $ok, 'detail' => trim((string)$r)];
            return $ok ? null : 'Authentification échouée : ' . trim((string)$r);
        }

        // AUTH LOGIN : mécanisme par défaut, aussi quand le serveur n'annonce rien.
        self::raw($socket, "AUTH LOGIN\r\n");
        $r1 = fgets($socket, 512);
        $steps[] = ['label' => 'AUTH LOGIN', 'ok' => (bool)$r1 && str_starts_with($r1, '334'), 'detail' => trim((string)$r1)];
        if (!$r1 || !str_starts_with($r1, '334')) {
            return 'AUTH LOGIN refusé : ' . trim((string)$r1) . ' (le serveur supporte peut-être XOAUTH2 uniquement)';
        }
        self::raw($socket, base64_encode($user) . "\r\n");
        $r2 = fgets($socket, 512);
        $steps[] = ['label' => 'Identifiant', 'ok' => (bool)$r2 && str_starts_with($r2, '334'), 'detail' => trim((string)$r2)];
        if (!$r2 || !str_starts_with($r2, '334')) {
            return 'Identifiant rejeté : ' . trim((string)$r2);
        }
        self::raw($socket, base64_encode($pass) . "\r\n");
        $r3 = fgets($socket, 512);
        $ok = (bool)$r3 && str_starts_with($r3, '235');
        $steps[] = ['label' => 'Authentification', 'ok' => $ok, 'detail' => trim((string)$r3)];
        return $ok ? null : 'Authentification échouée : ' . trim((string)$r3);
    }

    /**
     * Returns [bool $success, string $errorMessage]
     */
    private static function sendViaSMTP(array $s, string $to, string $toName, string $subject, string $body, array $attachments = [], array $extraHeaders = []): array
    {
        $steps = [];
        [$socket, $error] = self::openSession($s, 15, $steps);
        if (!$socket) return [false, $error];

        $mfR = self::cmd($socket, "MAIL FROM:<{$s['from_email']}>");
        if (!str_starts_with($mfR, '250')) {
            fclose($socket);
            return [false, 'MAIL FROM rejeté : ' . trim($mfR)];
        }
        $rtR = self::cmd($socket, "RCPT TO:<{$to}>");
        if (!str_starts_with($rtR, '250') && !str_starts_with($rtR, '251')) {
            fclose($socket);
            return [false, 'RCPT TO rejeté : ' . trim($rtR) . ' (relais refusé ou adresse invalide)'];
        }
        $dataStart = self::cmd($socket, 'DATA');
        if (!str_starts_with($dataStart, '354')) {
            fclose($socket);
            return [false, 'DATA refusé : ' . trim($dataStart)];
        }

        $message = self::buildMessage($s, $to, $toName, $subject, $body, $attachments, $extraHeaders);
        self::raw($socket, self::dotStuff($message) . "\r\n.\r\n");
        $dataResp = fgets($socket, 512);
        self::raw($socket, "QUIT\r\n");
        fclose($socket);

        if (!$dataResp || !str_starts_with($dataResp, '250')) {
            return [false, 'Message refusé : ' . trim((string)$dataResp)];
        }
        return [true, ''];
    }

    /**
     * Send a command, read the full (possibly multi-line) response, return last line.
     */
    private static function cmd($socket, string $command): string
    {
        self::raw($socket, $command . "\r\n");
        $last = '';
        while ($line = fgets($socket, 512)) {
            $last = $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $last;
    }

    private static function raw($socket, string $data): void
    {
        fputs($socket, $data);
    }

    public static function notifyUser(array $user, string $subject, string $html): bool
    {
        return self::send($user['family_id'], $user['email'], $user['name'], $subject, $html);
    }

    /**
     * Send a real test email and return step-by-step SMTP responses.
     * Returns ['ok' => bool, 'steps' => [...], 'error' => string]
     */
    public static function sendTest(array $s, string $to, string $toName): array
    {
        $subject = '[FamilyBoard] Email de test – ' . date('d/m/Y H:i');
        $body    = '<p>Bonjour ' . htmlspecialchars($toName) . ',</p>'
                 . '<p>Cet email confirme que la configuration SMTP de <strong>FamilyBoard</strong> fonctionne correctement.</p>'
                 . '<p><em>Envoyé le ' . date('d/m/Y à H:i') . ' depuis ' . $s['host'] . '</em></p>';

        $steps = [];
        [$socket, $error] = self::openSession($s, 15, $steps);
        if (!$socket) return ['ok' => false, 'steps' => $steps, 'error' => $error];

        $mfR = self::cmd($socket, "MAIL FROM:<{$s['from_email']}>");
        $mfOk = str_starts_with($mfR, '250');
        $steps[] = ['label' => 'MAIL FROM', 'ok' => $mfOk, 'detail' => trim($mfR)];
        if (!$mfOk) { fclose($socket); return ['ok' => false, 'steps' => $steps, 'error' => 'MAIL FROM rejeté : ' . trim($mfR)]; }

        $rtR = self::cmd($socket, "RCPT TO:<{$to}>");
        $rtOk = str_starts_with($rtR, '250') || str_starts_with($rtR, '251');
        $steps[] = ['label' => 'RCPT TO', 'ok' => $rtOk, 'detail' => trim($rtR)];
        if (!$rtOk) { fclose($socket); return ['ok' => false, 'steps' => $steps, 'error' => 'RCPT TO rejeté : ' . trim($rtR)]; }

        $dataStart = self::cmd($socket, 'DATA');
        $steps[] = ['label' => 'DATA', 'ok' => str_starts_with($dataStart, '354'), 'detail' => trim($dataStart)];
        if (!str_starts_with($dataStart, '354')) { fclose($socket); return ['ok' => false, 'steps' => $steps, 'error' => 'DATA refusé : ' . trim($dataStart)]; }

        $message = self::buildMessage($s, self::stripHeaderInjection($to), self::stripHeaderInjection($toName), $subject, $body);
        self::raw($socket, self::dotStuff($message) . "\r\n.\r\n");
        $dataResp = fgets($socket, 512);
        $dataOk   = (bool)$dataResp && str_starts_with($dataResp, '250');
        $steps[]  = ['label' => 'Remise message', 'ok' => $dataOk, 'detail' => trim((string)$dataResp)];

        self::raw($socket, "QUIT\r\n");
        fclose($socket);

        return [
            'ok'    => $dataOk,
            'steps' => $steps,
            'error' => $dataOk ? '' : 'Message refusé : ' . trim((string)$dataResp),
        ];
    }

    /**
     * Test the SMTP connection step by step without sending a real email.
     * Returns ['ok' => bool, 'steps' => [['label','ok','detail']], 'error' => string]
     */
    public static function testConnection(array $s): array
    {
        $steps = [];
        [$socket, $error] = self::openSession($s, 10, $steps);
        if (!$socket) return ['ok' => false, 'steps' => $steps, 'error' => $error];
        self::raw($socket, "QUIT\r\n");
        fclose($socket);
        return ['ok' => true, 'steps' => $steps, 'error' => ''];
    }
}
