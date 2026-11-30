<?php

declare(strict_types=1);

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/Database.php';

$username = trim($argv[1] ?? '');

if (!preg_match('/\A[a-zA-Z0-9._-]{3,40}\z/', $username)) {
    fwrite(STDERR, "Use a username of 3-40 letters, numbers, dots, underscores or hyphens.\n");
    exit(1);
}

$password = rtrim((string) stream_get_contents(STDIN), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Supply a 12-72 byte password through standard input.\n");
    exit(1);
}
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    $statement = Database::connection()->prepare(
        'INSERT INTO admin_account (id, username, password_hash)
         VALUES (1, :username, :password_hash)'
    );

    $statement->execute([
        'username'      => $username,
        'password_hash' => $passwordHash,
    ]);
} catch (PDOException $error) {
    if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
        fwrite(STDERR, "An administrator account already exists.\n");
    } else {
        fwrite(STDERR, "Could not create the account. Check the database connection and schema.\n");
    }

    exit(1);
}

echo "Administrator created.\n";
