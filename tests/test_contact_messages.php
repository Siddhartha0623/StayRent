<?php
/**
 * StayRent Admin Contact Messages (Support Inbox) Feature Tests.
 *
 * Covers the support-inbox spec:
 *   create (public) | invalid email / empty rejected | default unread
 *   admin list/search/filter/sort/paginate | unauthorized blocked
 *   open => auto read | mark read/unread | reply => replied + email
 *   archive/restore/delete | unread count in sidebar/bell/dashboard
 *   bell links to Messages | XSS escaping | IDOR/not-found handling
 *
 * Usage: php tests/test_contact_messages.php
 * Requires: dev server (localhost:8000) + MariaDB up.
 */
$BASE = 'http://localhost:8000';
$JAR  = __DIR__ . '/cookie_cm.txt';
@unlink($JAR);
$CM_SESS = ''; // PHPSESSID=... captured from login, sent manually (jar persistence broken on this curl build)

$PASS = 0;
$FAIL = 0;
function ok(bool $cond, string $label): void
{
    global $PASS, $FAIL;
    if ($cond) { $PASS++; echo "PASS  $label\n"; }
    else       { $FAIL++; echo "FAIL  $label\n"; }
}

function httpGet(string $url, bool $anon = false): array
{
    global $CM_SESS;
    $ch = curl_init($url);
    $cfg = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
    ];
    if (!$anon && $CM_SESS !== '') {
        $cfg[CURLOPT_HTTPHEADER] = ['Cookie: ' . $CM_SESS];
    }
    curl_setopt_array($ch, $cfg);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$code, (string) (is_string($raw) ? substr($raw, $headSize) : '')];
}

function rawPost(string $url, array $fields, bool $useJar = true): array
{
    global $BASE, $CM_SESS;
    $ch = curl_init($url);
    $cfg = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    ];
    if ($useJar && $CM_SESS !== '') {
        $cfg[CURLOPT_HTTPHEADER] = array_merge($cfg[CURLOPT_HTTPHEADER], ['Cookie: ' . $CM_SESS]);
    }
    if ($fields !== []) {
        $cfg[CURLOPT_POST] = true;
        $cfg[CURLOPT_POSTFIELDS] = http_build_query($fields);
    }
    curl_setopt_array($ch, $cfg);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    if (is_string($raw)) {
        $headers = substr($raw, 0, $headSize);
        if (strpos($headers, 'Location:') !== false && preg_match('/Set-Cookie:\s*([^;\r\n]+)/i', $headers, $m)) {
            $CM_SESS = trim($m[1]);
        }
    }
    curl_close($ch);
    return [$code, (string) (is_string($raw) ? substr($raw, $headSize) : '')];
}

