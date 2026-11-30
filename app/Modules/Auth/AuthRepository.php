<?php
declare(strict_types=1);
namespace App\Modules\Auth;

use App\Core\Database;

final class AuthRepository
{
    public static function current(): ?array
    {
        $query = Database::connection()->query('SELECT username, password_hash FROM admin_account WHERE id = 1');
        return $query->fetch() ?: null;
    }

    public static function updateCredentials(string $username, string $newHash, string $oldHash): bool
    {
        $query = Database::connection()->prepare('UPDATE admin_account SET username = ?, password_hash = ? WHERE id = 1 AND password_hash = ?');
        $query->execute([$username, $newHash, $oldHash]);
        return $query->rowCount() === 1;
    }
    public static function find(string $username): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT id, password_hash
             FROM admin_account
             WHERE id = 1 AND username = :username'
        );

        $query->execute(['username' => trim($username)]);
        return $query->fetch() ?: null;
    }

    public static function replaceHash(string $old, string $new): void
    {
        Database::connection()->prepare('UPDATE admin_account SET password_hash = ? WHERE id = 1 AND password_hash = ?')
            ->execute([$new, $old]);
    }
}
