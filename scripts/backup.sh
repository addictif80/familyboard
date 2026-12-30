#!/usr/bin/env bash
# Sauvegarde complète de FamilyBoard (à lancer en root ou en utilisateur propriétaire des données, depuis cron).
#
# Contenu d'une sauvegarde (une archive chiffrée unique) :
#   - base de données FamilyBoard (cohérente : --single-transaction) + nombre de lignes par table ;
#   - dossier storage/ et public/uploads/ (fichiers locaux, copie de travail Nextcloud) et config/config.local.php ;
#   - la clé de chiffrement applicative (sans elle, mots de passe LDAP et secrets 2FA stockés en base sont illisibles) ;
#   - en option : annuaire LDAP (slapcat), base Nextcloud, données Vaultwarden ;
#   - les fichiers des familles stockés dans Nextcloud : archive séparée (volumineuse), voir NEXTCLOUD_DATA_DIR.
# L'archive est chiffrée (GnuPG, AES-256) : elle contient des mots de passe et des données personnelles.
#
# Usage : scripts/backup.sh            (sauvegarde + rotation + état pour /admin)
# Voir docs/SAUVEGARDE.md pour la configuration et la restauration.

# Le code PHP passé à « php -r » est volontairement entre apostrophes (SC2016).
# shellcheck disable=SC2016
# shellcheck source=scripts/backup-lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/backup-lib.sh"

START_EPOCH="$(date +%s)"
STARTED_AT="$(date -u +%FT%TZ)"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
NAME="familyboard-$TS"

fb_require_encryption
fb_pick_tools
need tar; need gzip; need php; need flock

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.lock"
flock -n 9 || die "une sauvegarde est déjà en cours"

STAGE="$(mktemp -d "$BACKUP_DIR/.stage.XXXXXX")"
SET="$STAGE/$NAME"
mkdir -p "$SET"
DEFAULTS="$STAGE/.my.cnf"
NC_MAINTENANCE=0
FAILED=0
COMPONENTS=()   # "nom|statut|détail"

comp() { COMPONENTS+=("$1|$2|$3"); if [ "$2" = "echec" ]; then FAILED=1; log "ÉCHEC $1 : $3"; else log "$1 : $2 ($3)"; fi; }

nc_maintenance_off() {
    if [ "$NC_MAINTENANCE" = 1 ]; then
        # shellcheck disable=SC2086
        $NEXTCLOUD_OCC maintenance:mode --off >/dev/null 2>&1 || log "ATTENTION : impossible de lever le mode maintenance de Nextcloud, faites-le à la main"
        NC_MAINTENANCE=0
    fi
}
cleanup() {
    local rc=$?
    nc_maintenance_off
    if [ -n "${STAGE:-}" ] && [[ "$STAGE" == "$BACKUP_DIR"/.stage.* ]]; then rm -rf -- "$STAGE"; fi
    exit "$rc"
}
trap cleanup EXIT

# Le dump est complet si le fichier gzip est valide et se termine par la ligne « Dump completed » (sans grep -q dans un
# tube : sous pipefail, sa sortie anticipée peut faire échouer le tube à tort).
dump_ok() { gzip -t "$1" && [[ "$(gzip -dc "$1" | tail -n 3)" == *"Dump completed"* ]]; }

