<?php

/**
 * GET /Admin/dashboard.php   (Authorization: Bearer <admin token>)
 * Returns live overview metrics, recent users, and recent recharges.
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed, use GET', 405);
}

$conn = db();
$account = require_admin($conn);

$scalar = function (string $sql) use ($conn): int {
    try {
        $res = $conn->query($sql);
        $row = $res ? $res->fetch_row() : null;
        return $row ? (int) $row[0] : 0;
    } catch (Throwable $e) {
        return 0;
    }
};

$stats = [
    'total_users'        => $scalar('SELECT COUNT(*) FROM users'),
    'active_users'       => $scalar("SELECT COUNT(*) FROM users WHERE status = 'active'"),
    'blocked_users'      => $scalar("SELECT COUNT(*) FROM users WHERE status = 'blocked'"),
    'vip_users'          => $scalar('SELECT COUNT(*) FROM users WHERE vip > 0'),
    'live_streams'       => $scalar("SELECT COUNT(*) FROM streams WHERE status = 'live'"),
    'live_audio_rooms'   => $scalar("SELECT COUNT(*) FROM audio_rooms WHERE status = 'live'"),
    'live_pk_battles'    => $scalar("SELECT COUNT(*) FROM pk_battles WHERE status = 'live'"),
    'total_hosts'        => $scalar('SELECT COUNT(*) FROM hosts'),
    'total_agencies'     => $scalar('SELECT COUNT(*) FROM agencies'),
    'total_resellers'    => $scalar('SELECT COUNT(*) FROM resellers'),
    'total_gifts'        => $scalar('SELECT COUNT(*) FROM gifts WHERE active = 1'),
    'pending_reports'    => $scalar("SELECT COUNT(*) FROM user_reports WHERE status = 'pending'"),
    'total_coins_sold'   => $scalar('SELECT COALESCE(SUM(coins), 0) FROM recharges'),
    'total_revenue'      => $scalar('SELECT COALESCE(SUM(amount), 0) FROM recharges'),
];

$recentUsers = [];
try {
    $res = $conn->query('SELECT id, user_id, name, email, avatar, vip, level, status, created_at FROM users ORDER BY id DESC LIMIT 5');
    if ($res) $recentUsers = $res->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {}

$recentRecharges = [];
try {
    $res = $conn->query('
        SELECT r.id, r.coins, r.amount, r.method, r.created_at, u.name AS user_name, u.user_id
        FROM recharges r
        LEFT JOIN users u ON u.id = r.user_id
        ORDER BY r.id DESC
        LIMIT 5
    ');
    if ($res) $recentRecharges = $res->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {}

json_success([
    'stats'            => $stats,
    'recent_users'     => $recentUsers,
    'recent_recharges' => $recentRecharges,
], 'Dashboard loaded');
