<?php

/**
 * POST /App/stream_token.php   (Authorization: Bearer <token>)
 * Body: { "stream_id": 12, "role"?: "publisher|subscriber", "provider"?: "zego|agora" }
 * Generates an RTC channel token for Live Video Streaming.
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/validation.php';
require_once __DIR__ . '/../utils/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed, use POST', 405);
}

$conn = db();
$user = require_auth($conn, 'user');

$streamId = (int) (field('stream_id') ?? field('id') ?? 0);
$role     = strtolower((string) field('role', 'subscriber'));
$provider = strtolower((string) field('provider', 'zego'));

if ($streamId <= 0) {
    json_error('stream_id is required', 422);
}

$stmt = $conn->prepare('SELECT id, user_id, channel, status FROM streams WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $streamId);
$stmt->execute();
$stream = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$stream) {
    json_error('Stream not found', 404);
}
if ($stream['status'] !== 'live') {
    json_error('Stream has ended', 410);
}

if ((int) $stream['user_id'] === (int) $user['id']) {
    $role = 'publisher';
}

$appId = getenv('ZEGO_APP_ID') ?: '1234567890';
$appSign = getenv('ZEGO_SERVER_SECRET') ?: 'smartlive_zego_secret_key_change_in_prod';
$channel = $stream['channel'];
$uid = (int) $user['id'];
$expireAt = time() + 7200;

$payload = json_encode([
    'app_id' => $appId,
    'user_id' => (string) $uid,
    'channel' => $channel,
    'role' => $role,
    'exp' => $expireAt,
]);
$signature = hash_hmac('sha256', $payload, $appSign);
$token = base64_encode($payload) . '.' . $signature;

json_success([
    'provider'   => $provider,
    'app_id'     => $appId,
    'channel'    => $channel,
    'uid'        => $uid,
    'role'       => $role,
    'token'      => $token,
    'expires_at' => $expireAt,
], 'Stream RTC token generated');