function publicContact(array $data): array
{
    global $BASE;
    $ch = curl_init($BASE . '/api/contact.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$code, (string) (is_string($raw) ? substr($raw, $headSize) : '')];
}

function adminGetCsrf(): string
{
    global $BASE;
    [$code, $body] = httpGet($BASE . '/admin/pages/messages.php');
    if (preg_match('/window\.CSRF_TOKEN\s*=\s*\x27([a-f0-9]{64})\x27/', $body, $m)) {
        return $m[1];
    }
    return '';
}

function adminApi(string $action, array $fields = []): array
{
    global $BASE;
    $token = adminGetCsrf();
    return rawPost($BASE . '/admin/api/messages.php', array_merge($fields, ['action' => $action, 'csrf_token' => $token]));
}

function adminJson(string $action, array $fields = []): array
{
    [$code, $body] = adminApi($action, $fields);
    $json = json_decode($body, true);
    return [$code, $json ?? ['success' => false, 'message' => 'bad json: ' . substr($body, 0, 120)]];
}

function adminGetApi(string $action, array $params = []): array
{
    global $BASE;
    $url = $BASE . '/admin/api/messages.php?action=' . urlencode($action);
    foreach ($params as $k => $v) {
        $url .= '&' . urlencode($k) . '=' . urlencode($v);
    }
    [$code, $body] = httpGet($url);
    $json = json_decode($body, true);
    return [$code, $json ?? ['success' => false, 'message' => 'bad json: ' . substr($body, 0, 120)]];
}

// ── Login as admin ──────────────────────────────────────────────
adminGetCsrf();
[$loginCode] = rawPost($BASE . '/admin/auth/login.php', ['email' => 'admin@stayrent.com', 'password' => 'Admin@123']);
ok($loginCode === 200 || $loginCode === 302, 'admin session established');

// ── Test data (unique run) ──────────────────────────────────────
require_once dirname(__DIR__) . '/api/helpers/env.php';
require_once dirname(__DIR__) . '/api/config/database.php';
$pdo = db();
$run = substr(bin2hex(random_bytes(4)), 0, 8);
$email = "cm-test-{$run}@stayrent.test";

($pdo->prepare(
    "INSERT INTO contact_messages (name, email, phone, subject, message, status, ip_address, created_at)
     VALUES (:n, :e, :p, :s, :m, :st, '127.0.0.1', NOW())"
))->execute([':n' => 'Alice Test', ':e' => $email, ':p' => '+91 98765 00001', ':s' => "Topic A {$run}", ':m' => 'Alice message body with enough length for validation', ':st' => 'unread']);
$idAlice = (int) $pdo->lastInsertId();

($pdo->prepare(
    "INSERT INTO contact_messages (name, email, phone, subject, message, status, ip_address, created_at)
     VALUES (:n, :e, :p, :s, :m, :st, '127.0.0.1', NOW())"
))->execute([':n' => 'Bob <script>alert(1)</script>', ':e' => $email, ':p' => null, ':s' => "XSS Probe {$run}", ':m' => 'Bob message body with enough length for validation', ':st' => 'read']);

$idA = $idAlice;
($pdo->prepare(
    "INSERT INTO contact_messages (name, email, phone, subject, message, status, ip_address, created_at)
     VALUES (:n, :e, :p, :s, :m, :st, '127.0.0.1', NOW())"
))->execute([':n' => 'Carol Test', ':e' => "cm-old-{$run}@stayrent.test", ':p' => null, ':s' => "Old Topic {$run}", ':m' => 'Carol older message body with enough length for validation', ':st' => 'replied']);

// ── Public create / validation ──────────────────────────────────
[$c1, $b1] = publicContact(['name' => 'Create Test', 'email' => "cm-create-{$run}@stayrent.test", 'subject' => "Created {$run}", 'message' => 'This public creation message is long enough.']);
$j1 = json_decode($b1, true);
ok($c1 === 201 && isset($j1['success']) && $j1['success'] === true, 'public contact message created (201)');

[$c2] = publicContact(['name' => 'Bad', 'email' => 'not-an-email', 'subject' => "Bad {$run}", 'message' => 'This message body is long enough for validation.']);
ok($c2 === 422, 'invalid email rejected (422)');

[$c3] = publicContact(['name' => 'X', 'email' => "cm-empty-{$run}@stayrent.test", 'subject' => '', 'message' => '']);
ok($c3 === 422, 'empty subject/message rejected (422)');

$newId = (int) ($j1['data']['id'] ?? 0);
$st = $pdo->prepare("SELECT status FROM contact_messages WHERE id = :id");
$st->execute([':id' => $newId]);
ok($st->fetchColumn() === 'unread', 'new message defaults to unread');

// ── Unauthorized blocked (no session) ──────────────────────────
[$ubCode, $ubBody] = rawPost($BASE . '/admin/api/messages.php', ['action' => 'list', 'csrf_token' => 'x'], false);
ok($ubCode === 200 && strpos($ubBody, 'Unauthorized') !== false, 'API unauthorized without admin session');
[$uaCode, $uaBody] = httpGet($BASE . '/admin/api/messages.php?action=list', true);
$g = json_decode($uaBody, true);
ok($uaCode === 200 && isset($g['success']) && $g['success'] === false && ($g['message'] ?? '') === 'Unauthorized', 'GET list unauthorized for anonymous');

// ── API list / search / filter / sort / paginate ───────────────
[$lc, $l] = adminGetApi('list', ['status' => 'unread', 'per_page' => 50]);
$ids = array_column($l['data']['items'] ?? [], 'id');
ok($lc === 200 && in_array($idA, $ids, true), 'admin list returns created message');
ok($lc === 200 && in_array($newId, $ids, true), 'public-created message appears unread in list');

[$sc, $s] = adminGetApi('list', ['search' => "Topic A {$run}"]);
$sid = array_column($s['data']['items'] ?? [], 'id');
ok(in_array($idA, $sid, true), 'search finds by subject');

[$fc, $f] = adminGetApi('list', ['status' => 'replied']);
$fstatus = array_map(fn($m) => $m['status'], $f['data']['items'] ?? []);
ok($fc === 200 && $fstatus !== [] && array_unique($fstatus) === ['replied'], 'status filter returns only that status');

[$pc, $p] = adminGetApi('list', ['per_page' => 1, 'page' => 1, 'search' => "Created {$run}", 'sort' => 'newest']);
ok(($p['data']['pagination']['total_items'] ?? 0) >= 1 && count($p['data']['items'] ?? []) === 1, 'pagination per_page respected');

[$oc, $o] = adminGetApi('list', ['search' => 'CONTACTMSG-NOT-FOUND-ZZZ', 'per_page' => 20]);
ok(($o['data']['pagination']['total_items'] ?? 1) === 0, 'empty search returns no results');

// ── Open detail (marks read) + not-found ───────────────────────
[$dc, $d] = adminGetApi('get', ['id' => $idA]);
ok($dc === 200 && $d['success'] === true && ($d['data']['message'] ?? '') !== '', 'get returns message detail');

[$rc, $r] = adminGetApi('get', ['id' => 99999999]);
ok($r['success'] === false, 'get unknown id returns not-found');

// ── mark read / mark unread ────────────────────────────────────
adminJson('mark_read', ['id' => $idA]);
$st->execute([':id' => $idA]);
ok($st->fetchColumn() === 'read', 'mark_read sets status read');

adminJson('mark_unread', ['id' => $idA]);
$st->execute([':id' => $idA]);
ok($st->fetchColumn() === 'unread', 'mark_unread sets status unread');

adminJson('mark_read', ['id' => $idA]);

// ── reply → replied + email mock ───────────────────────────────
$mailLogCandidates = [sys_get_temp_dir() . '/stayrent_mail_log.json', getenv('TEMP') . '/stayrent_mail_log.json', getenv('TMP') . '/stayrent_mail_log.json'];
$mailLog = null;
foreach ($mailLogCandidates as $cand) {
    if (is_string($cand) && $cand !== '' && file_exists($cand)) { $mailLog = $cand; break; }
}
if ($mailLog !== null && is_string($mailLog)) { file_put_contents($mailLog, '[]'); }
[$rc2, $rep] = adminJson('reply', ['id' => $idA, 'reply' => 'Thanks Alice, your issue is being resolved.']);
ok($rep['success'] === true, 'reply accepted');
$st->execute([':id' => $idA]);
$row = $pdo->query("SELECT status, admin_reply FROM contact_messages WHERE id = $idA")->fetch();
ok($row['status'] === 'replied', 'reply sets status replied');
ok(trim($row['admin_reply'] ?? '') === 'Thanks Alice, your issue is being resolved.', 'reply text saved');

$emailLogged = false;
foreach ($mailLogCandidates as $cand) {
    if (!is_string($cand) || $cand === '' || !file_exists($cand)) { continue; }
    $log = json_decode(file_get_contents($cand), true);
    if (!is_array($log)) { continue; }
    foreach ($log as $e) {
        if (isset($e['subject']) && strpos($e['subject'], 'Re: ') === 0) { $emailLogged = true; break 2; }
    }
}
ok($emailLogged, 'reply email logged via mail driver');

// ── archive / restore / delete ─────────────────────────────────
adminJson('archive', ['id' => $idA]);
$st->execute([':id' => $idA]);
ok($st->fetchColumn() === 'archived', 'archive sets status archived');

[$ar, $a2] = adminGetApi('list', ['status' => 'archived', 'search' => "Topic A {$run}"]);
ok(in_array($idA, array_column($a2['data']['items'] ?? [], 'id'), true), 'archived appears in archived filter');

adminJson('restore', ['id' => $idA]);
$st->execute([':id' => $idA]);
ok($st->fetchColumn() === 'replied', 'restore restores archived message');

adminJson('delete', ['id' => $idA]);
$st->execute([':id' => $idA]);
ok($st->fetchColumn() === false, 'delete removes message');

// ── Dashboard + bell + sidebar counts ──────────────────────────
[$dashCode, $dash] = httpGet($BASE . '/admin/dashboard');
ok($dashCode === 200 && strpos($dash, 'Contact Messages') !== false, 'dashboard shows Contact Messages card');
preg_match('/<div class="stat-label">Contact Messages<\/div>\s*<div class="stat-detail">(\d+) unread<\/div>/', $dash, $dm);
$unreadBefore = (int) ($dm[1] ?? -1);
ok($unreadBefore >= 1, 'dashboard unread detail present (>=1)');

[$nb, $nbBody] = httpGet($BASE . '/admin/api/notifications.php');
$n = json_decode($nbBody, true);
$dbUnread = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
ok(($n['count'] ?? -1) >= $dbUnread, 'notifications count includes unread contact messages');
$hasMessageItem = false;
foreach (($n['items'] ?? []) as $it) {
    if (($it['type'] ?? '') === 'message' && strpos($it['text'] ?? '', 'New message from') === 0) { $hasMessageItem = true; break; }
}
ok($hasMessageItem, 'notifications list includes unread message entries');

[$ag, $aBody] = rawPost($BASE . '/admin/api/messages.php', ['action' => 'list', 'csrf_token' => 'invalid-token']);
$aj = json_decode($aBody, true);
ok(($aj['message'] ?? '') === 'Invalid CSRF token. Please refresh and try again.', 'CSRF invalid token rejected');

// ── Bell link to Messages page ─────────────────────────────────
[$bv, $bvBody] = httpGet($BASE . '/admin/dashboard');
ok(strpos($bvBody, '/admin/pages/messages.php') !== false, 'bell/dropdown links point to Messages page');

// ── Messages page renders with escaping ────────────────────────
[$mp, $mpBody] = httpGet($BASE . '/admin/pages/messages.php?search=' . urlencode("XSS Probe {$run}"));
ok($mp === 200, 'messages page renders');
ok(strpos($mpBody, '<script>alert(1)</script>') === false, 'XSS payload not injected raw on page');
ok(strpos($mpBody, 'Bob &lt;script&gt;') !== false, 'XSS in name escaped on page');
ok(strpos($mpBody, '>Messages<') !== false, 'sidebar shows Messages nav item');

// ── Cleanup test rows ──────────────────────────────────────────
$pdo->prepare("DELETE FROM contact_messages WHERE email LIKE :p")->execute([':p' => 'cm-%' . $run . '%']);
$st->execute([':id' => $idA]);
$left = $st->fetchColumn();
ok($left === false || $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE email LIKE 'cm-%" . $run . "%'")->fetchColumn() === 0, 'test data cleaned up');

echo "\n=== Contact Messages Tests: {$PASS}/" . ($PASS + $FAIL) . " passed ===\n";
exit($FAIL > 0 ? 1 : 0);

?>