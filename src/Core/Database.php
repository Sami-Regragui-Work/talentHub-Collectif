<?php

namespace App\Core;

use Dotenv\Dotenv;
use PDO;
use PDOException;

class Database
{
    private PDO $pdo;
    private static ?self $instance = null;

    private function __construct()
    {
        $dotenv = Dotenv::createImmutable(__DIR__ . "/../../");
        $dotenv->safeLoad();

        $this->dbStart();
    }

    private function dbStart(): void
    {
        $opt = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            // DB_DSN (e.g. sqlite:/path/file.db) overrides the MySQL settings;
            // it exists so the integration tests can run without MySQL.
            $dsn = $_ENV['DB_DSN'] ?? getenv('DB_DSN') ?: null;
            if ($dsn) {
                $this->pdo = new PDO($dsn, null, null, $opt);
                if (str_starts_with($dsn, 'sqlite:')) {
                    $this->pdo->exec('PRAGMA foreign_keys = ON');
                }
                return;
            }
            $host = $_ENV['DB_HOST'] ?? '127.0.0.1';
            $port = $_ENV['DB_PORT'] ?? '3306';
            $name = $_ENV['DB_NAME'] ?? 'talent_hub2';
            $user = $_ENV['DB_USER'] ?? 'root';
            $pass = $_ENV['DB_PASS'] ?? '';
            $this->pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                $opt
            );
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('Database connection failed. Check your .env configuration.');
        }
    }

    private static function getInstance(): self
    {
        if (is_null(self::$instance)) self::$instance = new self();
        return self::$instance;
    }

    public static function getPdo(): PDO
    {
        return self::getInstance()->pdo;
    }
}
