<?php
/**
 * StayRent API - Migration Runner (PostgreSQL)
 *
 * Applies numbered *.pg.sql migration files under api/database/migrations/
 * against the live PostgreSQL database using a direct PDO connection built
 * from the same .env the API uses (no web bootstrap, so it can run from CLI).
 *
 * Usage (from project root or anywhere):
 *   php api/database/migrate.php            # apply all pending *.pg.sql files
 *   php api/database/migrate.php --status   # list applied/pending migrations
 *   php api/database/migrate.php --file N   # apply only the numbered file `N`
 *
 * A migration_versions table records every applied file so re-runs are no-ops.
 * Each file is executed as a single multi-statement script (libpq PQexec) and
 * must be idempotent on its own: wrapping in a transaction is intentionally
 * left to each file/statement because PostgreSQL ALTER TYPE ... ADD VALUE and
 * CREATE INDEX CONCURRENTLY cannot run inside a transaction block.
 *
 * NOTE: only *.pg.sql files are considered. The older MySQL-flavoured
 * api/database/migrations/*.sql files are legacy leftovers and are ignored.
 */

require_once __DIR__ . '/../helpers/env.php';

$host = env('DB_HOST', 'localhost');
$port = (int) env('DB_PORT', 5432);
$name = env('DB_NAME', 'stayrent');
$user = env('DB_USERNAME', 'stayrent_app');
$pass = env('DB_PASSWORD', '');

$mode     = 'all';
$onlyFile = null;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--status') {
        $mode = 'status';
    } elseif (str_starts_with($arg, '--file=')) {
        $mode     = 'file';
        $onlyFile = (int) substr($arg, 7);
    }
}

$migrationsDir = __DIR__ . '/migrations';

try {
    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$name}",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS migration_versions (
            file          VARCHAR(255) PRIMARY KEY,
            applied_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $applied = [];
    foreach ($pdo->query("SELECT file FROM migration_versions")->fetchAll() as $r) {
        $applied[$r['file']] = true;
    }

    $files = glob($migrationsDir . '/*.pg.sql') ?: [];
    sort($files);

    $pending = [];
    foreach ($files as $f) {
        $base = basename($f);
        $num  = (int) preg_replace('/^(\d+).*$/', '$1', $base);
        if ($mode === 'file' && $num !== $onlyFile) {
            continue;
        }
        $pending[$base] = $f;
    }

    if ($mode === 'status') {
        echo "Applied migrations:\n";
        foreach ($applied as $file => $_x) {
            echo "  [x] {$file}\n";
        }
        echo "\nPending migrations:\n";
        foreach ($files as $f) {
            $base = basename($f);
            if (!isset($applied[$base])) {
                echo "  [ ] {$base}\n";
            }
        }
        exit(0);
    }

    if (empty($pending)) {
        echo "Nothing to migrate.\n";
        exit(0);
    }

    $failed = false;
    foreach ($pending as $base => $f) {
        if (isset($applied[$base])) {
            echo "SKIP  {$base} (already applied)\n";
            continue;
        }
        $sql = file_get_contents($f);
        if ($sql === false) {
            echo "FAIL  {$base} (cannot read file)\n";
            $failed = true;
            break;
        }
        try {
            $pdo->exec($sql);
            $ins = $pdo->prepare("INSERT INTO migration_versions (file) VALUES (:f)");
            $ins->execute([':f' => $base]);
            echo "APPLY {$base}\n";
        } catch (Throwable $e) {
            echo "FAIL  {$base}: {$e->getMessage()}\n";
            $failed = true;
            break;
        }
    }

    exit($failed ? 1 : 0);

} catch (Throwable $e) {
    fwrite(STDERR, 'MIGRATION RUNNER ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
