<?php
declare(strict_types=1);

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/bootstrap.php';

$db = Database::connection();
$db->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

// إذا كانت قاعدة قائمة تضم جدول login_limits قبل تفعيل التتبع، نسجّل 001_login_limits دون إعادة تشغيلها.
$hasLoginLimits = (bool) $db->query("SHOW TABLES LIKE 'login_limits'")->fetchColumn();
if ($hasLoginLimits) {
    $db->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')
        ->execute(['001_login_limits']);
}

$applied = array_flip(
    $db->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN)
);

$files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

$runStatements = static function (PDO $pdo, string $sql): void {
    $lines = preg_split('/\R/', $sql) ?: [];
    $filtered = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $filtered[] = $line;
    }
    $cleanSql = implode("\n", $filtered);
    foreach (explode(';', $cleanSql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }
};

$countApplied = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (isset($applied[$version])) {
        continue;
    }
    if ($version === '004_category_visibility') {
        $checkColumn = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        foreach (['category_groups', 'categories'] as $table) {
            $checkColumn->execute([$table, 'is_hidden']);
            if (!(int) $checkColumn->fetchColumn()) {
                $db->exec("ALTER TABLE `$table` ADD COLUMN is_hidden TINYINT(1) NOT NULL DEFAULT 0");
            }
        }
        $db->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')->execute([$version]);
        echo "APPLIED $version\n";
        $countApplied++;
        continue;
    }
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Could not read migration: $version\n");
        exit(1);
    }
    $runStatements($db, $sql);
    $db->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')
        ->execute([$version]);
    echo "APPLIED $version\n";
    $countApplied++;
}

echo "Migrations up to date ($countApplied newly applied).\n";
