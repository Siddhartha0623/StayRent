<?php
/**
 * StayRent - Student Chat sent-message alignment regression test
 *
 * Regression for the sent-message alignment bug:
 *   api/messages/send.php did not return sender_id, so the student_app
 *   local Message had an empty senderId and the user's OWN message was
 *   rendered on the LEFT until reload.
 *
 * Fix: send.php now returns the full message object (matching the
 * list.php contract: id, conversation_id, sender_id, receiver_id,
 * message, is_read, created_at) while keeping message_id/conversation_id.
 *
 * This test:
 *   1. sends a message and asserts the response carries the correct sender_id
 *   2. mimics Message.fromJson -> isMine (sent message must be on the RIGHT)
 *   3. reloads via list.php and asserts the message still maps to the same
 *      side and appears exactly once (no duplicates after refresh)
 *   4. asserts incoming messages (other side) stay LEFT
 *
 * Usage:  php tests/test_message_send_alignment.php   (BASE_URL override ok)
 */

$base = getenv('BASE_URL') ?: 'http://127.0.0.1:8000';
$base = rtrim($base, '/');

$passed = 0;
$failed = 0;

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    );
    if ($opts !== array()) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label -- " . ($detail !== '' ? $detail : '') . "\n"; }
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $params = array()) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }

function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return array('error' => 'no dev_otp: ' . $s['raw']);
    api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    $r = api_call("$base/api/auth/register.php", array_merge($fields, array('phone' => $phone, 'otp' => $otp)));
    if ($r['http'] < 200 || $r['http'] >= 300) return array('error' => $r['raw']);
    return $r['json']['data'];
}

$RUN = 'chat_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Student Chat send-alignment -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Setup: student + owner ─── */
$student = registerUser(array('full_name' => 'Chat Student', 'email' => "chat_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Chat Owner', 'email' => "chato_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
if (isset($student['error']) || isset($owner['error'])) { echo "Cannot continue.\n"; exit(1); }

$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$studentToken = $student['token'];
$ownerToken   = $owner['token'];
check('student token present', is_string($studentToken) && $studentToken !== '');
check('owner token present', is_string($ownerToken) && $ownerToken !== '');

/* ─── 1. Student sends a message ─── */
$body = 'Hello owner, this is a sent-message alignment test.';
$send = api_call("$base/api/messages/send.php", array('receiver_id' => $ownerId, 'message' => $body), $studentToken);
check('send returns 201', $send['http'] === 201, 'http=' . $send['http'] . ' raw=' . $send['raw']);

$d = $send['json']['data'] ?? array();
check('response has legacy message_id', isset($d['message_id']), print_r($d, true));
check('response has legacy conversation_id', isset($d['conversation_id']));
check('response id == message_id', (isset($d['id']) && (int) $d['id'] === (int) ($d['message_id'] ?? -1)));
check('response sender_id == student id', (isset($d['sender_id']) && (int) $d['sender_id'] === $studentId), 'sender_id=' . ($d['sender_id'] ?? 'null'));
check('response receiver_id == owner id', (isset($d['receiver_id']) && (int) $d['receiver_id'] === $ownerId));
check('response message matches', ($d['message'] ?? '') === $body);
check('response is_read === false', ($d['is_read'] ?? true) === false);
check('response created_at non-empty', !empty($d['created_at']));

$messageId = (int) ($d['id'] ?? 0);
$conversationId = (int) ($d['conversation_id'] ?? 0);
check('message_id > 0', $messageId > 0, 'id=' . $messageId);

/* ─── 2. Local-message alignment (mirrors student_app Message.fromJson) ───
   Message.fromJson: senderId = json['sender_id']?.toString()
   chat_screen:      isMine = (msg.senderId == currentUserId)   */
$localSenderId = (string) $d['sender_id'];
$currentUserId = (string) $studentId;
check('SENT message isMine=true (RIGHT side)', $localSenderId === $currentUserId,
    "sender_id=$localSenderId vs current=$currentUserId");

/* ─── 3. Reload via list.php (simulates app refresh) ─── */
$list = api_call("$base/api/messages/list.php?conversation_id=$conversationId", array(), $studentToken, 'GET');
check('list returns 200', $list['http'] === 200, 'raw=' . $list['raw']);
$items = $list['json']['data']['items'] ?? array();

$mine = array_values(array_filter($items, function ($m) use ($messageId) { return (int) $m['id'] === $messageId; }));
check('sent message appears exactly once after reload', count($mine) === 1, 'count=' . count($mine) . ' items=' . print_r($items, true));
if (count($mine) === 1) {
    check('reloaded message sender_id == student id', (int) $mine[0]['sender_id'] === $studentId);
    check('reloaded message id == message_id', (int) $mine[0]['id'] === $messageId);
    check('reloaded message body intact', (string) $mine[0]['message'] === $body);
}

/* DB truth: exactly one row for this message id / sender */
$dbRow = dbq("SELECT sender_id, conversation_id FROM messages WHERE id = ?", array($messageId))->fetch();
check('DB message sender_id == student id', $dbRow && (int) $dbRow['sender_id'] === $studentId);
$dbCount = (int) dbq("SELECT COUNT(*) FROM messages WHERE id = ?", array($messageId))->fetchColumn();
check('DB has exactly one row for message id', $dbCount === 1, 'count=' . $dbCount);

/* ─── 4. Incoming message stays on the OTHER side ─── */
$reply = api_call("$base/api/messages/send.php", array('receiver_id' => $studentId, 'message' => 'Hi student!'), $ownerToken);
check('reply send returns 201', $reply['http'] === 201, 'raw=' . $reply['raw']);
$replyData = $reply['json']['data'] ?? array();
$replyId = (int) ($replyData['id'] ?? 0);
check('reply sender_id == owner id', (int) ($replyData['sender_id'] ?? -1) === $ownerId);

$list2 = api_call("$base/api/messages/list.php?conversation_id=$conversationId", array(), $studentToken, 'GET');
$items2 = $list2['json']['data']['items'] ?? array();
$incoming = array_values(array_filter($items2, function ($m) use ($replyId) { return (int) $m['id'] === $replyId; }));
check('incoming message present after reload', count($incoming) === 1, 'count=' . count($incoming));
if (count($incoming) === 1) {
    check('INCOMING message isMine=false (LEFT side)', (string) $incoming[0]['sender_id'] !== $currentUserId,
        'sender_id=' . $incoming[0]['sender_id']);
}

/* Sent message still exactly once after the reload (no duplication) */
$mine2 = array_values(array_filter($items2, function ($m) use ($messageId) { return (int) $m['id'] === $messageId; }));
check('sent message still exactly once after incoming + reload', count($mine2) === 1, 'count=' . count($mine2));

/* Conversation list shows the counterpart */
$convs = api_call("$base/api/messages/conversations.php", array(), $studentToken, 'GET');
$convItems = $convs['json']['data']['items'] ?? array();
$theConv = array_values(array_filter($convItems, function ($c) use ($conversationId) { return (int) $c['id'] === $conversationId; }));
check('conversation listed for student', count($theConv) === 1, 'count=' . count($theConv));
if (count($theConv) === 1) {
    check('conversation other_user_id == owner id', (int) $theConv[0]['other_user_id'] === $ownerId);
    check('conversation last_message updated', ($theConv[0]['last_message'] ?? '') === 'Hi student!');
}

echo str_repeat('=', 72) . "\n";
echo "RESULT: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);