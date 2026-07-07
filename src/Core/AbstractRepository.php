<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * AbstractRepository
 *
 * Base repository class that centralizes PDO boilerplate (connection access,
 * prepared statement execution, fetch helpers) common to all services.
 *
 * Services that perform DB access can extend this class or use it as a
 * composed helper to eliminate repeated patterns like:
 *   $pdo = Database::getInstance()->getConnection();
 *   $stmt = $pdo->prepare("..."); $stmt->execute([...]);
 *   return $stmt->fetchAll(PDO::FETCH_ASSOC);
 *
 * Usage (extend):
 *   class UserService extends AbstractRepository {
 *       public function find(int $id): ?User {
 *           return $this->fetchObject(
 *               "SELECT * FROM users WHERE id = :id",
 *               ['id' => $id],
 *               User::class
 *           );
 *       }
 *   }
 *
 * Usage (compose — for services that already extend another class):
 *   $repo = new AbstractRepository();
 *   $users = $repo->fetchAllAssoc("SELECT * FROM users WHERE active = :active", ['active' => 1]);
 */
abstract class AbstractRepository
{
    protected Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get the PDO connection.
     */
    protected function pdo(): PDO
    {
        return $this->db->getConnection();
    }

    /**
     * Prepare and execute a statement, returning the PDOStatement.
     *
     * @param string $sql     SQL query with named/positional placeholders
     * @param array $params   Bind parameters
     */
    protected function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Execute a query and fetch all rows as associative arrays.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchAllAssoc(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Execute a query and fetch a single row as an associative array.
     *
     * @return array<string, mixed>|null
     */
    protected function fetchAssoc(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * Execute a query and fetch a single column value (first row, first column).
     *
     * @return mixed|null  Returns null if no row found
     */
    protected function fetchColumn(string $sql, array $params = []): mixed
    {
        $result = $this->execute($sql, $params)->fetchColumn();
        return $result === false ? null : $result;
    }

    /**
     * Execute a query and fetch all rows as objects of the given class.
     *
     * @param string $class  FQCN of the model class to hydrate
     * @return array<object>
     */
    protected function fetchAllObjects(string $sql, array $params, string $class): array
    {
        return $this->execute($sql, $params)->fetchAll(PDO::FETCH_CLASS, $class);
    }

    /**
     * Execute a query and fetch a single object of the given class.
     *
     * @param string $class  FQCN of the model class to hydrate
     * @return object|null
     */
    protected function fetchObject(string $sql, array $params, string $class): ?object
    {
        $stmt = $this->execute($sql, $params);
        $obj = $stmt->fetchObject($class);
        return $obj === false ? null : $obj;
    }

    /**
     * Execute an INSERT/UPDATE/DELETE and return the number of affected rows.
     */
    protected function executeUpdate(string $sql, array $params = []): int
    {
        return $this->execute($sql, $params)->rowCount();
    }

    /**
     * Execute an INSERT with RETURNING clause and return the first column value.
     *
     * @return mixed  The returned value (typically the new ID)
     */
    protected function insertReturning(string $sql, array $params = []): mixed
    {
        return $this->execute($sql, $params)->fetchColumn();
    }

    /**
     * Check if any row exists matching the given query.
     */
    protected function exists(string $sql, array $params = []): bool
    {
        return $this->fetchColumn($sql, $params) !== null;
    }

    /**
     * Count rows matching the given query.
     */
    protected function count(string $sql, array $params = []): int
    {
        return (int)$this->fetchColumn($sql, $params);
    }
}