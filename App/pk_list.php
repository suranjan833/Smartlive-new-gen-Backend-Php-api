<?php

/**
 * GET /App/pk_list.php
 * Lists active PK battles with stream & host info.
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed, use GET', 405);
}

$conn = db();

$conn->query("
    CREATE TABLE IF NOT EXISTS `pk_battles` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `stream1_id` INT UNSIGNED NOT NULL,
        `stream2_id` INT UNSIGNED NOT NULL,
        `host1_id` INT UNSIGNED NOT NULL,
        `host2_id` INT UNSIGNED NOT NULL,
        `score1` INT UNSIGNED NOT NULL DEFAULT 0,
        `score2` INT UNSIGNED NOT NULL DEFAULT 0,
        `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 120,
        `status` ENUM('live','ended') NOT NULL DEFAULT 'live',
        `winner_host_id` INT UNSIGNED NULL,
        `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `ended_at` DATETIME NULL,
        INDEX `idx_pk_status` (`status`, `id`)
    ) ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$status = ($_GET['status'] ?? 'live') === 'ended' ? 'ended' : 'live';
$limit  = min(50, max(1, (int) ($_GET['limit'] ?? 20)));

$stmt = $conn->prepare("
    SELECT pk.id, pk.stream1_id, pk.stream2_id, pk.host1_id, pk.host2_id,
           pk.score1, pk.score2, pk.duration_seconds, pk.status, pk.winner_host_id, pk.started_at,
           u1.name AS host1_name, u1.avatar AS host1_avatar, u1.level AS host1_level,
           u2.name AS host2_name, u2.avatar AS host2_avatar, u2.level AS host2_level
    FROM pk_battles pk
    JOIN users u1 ON u1.id = pk.host1_id
    JOIN users u2 ON u2.id = pk.host2_id
    WHERE pk.status = ?
    ORDER BY pk.id DESC
    LIMIT ?
");
$stmt->bind_param('si', $status, $limit);
$stmt->execute();
$battles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

json_success(['battles' => $battles], 'PK battles loaded');
