<?php
namespace App\Core;

/**
 * Résout l'IP réelle du visiteur derrière le reverse proxy (qui tourne lui-même sur le
 * Tailnet) placé devant l'application : REMOTE_ADDR y vaut toujours l'IP Tailscale du proxy,
 * jamais celle du visiteur. On prend la première adresse de X-Forwarded-For (le client
 * d'origine, par convention — chaque proxy ajoute la sienne à la suite), avec repli sur
 * X-Real-IP puis REMOTE_ADDR si ni l'un ni l'autre n'est présent (accès direct, CLI...).
 */
class ClientIp
{
    public static function resolve(): ?string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
        }
        $realIp = trim($_SERVER['HTTP_X_REAL_IP'] ?? '');
        if ($realIp !== '' && filter_var($realIp, FILTER_VALIDATE_IP)) return $realIp;

        return $_SERVER['REMOTE_ADDR'] ?? null;
    }
}
