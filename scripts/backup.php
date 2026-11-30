<?php
declare(strict_types=1);

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/bootstrap.php';

$root = realpath(dirname(__DIR__));
$dir = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$dir || !is_dir($dir) || str_starts_with(strtolower($dir . DIRECTORY_SEPARATOR), strtolower($root . DIRECTORY_SEPARATOR))) {
    fwrite(STDERR, "Supply an existing private directory outside the site.\n");
    exit(1);
}

umask(0077);
$path = $dir . '/almanar-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.sql';
$db = Database::connection();
$file = fopen($path . '.partial', 'xb');
if (!$file) {
    exit(1);
}

function putSql($file, string $data): void
{
    if (fwrite($file, $data) !== strlen($data)) {
        throw new RuntimeException('write failed');
    }
}

try {
    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();
    putSql($file, "SET NAMES utf8mb4;\nSET time_zone='+00:00';\nSET FOREIGN_KEY_CHECKS=0;\n");
    $db->exec("SET time_zone='+00:00'");

    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $transient = ['login_limits', 'search_limits'];
    foreach ($tables as $table) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', (string) $table)) {
            continue;
        }
        $ddl = $db->query("SHOW CREATE TABLE `$table`")->fetchAll(PDO::FETCH_NUM)[0][1];
        putSql($file, "DROP TABLE IF EXISTS `$table`;\n$ddl;\n");
        if (in_array($table, $transient, true)) {
            continue;
        }
        $rows = $db->query("SELECT * FROM `$table`");
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $values = array_map(
                static fn($v) => $v === null ? 'NULL' : "CONVERT(X'" . bin2hex((string) $v) . "' USING utf8mb4)",
                $row
            );
            $cols = implode(', ', array_map(static fn($c) => '`' . $c . '`', array_keys($row)));
            putSql($file, "INSERT INTO `$table` ($cols) VALUES (" . implode(', ', $values) . ");\n");
        }
        $rows->closeCursor();
    }

    putSql($file, "SET FOREIGN_KEY_CHECKS=1;\n");
    $db->commit();
    if (!fflush($file) || !fclose($file) || !rename($path . '.partial', $path)) {
        throw new RuntimeException('Could not finalize backup');
    }
    echo $path . PHP_EOL;
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (is_resource($file)) {
        fclose($file);
    }
    if (is_file($path . '.partial')) {
        unlink($path . '.partial');
    }
    throw $error;
}
