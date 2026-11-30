<?php
namespace App\Core;

use PDO;
use PDOException;

/**
 * Connexion unique à PostgreSQL (patron singleton) et petites aides SQL.
 *
 * Toutes les requêtes passent par des requêtes préparées : les valeurs
 * saisies par l'utilisateur ne sont jamais concaténées dans le texte SQL,
 * ce qui élimine le risque d'injection.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = App::config('db');
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['database'],
            $cfg['sslmode'] ?? 'prefer'
        );

        try {
            self::$pdo = new PDO($dsn, $cfg['user'], $cfg['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException(
                'Connexion à la base de données impossible : ' . $e->getMessage(),
                0,
                $e
            );
        }

        // Le schéma applicatif est isolé pour ne pas interférer avec
        // d'autres tables présentes dans la même base.
        $schema = $cfg['schema'] ?? 'public';
        self::$pdo->exec('SET search_path TO "' . str_replace('"', '', $schema) . '", public');

        return self::$pdo;
    }

    /** Exécute une requête préparée et renvoie le statement. */
    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Toutes les lignes. */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** La première ligne, ou null. */
    public static function first(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** La première colonne de la première ligne. */
    public static function scalar(string $sql, array $params = [])
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * Exécute une fonction dans une transaction : soit toutes les écritures
     * sont validées, soit aucune ne l'est.
     */
    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Identifiant aléatoire de 24 caractères hexadécimaux. */
    public static function newId(): string
    {
        return bin2hex(random_bytes(12));
    }
}
