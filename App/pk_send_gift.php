<?php

/**
 * POST /App/pk_send_gift.php   (Authorization: Bearer <token>)
 * Body: { "battle_id": 1, "side": 1|2, "gift_id": 1, "quantity"?: 1 }
 * Sends a gift to Side 1 or Side 2 in a PK battle, deducting sender coins,
 * crediting the side's host, and updating PK score.
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/validation.php';
require_once __DIR__ . '/../utils/auth.php';
require_once __DIR__ . '/../utils/wallet.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed, use POST', 405);
}

$conn = db();
$user = require_auth($conn, 'user');

$battleId = (int) field('battle_id', 0);
$side     = (int) field('side', 1);
$giftId   = (int) field('gift_id', 1);
$quantity = max(1, min(100, (int) field('quantity', 1)));

if ($battleId <= 0 || !in_array($side, [1, 2], true)) {
    json_error('Valid battle_id and side (1 or 2) are required', 422);
}

$stmt = $conn->prepare('SELECT * FROM pk_battles WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $battleId);
$stmt->execute();
$battle = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$battle) {
    json_error('PK battle not found', 404);
}
if ($battle['status'] !== 'live') {
    json_error('PK battle has already ended', 410);
}

$stmt = $conn->prepare('SELECT id, name, coins FROM gifts WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $giftId);
$stmt->execute();
$gift = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$gift) {
    json_error('Gift not found', 404);
}

$totalCoins = (int) $gift['coins'] * $quantity;
$receiverId = $side === 1 ? (int) $battle['host1_id'] : (int) $battle['host2_id'];
$scoreCol   = $side === 1 ? 'score1' : 'score2';

$conn->begin_transaction();
try {
    $senderBalance = wallet_adjust(
        $conn,
        (int) $user['id'],
        $totalCoins,
        'gift_sent',
        "PK Battle #{$battleId} gift ({$quantity}x {$gift['name']})"
    );

    if ($receiverId > 0 && $receiverId !== (int) $user['id']) {
        wallet_adjust(
            $conn,
            $receiverId,
            $totalCoins,
            'gift_received',
            "PK Battle #{$battleId} gift received ({$quantity}x {$gift['name']})"
        );
    }

    $stmt = $conn->prepare("UPDATE pk_battles SET {$scoreCol} = {$scoreCol} + ? WHERE id = ?");
    $stmt->bind_param('ii', $totalCoins, $battleId);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    json_error($e->getMessage(), 422);
}

$stmt = $conn->prepare('SELECT score1, score2 FROM pk_battles WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $battleId);
$stmt->execute();
$scores = $stmt->get_result()->fetch_assoc();
$stmt->close();

json_success([
    'battle_id'    => $battleId,
    'side'         => $side,
    'points_added' => $totalCoins,
    'score1'       => (int) $scores['score1'],
    'score2'       => (int) $scores['score2'],
    'your_balance' => $senderBalance,
], 'PK gift sent');
