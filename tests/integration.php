<?php
/**
 * Integration test: boots the app on SQLite with the PHP built-in server
 * and drives the real HTTP flows (public catalogue + search, auth/roles,
 * recruiter offers, candidate profile/CV/application, status management,
 * admin categories/tags/offers). Run: php tests/integration.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;
$checks = 0;
function check(string $label, bool $ok, string $extra = ''): void
{
    global $failures, $checks;
    $checks++;
    echo ($ok ? "  ok  " : "FAIL  ") . $label . ($ok || $extra === '' ? '' : " — $extra") . PHP_EOL;
    if (!$ok) $failures++;
}

// --- throwaway SQLite database with the same shape as sql/ddl.sql ---
$dbFile = tempnam(sys_get_temp_dir(), 'talent_test_') . '.db';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("PRAGMA foreign_keys = ON");
$pdo->exec("CREATE TABLE roles (name VARCHAR(50) PRIMARY KEY)");
$pdo->exec("CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(50) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL,
    headline VARCHAR(150), skills VARCHAR(500), salary_expectation DECIMAL(10,2),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    role_name VARCHAR(50) NOT NULL REFERENCES roles(name))");
$pdo->exec("CREATE TABLE recruiters (
    id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    company_name VARCHAR(150) NOT NULL)");
$pdo->exec("CREATE TABLE categories (name VARCHAR(100) PRIMARY KEY, description VARCHAR(255))");
$pdo->exec("CREATE TABLE tags (name VARCHAR(100) PRIMARY KEY)");
$pdo->exec("CREATE TABLE job_offers (
    id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL, salary DECIMAL(10,2),
    is_archived BOOLEAN DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    category_name VARCHAR(100) NOT NULL REFERENCES categories(name) ON UPDATE CASCADE,
    recruiter_id INTEGER NOT NULL REFERENCES recruiters(id) ON DELETE CASCADE)");
$pdo->exec("CREATE TABLE cvs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER REFERENCES users(id),
    path VARCHAR(500), filename VARCHAR(255),
    uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE applications (
    id INTEGER PRIMARY KEY AUTOINCREMENT, cv_id INTEGER REFERENCES cvs(id),
    cover_letter TEXT, status VARCHAR(20) DEFAULT 'pending',
    user_id INTEGER NOT NULL REFERENCES users(id),
    job_offer_id INTEGER NOT NULL REFERENCES job_offers(id),
    applied_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(user_id, job_offer_id))");
$pdo->exec("CREATE TABLE job_offer_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tag_name VARCHAR(100) NOT NULL REFERENCES tags(name) ON UPDATE CASCADE ON DELETE CASCADE,
    job_offer_id INTEGER NOT NULL REFERENCES job_offers(id) ON DELETE CASCADE,
    UNIQUE(job_offer_id, tag_name))");
$pdo->exec("INSERT INTO roles VALUES ('admin'),('recruiter'),('candidate')");
$pdo->exec("INSERT INTO categories VALUES ('Software Development','dev'),('Marketing','mkt')");
$pdo->exec("INSERT INTO tags VALUES ('PHP'),('Laravel'),('React'),('Remote')");
$stmt = $pdo->prepare("INSERT INTO users (name,email,password,role_name) VALUES (?,?,?,?)");
$stmt->execute(['Admin User', 'admin@talenthub.com', password_hash('pass', PASSWORD_DEFAULT), 'admin']);
$pdo = null;

// --- start server ---
$port = 18600 + random_int(0, 400);
$env = array_merge(getenv(), ['DB_DSN' => 'sqlite:' . $dbFile]);
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root . '/public', $root . '/public/index.php'],
    [['pipe', 'r'], ['file', '/tmp/talent_test_server.log', 'a'], ['file', '/tmp/talent_test_server.log', 'a']],
    $pipes, $root, $env
);
$cvFilesBefore = glob($root . '/storage/cvs/*/*') ?: [];
register_shutdown_function(function () use ($server, $dbFile, $root, $cvFilesBefore) {
    proc_terminate($server);
    @unlink($dbFile);
    // Remove CV files uploaded by this test run.
    foreach (glob($root . '/storage/cvs/*/*') ?: [] as $file) {
        if (!in_array($file, $cvFilesBefore, true)) @unlink($file);
    }
});
$base = "http://127.0.0.1:$port";
for ($i = 0; $i < 50; $i++) {
    if (@file_get_contents($base . '/jobs') !== false) break;
    usleep(100_000);
}

