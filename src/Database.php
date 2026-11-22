<?php
declare(strict_types=1);

namespace Site;

use PDO;
use RuntimeException;

final class Database
{
    public static function connect(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $db = getenv('DB_NAME') ?: 'content_manager';
        $username = getenv('DB_USER') ?: 'content_manager';
        $password = getenv('DB_PASSWORD');
        if ($password === false) {
            throw new RuntimeException('DB_PASSWORD must be configured.');
        }
        foreach ([$host, $port, $db] as $input) {
            if (preg_match('/[^a-zA-Z0-9_.:-]/', $input)) {
                throw new RuntimeException('Invalid database connection setting.');
            }
        }
        return new PDO("mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4", $username,
            $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false]);
    }
}
