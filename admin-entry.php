<?php

declare(strict_types=1);

use App\Modules\Auth\Auth;
use App\Modules\Auth\AuthRepository;
use App\Modules\Auth\LoginLimiter;
use App\Modules\Categories\CategoryController;
use App\Modules\Categories\CategoryRepository;
use App\Modules\Scholarships\ScholarshipRepository;

require_once __DIR__ . '/app/Core/bootstrap.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (!almanar_start_session()) {
    http_response_code(503);
    $statusCode = 503;
    $errorTitle = 'تعذّر بدء جلسة الإدارة';
    $errorMessage = 'تعذّر حفظ الجلسة على الخادم. رمز المتابعة: LOGIN-SESSION.';
    require __DIR__ . '/app/Views/error.php';
    exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$page = $_GET['page'] ?? 'login';
$method = $_SERVER['REQUEST_METHOD'];

$routes = [
    'login'              => ['GET', 'POST'],
    'logout'             => ['POST'],
    'dashboard'          => ['GET', 'POST'],
    'account'            => ['GET', 'POST'],
    'scholarship-create' => ['GET', 'POST'],
    'scholarship-edit'   => ['GET', 'POST'],
    'category-manage'    => ['POST'],
];

if (!is_string($page) || !isset($routes[$page])) {
    http_response_code(404);
    exit('الصفحة غير موجودة.');
}

if (!in_array($method, $routes[$page], true)) {
    header('Allow: ' . implode(', ', $routes[$page]));
    http_response_code(405);
    exit('طريقة الطلب غير مسموحة.');
}

if ($method === 'POST') {
    $token = $_POST['csrf'] ?? null;

    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit('انتهت صلاحية النموذج. حدّث الصفحة وحاول مرة ثانية.');
    }
}

if ($page === 'logout') {
    Auth::logout();

    header('Location: ' . almanar_admin_url('login'), true, 303);
    exit;
}

if ($page === 'login') {
    $error = '';

    try {
        $authenticated = Auth::isLoggedIn();
        if (!$authenticated && $method === 'POST') {
            $username = $_POST['username'] ?? null;
            $password = $_POST['password'] ?? null;
            $authenticated = is_string($username) && is_string($password) && Auth::login($username, $password);
            if (!$authenticated) {
                $error = Auth::lastFailure() === 'rate_limited'
                    ? 'تم تجاوز الحد المسموح من محاولات الدخول. انتظر 15 دقيقة ثم حاول مجددًا.'
                    : 'اسم المستخدم أو كلمة المرور غير صحيحة.';
            }
        }
    } catch (Throwable $exception) {
        report_failure($exception);
        http_response_code(503);
        header('Retry-After: 30');
        $authenticated = false;
        $code = $exception instanceof PDOException ? 'DB-' . (int) ($exception->errorInfo[1] ?? 0) : 'SERVICE';
        $error = 'تعذّر التحقق من الحساب الآن. رمز المتابعة: LOGIN-' . $code;
    }

    if ($authenticated) {
        header('Location: ' . almanar_admin_url('dashboard'), true, 303);
        exit;
    }

    require __DIR__ . '/app/Modules/Auth/login-view.php';
    exit;
}

// جميع المسارات التالية تتطلب تسجيل دخول المدير.
if (!Auth::isLoggedIn()) {
    header('Location: ' . almanar_admin_url('login'), true, 303);
    exit;
}

if ($page === 'dashboard' && $method === 'GET') {
    \App\Modules\Scholarships\PublicCatalogUpdate::apply();
}
ScholarshipRepository::archiveExpired((new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))->format('Y-m-d'));

