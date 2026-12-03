<?php

/**
 * GET/POST /App/block_user.php   (Authorization: Bearer <token>)
 * GET: Returns list of users blocked by the current user.
 * POST: Body { "user_id": 5, "action": "block|unblock" }
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/validation.php';
require_once __DIR__ . '/../utils/auth.php';
require_once __DIR__ . '/../utils/sequence.php';

$conn = db();
$user = require_auth($conn, 'user');
$myId = (int) $user['id'];

$conn->query("
    CREATE TABLE IF NOT EXISTS `user_blocks` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `blocker_id` INT UNSIGNED NOT NULL,
        `blocked_id` INT UNSIGNED NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_block` (`blocker_id`, `blocked_id`)
    ) ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $conn->prepare('
        SELECT ub.blocked_id AS id, u.user_id, u.name, u.avatar, ub.created_at
        FROM user_blocks ub
        JOIN users u ON u.id = ub.blocked_id
        WHERE ub.blocker_id = ?
        ORDER BY ub.id DESC
    ');
    $stmt->bind_param('i', $myId);
    $stmt->execute();
    $blocked = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    json_success(['blocked_users' => $blocked], 'Blocked users loaded');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed, use GET or POST', 405);
}

$targetInput = field('user_id');
$action      = strtolower((string) field('action', 'block'));

if ($targetInput === null || $targetInput === '') {
    json_error('user_id is required', 422);
}

$target = find_user_by_id_or_code($conn, $targetInput);
if (!$target) {
    json_error('User not found', 404);
}
$targetId = (int) $target['id'];
if ($targetId === $myId) {
    json_error('You cannot block yourself', 422);
}

if ($action === 'unblock') {
    $stmt = $conn->prepare('DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?');
    $stmt->bind_param('ii', $myId, $targetId);
    $stmt->execute();
    $stmt->close();

    json_success(['blocked' => false, 'user_id' => $target['user_id']], 'User unblocked');
} else {
    $stmt = $conn->prepare('INSERT INTO user_blocks (blocker_id, blocked_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = id');
    $stmt->bind_param('ii', $myId, $targetId);
    $stmt->execute();
    $stmt->close();

    json_success(['blocked' => true, 'user_id' => $target['user_id']], 'User blocked');
}
