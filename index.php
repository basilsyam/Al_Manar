<?php

declare(strict_types=1);

use App\Core\SearchLimiter;
use App\Modules\Categories\CategoryRepository;
use App\Modules\Scholarships\PublicScholarshipRepository;

if (array_key_exists('scholarship_image', $_GET)) {
    $name = $_GET['scholarship_image'];
    if (!is_string($name) || !preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $name, $match)) {
        http_response_code(404);
        exit;
    }
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD', true, 405);
        exit;
    }
    $path = __DIR__ . '/uploads/scholarships/' . $name;
    if (!is_file($path) || !is_readable($path) || !filesize($path)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . $types[$match[1]]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=604800');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        readfile($path);
    }
    exit;
}

require_once __DIR__ . '/app/Core/bootstrap.php';

$renderError = static function (int $statusCode, string $errorTitle, string $errorMessage): never {
    http_response_code($statusCode);
    require __DIR__ . '/app/Views/error.php';
    exit;
};

$page = $_GET['page'] ?? 'scholarships';

if (!is_string($page)) {
    $renderError(404, 'الصفحة غير موجودة', 'الرابط الذي طلبته غير صالح أو لم يعد متوفرًا.');
}

if ($page === 'offline') {
    require __DIR__ . '/app/Views/offline.php';
    exit;
}

if (!in_array($page, ['scholarships', 'scholarship'], true)) {
    $renderError(404, 'الصفحة غير موجودة', 'الرابط الذي طلبته غير صالح أو لم يعد متوفرًا.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    $renderError(405, 'طريقة الطلب غير مسموحة', 'هذه الصفحة تدعم العرض فقط عبر طلب GET.');
}

require_once __DIR__ . '/app/Modules/Categories/CategoryRepository.php';
require_once __DIR__ . '/app/Modules/Scholarships/PublicScholarshipRepository.php';

$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))
    ->format('Y-m-d');

$scholarship = null;
$sort = $_GET['deadline_order'] ?? '';
if (!in_array($sort, ['', 'farthest'], true)) {
    $renderError(400, 'ترتيب غير صالح', 'اختر ترتيبًا من القائمة.');
}

$listParams = $_GET;
if (in_array($listParams['i'] ?? null, ['1', '2', '3'], true)) {
    unset($listParams['i']);
}
if ($page === 'scholarships' && array_diff_key($listParams, ['page' => true]) === []) {
    try {
        $landing = \App\Modules\Scholarships\PublicLandingData::get($today);
    } catch (Throwable $error) {
        report_failure($error);
        header('Retry-After: 30');
        header('Cache-Control: no-store');
        http_response_code(503);
        $landingUnavailable = true;
        $landing = ['categoryTypes' => [], 'groups' => [], 'rows' => [], 'cardCategories' => []];
    }
    $categoryTypes = $landing['categoryTypes'];
    $groups = $landing['groups'];
    $cardCategories = $landing['cardCategories'];
    $hasNext = count($landing['rows']) > PublicScholarshipRepository::PAGE_SIZE;
    $rows = array_slice($landing['rows'], 0, PublicScholarshipRepository::PAGE_SIZE);
    $search = '';
    $filters = $returnQuery = [];
    $number = 1;
    require __DIR__ . '/app/Modules/Scholarships/public-view.php';
    return;
}

if (!SearchLimiter::allow(almanar_client_ip())) {
    almanar_log_security('public_rate_limited');
    header('Retry-After: ' . max(10, (int) (almanar_app_config()['search_rate_limit']['window_seconds'] ?? 60)));
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'almanar-results') {
        http_response_code(429);
        header('Content-Type: text/html; charset=UTF-8');
        exit('<div class="empty" role="alert"><p>تم إرسال طلبات كثيرة خلال وقت قصير. انتظر لحظات ثم حاول مرة أخرى.</p></div>');
    }
    $renderError(429, 'طلبات كثيرة', 'تم إرسال طلبات متكررة بسرعة. انتظر قليلًا ثم أعد المحاولة.');
}

$categoryTypes = CategoryRepository::types(true);