# ── 1. Base de données FamilyBoard ───────────────────────────────────────────────────────────────────────────────────
DBNAME="$(fb_write_db_defaults "$DEFAULTS")" || die "configuration de la base illisible"
if "$DUMP_BIN" --defaults-extra-file="$DEFAULTS" --single-transaction --quick --routines --triggers --events --hex-blob \
        --default-character-set=utf8mb4 "$DBNAME" 2>"$STAGE/dump.err" | gzip -c > "$SET/familyboard.sql.gz" \
   && dump_ok "$SET/familyboard.sql.gz"; then
    # Nombre de lignes par table (exact), pour l'exercice de restauration
    TABLES="$("$SQL_BIN" --defaults-extra-file="$DEFAULTS" -N -B "$DBNAME" -e \
        "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY 1")"
    {
        while IFS= read -r t; do
            [ -n "$t" ] || continue
            printf '%s\t%s\n' "$t" "$("$SQL_BIN" --defaults-extra-file="$DEFAULTS" -N -B "$DBNAME" -e "SELECT COUNT(*) FROM \`$t\`")"
        done <<< "$TABLES"
    } > "$SET/tables.tsv"
    comp "base_familyboard" "ok" "$(wc -l < "$SET/tables.tsv") tables, $(du -h "$SET/familyboard.sql.gz" | cut -f1)"
else
    comp "base_familyboard" "echec" "mysqldump a échoué : $(tr '\n' ' ' < "$STAGE/dump.err" | cut -c1-200)"
fi

# ── 2. Fichiers de l'application et configuration ─────────────────────────────────────────────────────────────────────
TAR_EXCLUDES=()
[ "${BACKUP_EXCLUDE_NC_CACHE:-0}" = "1" ] && TAR_EXCLUDES+=(--exclude='storage/nextcloud_cache')
PATHS=()
for p in storage public/uploads; do [ -e "$FB_APP_DIR/$p" ] && PATHS+=("$p"); done
if [ "${#PATHS[@]}" -gt 0 ] && tar -C "$FB_APP_DIR" "${TAR_EXCLUDES[@]}" -czf "$SET/files.tar.gz" "${PATHS[@]}"; then
    comp "fichiers" "ok" "${PATHS[*]}, $(du -h "$SET/files.tar.gz" | cut -f1)"
else
    comp "fichiers" "echec" "archive des dossiers storage/ et public/uploads/ impossible"
fi
if [ -f "$FB_APP_DIR/config/config.local.php" ]; then
    cp "$FB_APP_DIR/config/config.local.php" "$SET/config.local.php" && chmod 600 "$SET/config.local.php"
    comp "configuration" "ok" "config.local.php"
else
    comp "configuration" "avertissement" "pas de config/config.local.php (configuration par variables d'environnement : à sauvegarder à part)"
fi

# ── 3. Clé de chiffrement applicative ────────────────────────────────────────────────────────────────────────────────
KEY_SOURCE="$(fb_write_key_json "$SET/app_key.json" 2>/dev/null || echo none)"
# shellcheck disable=SC2016
KEY_FINGERPRINT="$(php -r 'echo (json_decode(file_get_contents($argv[1]), true)["fingerprint"] ?? "");' "$SET/app_key.json" 2>/dev/null || true)"
if [ "$KEY_SOURCE" = "none" ]; then
    comp "cle_chiffrement" "echec" "aucune clé trouvée (ni APP_ENCRYPTION_KEY/APP_KEY visible depuis la ligne de commande, ni storage/app_key.bin)"
else
    comp "cle_chiffrement" "ok" "source $KEY_SOURCE, empreinte $KEY_FINGERPRINT"
fi

# ── 4. Annuaire LDAP (facultatif) ────────────────────────────────────────────────────────────────────────────────────
if [ "${LDAP_BACKUP:-0}" = "1" ]; then
    # shellcheck disable=SC2086
    if ${LDAP_SLAPCAT_CMD:-slapcat} 2>"$STAGE/ldap.err" | gzip -c > "$SET/ldap.ldif.gz" && [ "$(gzip -dc "$SET/ldap.ldif.gz" | wc -c)" -gt 0 ]; then
        comp "ldap" "ok" "$(gzip -dc "$SET/ldap.ldif.gz" | grep -c '^dn:') entrées"
    else
        comp "ldap" "echec" "slapcat a échoué : $(tr '\n' ' ' < "$STAGE/ldap.err" | cut -c1-200)"
    fi
else
    comp "ldap" "ignore" "LDAP_BACKUP non activé (annuaire Synology : à sauvegarder avec le NAS)"
fi

# ── 5. Vaultwarden (facultatif) ──────────────────────────────────────────────────────────────────────────────────────
if [ -n "${VAULTWARDEN_DATA_DIR:-}" ]; then
    VWTMP="$STAGE/vw"; mkdir -p "$VWTMP"
    VW_STATUS="ok"; VW_DETAIL="dossier de données copié"
    if [ -f "$VAULTWARDEN_DATA_DIR/db.sqlite3" ] && command -v sqlite3 >/dev/null 2>&1; then
        # copie cohérente de la base SQLite (mode WAL) ; les autres fichiers (pièces jointes, clés) sont copiés tels quels
        if sqlite3 "$VAULTWARDEN_DATA_DIR/db.sqlite3" ".backup '$VWTMP/db.sqlite3'" \
           && tar -C "$VAULTWARDEN_DATA_DIR" --exclude='db.sqlite3*' -cf - . | tar -C "$VWTMP" -xf - \
           && tar -C "$VWTMP" -czf "$SET/vaultwarden.tar.gz" .; then VW_DETAIL="base copiée par sqlite3 .backup"
        else VW_STATUS="echec"; VW_DETAIL="copie Vaultwarden impossible"; fi
    else
        if tar -C "$VAULTWARDEN_DATA_DIR" -czf "$SET/vaultwarden.tar.gz" .; then
            if [ -f "$VAULTWARDEN_DATA_DIR/db.sqlite3" ]; then VW_STATUS="avertissement"; VW_DETAIL="sqlite3 absent : copie à chaud de la base, cohérence non garantie (installez sqlite3)"; fi
        else VW_STATUS="echec"; VW_DETAIL="copie Vaultwarden impossible"; fi
    fi
    comp "vaultwarden" "$VW_STATUS" "$VW_DETAIL"
    rm -rf -- "${VWTMP:?}"
else
    comp "vaultwarden" "ignore" "VAULTWARDEN_DATA_DIR non défini"
fi

# ── 6. Nextcloud : base (dans l'archive) et fichiers (archive séparée) ───────────────────────────────────────────────
if [ -n "${NEXTCLOUD_OCC:-}" ] && { [ -n "${NEXTCLOUD_DB:-}" ] || [ -n "${NEXTCLOUD_DATA_DIR:-}" ]; }; then
    # mode maintenance pendant la copie : base et fichiers cohérents entre eux ; levé en toute circonstance par le piège EXIT
    # shellcheck disable=SC2086
    if $NEXTCLOUD_OCC maintenance:mode --on >/dev/null 2>&1; then NC_MAINTENANCE=1; log "Nextcloud en mode maintenance pendant la copie"
    else comp "nextcloud_maintenance" "avertissement" "mode maintenance impossible à activer : copie sans verrou"; fi
fi
if [ -n "${NEXTCLOUD_DB:-}" ]; then
    NC_DEFAULTS="${NEXTCLOUD_DB_DEFAULTS:-$DEFAULTS}"
    if "$DUMP_BIN" --defaults-extra-file="$NC_DEFAULTS" --single-transaction --quick --routines --triggers --hex-blob \
            --default-character-set=utf8mb4 "$NEXTCLOUD_DB" 2>"$STAGE/nc.err" | gzip -c > "$SET/nextcloud.sql.gz" \
       && dump_ok "$SET/nextcloud.sql.gz"; then
        comp "base_nextcloud" "ok" "$(du -h "$SET/nextcloud.sql.gz" | cut -f1)"
    else
        comp "base_nextcloud" "echec" "dump Nextcloud impossible : $(tr '\n' ' ' < "$STAGE/nc.err" | cut -c1-200)"
    fi
else
    comp "base_nextcloud" "ignore" "NEXTCLOUD_DB non défini"
fi
NC_DATA_OUT=""
if [ -n "${NEXTCLOUD_DATA_DIR:-}" ]; then
    if [ -d "$NEXTCLOUD_DATA_DIR" ]; then
        NC_DATA_OUT="$BACKUP_DIR/familyboard-nextcloud-data-$TS.tar.gz$([ "$BACKUP_ALLOW_PLAINTEXT" = 1 ] || echo .gpg)"
        # sans les miniatures ni le cache : régénérables
        NC_EXCLUDES=(--exclude='*/cache' --exclude='appdata_*/preview' --exclude='*.part')
        NC_OK=0
        if [ "$BACKUP_ALLOW_PLAINTEXT" = "1" ]; then
            tar -C "$NEXTCLOUD_DATA_DIR" "${NC_EXCLUDES[@]}" -czf "$NC_DATA_OUT.part" . && NC_OK=1
        else
            { tar -C "$NEXTCLOUD_DATA_DIR" "${NC_EXCLUDES[@]}" -czf - . | fb_gpg_encrypt > "$NC_DATA_OUT.part"; } && NC_OK=1
        fi
        if [ "$NC_OK" = "1" ] && [ -s "$NC_DATA_OUT.part" ]; then
            mv "$NC_DATA_OUT.part" "$NC_DATA_OUT"
            ( cd "$BACKUP_DIR" && sha256sum "$(basename "$NC_DATA_OUT")" > "$(basename "$NC_DATA_OUT").sha256" )
            comp "fichiers_nextcloud" "ok" "$(basename "$NC_DATA_OUT"), $(du -h "$NC_DATA_OUT" | cut -f1)"
        else
            rm -f -- "$NC_DATA_OUT.part"; NC_DATA_OUT=""
            comp "fichiers_nextcloud" "echec" "archive des fichiers Nextcloud impossible"
        fi
    else
        comp "fichiers_nextcloud" "echec" "NEXTCLOUD_DATA_DIR introuvable : $NEXTCLOUD_DATA_DIR"
    fi
else
    comp "fichiers_nextcloud" "ignore" "NEXTCLOUD_DATA_DIR non défini (les fichiers des familles stockés dans Nextcloud NE SONT PAS sauvegardés)"
fi
nc_maintenance_off

# ── 7. Manifeste, archive chiffrée, vérification ─────────────────────────────────────────────────────────────────────
{
    printf '{\n  "format": 1,\n  "name": %s,\n  "created_at": %s,\n  "host": %s,\n  "components": [\n' \
        "$(fb_json_str "$NAME")" "$(fb_json_str "$STARTED_AT")" "$(fb_json_str "$(hostname)")"
    first=1
    for c in "${COMPONENTS[@]}"; do
        IFS='|' read -r cn cs cd <<< "$c"
        [ "$first" = 1 ] || printf ',\n'
        first=0
        printf '    {"name": %s, "status": %s, "detail": %s}' "$(fb_json_str "$cn")" "$(fb_json_str "$cs")" "$(fb_json_str "$cd")"
    done
    printf '\n  ]\n}\n'
} > "$SET/manifest.json"

OUT="$BACKUP_DIR/$NAME.$(fb_archive_ext)"
ARCHIVE_OK=0
if [ "$BACKUP_ALLOW_PLAINTEXT" = "1" ]; then
    tar -C "$STAGE" -czf "$OUT.part" "$NAME" && ARCHIVE_OK=1
else
    { tar -C "$STAGE" -czf - "$NAME" | fb_gpg_encrypt > "$OUT.part"; } && ARCHIVE_OK=1
fi
if [ "$ARCHIVE_OK" != "1" ] || [ ! -s "$OUT.part" ]; then
    rm -f -- "$OUT.part"
    fb_status_merge "{\"last_attempt_at\": $(fb_json_str "$(date -u +%FT%TZ)"), \"last_ok\": false, \"error\": \"création de l'archive impossible\"}"
    die "création de l'archive impossible"
fi
mv "$OUT.part" "$OUT"
( cd "$BACKUP_DIR" && sha256sum "$(basename "$OUT")" > "$(basename "$OUT").sha256" )
# Une sauvegarde qu'on ne sait pas relire ne vaut rien : on la déchiffre et on la liste avant de la déclarer bonne.
if [ "$BACKUP_ALLOW_PLAINTEXT" = "1" ]; then READ_OK=0; tar -tzf "$OUT" >/dev/null 2>&1 && READ_OK=1
else READ_OK=0; fb_gpg_decrypt < "$OUT" 2>/dev/null | tar -tzf - >/dev/null 2>&1 && READ_OK=1; fi
if [ "$READ_OK" = 1 ]; then comp "relecture" "ok" "archive déchiffrée et listée"; else comp "relecture" "echec" "l'archive créée n'est pas relisible"; fi
ARCHIVE_BYTES="$(stat -c %s "$OUT")"

# ── 8. Copie hors site (commande libre, ex. rclone, rsync, restic, aws) ──────────────────────────────────────────────
OFFSITE_STATUS="ignore"
if [ -n "${OFFSITE_CMD:-}" ]; then
    export ARCHIVE="$OUT" ARCHIVE_NEXTCLOUD_DATA="$NC_DATA_OUT" BACKUP_DIR
    if bash -c "$OFFSITE_CMD" >"$STAGE/offsite.log" 2>&1; then OFFSITE_STATUS="ok"; comp "copie_hors_site" "ok" "OFFSITE_CMD terminée"
    else OFFSITE_STATUS="echec"; comp "copie_hors_site" "echec" "OFFSITE_CMD a échoué : $(tr '\n' ' ' < "$STAGE/offsite.log" | cut -c1-200)"; fi
else
    comp "copie_hors_site" "avertissement" "OFFSITE_CMD non défini : les sauvegardes restent sur CETTE machine (une panne ou un vol les emporte avec les données)"
fi

# ── 9. Rotation : journalières, puis hebdomadaires, puis mensuelles ──────────────────────────────────────────────────
rotate() { # $1 = motif de fichiers, $2 = nombre de journalières, $3 = hebdo, $4 = mensuelles (0 = ignorer)
    local pattern="$1" daily="$2" weekly="$3" monthly="$4" f base d i=0 wk mo
    local -a files=(); local -A keep=() seen_w=() seen_m=()
    # les sommes de contrôle (.sha256) accompagnent leur archive : elles ne comptent pas comme des sauvegardes
    mapfile -t files < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name "$pattern" ! -name '*.sha256' | sort -r)
    for f in "${files[@]}"; do
        base="$(basename "$f")"; d="${base#*-}"; d="${d#nextcloud-data-}"; d="${d%%T*}"
        [[ "$d" =~ ^[0-9]{8}$ ]] || { keep[$f]=1; continue; }      # nom inattendu : on ne touche jamais
        i=$((i + 1))
        if [ "$i" -le "$daily" ]; then keep[$f]=1; continue; fi
        wk="$(date -u -d "$d" +%G-%V 2>/dev/null || echo x)"; mo="${d:0:6}"
        if [ "$weekly" -gt 0 ] && [ -z "${seen_w[$wk]:-}" ] && [ "${#seen_w[@]}" -lt "$weekly" ]; then seen_w[$wk]=1; keep[$f]=1; continue; fi
        if [ "$monthly" -gt 0 ] && [ -z "${seen_m[$mo]:-}" ] && [ "${#seen_m[@]}" -lt "$monthly" ]; then seen_m[$mo]=1; keep[$f]=1; continue; fi
    done
    for f in "${files[@]}"; do
        [ -n "${keep[$f]:-}" ] && continue
        [ "$f" = "$OUT" ] && continue                              # jamais la sauvegarde qu'on vient de faire
        rm -f -- "$f" "$f.sha256"; log "rotation : supprimé $(basename "$f")"
    done
}
if [ "$FAILED" = 0 ] || [ "$READ_OK" = 1 ]; then
    rotate "familyboard-2*.tar.gz*" "$RETENTION_DAILY" "$RETENTION_WEEKLY" "$RETENTION_MONTHLY"
    [ -n "${NEXTCLOUD_DATA_DIR:-}" ] && rotate "familyboard-nextcloud-data-*.tar.gz*" "$RETENTION_NEXTCLOUD_DATA" 0 0
fi

# ── 10. État pour /admin ─────────────────────────────────────────────────────────────────────────────────────────────
END_EPOCH="$(date +%s)"
COMPONENTS_JSON="$(printf '%s\n' "${COMPONENTS[@]}" | php -r '
    $out = [];
    while (($l = fgets(STDIN)) !== false) { [$n, $s, $d] = array_pad(explode("|", rtrim($l, "\n"), 3), 3, ""); $out[] = ["name" => $n, "status" => $s, "detail" => $d]; }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);')"
OK_JSON=true; [ "$FAILED" = 0 ] || OK_JSON=false
PATCH="{\"last_attempt_at\": $(fb_json_str "$(date -u +%FT%TZ)"), \"last_ok\": $OK_JSON, \"duration_s\": $((END_EPOCH - START_EPOCH)), \"archive\": $(fb_json_str "$(basename "$OUT")"), \"archive_bytes\": $ARCHIVE_BYTES, \"encrypted\": $([ "$BACKUP_ALLOW_PLAINTEXT" = 1 ] && echo false || echo true), \"offsite\": $(fb_json_str "$OFFSITE_STATUS"), \"key_source\": $(fb_json_str "$KEY_SOURCE"), \"key_fingerprint\": $(fb_json_str "$KEY_FINGERPRINT"), \"components\": $COMPONENTS_JSON"
[ "$FAILED" = 0 ] && PATCH="$PATCH, \"last_success_at\": $(fb_json_str "$(date -u +%FT%TZ)")"
fb_status_merge "$PATCH}"

if [ "$FAILED" = 0 ]; then log "Sauvegarde terminée : $OUT ($((END_EPOCH - START_EPOCH)) s)"; else log "Sauvegarde TERMINÉE AVEC DES ÉCHECS : $OUT"; exit 1; fi
