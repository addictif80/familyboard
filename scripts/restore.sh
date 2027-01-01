#!/usr/bin/env bash
# Restauration d'une sauvegarde FamilyBoard (créée par scripts/backup.sh).
#
# Par défaut, restaure SANS RIEN ÉCRASER : la base va dans une NOUVELLE base (<nom>_restore_<date>) et les fichiers dans un
# dossier de travail. On vérifie, puis on bascule soi-même (voir docs/SAUVEGARDE.md). L'écrasement de la base en service exige
# --production ET la saisie du nom de la base.
#
# Usage : scripts/restore.sh ARCHIVE [options]
#   --target-db NOM     base où restaurer (défaut : <base>_restore_<date>, créée si absente)
#   --target-dir DOSSIER dossier de travail (défaut : ./familyboard-restore-<date>)
#   --production        restaure dans la base configurée ET dans FB_APP_DIR (storage/, public/uploads/) ; config.local.php
#                       n'est JAMAIS écrasé (copie fournie dans le dossier de travail)
#   --db-only           ne restaure que la base
# Variables : RESTORE_DB_DEFAULTS_FILE = fichier d'options client MariaDB d'un compte pouvant créer des bases (défaut : les
# identifiants de l'application), BACKUP_PASSPHRASE_FILE, FB_RESTORE_CONFIRM (confirmation non interactive de --production).

# Le code PHP passé à « php -r » est volontairement entre apostrophes (SC2016).
# shellcheck disable=SC2016
# shellcheck source=scripts/backup-lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/backup-lib.sh"

ARCHIVE="${1:-}"
if [ -z "$ARCHIVE" ] || [ ! -f "$ARCHIVE" ]; then die "usage : restore.sh ARCHIVE [--target-db NOM] [--target-dir DOSSIER] [--production] [--db-only]"; fi
shift
TARGET_DB=""; TARGET_DIR=""; PRODUCTION=0; DB_ONLY=0
while [ $# -gt 0 ]; do
    case "$1" in
        --target-db) TARGET_DB="${2:?--target-db demande un nom}"; shift 2 ;;
        --target-dir) TARGET_DIR="${2:?--target-dir demande un dossier}"; shift 2 ;;
        --production) PRODUCTION=1; shift ;;
        --db-only) DB_ONLY=1; shift ;;
        *) die "option inconnue : $1" ;;
    esac
done

fb_pick_tools; need tar; need gzip; need php
TS="$(date -u +%Y%m%dT%H%M%SZ)"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/fbrestore.XXXXXX")"
trap '[ -n "${WORK:-}" ] && [[ "$WORK" == */fbrestore.* ]] && rm -rf -- "$WORK"' EXIT

DEFAULTS="$WORK/.my.cnf"
LIVE_DB="$(fb_write_db_defaults "$DEFAULTS")" || die "configuration de la base illisible"
ADMIN_DEFAULTS="${RESTORE_DB_DEFAULTS_FILE:-$DEFAULTS}"

# 1. Intégrité de l'archive (somme de contrôle écrite à la sauvegarde)
if [ -f "$ARCHIVE.sha256" ]; then
    ( cd "$(dirname "$ARCHIVE")" && sha256sum -c --quiet "$(basename "$ARCHIVE").sha256" ) || die "somme de contrôle incorrecte : archive altérée ou incomplète"
    log "somme de contrôle vérifiée"
else
    log "ATTENTION : pas de fichier .sha256 à côté de l'archive, intégrité non vérifiée"
fi

# 2. Déchiffrement et extraction dans le dossier temporaire
case "$ARCHIVE" in
    *.gpg) need gpg; [ -r "$BACKUP_PASSPHRASE_FILE" ] || die "phrase secrète illisible : $BACKUP_PASSPHRASE_FILE"
           fb_gpg_decrypt < "$ARCHIVE" | tar -xzf - -C "$WORK" || die "déchiffrement impossible (mauvaise phrase secrète ou archive corrompue)" ;;
    *.tar.gz) tar -xzf "$ARCHIVE" -C "$WORK" ;;
    *) die "extension d'archive inconnue : $ARCHIVE" ;;
