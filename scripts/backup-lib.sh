#!/usr/bin/env bash
# Fonctions communes à backup.sh, restore.sh et restore-drill.sh (à sourcer, pas à exécuter).
#
# Configuration : fichier d'environnement (par défaut /etc/familyboard/backup.env, ou FB_BACKUP_ENV) lu avant les valeurs par
# défaut ci-dessous. Voir docs/SAUVEGARDE.md pour la liste complète des variables.

# shellcheck shell=bash
# Le code PHP passé à « php -r » est volontairement entre apostrophes (SC2016).
# shellcheck disable=SC2016
set -euo pipefail
umask 077

FB_SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FB_ENV_FILE="${FB_BACKUP_ENV:-/etc/familyboard/backup.env}"
# Priorité : variable d'environnement passée à la commande > fichier d'environnement > valeur par défaut. Le fichier est lu
# en premier, puis on remet les variables déjà présentes dans l'environnement du processus.
FB_CONFIG_VARS=(FB_APP_DIR BACKUP_DIR RETENTION_DAILY RETENTION_WEEKLY RETENTION_MONTHLY RETENTION_NEXTCLOUD_DATA STATUS_FILE
    BACKUP_PASSPHRASE_FILE BACKUP_ALLOW_PLAINTEXT BACKUP_EXCLUDE_NC_CACHE LDAP_BACKUP LDAP_SLAPCAT_CMD VAULTWARDEN_DATA_DIR
    NEXTCLOUD_DB NEXTCLOUD_DB_DEFAULTS NEXTCLOUD_DATA_DIR NEXTCLOUD_OCC OFFSITE_CMD RESTORE_DB_DEFAULTS_FILE DRILL_TOLERANCE_PCT)
declare -A FB_PRESET=()
for _v in "${FB_CONFIG_VARS[@]}"; do
    if [ -n "${!_v+x}" ]; then FB_PRESET[$_v]="${!_v}"; fi
done
if [ -f "$FB_ENV_FILE" ]; then
    # shellcheck disable=SC1090
    . "$FB_ENV_FILE"
fi
for _v in "${!FB_PRESET[@]}"; do
    printf -v "$_v" '%s' "${FB_PRESET[$_v]}"
done
unset _v

: "${FB_APP_DIR:=$(cd "$FB_SCRIPT_DIR/.." && pwd)}"
: "${BACKUP_DIR:=/var/backups/familyboard}"
: "${RETENTION_DAILY:=14}"          # dernières sauvegardes conservées
: "${RETENTION_WEEKLY:=8}"          # puis une par semaine
: "${RETENTION_MONTHLY:=6}"         # puis une par mois
: "${RETENTION_NEXTCLOUD_DATA:=3}"  # copies des fichiers Nextcloud (volumineuses)
: "${STATUS_FILE:=$FB_APP_DIR/storage/backup_status.json}"
: "${BACKUP_PASSPHRASE_FILE:=/etc/familyboard/backup.pass}"
: "${BACKUP_ALLOW_PLAINTEXT:=0}"

log() { printf '%s %s\n' "$(date -u +%FT%TZ)" "$*" >&2; }
die() { log "ERREUR : $*"; exit 1; }
need() { command -v "$1" >/dev/null 2>&1 || die "commande requise introuvable : $1"; }

# Sous-commandes MariaDB/MySQL : mariadb-dump / mysqldump et mariadb / mysql selon la distribution.
fb_pick_tools() {
    DUMP_BIN="$(command -v mariadb-dump || command -v mysqldump || true)"
    SQL_BIN="$(command -v mariadb || command -v mysql || true)"
    if [ -z "$DUMP_BIN" ] || [ -z "$SQL_BIN" ]; then die "mariadb-dump/mysqldump et mariadb/mysql sont requis"; fi
}

