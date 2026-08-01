<?php
/**
 * StayRent API - Database Connection
 *
 * PDO singleton pattern with prepared statements.
 * Every query goes through this connection.
 *
 * Usage:
 *   $db = db();  // returns PDO instance
 *   $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
 *   $stmt->execute([':id' => $userId]);
 *   $user = $stmt->fetch();
 */

class Database
{
    private static ?Database $instance = null;
    private ?PDO $connection = null;

    private string $host;
    private int    $port;
    private string $dbname;
    private string $username;
    private string $password;
    private string $charset;

    private function __construct()
    {
        $this->host     = env('DB_HOST', 'localhost');
        $this->port     = (int) env('DB_PORT', 3306);
        $this->dbname   = env('DB_NAME', 'stayrent');
        $this->username = env('DB_USERNAME', 'stayrent_app');
        $this->password = env('DB_PASSWORD', '');
        $this->charset  = env('DB_CHARSET', 'utf8mb4');

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $this->host,
                $this->port,
                $this->dbname,
                $this->charset
            );

            $this->connection = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$this->charset} COLLATE utf8mb4_unicode_ci",
                PDO::MYSQL_ATTR_FOUND_ROWS   => true,
            ]);
        } catch (PDOException $e) {
            if (defined('APP_DEBUG') && APP_DEBUG) {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Database connection failed',
                    'error'   => $e->getMessage(),
                ]);
            } else {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Database connection failed',
                ]);
            }
            exit;
        }
    }

    // Prevent cloning
    private function __clone(): void {}

    // Prevent unserialization
    public function __wakeup(): void
    {
        throw new \RuntimeException('Cannot unserialize singleton');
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

/**
 * Shorthand helper — get PDO instance.
 *
 * @return PDO
 */
function db(): PDO
{
    return Database::getInstance()->getConnection();
}
