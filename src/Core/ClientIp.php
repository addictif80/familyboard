<?php
namespace App\Core;

/**
 * Résout l'IP réelle du visiteur derrière un ou plusieurs reverse proxies (ici nginx proxy manager,
 * qui tourne lui-même sur le Tailnet : REMOTE_ADDR y vaut l'IP Tailscale du proxy, jamais celle du
 * visiteur).
 *
 * Règle de sécurité : les en-têtes X-Forwarded-For / X-Real-IP ne sont crus QUE si la connexion TCP
 * vient d'un proxy de confiance (TRUSTED_PROXIES). N'importe quel client peut envoyer son propre
 * X-Forwarded-For ; nginx y AJOUTE l'adresse qu'il voit (« faux, vraie »). Lire la première valeur —
 * ce que faisait l'ancienne version — revenait donc à laisser le visiteur choisir son IP : contournement
 * du verrouillage de connexion par IP, historique de connexions et géolocalisation falsifiables.
 * On lit donc la liste de droite à gauche en sautant les proxies de confiance : la première adresse
 * qui n'en est pas un est le client.
 *
 * Proxies de confiance par défaut : boucle locale, Tailnet (100.64.0.0/10, fd7a:115c:a1e0::/48) et
 * réseaux Docker (172.16.0.0/12). Volontairement PAS 192.168.0.0/16 ni 10.0.0.0/8 : ce sont aussi les
 * réseaux des visiteurs du réseau local, dont les en-têtes ne doivent pas être crus. Pour un autre
 * montage : TRUSTED_PROXIES="192.168.1.10,10.0.0.0/24" (variable d'environnement ou config.local.php),
 * ou « none » pour ne jamais faire confiance aux en-têtes.
 */
class ClientIp
{
    public const DEFAULT_TRUSTED = ['127.0.0.0/8', '::1/128', '100.64.0.0/10', 'fd7a:115c:a1e0::/48', '172.16.0.0/12'];

    /** @var list<string>|null */
    private static ?array $trustedCache = null;

    /** Réinitialise le cache de la liste de confiance (tests). */
    public static function reset(): void
    {
        self::$trustedCache = null;
    }

    /** @return list<string> plages CIDR / adresses de confiance */
    public static function trustedProxies(): array
    {
        if (self::$trustedCache !== null) return self::$trustedCache;
        $raw = defined('TRUSTED_PROXIES') ? (string)TRUSTED_PROXIES : (string)(getenv('TRUSTED_PROXIES') ?: '');
        $raw = trim($raw);
        if ($raw === '') return self::$trustedCache = self::DEFAULT_TRUSTED;
        if (strtolower($raw) === 'none') return self::$trustedCache = [];
        $list = array_values(array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== ''));
        return self::$trustedCache = $list;
    }

    public static function isTrusted(string $ip): bool
    {
        foreach (self::trustedProxies() as $range) {
            if (self::inRange($ip, $range)) return true;
        }
        return false;
    }

    /** Appartenance d'une IP (v4 ou v6) à une adresse ou une plage CIDR. */
    public static function inRange(string $ip, string $range): bool
    {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) return false;
        [$net, $bits] = array_pad(explode('/', $range, 2), 2, null);
        $netBin = @inet_pton($net);
        if ($netBin === false || strlen($netBin) !== strlen($ipBin)) return false;   // v4 vs v6 : jamais comparables
        $maxBits = strlen($ipBin) * 8;
        $bits = $bits === null ? $maxBits : max(0, min($maxBits, (int)$bits));
        $fullBytes = intdiv($bits, 8);
        if ($fullBytes && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) return false;
        $rest = $bits % 8;
        if ($rest === 0) return true;
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
    }

    public static function resolve(): ?string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? null;
        if ($remote === null || $remote === '') return null;
        // Connexion directe (ou proxy inconnu) : les en-têtes de transfert sont librement falsifiables.
        if (!self::isTrusted($remote)) return $remote;

        $forwarded = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded !== '') {
            $chain = array_map('trim', explode(',', $forwarded));
            $chain[] = $remote;                         // le dernier saut, que le proxy n'écrit pas lui-même
            for ($i = count($chain) - 1; $i >= 0; $i--) {
                $hop = $chain[$i];
                if (!filter_var($hop, FILTER_VALIDATE_IP)) return $remote;   // valeur douteuse : on ne devine pas
                if (!self::isTrusted($hop)) return $hop;
            }
            // Toute la chaîne est de confiance (accès interne) : le client est le plus proche saut connu.
            return $remote;
        }

        $realIp = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if ($realIp !== '' && filter_var($realIp, FILTER_VALIDATE_IP)) return $realIp;

        return $remote;
    }

    /** Diagnostic pour Plateforme › Vérification de configuration : ce que le serveur voit réellement. */
    public static function diagnostic(): array
    {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        return [
            'remote_addr'   => $remote,
            'forwarded_for' => (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
            'real_ip'       => (string)($_SERVER['HTTP_X_REAL_IP'] ?? ''),
            'resolved'      => (string)(self::resolve() ?? ''),
            'remote_trusted' => $remote !== '' && self::isTrusted($remote),
            'trusted'       => self::trustedProxies(),
        ];
    }
}