# Écrit un fichier d'options client (mode 600) avec les identifiants de la base, lus dans la configuration de l'application
# (config/config.php + config.local.php) : le mot de passe n'apparaît jamais sur une ligne de commande. Affiche le nom de la base.
fb_write_db_defaults() {
    local out="$1"
    need php
    php -d display_errors=0 -r '
        require $argv[1] . "/config/config.php";
        $esc = fn ($v) => addcslashes((string)$v, "\"\\");
        file_put_contents($argv[2], "[client]\nhost=" . DB_HOST . "\nport=" . DB_PORT . "\nuser=" . DB_USER . "\npassword=\"" . $esc(DB_PASS) . "\"\ndefault-character-set=utf8mb4\n");
        chmod($argv[2], 0600);
        echo DB_NAME;
    ' "$FB_APP_DIR" "$out"
}

# Clé de chiffrement applicative effective (App\Core\Crypto) : constante APP_ENCRYPTION_KEY (config.local.php ou variable
# APP_KEY) sinon fichier storage/app_key.bin. Écrit un JSON {"source":"constant|file|none","value":"…"} (mode 600).
# Sans cette clé, les secrets chiffrés en base (mot de passe LDAP, secrets 2FA…) sont définitivement illisibles.
fb_write_key_json() {
    local out="$1"
    php -d display_errors=0 -r '
        require $argv[1] . "/config/config.php";
        $src = "none"; $val = "";
        if (defined("APP_ENCRYPTION_KEY") && APP_ENCRYPTION_KEY !== "") { $src = "constant"; $val = APP_ENCRYPTION_KEY; }
        elseif (is_file(BASE_PATH . "/storage/app_key.bin")) { $src = "file"; $val = base64_encode((string)file_get_contents(BASE_PATH . "/storage/app_key.bin")); }
        file_put_contents($argv[2], json_encode(["source" => $src, "value" => $val, "fingerprint" => $val === "" ? "" : substr(hash("sha256", $val), 0, 12)]));
        chmod($argv[2], 0600);
        echo $src;
    ' "$FB_APP_DIR" "$out"
}

# Chiffrement symétrique authentifié (GnuPG, AES-256). La phrase secrète vit dans BACKUP_PASSPHRASE_FILE, HORS du serveur
# de sauvegarde si possible : elle est la seule chose à conserver à part (gestionnaire de mots de passe, coffre papier).
fb_gpg_encrypt() { # entrée standard -> sortie standard
    gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-file "$BACKUP_PASSPHRASE_FILE" \
        --symmetric --cipher-algo AES256 --compress-algo none -o -
}
fb_gpg_decrypt() { # entrée standard -> sortie standard
    gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-file "$BACKUP_PASSPHRASE_FILE" --decrypt
}

fb_require_encryption() {
    if [ "$BACKUP_ALLOW_PLAINTEXT" = "1" ]; then
        log "ATTENTION : BACKUP_ALLOW_PLAINTEXT=1, les sauvegardes ne seront PAS chiffrées (réservé aux essais)."
        return
    fi
    need gpg
    [ -r "$BACKUP_PASSPHRASE_FILE" ] || die "phrase secrète illisible : $BACKUP_PASSPHRASE_FILE (créez-la : voir docs/SAUVEGARDE.md)"
    local mode
    mode="$(stat -c '%a' "$BACKUP_PASSPHRASE_FILE")"
    case "$mode" in 400|600) ;; *) die "$BACKUP_PASSPHRASE_FILE doit être en mode 600 (actuel : $mode)" ;; esac
    [ -s "$BACKUP_PASSPHRASE_FILE" ] || die "phrase secrète vide : $BACKUP_PASSPHRASE_FILE"
}

# Extension d'une archive selon le chiffrement actif.
fb_archive_ext() { if [ "$BACKUP_ALLOW_PLAINTEXT" = "1" ]; then echo "tar.gz"; else echo "tar.gz.gpg"; fi; }

# Fusionne un morceau d'état (JSON) dans le fichier lu par la page « Santé » de /admin.
fb_status_merge() {
    php "$FB_SCRIPT_DIR/backup-status.php" "$STATUS_FILE" "$1"
    # lisible par le serveur web (groupe), jamais en écriture ni pour les autres
    if getent group www-data >/dev/null 2>&1; then chgrp www-data "$STATUS_FILE" 2>/dev/null || true; fi
    chmod 640 "$STATUS_FILE" 2>/dev/null || true
}

# JSON d'une valeur de chaîne (échappement correct, sans dépendre de jq).
fb_json_str() { php -r 'echo json_encode($argv[1], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);' "$1"; }
