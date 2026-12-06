<?php
declare(strict_types=1);

use App\Core\Database;
use App\Modules\Categories\CategoryController;
use App\Modules\Categories\CategoryRepository;
use App\Modules\Categories\CategoryRepository as Categories;
use App\Modules\Scholarships\PublicScholarshipRepository as Listing;
use App\Modules\Scholarships\ScholarshipRepository as Records;
use App\Modules\Scholarships\ScholarshipService as Scholarships;
use App\Modules\Scholarships\ScholarshipValidator;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/app/Core/bootstrap.php';

function check(bool $condition, string $label): void
{
    if (!$condition) { throw new RuntimeException($label); }
    echo "PASS $label\n";
}
function rejected(callable $operation, string $label): void
{
    try { $operation(); }
    catch (InvalidArgumentException | PDOException $e) { check(true, $label); return; }
    check(false, $label);
}
function request(string $route, ?array $fields = null): array
{
    global $client, $port;
    if (str_starts_with($route, '/')) {
        $url = "http://127.0.0.1:$port" . $route;
    } else {
        [$name, $rest] = array_pad(explode('&', $route, 2), 2, '');
        $path = match ($name) {
            'login'              => '/manage/login',
            'logout'             => '/manage/logout',
            'dashboard'          => '/manage/dashboard',
            'account'            => '/manage/account',
            'scholarship-create' => '/manage/scholarships/create',
            'scholarship-edit'   => (static function () use (&$rest): string {
                parse_str($rest, $qs);
                $editId = (int) ($qs['id'] ?? 0);
                unset($qs['id']);
                $rest = http_build_query($qs);
                return "/manage/scholarships/$editId/edit";
            })(),
            'scholarships'       => '/scholarships',
            'scholarship'        => (static function () use (&$rest): string {
                parse_str($rest, $qs);
                $viewId = (int) ($qs['id'] ?? 0);
                unset($qs['id']);
                $rest = http_build_query($qs);
                return "/scholarship/$viewId";
            })(),
            default              => '/index.php?page=' . rawurlencode($name),
        };
        $url = "http://127.0.0.1:$port" . $path . ($rest !== '' ? '?' . $rest : '');
    }
    curl_setopt($client, CURLOPT_URL, $url);
    if ($fields === null) {
        curl_setopt($client, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($client, CURLOPT_POSTFIELDS, $fields);
    }
    $body = curl_exec($client);
    return [(int) curl_getinfo($client, CURLINFO_RESPONSE_CODE), (string) $body];
}
function token(string $html): string
{
    if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/', $html, $m)) {
        throw new RuntimeException('missing CSRF form');
    }
    return $m[1];
}

