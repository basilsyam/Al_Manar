<?php
declare(strict_types=1);
namespace App\Modules\Scholarships;

use App\Core\Database;

final class ScholarshipImageService
{
    private const TYPES = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];
    private const MAX_WIDTH = 800;

    public static function upload(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $tmp = $file['tmp_name'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
            throw new FieldValidationException('تعذّر استلام الصورة.', 'image');
        }
        $config = require dirname(__DIR__, 3) . '/config/app.php';
        if (filesize($tmp) < 1 || filesize($tmp) > $config['max_image_bytes']) {
            throw new FieldValidationException('حجم الصورة يتجاوز الحد المسموح.', 'image');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensions = self::TYPES[$mime] ?? [];
        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $info = @getimagesize($tmp);
        if (!in_array($extension, $extensions, true) || !$info || $info['mime'] !== $mime
            || $info[0] * $info[1] > $config['max_image_pixels']) {
            throw new FieldValidationException('اختر صورة JPEG أو PNG أو WebP بأبعاد وحجم مسموحين.', 'image');
        }
        $image = @imagecreatefromstring(file_get_contents($tmp));
        if (!$image) {
            throw new FieldValidationException('ملف الصورة غير سليم.', 'image');
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        if ($info[0] > self::MAX_WIDTH) {
            $scaled = imagescale($image, self::MAX_WIDTH);
            if ($scaled !== false) {
                imagedestroy($image);
                $image = $scaled;
            }
        }
        $path = 'uploads/scholarships/' . bin2hex(random_bytes(16)) . '.webp';
        $target = dirname(__DIR__, 3) . '/' . $path;
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $saved = imagewebp($image, $target, 82);
        imagedestroy($image);
        if (!$saved || !is_file($target) || filesize($target) === 0) {
            if (is_file($target)) { unlink($target); }
            throw new FieldValidationException('تعذّر تخزين الصورة.', 'image');
        }
        return $path;
    }

    public static function removeUnused(?string $path): void
    {
        if (!$path || !preg_match('~\Auploads/scholarships/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $path)) {
            return;
        }
        $query = Database::connection()->prepare('SELECT 1 FROM scholarships WHERE image_path = ? LIMIT 1');
        $query->execute([$path]);
        $target = dirname(__DIR__, 3) . '/' . $path;
        if (!$query->fetchColumn() && is_file($target)) {
            unlink($target);
        }
    }
}
