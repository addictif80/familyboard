#!/usr/bin/env bash
# Exercice de restauration : prouve qu'une sauvegarde est réellement utilisable, sans rien toucher à la production.
#
# Restaure l'archive la plus récente (ou celle donnée) dans une base JETABLE et un dossier jetable, puis vérifie :
#   1. la base se recharge sans erreur ;
#   2. les mêmes tables qu'à la sauvegarde, avec les mêmes nombres de lignes (tolérance DRILL_TOLERANCE_PCT, défaut 2 %,
#      +5 lignes, car la sauvegarde est prise sur une base en activité) ;
#   3. toutes les valeurs chiffrées (mot de passe LDAP, secrets 2FA…) se déchiffrent avec la clé SAUVEGARDÉE ;
#   4. l'archive des fichiers est lisible ; les éléments annexes (LDAP, Vaultwarden, Nextcloud) sont présents et non vides.
# Puis supprime la base et le dossier jetables et enregistre le résultat pour la page « Santé » de /admin.
# À lancer chaque mois (cron). Code de sortie non nul en cas d'échec.
#
# Usage : scripts/restore-drill.sh [ARCHIVE]
# Variables : RESTORE_DB_DEFAULTS_FILE (compte pouvant créer/supprimer des bases), DRILL_TOLERANCE_PCT.

# Le code PHP passé à « php -r » est volontairement entre apostrophes (SC2016).
# shellcheck disable=SC2016
# shellcheck source=scripts/backup-lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/backup-lib.sh"

ARCHIVE="${1:-}"
if [ -z "$ARCHIVE" ]; then
    ARCHIVE="$(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'familyboard-2*.tar.gz*' ! -name '*.sha256' | sort | tail -n 1)"
fi
if [ -z "$ARCHIVE" ] || [ ! -f "$ARCHIVE" ]; then die "aucune sauvegarde à tester dans $BACKUP_DIR"; fi

fb_pick_tools; need php
: "${DRILL_TOLERANCE_PCT:=2}"
RAND="$(od -An -N4 -tx1 /dev/urandom | tr -d ' \n')"
DRILL_DB="fbdrill_${RAND}"
DRILL_DIR="$(mktemp -d "${TMPDIR:-/tmp}/fbdrill.XXXXXX")"
DEFAULTS="$DRILL_DIR/.my.cnf"
fb_write_db_defaults "$DEFAULTS" >/dev/null
ADMIN_DEFAULTS="${RESTORE_DB_DEFAULTS_FILE:-$DEFAULTS}"
PROBLEMS=()
DETAILS=()

cleanup() {
    "$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" -e "DROP DATABASE IF EXISTS \`$DRILL_DB\`" >/dev/null 2>&1 || log "ATTENTION : base jetable $DRILL_DB non supprimée"
    if [ -n "${DRILL_DIR:-}" ] && [[ "$DRILL_DIR" == */fbdrill.* ]]; then rm -rf -- "$DRILL_DIR"; fi
}
trap cleanup EXIT

problem() { PROBLEMS+=("$1"); log "ÉCHEC : $1"; }
detail() { DETAILS+=("$1"); log "$1"; }

# 1. Restauration (jamais en --production)
if RESTORE_DB_DEFAULTS_FILE="$ADMIN_DEFAULTS" "$FB_SCRIPT_DIR/restore.sh" "$ARCHIVE" --target-db "$DRILL_DB" --target-dir "$DRILL_DIR/out" >"$DRILL_DIR/restore.log" 2>&1; then
    detail "restauration dans la base jetable $DRILL_DB : ok"
else
    problem "la restauration a échoué : $(tail -n 3 "$DRILL_DIR/restore.log" | tr '\n' ' ' | cut -c1-300)"
fi
SET="$DRILL_DIR/out/set"

