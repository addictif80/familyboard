#!/usr/bin/env bash
# Lance tous les tests de tests/*Test.php (et les contrôles statiques) et résume le résultat. Code de sortie 1 au moindre échec.
#
#   FB_TEST_DB_OK=1 DB_HOST=127.0.0.1 DB_NAME=familyboard_test DB_USER=root DB_PASS=… tools/run-tests.sh
#
# La base DOIT être jetable (le nom doit contenir « test ») : les tests y créent et suppriment des familles, des utilisateurs, des
# réglages, et l'essai de sauvegarde en crée une seconde. Le script applique d'abord les migrations (tools/migrate.php --run), crée un
# certificat jetable pour le faux serveur abmailserver, et lance chaque test avec les variables dont il a besoin.
# Les tests e2e (tests/e2e/*.js, navigateur) ne sont pas lancés ici : ils exigent une instance en marche.
set -u
cd "$(dirname "$0")/.." || exit 2

if [ "${FB_TEST_DB_OK:-}" != "1" ]; then
    echo "Refusé : définir FB_TEST_DB_OK=1 pour confirmer que DB_NAME est une base JETABLE." >&2
    exit 2
fi
case "${DB_NAME:-}" in
    *test*) ;;
    *) echo "Refusé : DB_NAME (« ${DB_NAME:-non défini} ») doit contenir « test »." >&2; exit 2 ;;
esac

export DB_HOST="${DB_HOST:-127.0.0.1}" DB_PORT="${DB_PORT:-3306}" DB_USER="${DB_USER:-root}" DB_PASS="${DB_PASS:-}"
export MAILSCAN_TEST_OK=1 FB_BACKUP_TEST_OK=1
export APP_KEY="${APP_KEY:-$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')}"
PHP="${PHP:-php}"

work="$(mktemp -d)"
port=0
trap 'pkill -f "support/abmail_stub.php $port" 2>/dev/null; rm -rf "$work"' EXIT

# Fichier d'options client pour l'essai de restauration (créer/supprimer une base temporaire)
if [ -z "${FB_BACKUP_TEST_ADMIN_DEFAULTS:-}" ]; then
    {
        echo "[client]"
        echo "host=$DB_HOST"
        echo "port=$DB_PORT"
        echo "user=$DB_USER"
        [ -n "$DB_PASS" ] && echo "password=$DB_PASS"
    } > "$work/admin.cnf"
    chmod 600 "$work/admin.cnf"
    export FB_BACKUP_TEST_ADMIN_DEFAULTS="$work/admin.cnf"
fi

echo "== Migrations"
"$PHP" tools/migrate.php --run >"$work/migrate.txt" 2>&1; rc=$?
tail -3 "$work/migrate.txt"
if [ "$rc" -ne 0 ]; then echo "Les migrations ont échoué (code $rc) : tests non lancés." >&2; exit 1; fi

# Certificat jetable et port libre pour le faux abmailserver
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$work/key.pem" -out "$work/cert.pem" -days 1 -subj "/CN=127.0.0.1" \
    -addext "subjectAltName=IP:127.0.0.1" >/dev/null 2>&1
cat "$work/cert.pem" "$work/key.pem" > "$work/stub.pem"
# shellcheck disable=SC2016  # le code PHP est volontairement entre guillemets simples
port="$("$PHP" -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo parse_url(stream_socket_get_name($s, false), PHP_URL_PORT);')"

failed=()
passed=0
run() {
    local name="$1"; shift
    local out rc
    # Sortie dans un fichier (et non « $(…) ») : le faux serveur lancé par certains tests hérite de la sortie, et attendre la fermeture
    # d'un tube bloquerait jusqu'à sa fin (5 minutes).
    "$@" >"$work/out.txt" 2>&1; rc=$?
    out="$(cat "$work/out.txt")"
    if [ "$rc" -eq 0 ]; then
        passed=$((passed + 1))
        printf '  ok    %s\n' "$name"
    else
        failed+=("$name")
        printf '  ÉCHEC %s (code %s)\n' "$name" "$rc"
        printf '%s\n' "$out" | tail -15 | sed 's/^/        /'
    fi
}

echo "== Syntaxe"
bad=0
while IFS= read -r f; do "$PHP" -l "$f" >/dev/null 2>&1 || { echo "  erreur de syntaxe : $f"; bad=1; }; done < <(find src templates tests tools config scripts index.php cron.php -name '*.php' -not -path 'vendor/*' 2>/dev/null)
[ "$bad" -eq 0 ] && echo "  ok    php -l sur tous les fichiers PHP" || failed+=("syntaxe PHP")
if command -v node >/dev/null 2>&1; then
    badjs=0
    while IFS= read -r f; do node --check "$f" >/dev/null 2>&1 || { echo "  erreur de syntaxe : $f"; badjs=1; }; done < <(find public/js tests/e2e sw.js -name '*.js' -not -path 'public/js/vendor/*' 2>/dev/null)
    [ "$badjs" -eq 0 ] && echo "  ok    node --check sur les scripts JS" || failed+=("syntaxe JS")
fi

echo "== Tests"
for t in tests/*Test.php; do
    name="$(basename "$t" .php)"
    case "$name" in
        AbmailClientTest|MailNotifierTest)
            run "$name" "$PHP" -d "curl.cainfo=$work/cert.pem" "$t" "$work/stub.pem" "$port" ;;
        *)
            run "$name" "$PHP" "$t" ;;
    esac
done

echo
echo "${passed} test(s) réussi(s), ${#failed[@]} en échec."
if [ "${#failed[@]}" -gt 0 ]; then
    printf '  - %s\n' "${failed[@]}"
    exit 1
fi