$parseSearchParams = static function (array $source) use ($categoryTypes, $renderError): array {
    $appCfg = almanar_app_config();
    $maxSearchLen = max(20, (int) ($appCfg['max_search_length'] ?? 150));
    $maxSearchPage = max(1, (int) ($appCfg['max_search_page'] ?? 500));

    $search = $source['q'] ?? '';
    if (!is_string($search) || !preg_match('//u', $search) || strlen($search) > 600) {
        $renderError(400, 'عبارة البحث غير صالحة', 'راجع عبارة البحث وحاول مرة أخرى.');
    }
    $search = preg_replace('/\s+/u', ' ', trim($search)) ?? trim($search);
    if (mb_strlen($search, 'UTF-8') > $maxSearchLen) {
        $renderError(400, 'عبارة البحث طويلة جدًا', "الحد الأقصى لعبارة البحث هو {$maxSearchLen} حرفًا.");
    }

    $filters = [];
    foreach ($categoryTypes as $type => $label) {
        $value = $source[$type] ?? '';
        if ($value === '') {
            continue;
        }
        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($id === false) {
            $renderError(400, 'قيمة الفلتر غير صالحة', 'اختيار التصنيف غير صحيح. أعد المحاولة من القائمة.');
        }
        $filters[$type] = $id;
    }

    $rawNumber = $source['n'] ?? '';
    if ($rawNumber === '') {
        $number = 1;
    } else {
        $number = filter_var(
            $rawNumber,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $maxSearchPage]]
        );
        if ($number === false) {
            $renderError(400, 'رقم الصفحة غير صالح', "اختر رقم صفحة بين 1 و{$maxSearchPage}.");
        }
    }

    $returnQuery = [];
    if ($search !== '') {
        $returnQuery['q'] = $search;
    }
    foreach ($filters as $type => $id) {
        $returnQuery[$type] = $id;
    }
    if ($number > 1) {
        $returnQuery['n'] = $number;
    }

    return [$search, $filters, $number, $returnQuery];
};

if ($page === 'scholarship') {
    $id = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $scholarship = $id
        ? PublicScholarshipRepository::findVisible($id, $today)
        : null;

    if ($scholarship === null) {
        $renderError(404, 'هذه المنحة غير متاحة للعرض', 'ربما انتهى موعد التقديم أو تمت أرشفة المنحة أو حذفها.');
    }

    // استعادة البحث والفلاتر ورقم الصفحة من المعاملات المسموحة فقط.
    $backParams = [];
    if ($sort !== '') {
        $backParams['deadline_order'] = $sort;
    }
    $rawQ = $_GET['q'] ?? '';
    if (is_string($rawQ) && strlen($rawQ) <= 600) {
        $cleanQ = preg_replace('/\s+/u', ' ', trim($rawQ)) ?? trim($rawQ);
        if ($cleanQ !== '') {
            $backParams['q'] = $cleanQ;
        }
    }
    foreach ($categoryTypes as $type => $label) {
        $val = filter_var($_GET[$type] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($val !== false) {
            $backParams[$type] = $val;
        }
    }
    $maxSearchPage = max(1, (int) (almanar_app_config()['max_search_page'] ?? 500));
    $rawN = filter_var($_GET['n'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => $maxSearchPage]]);
    if ($rawN !== false) {
        $backParams['n'] = $rawN;
    }
    $backToResultsUrl = almanar_url('/scholarships', $backParams) . '#scholarships';
} else {
    [$search, $filters, $number, $returnQuery] = $parseSearchParams($_GET);
    if ($sort !== '') {
        $returnQuery['deadline_order'] = $sort;
    }

    $isPartial = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'almanar-results';
    $groups = [];
    if (!$isPartial) {
        foreach (CategoryRepository::activeForPublic($today) as $category) {
            $groups[$category['category_type']][] = $category;
        }
    }

    $rows = PublicScholarshipRepository::search($today, $search, $filters, $number, $sort === 'farthest');
    $hasNext = count($rows) > PublicScholarshipRepository::PAGE_SIZE;
    $rows = array_slice($rows, 0, PublicScholarshipRepository::PAGE_SIZE);
    $cardCategories = PublicScholarshipRepository::cardCategories(array_column($rows, 'id'));
}

require __DIR__ . '/app/Modules/Scholarships/public-view.php';
