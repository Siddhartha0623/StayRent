<?php
/**
 * StayRent Service Provider Portal - Database Connection
 *
 * Separate portal database layer (env-driven, same store as the rest of StayRent).
 */

require_once dirname(__DIR__, 2) . '/api/helpers/env.php';

class ServicePortalDatabase
{
    private static ?ServicePortalDatabase $instance = null;
    private ?PDO $connection = null;

    private function __construct()
    {
        $host     = env('DB_HOST', 'localhost');
        $port     = (int) env('DB_PORT', 3306);
        $dbname   = env('DB_NAME', 'stayrent');
        $username = env('DB_USERNAME', 'root');
        $password = env('DB_PASSWORD', '');
        $charset  = env('DB_CHARSET', 'utf8mb4');

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $host, $port, $dbname, $charset
            );
            $this->connection = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE utf8mb4_unicode_ci",
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            if (headers_sent()) { echo 'Database connection failed'; exit; }
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Database connection failed']);
            exit;
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }
}

function db(): PDO
{
    return ServicePortalDatabase::getInstance()->getConnection();
}
