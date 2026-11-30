<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$password = bin2hex(random_bytes(12));
$hash = password_hash($password, PASSWORD_DEFAULT);
$destination = dirname(__DIR__) . '/admin-password-reset.sql';
$file = fopen($destination, 'x');
if (!$file) {
    fwrite(STDERR, "Cannot create reset file. Remove the previous reset file after it has been used.\n");
    exit(1);
}
fwrite($file, "UPDATE admin_account SET password_hash = '" . $hash . "' WHERE id = 1;\n");
fclose($file);
echo "Temporary password: " . $password . PHP_EOL;
echo "Reset file: " . $destination . PHP_EOL;