if ($page === 'account') {
    $account = AuthRepository::current();
    $accountError = '';
    $accountMessage = $_SESSION['account_message'] ?? '';
    unset($_SESSION['account_message']);
    $accountName = $account['username'] ?? '';
    if ($method === 'POST') {
        $accountName = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $address = almanar_client_ip();
        if (!LoginLimiter::reserve($address)) {
            $accountError = 'تجاوزت عدد المحاولات المسموح. حاول مجددًا بعد 15 دقيقة.';
        } elseif (!$account || strlen($currentPassword) > 72 || !password_verify($currentPassword, $account['password_hash'])) {
            $accountError = 'كلمة المرور الحالية غير صحيحة.';
        } elseif (!preg_match('/\A[a-zA-Z0-9._-]{3,40}\z/', $accountName)) {
            $accountError = 'اسم المستخدم يجب أن يتكون من 3 إلى 40 حرفًا إنجليزيًا أو رقمًا، ويمكن استخدام النقطة والشرطة.';
        } elseif ($newPassword !== '' && (strlen($newPassword) < 12 || strlen($newPassword) > 72 || str_contains($newPassword, "\0") || $newPassword !== $confirmPassword)) {
            $accountError = 'كلمة المرور الجديدة يجب أن تتكون من 12 إلى 72 بايت وأن تطابق التأكيد.';
        } elseif ($newPassword === '' && $confirmPassword !== '') {
            $accountError = 'أدخل كلمة المرور الجديدة أولًا.';
        } else {
            $newHash = password_hash($newPassword !== '' ? $newPassword : $currentPassword, PASSWORD_DEFAULT);
            if (!AuthRepository::updateCredentials($accountName, $newHash, $account['password_hash'])) {
                $accountError = 'تغيرت بيانات الحساب. حدّث الصفحة وحاول مجددًا.';
            } else {
                LoginLimiter::clear($address);
                session_regenerate_id(true);
                $_SESSION['auth_hash'] = hash('sha256', $newHash);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['account_message'] = 'تم تحديث بيانات الحساب.';
                header('Location: ' . almanar_admin_url('account'), true, 303);
                exit;
            }
        }
    }
    require __DIR__ . '/app/Modules/Auth/account-view.php';
    exit;
}

if ($page === 'scholarship-create' || $page === 'scholarship-edit') {
    require __DIR__ . '/app/Modules/Scholarships/editor.php';
    exit;
}

// AJAX endpoint for inline category & group management from the editor.
if ($page === 'category-manage') {
    header('Content-Type: application/json; charset=UTF-8');
    $message = CategoryController::handle($_POST);
    \App\Modules\Scholarships\PublicLandingData::invalidate();
    // A message starting with "تم" indicates success.
    $ok = str_starts_with($message, 'تم');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

// نماذج التصنيفات ترسل طلباتها إلى لوحة الإدارة.
if ($method === 'POST') {
    $_SESSION['category_message'] = CategoryController::handle($_POST);
    \App\Modules\Scholarships\PublicLandingData::invalidate();

    header('Location: ' . almanar_admin_url('dashboard'), true, 303);
    exit;
}

$dashboardPartial = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'almanar-dashboard';
$categoryMessage = '';
$scholarshipMessage = '';
$categories = [];
if (!$dashboardPartial) {
    $categoryMessage = $_SESSION['category_message'] ?? '';
    $scholarshipMessage = $_SESSION['scholarship_message'] ?? '';
    unset($_SESSION['category_message'], $_SESSION['scholarship_message']);
    $categories = CategoryRepository::all();
}
$categoryTypes = CategoryRepository::types();

$pageNumber = filter_var(
    $_GET['n'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 1000000]]
) ?: 1;

$search = $_GET['q'] ?? '';
$status = $_GET['status'] ?? '';
if (!is_string($search) || strlen($search) > 600 || !in_array($status, ['', 'draft', 'published', 'archived'], true)) {
    http_response_code(400);
    exit('راجع خيارات البحث.');
}
$rows = ScholarshipRepository::page(($pageNumber - 1) * 20, trim($search), $status);
$paginationUrl = static fn(int $n): string => htmlspecialchars(almanar_admin_url('dashboard', [
    'q' => $search, 'status' => $status, 'n' => $n,
]), ENT_QUOTES, 'UTF-8');
$hasNext = count($rows) > 20;
$scholarships = array_slice($rows, 0, 20);

$statuses = [
    'draft'     => 'مسودة',
    'published' => 'منشورة',
    'archived'  => 'مؤرشفة',
];
require __DIR__ . '/app/Views/dashboard.php';
