<?php
namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
            );
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                // Force MySQL session timezone to UTC so CURRENT_TIMESTAMP and
                // NOW() always store UTC, regardless of the MySQL server config.
                self::$instance->exec("SET time_zone = '+00:00'");
            } catch (PDOException $e) {
                // Journal (sans mot de passe) : sans lui, une base injoignable ne laissait aucune trace côté serveur.
                error_log('[Database] connexion impossible : ' . preg_replace('/password=\S+/i', 'password=***', $e->getMessage()));
                // En ligne de commande (cron, tests, outils) : code de sortie non nul. Avant, « die() » sortait avec 0 : un test ou une
                // tâche cron lancé sans base accessible paraissait réussi.
                if (PHP_SAPI === 'cli') {
                    fwrite(STDERR, "Connexion à la base impossible.\n");
                    exit(2);
                }
                http_response_code(503);   // avant : 200, donc invisible pour une supervision
                header('Content-Type: application/json');
                die(json_encode(['error' => 'Database connection failed']));
            }
        }
        return self::$instance;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        return self::query($sql, $params)->fetch() ?: null;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int)self::getInstance()->lastInsertId();
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /**
     * Applique les scripts SQL de database/ pas encore appliqués (suivi dans _migrations) : voir App\Core\Migrator
     * (ordre, plusieurs passes, échecs notés une fois avec délai croissant, chemin rapide).
     * Désactivable (déploiement avec tools/migrate.php) : constante AUTO_MIGRATE à false ou variable d'environnement AUTO_MIGRATE=0.
     */
    public static function autoMigrate(string $dir): void
    {
        $off = defined('AUTO_MIGRATE') ? !AUTO_MIGRATE : (getenv('AUTO_MIGRATE') === '0');
        if ($off) return;
        $state = defined('BASE_PATH') && is_dir(BASE_PATH . '/storage') && is_writable(BASE_PATH . '/storage') ? BASE_PATH . '/storage/migrations.state' : null;
        (new Migrator(self::getInstance(), $dir, '_migrations', $state, fn (string $m) => error_log($m)))->run();
    }

    /** Migrator de l'application (outil en ligne de commande, page Santé). */
    public static function migrator(string $dir): Migrator
    {
        $state = defined('BASE_PATH') && is_dir(BASE_PATH . '/storage') && is_writable(BASE_PATH . '/storage') ? BASE_PATH . '/storage/migrations.state' : null;
        return new Migrator(self::getInstance(), $dir, '_migrations', $state, fn (string $m) => error_log($m));
    }
}
