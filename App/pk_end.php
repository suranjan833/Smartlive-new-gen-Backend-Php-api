<?php

/**
 * POST /App/pk_end.php   (Authorization: Bearer <token>)
 * Body: { "battle_id": 1 }
 * Ends a PK battle and records the winner.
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

$battleId = (int) field('battle_id', 0);
if ($battleId <= 0) {
    json_error('battle_id is required', 422);
}

$stmt = $conn->prepare('SELECT * FROM pk_battles WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $battleId);
$stmt->execute();
$battle = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$battle) {
    json_error('PK battle not found', 404);
}

$winnerId = null;
if ((int) $battle['score1'] > (int) $battle['score2']) {
    $winnerId = (int) $battle['host1_id'];
} elseif ((int) $battle['score2'] > (int) $battle['score1']) {
    $winnerId = (int) $battle['host2_id'];
}

$stmt = $conn->prepare('UPDATE pk_battles SET status = "ended", winner_host_id = ?, ended_at = NOW() WHERE id = ?');
$stmt->bind_param('ii', $winnerId, $battleId);
$stmt->execute();
$stmt->close();

json_success([
    'battle_id'      => $battleId,
    'score1'         => (int) $battle['score1'],
    'score2'         => (int) $battle['score2'],
    'winner_host_id' => $winnerId,
    'status'         => 'ended',
], 'PK battle ended');
