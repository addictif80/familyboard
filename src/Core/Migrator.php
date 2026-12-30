<?php
namespace App\Core;

use PDO;
use PDOException;

/**
 * Applique les scripts SQL de database/ une seule fois chacun (suivi dans la table _migrations).
 *
 * Remplace l'ancienne Database::autoMigrate(), qui à CHAQUE requête listait le dossier, relisait toute la table de suivi, et
 * retentait indéfiniment (à chaque requête, donc 1 642 lignes d'erreur en quelques heures pour un seul script) les fichiers en
 * échec. Constats à l'origine de cette classe :
 *   - sur une base vide, il fallait 3 requêtes pour converger (les fichiers « add_* » passent avant schema.sql et dépendent les
 *     uns des autres) ; un fichier échouait pour toujours ;
 *   - un fichier à plusieurs instructions, interrompu au milieu, laissait des instructions déjà appliquées : à la relance
 *     « Duplicate column » pour toujours.
 *
 * Ordre : schema.sql d'abord, puis les scripts historiques (nom non daté) par ordre alphabétique, puis les scripts datés
 * « AAAAMMJJ_nom.sql » par date. Tout nouveau script doit être daté (tests/MigrationOrderTest.php) : l'ordre est alors celui de
 * la date, plus celui d'un hasard de nom.
 *
 * Comportement :
 *   - plusieurs passes dans la MÊME exécution : un script qui dépend d'un autre passe dès que sa dépendance est appliquée ;
 *   - un script encore en échec après la dernière passe est noté UNE fois (erreur, nombre d'essais) et n'est retenté qu'après un
 *     délai croissant (1 min, 5 min, 30 min, 6 h, 24 h), sans bruit dans le journal à chaque requête ;
 *   - les instructions sont exécutées une par une ; une erreur « déjà fait » (colonne, index, table ou clé étrangère existants,
 *     suppression d'un objet absent) est tenue pour un succès : le script a pu être appliqué en partie ou à la main ;
 *   - chemin rapide : si le dossier est inchangé et que le nombre de scripts appliqués correspond à ce que l'état mémorisé
 *     attend, aucune requête de migration n'est faite (une base restaurée plus ancienne que le code est détectée) ;
 *   - verrou nommé : un seul processus migre à la fois.
 */
final class Migrator
{
    /** Erreurs MySQL/MariaDB signifiant « c'est déjà fait » (relance d'un script appliqué en partie, ou appliqué à la main). */
    private const ALREADY_DONE = [1050 /* table existe */, 1060 /* colonne existe */, 1061 /* index existe */, 1068 /* clé primaire existe */,
        1091 /* suppression d'un objet absent */, 1826 /* clé étrangère existe */, 1022 /* clé dupliquée à l'écriture : index déjà créé */];

    /** Délai avant de retenter un script en échec, selon le nombre d'essais. */
    private const BACKOFF_SECONDS = [1 => 60, 2 => 300, 3 => 1800, 4 => 21600];
    private const BACKOFF_MAX = 86400;
    private const MAX_PASSES = 10;

    /** @var list<string> avertissements de la dernière exécution (erreurs « déjà fait » ignorées) */
    public array $warnings = [];

    public function __construct(
        private PDO $pdo,
        private string $dir,
        private string $table = '_migrations',
        private ?string $stateFile = null,
        private ?\Closure $logger = null,
        private ?int $now = null,
    ) {
    }

    private function log(string $message): void
    {
        if ($this->logger) ($this->logger)($message);
    }

    private function now(): int
    {
        return $this->now ?? time();
    }

    // ── Ordre des scripts ────────────────────────────────────────────────────────────────────────────────────────────

    /** @return list<string> noms de fichiers dans l'ordre d'application */
    public function orderedFiles(): array
    {
        $names = array_map('basename', glob(rtrim($this->dir, '/') . '/*.sql') ?: []);
        return self::order($names);
    }