$config = require $root . '/config/database.php';
foreach ($config as $key => $value) {
    $env = getenv('ALMANAR_DB_' . strtoupper($key));
    if ($env !== false) { $config[$key] = $env; }
}
if (!in_array($config['host'], ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Local test server required.\n");
    exit(1);
}
$control = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password']);
$name = 'almanar_test_' . bin2hex(random_bytes(8));
$control->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server = null;
$tmp = tempnam(sys_get_temp_dir(), 'almanar');
$generatedImages = [];
$testDir = $tmp.".files";
mkdir($testDir, 0700);
$result = 0;
try {
    putenv("ALMANAR_DB_DATABASE=$name");
    $db = Database::connection();
    check($db->query('SELECT DATABASE()')->fetchColumn() === $name, 'database isolation');
    $db->exec(file_get_contents($root . '/database/schema.sql'));
    foreach (glob($root . '/database/migrations/*.sql') as $migration) {
        if (basename($migration) === '004_category_visibility.sql') { continue; }
        $db->exec(file_get_contents($migration));
    }
    $password = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO admin_account VALUES (1, ?, ?)')->execute(['tester', password_hash($password, PASSWORD_BCRYPT, ['cost'=>5])]);
    Categories::create('country', 'بلجيكا');
    $country = (int) $db->lastInsertId();
    rejected(fn() => Categories::create('country', 'بلجيكا'), 'duplicate category');
    Categories::create('specialty', 'علوم');
    $specialty = (int) $db->lastInsertId();
    Categories::rename($specialty, 'رياضيات');
    check(in_array('رياضيات', array_column(Categories::all(), 'name'), true), 'create and rename category');

    $form = ['title'=>'منحة اختبار','description'=>"  وصف\nعربي  ",'status'=>'draft','expiry_mode'=>'manual','category_ids'=>[$country,$specialty]];
    Scholarships::save(null, $form);
    $id = (int) $db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    check(Records::find($id)['category_ids'] === [$country,$specialty] && Records::find($id)['description'] === $form['description'], 'draft with two categories and exact Arabic content');
    $visible = static function (string $day, bool $expected) use ($id): bool {
        return (Listing::findVisible($id, $day) !== null) === $expected
            && in_array($id, array_map('intval', array_column(Listing::search($day, '', [], 1), 'id')), true) === $expected;
    };
    check($visible('2026-01-10', false), 'private draft');
    rejected(fn() => Categories::delete($country), 'linked category protected');
    rejected(fn() => Scholarships::save($id, array_replace($form, ['title'=>'changed','category_ids'=>[$country,999999]])), 'invalid relationship');
    check(Records::find($id)['title'] === $form['title'] && Records::find($id)['category_ids'] === [$country,$specialty], 'atomic rollback');
    $dir = $testDir;
    $dump = proc_open([PHP_BINARY,$root.'/scripts/backup.php',$dir], [1=>['pipe','w'],2=>['pipe','w']], $dumpPipes);
    $dumpPath = trim(stream_get_contents($dumpPipes[1]));
    fclose($dumpPipes[1]);
    fclose($dumpPipes[2]);
    check(proc_close($dump) === 0 && is_file($dumpPath), 'CLI backup');
    $restored = $name.'_restore';
    $control->exec("CREATE DATABASE $restored CHARACTER SET utf8mb4");
    try {
        $control->exec("USE $restored");
        $control->exec(file_get_contents($dumpPath));
        $copy = $control->query('SELECT id,title,description FROM scholarships')->fetch(PDO::FETCH_ASSOC);
        $restoredTables = $control->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        check((int)$copy['id'] === $id && $copy['description'] === $form['description']
            && $copy['title'] === $form['title'] && (int)$control->query('SELECT COUNT(*) FROM scholarship_categories')->fetchColumn() === 2
            && in_array('schema_migrations', $restoredTables, true)
            && password_verify($password, $control->query('SELECT password_hash FROM admin_account')->fetchColumn()), 'restore content, relationships, migrations and administrator');
    } finally {
        $control->exec("DROP DATABASE $restored");
    }
    $form['category_ids'] = [$country];
    Scholarships::save($id, $form);
    Categories::delete($specialty);
    check(Records::find($id)['category_ids'] === [$country] && count(Categories::all()) === 1, 'edit draft and delete unused category');
    foreach (['application_url'=>'file:///local','announcement_url'=>'javascript:void(0)','deadline'=>'2026-02-30','title'=>' ','description'=>'','status'=>'bad','expiry_mode'=>'automatic'] as $key => $value) {
        rejected(fn() => ScholarshipValidator::validate(array_replace($form, [$key=>$value])), "reject invalid $key");
    }
    $form['status'] = 'published';
    Scholarships::save($id, $form);
    check($visible('2026-01-11', true), 'published without deadline');
    $db->prepare("UPDATE scholarships SET published_at='2025-01-01' WHERE id=?")->execute([$id]);
    $form['deadline'] = '2026-01-10';
    Scholarships::save($id, $form);
    check($visible('2026-01-11', true) && Records::find($id)['published_at'] === '2025-01-01 00:00:00', 'manual deadline and original publication date');
    $form['expiry_mode'] = 'automatic';
    Scholarships::save($id, $form);
    check($visible('2026-01-10', true) && $visible('2026-01-11', false), 'automatic deadline boundary in listing and details');
    $form['status'] = 'archived';
    Scholarships::save($id, $form);
    check($visible('2026-01-10', false), 'archived hidden');
    $form['status'] = 'published';
    Scholarships::save($id, $form);
    check($visible('2026-01-10', true), 'restore archive');
    check(count(Records::page(0,'اختبار','published')) === 1 && Records::page(20) === [] && Records::page(0,'','draft') === [], 'admin search status and offset');

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr(strrchr($address, ':'), 1);
    $server = proc_open([PHP_BINARY, '-d', "session.save_path=$testDir", '-d', "upload_tmp_dir=$testDir", '-d', 'upload_max_filesize=6M', '-S', $address, '-t', $root, $root.'/scripts/dev-router.php'],
        [0=>['pipe','r'],1=>['file',$tmp.'.log','a'],2=>['file',$tmp.'.log','a']], $pipes);
    $client = curl_init();
    curl_setopt_array($client, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>5]);
    for ($i=0; $i<40; $i++) {
        [$code,$body] = request('login');
        if ($code) { break; }
        usleep(100000);
    }
    $csrf = token($body);
    check(request('dashboard')[0] === 303, 'unauthorized dashboard');
    check(request('login',['username'=>'tester'])[0] === 403, 'CSRF required');
    $cookie = curl_getinfo($client, CURLINFO_COOKIELIST);
    $credentials = ['username'=>'tester','password'=>'wrong','csrf'=>$csrf];
    for ($i=0; $i<5; $i++) {
        [$code,$body] = request('login',$credentials);
        if ($code !== 200 || !str_contains($body,'role="alert"')) { throw new RuntimeException('invalid login'); }
    }
    $credentials['password'] = $password;
    check(request('login',$credentials)[0] === 200 && request('dashboard')[0] === 303, 'invalid password and throttled correct password');
    $db->exec('UPDATE login_limits SET started=0');
    check(request('login',$credentials)[0] === 303 && curl_getinfo($client, CURLINFO_COOKIELIST) !== $cookie, 'login and session regeneration');
    [$code,$body] = request('dashboard');
    check($code === 200 && str_contains($body,$form['title']), 'authenticated dashboard');
    check(!password_needs_rehash($db->query('SELECT password_hash FROM admin_account')->fetchColumn(), PASSWORD_DEFAULT), 'password hash upgrade');
    foreach (['/database/schema.sql', '/storage/logs/application.log', '/tests/backend.php'] as $private) {
        curl_setopt($client, CURLOPT_URL, "http://127.0.0.1:$port".$private);
        curl_exec($client);
        check(curl_getinfo($client,CURLINFO_RESPONSE_CODE) === 404, 'local private route ' . $private);
    }
    $csrf = token($body);
    $route = "scholarship-edit&id=$id";
    $form['expiry_mode'] = 'manual';
    unset($form['category_ids']);
    $post = $form + ['csrf'=>$csrf];
    $image = imagecreatetruecolor(4,4);
    foreach (['png','jpeg','webp'] as $ext) {
        $encoder = 'image' . $ext;
        $encoder($image, $tmp);
        $response = request($route, $post+['image'=>new CURLFile($tmp,'image/'.$ext,'original.'.$ext)]);
        $path = Records::find($id)['image_path'];
        check($response[0] === 303 && preg_match('~^uploads/scholarships/[a-f0-9]{32}\.webp$~', (string)$path) && is_file($root.'/'.$path), "upload converts $ext to webp");
        foreach ($generatedImages as $previous) { check(!is_file($root.'/'.$previous), 'old image removed'); }
        $generatedImages = [$path];
    }
    foreach (['extension','MIME','executable','size','dimensions'] as $case) {
        imagepng($image,$tmp);
        $filename = $case === 'extension' ? 'picture.php' : 'photo.png';
        if ($case === 'MIME') { file_put_contents($tmp,'plain text'); }
        if ($case === 'executable') { file_put_contents($tmp,'<?php echo 1;'); }
        if ($case === 'size') { file_put_contents($tmp,str_repeat('a',4194305)); }
        if ($case === 'dimensions') { imagepng(imagecreatetruecolor(3000,2100),$tmp); }
        [$code,$body] = request($route, $post+['image'=>new CURLFile($tmp,'image/png',$filename)]);
        check($code === 200 && str_contains($body,'role="alert"') && Records::find($id)['image_path'] === $path, "reject upload $case");
    }
    Scholarships::save(null,$form);
    $second = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    $db->prepare('UPDATE scholarships SET image_path=? WHERE id=?')->execute([$path,$second]);
    check(request($route,['delete'=>'yes','csrf'=>$csrf])[0] === 200 && Records::find($id) !== null, 'delete confirmation required');
    check(request($route,['delete'=>'yes','confirm_delete'=>'yes','csrf'=>$csrf])[0] === 303 && Records::find($id) === null && is_file($root.'/'.$path), 'delete and preserve shared image');
    Scholarships::delete($second);
    check(!is_file($root.'/'.$path), 'last image reference removed');
    check(request('logout')[0] === 405 && request('logout',['csrf'=>$csrf])[0] === 303 && request('dashboard')[0] === 303, 'POST logout invalidates session');
    foreach (['last_seen', 'login_time'] as $timestamp) {
        $credentials['csrf'] = token(request('login')[1]);
        check(request('login', $credentials)[0] === 303, 'login before expiry test');
        $cookies = curl_getinfo($client, CURLINFO_COOKIELIST);
        $parts = explode("\t", end($cookies));
        $session = $testDir . '/sess_' . end($parts);
        $state = file_get_contents($session);
        $state = preg_replace('/' . $timestamp . '\|i:[0-9]+;/', $timestamp . '|i:1;', $state);
        file_put_contents($session, $state);
        check(request('dashboard')[0] === 303, 'session expiry ' . $timestamp);
    }
    Categories::create('funding', 'تمويل كامل');
    $funding = (int)$db->lastInsertId();
    $longTitle = str_repeat('منحة دراسية ', 16);
    for ($i = 1; $i <= 13; $i++) {
        Scholarships::save(null, ['title'=>$longTitle.$i, 'description'=>'وصف', 'status'=>'published',
            'expiry_mode'=>'manual', 'category_ids'=>[$country,$funding]]);
    }
    $route = "scholarships&country=$country&funding=$funding";
    [$code,$html] = request($route);
    check($code === 200 && substr_count($html, 'التفاصيل والتسجيل') === Listing::PAGE_SIZE
        && str_contains($html, 'تمويل كامل') && str_contains($html,'بلجيكا')
        && str_contains($html,'الموعد غير معلن') && str_contains($html,$longTitle)
        && str_contains($html,"/scholarships?country=$country&amp;funding=$funding&amp;n=2"), 'combined filters and pagination link');
    check(substr_count(request($route.'&n=4')[1], 'التفاصيل والتسجيل') === 1, 'fourth filtered page');
    preg_match('/href="([^"]*\/scholarship\/\d+[^"]*)"/', $html, $detailLink);
    $detailPath = htmlspecialchars_decode($detailLink[1], ENT_QUOTES);
    [$code,$detail] = request($detailPath);
    check($code === 200 && str_contains($detail,$longTitle) && !str_contains($detail,'class="hero"')
        && str_contains($detail, 'العودة إلى نتائج البحث') && str_contains($detail, "country=$country&amp;funding=$funding"), 'open public details and preserve back-to-results params');
    [$code, $emptyHtml] = request($route.'&q=unmatched');
    check($code === 200 && str_contains($emptyHtml,'ما لقينا منح مطابقة') && str_contains($emptyHtml, 'مسح البحث والفلاتر'), 'empty filtered results');

    // اختبارات التصميم رقم 2 والبحث العربي والنموذج الموحد على قاعدة معزولة
    Categories::create('funding', 'تمويل جزئي');
    $partialFunding = (int)$db->lastInsertId();
    Categories::create('degree', 'بكالوريوس');
    $bachelor = (int)$db->lastInsertId();
    Categories::create('specialty', 'هندسة');
    $eng = (int)$db->lastInsertId();

    $credentials['csrf'] = token(request('login')[1]);
    check(request('login', $credentials)[0] === 303, 're-login for admin form tests');
    $adminCsrf = token(request('scholarship-create')[1]);
    imagepng($image, $tmp);
    $createResp = request('scholarship-create', [
        'csrf' => $adminCsrf,
        'title' => 'منحة الحكومة البلجيكية للبكالوريوس',
        'provider' => 'وزارة التعليم البلجيكية',
        'description' => "السطر الأول\nالسطر الثاني",
        'eligibility' => 'معدل 85%',
        'required_documents' => 'جواز سفر',
        'application_steps' => 'سجّل إلكترونيًا',
        'deadline' => '2026-12-31',
        'expiry_mode' => 'automatic',
        'submit_action' => 'publish',
        'application_url' => 'https://example.org/apply-be',
        'category_ids[0]' => $country,
        'category_ids[1]' => $funding,
        'category_ids[2]' => $bachelor,
        'category_ids[3]' => $eng,
        'image' => new CURLFile($tmp, 'image/png', 'be.png'),
    ]);
    $beFullId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    $beImagePath = Records::find($beFullId)['image_path'];
    $imageUrl = '/index.php?scholarship_image=' . basename($beImagePath);
    $generatedImages[] = $beImagePath;
    check($createResp[0] === 303 && is_string($beImagePath) && is_file($root . '/' . $beImagePath), 'create published scholarship with image via unified form');

    // تعديل العنوان فقط والتحقق من بقاء الصورة والتصنيفات
    $editHtml = request("scholarship-edit&id=$beFullId")[1];
    $editCsrf = token($editHtml);
    $badResp = request("scholarship-edit&id=$beFullId", [
        'csrf' => $editCsrf,
        'title' => 'منحة الحكومة البلجيكية المعدلة',
        'description' => "السطر الأول\nالسطر الثاني",
        'expiry_mode' => 'automatic',
        'deadline' => '',
        'submit_action' => 'save',
        'category_ids[0]' => $country,
        'category_ids[1]' => $funding,
        'category_ids[2]' => $bachelor,
        'category_ids[3]' => $eng,
    ]);
    check($badResp[0] === 200 && str_contains($badResp[1], 'field-error') && str_contains($badResp[1], $imageUrl) && str_contains($badResp[1], 'منحة الحكومة البلجيكية المعدلة'), 'inline error preserves existing image and entered title');

    $editResp = request("scholarship-edit&id=$beFullId", [
        'csrf' => token($badResp[1]),
        'title' => 'منحة الحكومة البلجيكية المعدلة',
        'provider' => 'وزارة التعليم البلجيكية',
        'description' => "السطر الأول\nالسطر الثاني",
        'eligibility' => 'معدل 85%',
        'required_documents' => 'جواز سفر',
        'application_steps' => 'سجّل إلكترونيًا',
        'deadline' => '2026-12-31',
        'expiry_mode' => 'automatic',
        'submit_action' => 'save',
        'application_url' => 'https://example.org/apply-be',
        'category_ids[0]' => $country,
        'category_ids[1]' => $funding,
        'category_ids[2]' => $bachelor,
        'category_ids[3]' => $eng,
    ]);
    $updatedBe = Records::find($beFullId);
    $expectedCats = [$country, $funding, $bachelor, $eng];
    sort($expectedCats);
    check($editResp[0] === 303 && $updatedBe['image_path'] === $beImagePath && $updatedBe['category_ids'] === $expectedCats, 'edit title keeps image and categories');

    Scholarships::save(null, [
        'title' => 'منحة بلجيكا للماجستير',
        'description' => 'وصف جزئي',
        'status' => 'published',
        'expiry_mode' => 'manual',
        'category_ids' => [$country, $partialFunding],
    ]);
    $bePartialId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();

    Scholarships::save(null, [
        'title' => 'منحة ألمانيا للتفوق',
        'description' => 'وصف ألمانيا',
        'status' => 'published',
        'expiry_mode' => 'manual',
        'application_url' => 'https://example.org/de-apply',
        'announcement_url' => 'https://example.org/de-news',
        'category_ids' => [$bachelor],
    ]);
    $deId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();

    $beOnlyHtml = request("scholarships&country=$country&q=" . rawurlencode('بلجيك'))[1];
    check(str_contains($beOnlyHtml, 'منحة الحكومة البلجيكية المعدلة') && str_contains($beOnlyHtml, 'منحة بلجيكا للماجستير') && str_contains($beOnlyHtml, $imageUrl) && str_contains($beOnlyHtml, 'بلجيكا · بكالوريوس'), 'belgium filter shows both and renders card image and country-degree');

    $beFullOnlyHtml = request("scholarships&country=$country&funding=$funding&q=" . rawurlencode('بلجيك'))[1];
    check(str_contains($beFullOnlyHtml, 'منحة الحكومة البلجيكية المعدلة') && !str_contains($beFullOnlyHtml, 'منحة بلجيكا للماجستير'), 'combined country and full funding excludes partial funding');

    $arNormHtml = request('scholarships&q=' . rawurlencode('المانيا'))[1];
    check(str_contains($arNormHtml, 'منحة ألمانيا للتفوق'), 'normalized Arabic search matches hamza');

    $d1 = request("scholarship&id=$beFullId")[1];
    $d0 = request("scholarship&id=$bePartialId")[1];
    $d2 = request("scholarship&id=$deId")[1];
    check(str_contains($d1, 'قدّم الآن') && !str_contains($d1, 'الإعلان الرسمي')
        && !str_contains($d0, 'قدّم الآن') && !str_contains($d0, 'الإعلان الرسمي') && str_contains($d0, 'وصف جزئي')
        && str_contains($d2, 'قدّم الآن') && str_contains($d2, 'الإعلان الرسمي'), 'detail buttons visibility for 0, 1, and 2 links');

    // اختبار كتابة تصنيفات جديدة وإعادة استخدام تصنيف موجود من نموذج المنحة مباشرة
    $inlineCreate = request('scholarship-create', [
        'csrf' => token(request('scholarship-create')[1]),
        'title' => 'منحة هولندا للذكاء الاصطناعي',
        'description' => 'وصف هولندا',
        'expiry_mode' => 'manual',
        'submit_action' => 'publish',
        'new_categories_text[country]' => 'هولندا، بلجيكا',
        'new_categories_text[specialty]' => '* ذكاء اصطناعي * أمن سيبراني',
        'new_categories[degree][0]' => 'دبلوم عالي',
    ]);
    $nlId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    $nlHtml = request('scholarships&q=' . rawurlencode('هولندا'))[1];
    check($inlineCreate[0] === 303 && str_contains($nlHtml, 'هولندا') && str_contains($nlHtml, 'دبلوم عالي')
        && in_array('ذكاء اصطناعي', array_column(Categories::all(), 'name'), true)
        && in_array('أمن سيبراني', array_column(Categories::all(), 'name'), true), 'inline typed and chip categories create and link');

    // اختبار وسوم Open Graph وأزرار المشاركة وصفحة 404 المصممة وترتيب الأقرب للانتهاء
    check(str_contains($d1, 'property="og:title"') && str_contains($d1, 'property="og:image"')
        && str_contains($d1, 'مشاركة واتساب') && str_contains($d1, 'data-copy-link'), 'open graph tags and share buttons');
    [$errCode, $errBody] = request('scholarship&id=999999');
    check($errCode === 404 && str_contains($errBody, 'العودة إلى قائمة المنح'), 'styled 404 error page');

    Scholarships::save(null, ['title' => 'منحة ترتيب منتهية يدوية', 'description' => 'وصف', 'status' => 'published', 'expiry_mode' => 'manual', 'deadline' => '2025-01-01']);
    Scholarships::save(null, ['title' => 'منحة ترتيب بدون موعد', 'description' => 'وصف', 'status' => 'published', 'expiry_mode' => 'manual']);
    Scholarships::save(null, ['title' => 'منحة ترتيب قريبة الانتهاء', 'description' => 'وصف', 'status' => 'published', 'expiry_mode' => 'manual', 'deadline' => '2026-06-01']);
    $sorted = Listing::search('2026-05-01', 'ترتيب', [], 1);
    check(count($sorted) === 3
        && $sorted[0]['title'] === 'منحة ترتيب قريبة الانتهاء'
        && $sorted[1]['title'] === 'منحة ترتيب بدون موعد'
        && $sorted[2]['title'] === 'منحة ترتيب منتهية يدوية', 'sort by soonest deadline first and expired manual last');

    $about = require $root . '/config/about.php';
    check($about['whatsapp_phone'] === '+970597833506' && $about['instagram'] === 'https://www.instagram.com/al_manar.01/' && $about['whatsapp_channel'] === 'https://whatsapp.com/channel/0029VbBkPsfKwqSNWL8KVV32', 'owner contacts');

    // اختبارات المسارات النظيفة والأمان وتجهيز PWA
    [$homeCode, $homeBody] = request('/');
    [$aboutCode, $aboutBody] = request('/about');
    [$offCode, $offBody] = request('/offline');
    [$manCode, $manBody] = request('/manifest.webmanifest');
    [$swCode, $swBody] = request('/sw.js');
    check($homeCode === 200 && str_contains($homeBody, 'manifest.webmanifest') && str_contains($homeBody, 'apple-touch-icon')
        && $aboutCode === 200 && str_contains($aboutBody, 'وفاءً لروحيهما')
        && $offCode === 200 && str_contains($offBody, 'عدم الاتصال')
        && $manCode === 200 && str_contains($manBody, '"display": "standalone"')
        && $swCode === 200 && str_contains($swBody, 'almanar-pwa-v4'), 'clean public routes and PWA assets');

    foreach (['/index.php?page=login', '/index.php?page=dashboard', '/admin', '/admin.php', '/admin-entry.php', '/config/about.php', '/app/Core/bootstrap.php'] as $blocked) {
        [$blockedCode] = request($blocked);
        check($blockedCode === 404, 'blocked/hardened route ' . $blocked);
    }

    // 1) اختبار مفتاح LoginLimiter بطول 32 بايت وعدم القفل العالمي للمدير
    $ipA = '198.51.100.10';
    $ipB = '198.51.100.11';
    check(strlen(\App\Modules\Auth\LoginLimiter::bucketFor($ipA)) === 32, 'login limiter uses full 32-byte SHA-256 key');
    for ($i = 0; $i < 5; $i++) {
        check(\App\Modules\Auth\LoginLimiter::reserve($ipA), "login attempt $i allowed for ipA");
    }
    check(!\App\Modules\Auth\LoginLimiter::reserve($ipA), 'login rate-limited on 6th attempt for ipA');
    check(\App\Modules\Auth\LoginLimiter::reserve($ipB), 'other IP ipB not globally locked out');
    \App\Modules\Auth\LoginLimiter::clear($ipA);
    \App\Modules\Auth\LoginLimiter::clear($ipB);

    // 2) اختبار كشف IP وHTTPS مع البروكسي الموثوق فقط
    $_SERVER['REMOTE_ADDR'] = '203.0.113.99';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77';
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
    unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT']);
    putenv('ALMANAR_TRUSTED_PROXIES');
    check(almanar_client_ip() === '203.0.113.99' && !almanar_is_https(), 'untrusted proxy headers ignored');
    putenv('ALMANAR_TRUSTED_PROXIES=203.0.113.0/24');
    check(almanar_client_ip() === '198.51.100.77' && almanar_is_https(), 'trusted proxy CIDR honored');
    putenv('ALMANAR_TRUSTED_PROXIES');
    unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_FORWARDED_PROTO']);

    // 3) اختبار حدود البحث والترقيم وتقييد البحث المتكرر
    check(request('/scholarships?n=501')[0] === 400, 'reject pagination beyond max_search_page');
    check(request('/scholarships?q=' . rawurlencode(str_repeat('أ', 151)))[0] === 400, 'reject search query beyond 150 chars');
    $searchBucket = hash('sha256', 'search:127.0.0.1', true);
    $db->prepare('INSERT INTO search_limits (bucket, started, hits) VALUES (?, ?, 90) ON DUPLICATE KEY UPDATE started = VALUES(started), hits = 90')
        ->execute([$searchBucket, time()]);
    check(request('/scholarships?q=' . rawurlencode('بلجيكا'))[0] === 429, 'search rate limit returns 429 when exceeded');
    check(request('/')[0] === 200, 'cached landing remains available when search is rate limited');
    $db->exec('DELETE FROM search_limits');
    $db->prepare('DELETE FROM search_limits WHERE bucket = ?')->execute([$searchBucket]);

    // 4) اختبار تنقيح السجلات وتدويرها بدون المساس بسجل الإنتاج
    $sanitized = almanar_sanitize_log("password=Secret123!\ncsrf=deadbeef mysql:host=localhost;dbname=almanar");
    check(!str_contains($sanitized, 'Secret123') && !str_contains($sanitized, 'deadbeef') && !str_contains($sanitized, "\n")
        && str_contains($sanitized, '[REDACTED]'), 'log sanitizer strips secrets and newlines');
    $tempLog = $testDir . '/rot.log';
    file_put_contents($tempLog, str_repeat('x', 530000));
    almanar_rotate_log($tempLog);
    check(is_file($tempLog . '.1') && !is_file($tempLog), 'log rotation rotates oversized log cleanly');

    // 5) اختبار ترقية القاعدة من 001 إلى 002 عبر scripts/migrate.php وحساب غير root في الإنتاج
    $upgradeDb = 'almanar_upg_' . bin2hex(random_bytes(4));
    $control->exec("CREATE DATABASE `$upgradeDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $control->exec("USE `$upgradeDb`");
        $control->exec(
            'CREATE TABLE admin_account (id TINYINT UNSIGNED PRIMARY KEY, username VARCHAR(100) NOT NULL, password_hash VARCHAR(255) NOT NULL) ENGINE=InnoDB;
             CREATE TABLE categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_type ENUM(\'country\',\'degree\',\'specialty\',\'funding\') NOT NULL, name VARCHAR(150) NOT NULL) ENGINE=InnoDB;
             CREATE TABLE scholarships (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, description TEXT NOT NULL) ENGINE=InnoDB;'
        );
        $control->exec(file_get_contents($root . '/database/migrations/001_login_limits.sql'));
        $control->exec("INSERT INTO admin_account VALUES (1, 'owner', 'hash123')");
        $control->exec("INSERT INTO scholarships (title, description) VALUES ('منحة سابقة', 'وصف')");

        $migProc = proc_open([PHP_BINARY, $root . '/scripts/migrate.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $migPipes, $root, ['ALMANAR_DB_DATABASE' => $upgradeDb] + getenv());
        $migOut1 = stream_get_contents($migPipes[1]);
        fclose($migPipes[1]);
        fclose($migPipes[2]);
        $migExit1 = proc_close($migProc);

        $migProc2 = proc_open([PHP_BINARY, $root . '/scripts/migrate.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $migPipes2, $root, ['ALMANAR_DB_DATABASE' => $upgradeDb] + getenv());
        $migOut2 = stream_get_contents($migPipes2[1]);
        fclose($migPipes2[1]);
        fclose($migPipes2[2]);
        $migExit2 = proc_close($migProc2);

        $colType = $control->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$upgradeDb' AND TABLE_NAME = 'login_limits' AND COLUMN_NAME = 'bucket'")->fetchColumn();
        $catColType = $control->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$upgradeDb' AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'category_type'")->fetchColumn();
        $appliedVersions = $control->query("SELECT version FROM `$upgradeDb`.schema_migrations ORDER BY version")->fetchAll(PDO::FETCH_COLUMN);
        $seededGroups = $control->query("SELECT COUNT(*) FROM `$upgradeDb`.category_groups")->fetchColumn();
        check($migExit1 === 0 && $migExit2 === 0
            && str_contains($migOut1, 'APPLIED 002_security_and_limits')
            && str_contains($migOut1, 'APPLIED 003_dynamic_category_types')
            && str_contains($migOut2, '0 newly applied')
            && $colType === 'binary(32)'
            && strtolower((string) $catColType) === 'varchar(64)'
            && (int) $seededGroups === 4
            && $appliedVersions === ['001_login_limits', '002_security_and_limits', '003_dynamic_category_types', '004_category_visibility', '005_scholarship_requests']
            && $control->query("SELECT COUNT(*) FROM `$upgradeDb`.admin_account")->fetchColumn() == 1
            && $control->query("SELECT COUNT(*) FROM `$upgradeDb`.scholarships")->fetchColumn() == 1, 'idempotent migration upgrade 001 -> 003 preserves data');
    } finally {
        $control->exec("DROP DATABASE `$upgradeDb`");
    }

    // 6) اختبار رفض بيانات الإنتاج الضعيفة وفشل النسخ الاحتياطي الجزئي
    $prodCheck = proc_open([PHP_BINARY, '-r', "require '$root/app/Core/Database.php'; App\\Core\\Database::connection();"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $prodPipes, $root, ['ALMANAR_ENV' => 'production', 'ALMANAR_DB_USERNAME' => 'root', 'ALMANAR_DB_PASSWORD' => ''] + getenv());
    $prodOut = stream_get_contents($prodPipes[1]);
    $prodErr = stream_get_contents($prodPipes[2]);
    fclose($prodPipes[1]);
    fclose($prodPipes[2]);
    $prodExit = proc_close($prodCheck);
    check($prodExit !== 0 && str_contains($prodOut . $prodErr, 'Unsafe database credentials'), 'production DB guard rejects root or empty password');

    $badBackup = proc_open([PHP_BINARY, $root . '/scripts/backup.php', $testDir . '/nonexistent'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $badPipes);
    stream_get_contents($badPipes[1]);
    stream_get_contents($badPipes[2]);
    fclose($badPipes[1]);
    fclose($badPipes[2]);
    check(proc_close($badBackup) !== 0 && glob($testDir . '/nonexistent*.sql*') === [], 'backup rejects invalid target without partial artifact');

    // 7) اختبارات التنقل التلقائي للإدارة (دخول الإدارة <-> لوحة التحكم) وأمان تسجيل الدخول
    $guestClient = curl_init("http://127.0.0.1:$port/");
    curl_setopt_array($guestClient, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $guestHome = (string) curl_exec($guestClient);
    check(str_contains($guestHome, '/manage/login') && str_contains($guestHome, 'دخول الإدارة') && !str_contains($guestHome, 'لوحة التحكم'), 'guest header shows login link and not dashboard');

    curl_setopt_array($guestClient, [CURLOPT_URL => "http://127.0.0.1:$port/manage/login", CURLOPT_HEADER => true]);
    $loginHdrRaw = (string) curl_exec($guestClient);
    check(stripos($loginHdrRaw, 'X-Robots-Tag: noindex, nofollow') !== false && stripos($loginHdrRaw, 'Cache-Control: no-store') !== false, 'login route sets noindex and no-store');

    check(!\App\Modules\Auth\Auth::login('tester', str_repeat('x', 73)) && \App\Modules\Auth\Auth::lastFailure() === 'invalid_credentials', 'login rejects oversized >72-byte password cleanly');
    \App\Modules\Auth\LoginLimiter::clear('127.0.0.1');

    // العميل المصادق (من خطوات المحرر السابقة) يرى «لوحة التحكم» في الهيدر العام وشريط التنقل في الإدارة
    [$authHomeCode, $authHomeBody] = request('/');
    [$authDashCode, $authDashBody] = request('dashboard');
    [$authCreateCode, $authCreateBody] = request('scholarship-create');
    check($authHomeCode === 200 && str_contains($authHomeBody, '/manage/dashboard') && str_contains($authHomeBody, 'لوحة التحكم') && !str_contains($authHomeBody, 'دخول الإدارة')
        && $authDashCode === 200 && str_contains($authDashBody, 'admin-navbar') && str_contains($authDashBody, '/manage/logout')
        && $authCreateCode === 200 && str_contains($authCreateBody, 'admin-navbar') && str_contains($authCreateBody, 'معاينة'), 'authenticated admin sees dashboard nav in public header and admin navbar');

    [, $detailBadN] = request("/scholarship/$deId?n=99999");
    check(!str_contains($detailBadN, 'n=99999'), 'detail back-link ignores out-of-range page param');

    // 8) السليكتور العام يعرض فقط تصنيفات المنح المنشورة والنشطة بدون حقل البحث الكتابي
    Categories::create('country', 'قطر غير المستخدمة');
    $sweden = Categories::resolveOrCreate('country', 'السويد مسودة');
    $norway = Categories::resolveOrCreate('country', 'النرويج منتهية');
    $turkey = Categories::resolveOrCreate('country', 'تركيا نشطة');

    Scholarships::save(null, [
        'title' => 'منحة السويد مسودة',
        'description' => 'مسودة',
        'status' => 'draft',
        'expiry_mode' => 'manual',
        'category_ids' => [$sweden],
    ]);
    Scholarships::save(null, [
        'title' => 'منحة النرويج منتهية تلقائيًا',
        'description' => 'منتهية',
        'status' => 'published',
        'expiry_mode' => 'automatic',
        'deadline' => '2020-01-01',
        'category_ids' => [$norway],
    ]);
    Scholarships::save(null, [
        'title' => 'منحة تركيا النشطة',
        'description' => 'تركيا متاحة',
        'status' => 'published',
        'expiry_mode' => 'manual',
        'category_ids' => [$turkey],
    ]);
    $turkeyId = (int) $db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();

    $testToday = (new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))->format('Y-m-d');
    $activeCountries = array_column(
        array_filter(Categories::activeForPublic($testToday), static fn(array $c): bool => $c['category_type'] === 'country'),
        'name'
    );
    [, $publicSelectorsHtml] = request('/');
    check(
        str_contains($publicSelectorsHtml, 'name="q"')
        && in_array('تركيا نشطة', $activeCountries, true)
        && !in_array('قطر غير المستخدمة', $activeCountries, true)
        && !in_array('السويد مسودة', $activeCountries, true)
        && !in_array('النرويج منتهية', $activeCountries, true)
        && str_contains($publicSelectorsHtml, 'تركيا نشطة')
        && !str_contains($publicSelectorsHtml, 'قطر غير المستخدمة')
        && !str_contains($publicSelectorsHtml, 'السويد مسودة')
        && !str_contains($publicSelectorsHtml, 'النرويج منتهية'),
        'public selectors show active published categories with title search input'
    );

    Scholarships::save($turkeyId, [
        'title' => 'منحة تركيا النشطة',
        'description' => 'مؤرشفة الآن',
        'status' => 'archived',
        'expiry_mode' => 'manual',
        'category_ids' => [$turkey],
    ]);
    [, $afterArchiveHtml] = request('/');
    check(!str_contains($afterArchiveHtml, 'تركيا نشطة'), 'archived or expired category disappears from public selector');

    // 9) إضافة تصنيف رئيسي جديد ديناميكيًا مع خياراته وظهوره في الفلاتر والتفاصيل
    $dynCreate = request('scholarship-create', [
        'csrf' => token(request('scholarship-create')[1]),
        'title' => 'منحة بمميزات إضافية',
        'description' => 'وصف المميزات الإضافية',
        'expiry_mode' => 'manual',
        'submit_action' => 'publish',
        'new_groups[newgrp_1]' => 'مميزات إضافية',
        'new_categories_text[newgrp_1]' => 'سكن مجاني، تأمين صحي',
    ]);
    $dynId = (int) $db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    $allTypes = Categories::types();
    $benefitsSlug = array_search('مميزات إضافية', $allTypes, true);
    $freeHousingId = $benefitsSlug !== false
        ? (int) $db->query("SELECT id FROM categories WHERE category_type = " . $db->quote((string) $benefitsSlug) . " AND name = 'سكن مجاني'")->fetchColumn()
        : 0;
    [, $dynHomeHtml] = request('/');
    [, $dynFilteredHtml] = request("/?$benefitsSlug=$freeHousingId");
    [, $dynDetailHtml] = request("/scholarship/$dynId");
    check(
        $dynCreate[0] === 303
        && is_string($benefitsSlug) && $benefitsSlug !== ''
        && $freeHousingId > 0
        && str_contains($dynHomeHtml, 'مميزات إضافية')
        && str_contains($dynHomeHtml, 'سكن مجاني')
        && str_contains($dynFilteredHtml, 'منحة بمميزات إضافية')
        && str_contains($dynDetailHtml, 'مميزات إضافية')
        && str_contains($dynDetailHtml, 'سكن مجاني')
        && str_contains($dynDetailHtml, 'تأمين صحي'),
        'admin can create dynamic custom category groups and filter by them publicly'
    );

    Scholarships::save($dynId, [
        'title' => 'منحة بمميزات إضافية',
        'description' => 'مؤرشفة',
        'status' => 'archived',
        'expiry_mode' => 'manual',
        'category_ids' => [$freeHousingId],
    ]);
    [, $afterDynArchiveHtml] = request('/');
    check(!str_contains($afterDynArchiveHtml, 'مميزات إضافية'), 'custom category group hides from public selectors when no active scholarship uses it');

    /* ── renameGroup: custom group label can be changed ───────────────── */
    $dynGroupSlug = '';
    foreach (CategoryRepository::types() as $slug => $lbl) {
        if ($lbl === 'مميزات إضافية') { $dynGroupSlug = $slug; break; }
    }
    check($dynGroupSlug !== '', 'dynamic group slug found in types()');
    CategoryRepository::renameGroup($dynGroupSlug, 'مزايا إضافية');
    $renamedTypes = CategoryRepository::types();
    check(
        isset($renamedTypes[$dynGroupSlug]) && $renamedTypes[$dynGroupSlug] === 'مزايا إضافية',
        'renameGroup updates the group label in category_groups'
    );

    /* ── renameGroup: built-in group label can be changed ─────────────── */
    CategoryRepository::renameGroup('country', 'بلد الدراسة');
    $afterRenameBuiltIn = CategoryRepository::types();
    check(
        isset($afterRenameBuiltIn['country']) && $afterRenameBuiltIn['country'] === 'بلد الدراسة',
        'renameGroup works on built-in groups too'
    );
    CategoryRepository::renameGroup('country', 'الدولة'); // restore

    /* ── deleteGroup: cannot delete built-in groups ───────────────────── */
    $deleteBuiltInErr = '';
    try {
        CategoryRepository::deleteGroup('country');
    } catch (PDOException $e) {
        $deleteBuiltInErr = 'مرتبط';
    }
    check(str_contains($deleteBuiltInErr, 'مرتبط'), 'deleteGroup rejects linked built-in group');

    /* ── deleteGroup: cannot delete group with linked scholarships ─────── */
    // $freeHousingId is still linked (scholarship archived but categories row still exists via scholarship_categories).
    // We need an active scholarship for this. Create one.
    $linkedSchId = Scholarships::save(null, [
        'title'       => 'منحة مرتبطة بتصنيف مخصص',
        'description' => 'اختبار حذف مجموعة مرتبطة',
        'status'      => 'published',
        'expiry_mode' => 'manual',
        'category_ids' => [$freeHousingId],
    ]);
    $deleteLinkedErr = '';
    try {
        CategoryRepository::deleteGroup($dynGroupSlug);
    } catch (PDOException $e) {
        $deleteLinkedErr = 'مرتبط';
    }
    check(str_contains($deleteLinkedErr, 'مرتبط'), 'deleteGroup rejects slug whose items are linked to scholarships');

    // Unlink then delete
    Scholarships::save($linkedSchId, [
        'title'       => 'منحة مرتبطة بتصنيف مخصص',
        'description' => 'اختبار حذف مجموعة مرتبطة',
        'status'      => 'archived',
        'expiry_mode' => 'manual',
        'category_ids' => [],
    ]);
    // Also unlink from the previously-archived scholarship
    Scholarships::save($dynId, [
        'title'       => 'منحة بمزايا إضافية',
        'description' => 'مؤرشفة',
        'status'      => 'archived',
        'expiry_mode' => 'manual',
        'category_ids' => [],
    ]);
    // Safety: direct SQL wipe of any remaining links for this group's items
    Database::connection()->prepare(
        'DELETE sc FROM scholarship_categories sc
         JOIN categories c ON c.id = sc.category_id
         WHERE c.category_type = ?'
    )->execute([$dynGroupSlug]);
    CategoryRepository::deleteGroup($dynGroupSlug);
    $afterDelete = CategoryRepository::types();
    check(!isset($afterDelete[$dynGroupSlug]), 'deleteGroup removes group and items from DB');

    /* ── CategoryController JSON responses ───────────────────────────── */
    $ctrlRenameOk = CategoryController::handle([
        'action' => 'rename_group',
        'slug'   => 'degree',
        'name'   => 'الدرجة العلمية',
    ]);
    check(str_starts_with($ctrlRenameOk, 'تم'), 'CategoryController rename_group returns success message');
    CategoryRepository::renameGroup('degree', 'الدرجة الدراسية'); // restore

    $ctrlDeleteBuiltInMsg = CategoryController::handle([
        'action' => 'delete_group',
        'slug'   => 'funding',
        'name'   => '',
    ]);
    check(str_contains($ctrlDeleteBuiltInMsg, 'مرتبط'), 'CategoryController delete_group rejects linked group via controller');

    // Test delete_category with a fresh unlinked item
    $tmpCatId = null;
    CategoryRepository::create('specialty', 'تصنيف اختبار مؤقت للحذف');
    $allCats = CategoryRepository::all();
    foreach ($allCats as $c) {
        if ($c['name'] === 'تصنيف اختبار مؤقت للحذف') { $tmpCatId = (int) $c['id']; break; }
    }
    $ctrlDeleteCategoryOk = CategoryController::handle([
        'action' => 'delete_category',
        'id'     => (string) $tmpCatId,
        'name'   => '',
    ]);
    check(str_starts_with($ctrlDeleteCategoryOk, 'تم'), 'CategoryController delete_category returns success for unlinked item');

    Categories::create('country', 'دولة اختبار الإخفاء');
    $hiddenCategory = (int) $db->lastInsertId();
    Scholarships::save(null, [
        'title' => 'منحة اختبار الظهور',
        'description' => 'وصف',
        'status' => 'published',
        'expiry_mode' => 'manual',
        'category_ids' => [$hiddenCategory],
    ]);
    $visibilityScholarship = (int) $db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    Categories::setVisibility('category', (string) $hiddenCategory, true);
    check(!in_array($hiddenCategory, array_map('intval', array_column(Categories::activeForPublic('2026-01-10'), 'id')), true)
        && Listing::findVisible($visibilityScholarship, '2026-01-10')['categories'] === [], 'hidden category excluded from public views');
    Categories::setVisibility('category', (string) $hiddenCategory, false);
    Categories::setVisibility('group', 'country', true);
    check(!isset(Categories::types(true)['country'])
        && Listing::findVisible($visibilityScholarship, '2026-01-10')['categories'] === [], 'hidden group excluded from public views');
    Categories::setVisibility('group', 'country', false);
    check(count(Listing::findVisible($visibilityScholarship, '2026-01-10')['categories']) === 1, 'restored category appears');

    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))->format('Y-m-d');
    $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    $db->prepare("UPDATE scholarships SET expiry_mode='automatic', deadline=? WHERE id=?")->execute([$yesterday, $visibilityScholarship]);
    Records::archiveExpired($today);
    check(Records::find($visibilityScholarship)['status'] === 'archived', 'expired automatic scholarship archived');
    check(Records::archiveExpired($today) === 0, 'automatic archiving is repeatable');
    Scholarships::save($visibilityScholarship, [
        'title' => 'منحة اختبار الظهور', 'description' => 'وصف', 'status' => 'published',
        'expiry_mode' => 'manual', 'category_ids' => [$hiddenCategory],
    ]);
    check(Listing::findVisible($visibilityScholarship, $today) !== null, 'archived scholarship can be republished');

    [$loginCode, $loginPage] = request('login');
    if ($loginCode === 200) {
        $credentials['csrf'] = token($loginPage);
        request('login', $credentials);
    }
    [, $editorPage] = request('scholarship-create');
    $categoryToken = token($editorPage);
    [$apiCode, $apiBody] = request('/manage/?page=category-manage', [
        'csrf' => $categoryToken, 'action' => 'hide_category', 'id' => (string) $hiddenCategory,
    ]);
    $apiResult = json_decode($apiBody, true);
    check($apiCode === 200 && ($apiResult['ok'] ?? false), 'authenticated category management endpoint');
    check(request('/manage/?page=category-manage', ['action' => 'show_category', 'id' => (string) $hiddenCategory])[0] === 403,
        'category management requires CSRF');
    check(str_contains($editorPage, 'data-visibility-group="country"')
        && str_contains($editorPage, 'data-rename-category-id='), 'editor exposes category and group controls');
    foreach ([
        ['action'=>'rename_category', 'id'=>(string)$hiddenCategory, 'name'=>'دولة معدّلة'],
        ['action'=>'show_category', 'id'=>(string)$hiddenCategory],
        ['action'=>'hide_group', 'slug'=>'country'],
        ['action'=>'show_group', 'slug'=>'country'],
        ['action'=>'rename_group', 'slug'=>'country', 'name'=>'الدولة المعدّلة'],
    ] as $action) {
        [$apiCode, $apiBody] = request('/manage/?page=category-manage', $action + ['csrf'=>$categoryToken]);
        check($apiCode === 200 && (json_decode($apiBody, true)['ok'] ?? false), 'category endpoint ' . $action['action']);
    }
    check(in_array('دولة معدّلة', array_column(Categories::all(), 'name'), true)
        && Categories::types()['country'] === 'الدولة المعدّلة', 'category and group names persisted');

    $requestKey = bin2hex(random_bytes(16));
    $idempotentForm = [
        'title'=>'منحة طلب متكرر', 'description'=>'اختبار تكرار الطلب', 'status'=>'draft',
        'expiry_mode'=>'manual', 'request_key'=>$requestKey,
    ];
    Scholarships::save(null, $idempotentForm);
    Scholarships::save(null, $idempotentForm);
    $query = $db->prepare('SELECT COUNT(*) FROM scholarships WHERE title=?');
    $query->execute([$idempotentForm['title']]);
    check((int)$query->fetchColumn() === 1, 'repeated create request creates one scholarship');

    [$createCode, $createPage] = request('scholarship-create');
    preg_match('/name="request_key" value="([a-f0-9]{32})"/', $createPage, $requestMatch);
    check($createCode === 200 && isset($requestMatch[1]), 'create form has retry key');
    $httpForm = [
        'csrf'=>token($createPage), 'request_key'=>$requestMatch[1], 'title'=>'طلب HTTP متكرر',
        'description'=>'وصف', 'status'=>'draft', 'expiry_mode'=>'manual',
    ];
    check(request('scholarship-create', $httpForm)[0] === 303 && request('scholarship-create', $httpForm)[0] === 303,
        'repeated HTTP create accepted');
    $query->execute([$httpForm['title']]);
    check((int)$query->fetchColumn() === 1, 'repeated HTTP create produces one record');

    [$accountCode, $accountPage] = request('account');
    check($accountCode === 200 && str_contains($accountPage, 'إعدادات الحساب'), 'account settings available to admin');
    $accountCsrf = token($accountPage);
    $change = ['csrf'=>$accountCsrf, 'username'=>'new_admin', 'current_password'=>'wrong',
        'new_password'=>'new-test-password-234', 'confirm_password'=>'new-test-password-234'];
    check(request('account', $change)[0] === 200 && !App\Modules\Auth\AuthRepository::find('new_admin'),
        'wrong current password rejects credential change');
    $change['current_password'] = $password;
    $change['confirm_password'] = 'wrong';
    check(request('account', $change)[0] === 200 && !App\Modules\Auth\AuthRepository::find('new_admin'),
        'mismatched password rejects credential change');
    $change['confirm_password'] = $change['new_password'];
    check(request('account', $change)[0] === 303, 'change username and password');
    [, $newAccountPage] = request('account');
    $newCsrf = token($newAccountPage);
    check(str_contains($newAccountPage, 'new_admin'), 'new username displayed');
    check(request('logout', ['csrf'=>$newCsrf])[0] === 303, 'logout after credential change');
    [, $newLoginPage] = request('login');
    check(request('login', ['csrf'=>token($newLoginPage),'username'=>'new_admin','password'=>'new-test-password-234'])[0] === 303,
        'new credentials log in');

    $swiss = Categories::resolveOrCreate('country', 'سويسرا');
    $uppsala = ['title'=>'منحة جامعة أوبسالا في السويد', 'description'=>'اختبار البلد',
        'status'=>'published', 'expiry_mode'=>'manual', 'category_ids'=>[$swiss]];
    Scholarships::save(null, $uppsala);
    $uppsalaId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    Scholarships::save(null, array_replace($uppsala, ['title'=>'منحة جامعة سويسرية']));
    $otherId = (int)$db->query('SELECT MAX(id) FROM scholarships')->fetchColumn();
    Categories::setVisibility('group', 'specialty', true);
    Categories::create('specialty', 'تخصص جديد غير مرتبط بمنحة');
    $db->exec("DELETE FROM schema_migrations WHERE version='public_specialties_uppsala_20261205'");
    check(request('dashboard')[0] === 200 && request('dashboard')[0] === 200, 'catalog update can be revisited');
    $db->exec("INSERT INTO categories (category_type,name) VALUES ('specialty','* العلوم البيئية * علم الأحياء * إدارة الموارد المائية')");
    $packedId = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO scholarship_categories (scholarship_id, category_id) VALUES (?,?)')->execute([$uppsalaId, $packedId]);
    $db->exec("DELETE FROM schema_migrations WHERE version='split_specialties_20261206'");
    check(request('dashboard')[0] === 200 && request('dashboard')[0] === 200, 'split existing specialty list once');
    foreach (['العلوم البيئية','علم الأحياء','إدارة الموارد المائية'] as $part) {
        $partId = (int) $db->query("SELECT id FROM categories WHERE category_type='specialty' AND name=".$db->quote($part))->fetchColumn();
        check($partId > 0 && array_column(Listing::search($testToday,'أوبسالا',['specialty'=>$partId],1),'id') == [$uppsalaId], 'search with each migrated specialty');
    }
    check(!$db->query("SELECT id FROM categories WHERE id=$packedId")->fetchColumn(), 'combined specialty removed');
    $countryLinks = Listing::cardCategories([$uppsalaId, $otherId]);
    check($countryLinks[$uppsalaId]['country'] === ['السويد'] && $countryLinks[$otherId]['country'] === ['سويسرا'],
        'correct only Uppsala country links');
    check(str_contains(request('/')[1], 'تخصص جديد غير مرتبط بمنحة'), 'admin specialty visible before first assignment');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL ' . get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine() . ($error instanceof RuntimeException && !$error instanceof PDOException ? ' '.$error->getMessage() : '') . "\n");
    $result = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    foreach (array_merge([$tmp,$tmp.'.log'],array_map(fn($p)=>$root.'/'.$p,$generatedImages)) as $path) {
        if (is_file($path)) { unlink($path); }
    }
    foreach (glob($testDir."/*") as $file) { unlink($file); }
    rmdir($testDir);
    $control->exec("DROP DATABASE $name");
}
exit($result);