class Client
{
    private string $jar;
    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'cookies_');
    }
    public function request(string $method, string $path, array $data = []): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($method === 'POST') {
            $hasFile = (bool) array_filter($data, fn($v) => $v instanceof CURLFile);
            if ($hasFile) {
                $fields = [];
                foreach ($data as $k => $v) {
                    if (is_array($v)) {
                        foreach ($v as $item) $fields[$k . '[]'] = $item;
                    } else {
                        $fields[$k] = $v;
                    }
                }
                curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            }
        }
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $split = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return ['status' => $status, 'headers' => substr($raw, 0, $split),
                'body' => substr($raw, $split)];
    }
    public function csrf(string $path): string
    {
        $r = $this->request('GET', $path);
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $r['body'], $m);
        return $m[1] ?? '';
    }
    public function post(string $formPath, string $path, array $data): array
    {
        return $this->request('POST', $path, ['_csrf' => $this->csrf($formPath)] + $data);
    }
}
function redirectTo(array $r, string $path): bool
{
    return $r['status'] >= 300 && $r['status'] < 400
        && str_contains($r['headers'], "Location: $path");
}
function register(Client $c, array $data): array
{
    return $c->post('/register', '/register', $data);
}
function login(Client $c, string $email, string $password): array
{
    return $c->post('/login', '/login', ['email' => $email, 'password' => $password]);
}

// --- recruiter registers (company required), logs in, publishes an offer ---
$rec = new Client($base);
$r = register($rec, ['name' => 'Rita', 'email' => 'rita@acme.dev', 'password' => 'secret1', 'role' => 'recruiter']);
$r = $rec->request('GET', '/register');
check('recruiter without company rejected', str_contains($r['body'], 'Company name is required'));

$r = register($rec, ['name' => 'Rita Recruiter', 'email' => 'rita@acme.dev', 'password' => 'secret1', 'role' => 'recruiter', 'company_name' => 'Acme']);
check('recruiter registration', redirectTo($r, '/login'));
$r = login($rec, 'rita@acme.dev', 'secret1');
check('recruiter login (hashed password verifies)', redirectTo($r, '/recruiter/dashboard'));

$r = $rec->request('POST', '/recruiter/jobs', ['title' => 'No CSRF job offer', 'description' => str_repeat('x', 30), 'category_name' => 'Software Development']);
check('POST without CSRF is 403', $r['status'] === 403);

$r = $rec->post('/recruiter/jobs/create', '/recruiter/jobs', [
    'title' => 'Senior PHP Developer',
    'description' => 'Build our recruitment platform with PHP and Laravel.',
    'salary' => '65000', 'category_name' => 'Software Development',
    'tags' => ['PHP', 'Laravel', 'NoSuchTag'],
]);
check('offer created', redirectTo($r, '/recruiter/jobs'));
$r = $rec->request('GET', '/recruiter/jobs');
check('offer listed for recruiter with flash',
    str_contains($r['body'], 'Senior PHP Developer') && str_contains($r['body'], 'Job created'));
preg_match('#/recruiter/jobs/(\d+)/applications#', $r['body'], $m);
$jobId = (int) ($m[1] ?? 0);
check('offer id found', $jobId > 0);

// second offer for search/filter checks
$rec->post('/recruiter/jobs/create', '/recruiter/jobs', [
    'title' => 'Marketing Manager',
    'description' => 'Lead marketing campaigns and content strategy.',
    'salary' => '', 'category_name' => 'Marketing', 'tags' => ['Remote'],
]);

// --- public catalogue + search/filters (guest) ---
$guest = new Client($base);
$r = $guest->request('GET', '/jobs');
check('guest sees catalogue', $r['status'] === 200
    && str_contains($r['body'], 'Senior PHP Developer')
    && str_contains($r['body'], 'Marketing Manager'));
$r = $guest->request('GET', '/jobs?q=Laravel');
check('keyword search filters', str_contains($r['body'], 'Senior PHP Developer')
    && !str_contains($r['body'], 'Marketing Manager'));
$r = $guest->request('GET', '/jobs?category=Marketing');
check('category filter', str_contains($r['body'], 'Marketing Manager')
    && !str_contains($r['body'], 'Senior PHP Developer'));
$r = $guest->request('GET', '/jobs?tags%5B%5D=PHP');
check('tag filter', str_contains($r['body'], 'Senior PHP Developer')
    && !str_contains($r['body'], 'Marketing Manager'));
$r = $guest->request('GET', '/jobs?format=json&q=PHP');
$json = json_decode($r['body'], true);
check('AJAX JSON search', is_array($json) && count($json) === 1
    && $json[0]['company'] === 'Acme' && in_array('PHP', $json[0]['tags'], true), $r['body']);
$r = $guest->request('GET', "/jobs/$jobId");
check('job detail for guest invites login', str_contains($r['body'], 'Login to apply'));
check('guest blocked from candidate area',
    redirectTo($guest->request('GET', '/candidate/dashboard'), '/login'));