# 2. Tables et nombres de lignes
if [ -f "$SET/tables.tsv" ] && [ ${#PROBLEMS[@]} -eq 0 ]; then
    CHECKED=0; BAD=0
    while IFS=$'\t' read -r tbl expected; do
        [ -n "$tbl" ] || continue
        CHECKED=$((CHECKED + 1))
        actual="$("$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" -N -B "$DRILL_DB" -e "SELECT COUNT(*) FROM \`$tbl\`" 2>/dev/null || echo MANQUANTE)"
        if [ "$actual" = "MANQUANTE" ]; then BAD=$((BAD + 1)); problem "table absente après restauration : $tbl"; continue; fi
        diff=$((actual > expected ? actual - expected : expected - actual))
        allowed=$((expected * DRILL_TOLERANCE_PCT / 100 + 5))
        if [ "$DRILL_TOLERANCE_PCT" = "0" ]; then allowed=0; fi
        if [ "$diff" -gt "$allowed" ]; then BAD=$((BAD + 1)); problem "table $tbl : $actual lignes restaurées, $expected attendues"; fi
    done < "$SET/tables.tsv"
    [ "$BAD" -eq 0 ] && detail "$CHECKED tables restaurées avec le bon nombre de lignes"
elif [ ! -f "$SET/tables.tsv" ]; then
    problem "tables.tsv absent de la sauvegarde"
fi

# 3. Déchiffrement des secrets avec la clé sauvegardée
if [ -f "$SET/app_key.json" ] && [ ${#PROBLEMS[@]} -eq 0 ]; then
    ENC_VALUES="$("$SQL_BIN" --defaults-extra-file="$ADMIN_DEFAULTS" -N -B "$DRILL_DB" -e \
        "SELECT \`value\` FROM app_settings WHERE \`value\` LIKE 'v1:%' UNION ALL SELECT totp_secret FROM users WHERE totp_secret LIKE 'v1:%' UNION ALL SELECT nextcloud_app_password FROM users WHERE nextcloud_app_password LIKE 'v1:%'" 2>/dev/null || true)"
    if PROBE="$(printf '%s\n' "$ENC_VALUES" | php "$FB_SCRIPT_DIR/restore-probe.php" "$SET/app_key.json" 2>&1)"; then
        detail "secrets chiffrés : $PROBE"
    else
        problem "secrets chiffrés illisibles avec la clé sauvegardée : $PROBE"
    fi
elif [ ! -f "$SET/app_key.json" ]; then
    problem "app_key.json absent de la sauvegarde (clé de chiffrement non sauvegardée)"
fi

# 4. Fichiers et éléments annexes
if [ -f "$SET/files.tar.gz" ]; then
    if tar -tzf "$SET/files.tar.gz" >/dev/null 2>&1; then detail "archive des fichiers lisible"; else problem "files.tar.gz illisible"; fi
else
    problem "files.tar.gz absent de la sauvegarde"
fi
for f in ldap.ldif.gz vaultwarden.tar.gz nextcloud.sql.gz; do
    [ -f "$SET/$f" ] && { if [ -s "$SET/$f" ]; then detail "$f présent"; else problem "$f est vide"; fi; }
done

# 5. Résultat
NOW="$(date -u +%FT%TZ)"
if [ ${#PROBLEMS[@]} -eq 0 ]; then
    fb_status_merge "{\"last_drill_at\": $(fb_json_str "$NOW"), \"last_drill_ok\": true, \"last_drill_archive\": $(fb_json_str "$(basename "$ARCHIVE")"), \"last_drill_detail\": $(fb_json_str "$(printf '%s; ' "${DETAILS[@]}")")}"
    log "EXERCICE RÉUSSI : $(basename "$ARCHIVE")"
else
    fb_status_merge "{\"last_drill_at\": $(fb_json_str "$NOW"), \"last_drill_ok\": false, \"last_drill_archive\": $(fb_json_str "$(basename "$ARCHIVE")"), \"last_drill_detail\": $(fb_json_str "$(printf '%s; ' "${PROBLEMS[@]}")")}"
    log "EXERCICE ÉCHOUÉ : ${#PROBLEMS[@]} problème(s)"
    exit 1
fi
