<?php

/**
 * GET /Admin/pk_battles.php   (Authorization: Bearer <admin token>)
 * Lists PK battles with host names & scores.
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
require_permission($account, 'streams', 'view');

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

$status = $_GET['status'] ?? 'all';
$whereSql = ($status === 'live' || $status === 'ended') ? "WHERE pk.status = ?" : '';

$sql = "
    SELECT pk.*, u1.name AS host1_name, u2.name AS host2_name
    FROM pk_battles pk
    LEFT JOIN users u1 ON u1.id = pk.host1_id
    LEFT JOIN users u2 ON u2.id = pk.host2_id
    {$whereSql}
    ORDER BY pk.id DESC
    LIMIT 50
";
$stmt = $conn->prepare($sql);
if ($whereSql !== '') {
    $stmt->bind_param('s', $status);
}
$stmt->execute();
$battles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

json_success(['battles' => $battles], 'PK battles loaded');