// --- candidate: profile, CV upload, application ---
$cand = new Client($base);
register($cand, ['name' => 'Jane Doe', 'email' => 'jane@test.dev', 'password' => 'secret1', 'role' => 'candidate']);
$r = login($cand, 'jane@test.dev', 'secret1');
check('candidate login', redirectTo($r, '/candidate/dashboard'));
check('candidate blocked from admin', $cand->request('GET', '/admin/dashboard')['status'] === 403);
check('candidate blocked from recruiter area', $cand->request('GET', '/recruiter/jobs')['status'] === 403);

$r = $cand->post('/profile', '/profile', [
    'name' => 'Jane Doe', 'email' => 'jane@test.dev',
    'headline' => 'PHP developer', 'skills' => 'PHP, Laravel',
    'salary_expectation' => '60000',
]);
$r = $cand->request('GET', '/candidate/dashboard');
check('recommended job from skills/salary', str_contains($r['body'], 'Recommended for you')
    && str_contains($r['body'], 'Senior PHP Developer'));

$pdf = tempnam(sys_get_temp_dir(), 'cv_') . '.pdf';
file_put_contents($pdf, "%PDF-1.4\n% Jane Doe CV test content\n%%EOF\n");
$r = $cand->post('/profile', '/profile/cv', [
    'cv' => new CURLFile($pdf, 'application/pdf', 'jane-cv.pdf'),
]);
$r = $cand->request('GET', '/profile');
check('profile CV uploaded', str_contains($r['body'], 'CV uploaded')
    && str_contains($r['body'], 'jane-cv.pdf'));

$bad = tempnam(sys_get_temp_dir(), 'cv_') . '.pdf';
file_put_contents($bad, "not a pdf at all");
$cand->post('/profile', '/profile/cv', ['cv' => new CURLFile($bad, 'application/pdf', 'fake.pdf')]);
$r = $cand->request('GET', '/profile');
check('fake PDF rejected by mime check', str_contains($r['body'], 'PDF or Word'));

$r = $cand->post("/jobs/$jobId/apply", "/jobs/$jobId/apply", [
    'cover_letter' => 'too short',
]);
$r = $cand->request('GET', "/jobs/$jobId/apply");
check('short cover letter rejected', str_contains($r['body'], 'at least 50 characters'));

$r = $cand->post("/jobs/$jobId/apply", "/jobs/$jobId/apply", [
    'cover_letter' => 'I have five years of PHP and Laravel experience and I would love to join Acme.',
]);
check('application with profile CV submitted', redirectTo($r, '/candidate/applications'));
$r = $cand->request('GET', '/candidate/applications');
check('application pending in candidate list',
    str_contains($r['body'], 'Senior PHP Developer') && str_contains($r['body'], 'pending'));
preg_match('#/candidate/applications/(\d+)/withdraw#', $r['body'], $m);
$appId = (int) ($m[1] ?? 0);
check('application id found', $appId > 0);

$r = $cand->request('GET', "/jobs/$jobId");
check('duplicate application prevented in UI', str_contains($r['body'], 'already applied'));

// --- recruiter reviews, downloads CV, accepts ---
$r = $rec->request('GET', '/recruiter/applications');
check('recruiter sees application', str_contains($r['body'], 'Jane Doe')
    && str_contains($r['body'], 'PHP, Laravel'));
$r = $rec->request('GET', "/recruiter/applications/$appId");
check('application detail with cover letter', str_contains($r['body'], 'five years of PHP'));
$r = $rec->request('GET', "/applications/$appId/cv");
check('recruiter downloads CV', $r['status'] === 200
    && str_contains($r['body'], 'Jane Doe CV test content'));

// another recruiter must not touch it
$other = new Client($base);
register($other, ['name' => 'Omar', 'email' => 'omar@other.dev', 'password' => 'secret1', 'role' => 'recruiter', 'company_name' => 'OtherCo']);
login($other, 'omar@other.dev', 'secret1');
$r = $other->request('GET', "/applications/$appId/cv");
check('other recruiter cannot download CV', !str_contains($r['body'], 'Jane Doe CV'));
$r = $other->post('/recruiter/jobs/create', "/recruiter/applications/$appId/accept", []);
$r = $cand->request('GET', '/candidate/applications');
check('other recruiter cannot accept', str_contains($r['body'], 'pending'));

