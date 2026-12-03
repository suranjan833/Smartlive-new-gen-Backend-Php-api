<?php

/**
 * POST /App/game_play.php   (Authorization: Bearer <token>)
 * Body: { "game": "spin|dice|lucky_draw|quiz", "bet": 10, "is_correct"?: true }
 * Executes room/stream mini-game transaction securely on server.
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
$userId = (int) $user['id'];

$game = strtolower(trim((string) field('game', 'spin')));
$allowedGames = ['spin', 'dice', 'lucky_draw', 'quiz'];
if (!in_array($game, $allowedGames, true)) {
    json_error('Invalid game type. Use spin, dice, lucky_draw, or quiz', 422);
}

$bet = 0;
$win = 0;
$meta = [];

if ($game === 'spin') {
    $bet = 10;
    $segments = [10, 25, 50, 5, 100, 15, 75, 0];
    $idx = random_int(0, count($segments) - 1);
    $win = $segments[$idx];
    $meta = ['segment_index' => $idx, 'label' => (string) $win];
} elseif ($game === 'dice') {
    $bet = 5;
    $roll = random_int(1, 6);
    $win = $roll * 10;
    $meta = ['dice_value' => $roll];
} elseif ($game === 'lucky_draw') {
    $bet = 20;
    $prizes = [
        ['label' => '10 Beans', 'coins' => 10],
        ['label' => '25 Beans', 'coins' => 25],
        ['label' => '50 Beans', 'coins' => 50],
        ['label' => '100 Beans', 'coins' => 100],
        ['label' => '200 Beans', 'coins' => 200],
        ['label' => 'Mystery Gift', 'coins' => 30],
    ];
    $pick = $prizes[random_int(0, count($prizes) - 1)];
    $win = $pick['coins'];
    $meta = ['prize_label' => $pick['label']];
} elseif ($game === 'quiz') {
    $bet = 0;
    $isCorrect = (bool) field('is_correct', false);
    $win = $isCorrect ? 25 : 0;
    $meta = ['is_correct' => $isCorrect];
}

$conn->begin_transaction();
try {
    $balance = (int) ensure_wallet($conn, $userId)['coins'];
    if ($bet > 0) {
        $balance = wallet_adjust($conn, $userId, $bet, 'admin_debit', "Mini-game bet: {$game}");
    }
    if ($win > 0) {
        $balance = wallet_adjust($conn, $userId, $win, 'admin_credit', "Mini-game reward: {$game}");
    }
    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    json_error($e->getMessage(), 422);
}

json_success([
    'game'         => $game,
    'bet'          => $bet,
    'reward'       => $win,
    'balance'      => $balance,
    'meta'         => $meta,
], 'Game round completed');