esac
SET="$(find "$WORK" -maxdepth 1 -type d -name 'familyboard-2*' | head -n 1)"
if [ -z "$SET" ] || [ ! -f "$SET/manifest.json" ]; then die "archive sans manifeste : ce n'est pas une sauvegarde FamilyBoard"; fi
log "sauvegarde du $(php -r 'echo json_decode(file_get_contents($argv[1]), true)["created_at"] ?? "?";' "$SET/manifest.json")"

# 3. Destination
[ -n "$TARGET_DIR" ] || TARGET_DIR="$PWD/familyboard-restore-$TS"
mkdir -p "$TARGET_DIR"; chmod 700 "$TARGET_DIR"
if [ "$PRODUCTION" = 1 ]; then
    TARGET_DB="$LIVE_DB"
    CONFIRM="${FB_RESTORE_CONFIRM:-}"
    if [ -z "$CONFIRM" ]; then
        [ -t 0 ] || die "--production exige une confirmation : saisissez le nom de la base au clavier ou définissez FB_RESTORE_CONFIRM"
        printf 'Cette opération ÉCRASE la base « %s » et les fichiers de %s.\nTapez le nom de la base pour confirmer : ' "$LIVE_DB" "$FB_APP_DIR" >&2
        read -r CONFIRM
    fi
    [ "$CONFIRM" = "$LIVE_DB" ] || die "confirmation incorrecte, rien n'a été modifié"
else
    [ -n "$TARGET_DB" ] || TARGET_DB="${LIVE_DB}_restore_$(date -u +%Y%m%d%H%M%S)"
    [ "$TARGET_DB" != "$LIVE_DB" ] || die "refus d'écraser la base en service sans --production"
    [[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]] || die "nom de base invalide (lettres, chiffres, _ seulement)"
    "$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" -e "CREATE DATABASE IF NOT EXISTS \`$TARGET_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
        || die "création de la base $TARGET_DB impossible (droits ? utilisez RESTORE_DB_DEFAULTS_FILE)"
fi

# 4. Base de données
[ -f "$SET/familyboard.sql.gz" ] || die "la sauvegarde ne contient pas de dump de la base"
gzip -dc "$SET/familyboard.sql.gz" | "$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" "$TARGET_DB" || die "chargement du dump dans $TARGET_DB impossible"
log "base restaurée dans « $TARGET_DB » ($("$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" -N -B "$TARGET_DB" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") tables)"

# 5. Fichiers et éléments annexes
mkdir -p "$TARGET_DIR/set"
cp -a "$SET/." "$TARGET_DIR/set/"
if [ "$DB_ONLY" = 0 ]; then
    if [ -f "$SET/files.tar.gz" ]; then
        if [ "$PRODUCTION" = 1 ]; then tar -xzf "$SET/files.tar.gz" -C "$FB_APP_DIR"; log "fichiers restaurés dans $FB_APP_DIR (storage/, public/uploads/)"
        else mkdir -p "$TARGET_DIR/files" && tar -xzf "$SET/files.tar.gz" -C "$TARGET_DIR/files"; log "fichiers extraits dans $TARGET_DIR/files"; fi
    fi
fi

cat >&2 <<EOF

Restauration terminée.
  Base        : $TARGET_DB
  Dossier     : $TARGET_DIR  (manifeste, config.local.php, app_key.json, éléments annexes dans set/)
À faire à la main selon le cas (rien de ceci n'est automatique, par prudence) :
  - clé de chiffrement : set/app_key.json (source « constant » : à remettre dans config.local.php ou APP_KEY ;
    source « file » : décoder la valeur en base64 dans storage/app_key.bin). Sans elle, secrets LDAP/2FA illisibles ;
  - configuration : comparer set/config.local.php à celle du serveur (jamais écrasée) ;
  - annuaire LDAP : set/ldap.ldif.gz (slapadd sur un annuaire vide, service arrêté) ;
  - Nextcloud : set/nextcloud.sql.gz et l'archive familyboard-nextcloud-data-*.tar.gz[.gpg] ;
  - Vaultwarden : set/vaultwarden.tar.gz dans le dossier de données, service arrêté.
EOF