$r = $rec->post('/recruiter/applications', "/recruiter/applications/$appId/accept", ['back' => 'all']);
$r = $cand->request('GET', '/candidate/applications');
check('candidate sees accepted status', str_contains($r['body'], 'accepted'));
$r = $cand->post('/candidate/applications', "/candidate/applications/$appId/withdraw", []);
$r = $cand->request('GET', '/candidate/applications');
check('accepted application cannot be withdrawn',
    str_contains($r['body'], 'Only a pending application'));

// status can move back to pending, then candidate withdraws
$rec->post('/recruiter/applications', "/recruiter/applications/$appId/pending", ['back' => 'all']);
$r = $cand->request('GET', '/candidate/applications');
check('status back to pending', str_contains($r['body'], 'pending'));
$cand->post('/candidate/applications', "/candidate/applications/$appId/withdraw", []);
$r = $cand->request('GET', '/candidate/applications');
check('pending application withdrawn', str_contains($r['body'], 'No applications yet'));

// --- offer edit / archive / restore ---
$r = $rec->post("/recruiter/jobs/$jobId/edit", "/recruiter/jobs/$jobId", [
    'title' => 'Senior PHP Developer (updated)',
    'description' => 'Build our recruitment platform with PHP and Laravel, updated.',
    'salary' => '70000', 'category_name' => 'Software Development', 'tags' => ['PHP'],
]);
$r = $guest->request('GET', '/jobs');
check('offer edit visible publicly', str_contains($r['body'], '(updated)'));
$rec->post('/recruiter/jobs', "/recruiter/jobs/$jobId/archive", []);
$r = $guest->request('GET', '/jobs');
check('archived offer hidden publicly', !str_contains($r['body'], '(updated)'));
check('archived offer detail redirects', redirectTo($guest->request('GET', "/jobs/$jobId"), '/jobs'));
$rec->post('/recruiter/jobs', "/recruiter/jobs/$jobId/restore", []);
$r = $guest->request('GET', '/jobs');
check('restored offer visible again', str_contains($r['body'], '(updated)'));

// --- admin: categories, tags, offers, stats ---
$admin = new Client($base);
$r = login($admin, 'admin@talenthub.com', 'pass');
check('admin login', redirectTo($r, '/admin/dashboard'));
$r = $admin->request('GET', '/admin/dashboard');
check('admin stats', str_contains($r['body'], 'Offers per category')
    && str_contains($r['body'], 'Popular tags')
    && str_contains($r['body'], 'Software Development'));

$admin->post('/admin/categories/create', '/admin/categories', ['name' => 'Design', 'description' => 'UI/UX']);
$r = $admin->request('GET', '/admin/categories');
check('category created', str_contains($r['body'], 'Design'));
$admin->post('/admin/categories/Design/edit', '/admin/categories/Design', ['name' => 'Product Design', 'description' => 'UI/UX']);
$r = $admin->request('GET', '/admin/categories');
check('category renamed', str_contains($r['body'], 'Product Design'));
$admin->post('/admin/categories', '/admin/categories/Product%20Design/delete', []);
$r = $admin->request('GET', '/admin/categories');
check('empty category deleted', !str_contains($r['body'], 'Product Design'));
$admin->post('/admin/categories', '/admin/categories/Software%20Development/delete', []);
$r = $admin->request('GET', '/admin/categories');
check('category with offers cannot be deleted',
    str_contains($r['body'], 'still has job offers')
    && str_contains($r['body'], 'Software Development'));

$admin->post('/admin/tags/create', '/admin/tags', ['name' => 'Vue']);
$r = $admin->request('GET', '/admin/tags');
check('tag created', str_contains($r['body'], 'Vue'));
$admin->post('/admin/tags/Vue/edit', '/admin/tags/Vue', ['name' => 'Vue.js']);
$admin->post('/admin/tags', '/admin/tags/Vue.js/delete', []);
$r = $admin->request('GET', '/admin/tags');
check('tag renamed then deleted', !str_contains($r['body'], 'Vue.js'));

$admin->post('/admin/jobs', "/admin/jobs/$jobId/archive", []);
$r = $guest->request('GET', '/jobs');
check('admin archive hides offer', !str_contains($r['body'], '(updated)'));
$admin->post('/admin/jobs', "/admin/jobs/$jobId/restore", []);
$r = $guest->request('GET', '/jobs');
check('admin restore shows offer', str_contains($r['body'], '(updated)'));

// dashboards render for every role
check('candidate dashboard 200', $cand->request('GET', '/candidate/dashboard')['status'] === 200);
check('recruiter dashboard 200', $rec->request('GET', '/recruiter/dashboard')['status'] === 200);
check('unknown route 404', $guest->request('GET', '/nope')['status'] === 404);

echo PHP_EOL . ($failures === 0 ? "ALL $checks CHECKS PASSED" : "$failures/$checks CHECKS FAILED") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
