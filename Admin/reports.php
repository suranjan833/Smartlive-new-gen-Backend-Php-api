<?php

/**
 * GET /Admin/reports.php   (Authorization: Bearer <admin token>)
 * Lists user/stream/room moderation reports.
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
require_permission($account, 'users', 'view');

$conn->query("
    CREATE TABLE IF NOT EXISTS `user_reports` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `reporter_id` INT UNSIGNED NOT NULL,
        `target_user_id` INT UNSIGNED NULL,
        `stream_id` INT UNSIGNED NULL,
        `room_id` INT UNSIGNED NULL,
        `reason` VARCHAR(100) NOT NULL,
        `details` TEXT NULL,
        `status` ENUM('pending','reviewed','resolved') NOT NULL DEFAULT 'pending',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_ur_status` (`status`, `id`)
    ) ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$status = $_GET['status'] ?? 'all';
$whereSql = in_array($status, ['pending', 'reviewed', 'resolved'], true) ? 'WHERE r.status = ?' : '';

$stmt = $conn->prepare("
    SELECT r.*, u1.name AS reporter_name, u2.name AS target_user_name
    FROM user_reports r
    LEFT JOIN users u1 ON u1.id = r.reporter_id
    LEFT JOIN users u2 ON u2.id = r.target_user_id
    {$whereSql}
    ORDER BY r.id DESC
    LIMIT 100
");
if ($whereSql !== '') {
    $stmt->bind_param('s', $status);
}
$stmt->execute();
$reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

json_success(['reports' => $reports], 'Reports loaded');
