<?php
declare(strict_types=1);
namespace App\Modules\Scholarships;

use Throwable;

final class ScholarshipService
{
    public static function save(?int $id, array $input, ?array $file = null): void
    {
        [$fields, $categories, $newCategories, $newGroups] = ScholarshipValidator::validate($input);
        $image = ScholarshipImageService::upload($file);
        try {
            $key = $id === null && is_string($input['request_key'] ?? null)
                && preg_match('/\A[a-f0-9]{32}\z/', $input['request_key'])
                ? $input['request_key'] : null;
            $previous = ScholarshipRepository::persist($id, $fields, $categories, $image, $newCategories, $newGroups, $key);
        } catch (Throwable $error) {
            ScholarshipImageService::removeUnused($image);
            throw $error;
        }
        PublicLandingData::invalidate();
        ScholarshipImageService::removeUnused($previous);
    }

    public static function delete(int $id): void
    {
        $image = ScholarshipRepository::delete($id);
        PublicLandingData::invalidate();
        ScholarshipImageService::removeUnused($image);
    }
}
