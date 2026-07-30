<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOStatement;

abstract class BaseRepository
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    protected function fetchAll(string $sql, array $bindings = []): array
    {
        return $this->statement($sql, $bindings)->fetchAll();
    }

    protected function fetchOne(string $sql, array $bindings = []): ?array
    {
        $result = $this->statement($sql, $bindings)->fetch();
        return is_array($result) ? $result : null;
    }

    protected function execute(string $sql, array $bindings = []): bool
    {
        return $this->statement($sql, $bindings)->execute();
    }

    protected function statement(string $sql, array $bindings = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);

        foreach ($bindings as $key => $value) {
            $parameter = is_string($key) ? $key : $key + 1;
            $statement->bindValue($parameter, $value);
        }

        $statement->execute();
        return $statement;
    }

    protected function lastInsertId(): int
    {
        return (int) $this->db->lastInsertId();
    }
}