    /** Ordre d'application d'une liste de noms (fonction pure, testée). */
    public static function order(array $names): array
    {
        $legacy = []; $dated = [];
        foreach ($names as $n) {
            if ($n === 'schema.sql') continue;
            if (preg_match('/^\d{8}_/', $n)) $dated[] = $n; else $legacy[] = $n;
        }
        sort($legacy, SORT_STRING);
        sort($dated, SORT_STRING);
        return array_merge(in_array('schema.sql', $names, true) ? ['schema.sql'] : [], $legacy, $dated);
    }

    // ── Analyse des instructions ─────────────────────────────────────────────────────────────────────────────────────

    /**
     * Découpe un script en instructions : « ; » hors chaînes ('…', "…", `…`), hors commentaires (-- … , # … , /* … * /).
     * Les commentaires conditionnels de MariaDB « /*! … * / » sont conservés. Une ligne « DELIMITER » n'est pas gérée (aucun
     * script actuel n'en utilise) : voir tests/MigratorTest.php.
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
        $out = []; $buf = ''; $len = strlen($sql); $i = 0;
        while ($i < $len) {
            $c = $sql[$i]; $n = $sql[$i + 1] ?? '';
            if ($c === '-' && $n === '-' && (($sql[$i + 2] ?? ' ') === ' ' || ($sql[$i + 2] ?? '') === "\t" || ($sql[$i + 2] ?? '') === "\n" || ($sql[$i + 2] ?? '') === "\r")) {
                while ($i < $len && $sql[$i] !== "\n") $i++;           // commentaire de ligne
                continue;
            }
            if ($c === '#') { while ($i < $len && $sql[$i] !== "\n") $i++; continue; }
            if ($c === '/' && $n === '*') {
                $conditional = ($sql[$i + 2] ?? '') === '!';
                $end = strpos($sql, '*/', $i + 2);
                $end = $end === false ? $len : $end + 2;
                if ($conditional) $buf .= substr($sql, $i, $end - $i);
                $i = $end;
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $q = $c; $buf .= $c; $i++;
                while ($i < $len) {
                    $d = $sql[$i];
                    $buf .= $d; $i++;
                    if ($d === '\\' && $q !== '`' && $i < $len) { $buf .= $sql[$i]; $i++; continue; }
                    if ($d === $q) {
                        if (($sql[$i] ?? '') === $q) { $buf .= $q; $i++; continue; }   // guillemet doublé
                        break;
                    }
                }
                continue;
            }
            if ($c === ';') {
                $s = trim($buf); if ($s !== '') $out[] = $s;
                $buf = ''; $i++;
                continue;
            }
            $buf .= $c; $i++;
        }
        $s = trim($buf); if ($s !== '') $out[] = $s;
        return $out;
    }

    // ── Suivi ────────────────────────────────────────────────────────────────────────────────────────────────────────

    private function ensureTable(): void
    {
        $t = $this->table;
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `$t` (
            filename   VARCHAR(255) PRIMARY KEY,
            applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Colonnes de suivi des échecs, ajoutées à une table existante (bases créées par l'ancienne version).
        $have = $this->pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . $this->pdo->quote($t))->fetchAll(PDO::FETCH_COLUMN);
        $have = array_map('strtolower', $have);
        $add = [
            'status'        => "VARCHAR(10) NOT NULL DEFAULT 'applied'",
            'attempts'      => 'INT NOT NULL DEFAULT 0',
            'last_error'    => 'TEXT NULL',
            'next_retry_at' => 'DATETIME NULL',
            'updated_at'    => 'DATETIME NULL',
        ];
        foreach ($add as $col => $def) {
            if (!in_array($col, $have, true)) $this->pdo->exec("ALTER TABLE `$t` ADD COLUMN `$col` $def");
        }
    }

    /** @return array<string, array{status:string, attempts:int, next_retry_at:?string, last_error:?string}> */
    private function rows(): array
    {
        $out = [];
        foreach ($this->pdo->query("SELECT filename, status, attempts, next_retry_at, last_error FROM `{$this->table}`") as $r) {
            $out[$r['filename']] = ['status' => (string)$r['status'], 'attempts' => (int)$r['attempts'], 'next_retry_at' => $r['next_retry_at'], 'last_error' => $r['last_error']];
        }
        return $out;
    }

    private function fingerprint(array $names): string
    {
        $parts = [];
        foreach ($names as $n) $parts[] = $n . ':' . (int)@filesize(rtrim($this->dir, '/') . '/' . $n);
        return sha1(implode('|', $parts));
    }

    private function readState(): ?array
    {
        if (!$this->stateFile || !is_file($this->stateFile)) return null;
        $d = json_decode((string)@file_get_contents($this->stateFile), true);
        return is_array($d) ? $d : null;
    }

    private function writeState(string $fingerprint, int $applied): void
    {
        if (!$this->stateFile) return;
        $tmp = $this->stateFile . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode(['fingerprint' => $fingerprint, 'applied' => $applied])) !== false) @rename($tmp, $this->stateFile);
    }

    private function appliedCount(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM `{$this->table}` WHERE status = 'applied'")->fetchColumn();
    }

    // ── Exécution ────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * @param bool $force ignorer les délais d'attente des scripts en échec (outil en ligne de commande)
     * @return array{applied:list<string>, failed:array<string,string>, waiting:list<string>, busy:bool, skipped:bool}
     */
    public function run(bool $force = false): array
    {
        $result = ['applied' => [], 'failed' => [], 'waiting' => [], 'busy' => false, 'skipped' => false];
        $this->warnings = [];
        $names = $this->orderedFiles();
        $fp = $this->fingerprint($names);

        // Chemin rapide : dossier inchangé et nombre de scripts appliqués conforme à l'état mémorisé.
        if (!$force && ($state = $this->readState()) && ($state['fingerprint'] ?? '') === $fp) {
            try {
                if ($this->appliedCount() === (int)($state['applied'] ?? -1)) { $result['skipped'] = true; return $result; }
            } catch (PDOException) { /* table absente : on migre */ }
        }

        $this->ensureTable();
        $lock = 'fbmigrate_' . substr(sha1($this->dir . $this->table), 0, 16);
        $got = (int)$this->pdo->query('SELECT GET_LOCK(' . $this->pdo->quote($lock) . ', 0)')->fetchColumn();
        if ($got !== 1) { $result['busy'] = true; return $result; }
        try {
            $rows = $this->rows();
            $pending = [];
            foreach ($names as $n) {
                if (($rows[$n]['status'] ?? '') === 'applied') continue;
                $wait = $rows[$n]['next_retry_at'] ?? null;
                if (!$force && $wait !== null && strtotime($wait . ' UTC') > $this->now()) { $result['waiting'][] = $n; continue; }
                $pending[] = $n;
            }

            $errors = [];
            for ($pass = 0; $pass < self::MAX_PASSES && $pending; $pass++) {
                $progress = false; $still = [];
                foreach ($pending as $n) {
                    $err = $this->applyFile($n);
                    if ($err === null) {
                        $this->markApplied($n);
                        $result['applied'][] = $n; $progress = true; unset($errors[$n]);
                    } else {
                        $errors[$n] = $err; $still[] = $n;
                    }
                }
                $pending = $still;
                if (!$progress) break;
            }
            foreach ($pending as $n) {
                $this->markFailed($n, $errors[$n] ?? 'erreur inconnue', $rows[$n]['attempts'] ?? 0);
                $result['failed'][$n] = $errors[$n] ?? 'erreur inconnue';
                $this->log("Migration $n en échec : " . ($errors[$n] ?? ''));
            }
            foreach ($result['applied'] as $n) $this->log("Migration $n appliquée");

            if (!$result['failed'] && !$result['waiting']) {
                $unapplied = 0;
                foreach ($this->rows() as $f => $r) if ($r['status'] !== 'applied' && in_array($f, $names, true)) $unapplied++;
                if ($unapplied === 0) $this->writeState($fp, $this->appliedCount());
            }
        } finally {
            $this->pdo->query('SELECT RELEASE_LOCK(' . $this->pdo->quote($lock) . ')')->fetchColumn();
        }
        return $result;
    }

    /** null si le script est appliqué, sinon le message de la première erreur. */
    private function applyFile(string $name): ?string
    {
        $sql = @file_get_contents(rtrim($this->dir, '/') . '/' . $name);
        if ($sql === false) return 'fichier illisible';
        foreach (self::splitStatements($sql) as $i => $stmt) {
            try {
                // query() + vidage du résultat : une instruction qui renvoie des lignes (SELECT, EXECUTE d'une requête préparée) laisserait
                // sinon un curseur ouvert et ferait échouer toutes les requêtes suivantes (« unbuffered queries »).
                $res = $this->pdo->query($stmt);
                if ($res !== false) {
                    if ($res->columnCount() > 0) $res->fetchAll();
                    $res->closeCursor();
                }
            } catch (PDOException $e) {
                $code = (int)($e->errorInfo[1] ?? 0);
                if (in_array($code, self::ALREADY_DONE, true)) {
                    $msg = "$name, instruction " . ($i + 1) . " : déjà appliquée ($code)";
                    $this->warnings[] = $msg; $this->log($msg);
                    continue;
                }
                return 'instruction ' . ($i + 1) . ' : ' . $e->getMessage();
            }
        }
        return null;
    }

    private function markApplied(string $name): void
    {
        $st = $this->pdo->prepare("INSERT INTO `{$this->table}` (filename, status, attempts, last_error, next_retry_at, updated_at) VALUES (?, 'applied', 0, NULL, NULL, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE status = 'applied', attempts = 0, last_error = NULL, next_retry_at = NULL, updated_at = UTC_TIMESTAMP(), applied_at = UTC_TIMESTAMP()");
        $st->execute([$name]);
    }

    private function markFailed(string $name, string $error, int $previousAttempts): void
    {
        $attempts = $previousAttempts + 1;
        $delay = self::BACKOFF_SECONDS[$attempts] ?? self::BACKOFF_MAX;
        $st = $this->pdo->prepare("INSERT INTO `{$this->table}` (filename, status, attempts, last_error, next_retry_at, updated_at) VALUES (?, 'failed', ?, ?, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE status = 'failed', attempts = VALUES(attempts), last_error = VALUES(last_error), next_retry_at = VALUES(next_retry_at), updated_at = UTC_TIMESTAMP()");
        $st->execute([$name, $attempts, mb_substr($error, 0, 2000), gmdate('Y-m-d H:i:s', $this->now() + $delay)]);
    }

    /**
     * État pour /admin et l'outil en ligne de commande.
     * @return array{total:int, applied:int, pending:list<string>, failed:array<string,array{attempts:int,error:string,next_retry_at:?string}>}
     */
    public function status(): array
    {
        $names = $this->orderedFiles();
        // Met à niveau l'ancienne table de suivi (sans colonnes de statut) avant de la lire : sans cela, tout paraîtrait « en attente ».
        try { $this->ensureTable(); $rows = $this->rows(); } catch (PDOException) { $rows = []; }
        $pending = []; $failed = []; $applied = 0;
        foreach ($names as $n) {
            $r = $rows[$n] ?? null;
            if ($r && $r['status'] === 'applied') { $applied++; continue; }
            $pending[] = $n;
            if ($r && $r['status'] === 'failed') $failed[$n] = ['attempts' => $r['attempts'], 'error' => (string)$r['last_error'], 'next_retry_at' => $r['next_retry_at']];
        }
        return ['total' => count($names), 'applied' => $applied, 'pending' => $pending, 'failed' => $failed];
    }
}
