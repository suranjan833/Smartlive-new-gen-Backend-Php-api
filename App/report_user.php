<?php

/**
 * POST /App/report_user.php   (Authorization: Bearer <token>)
 * Body: { "target_user_id"?: 5, "stream_id"?: 1, "room_id"?: 2, "reason": "Spam/Abuse", "details"?: "..." }
 * Reports a user, stream, or audio room for moderation.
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

$reporterId   = (int) $user['id'];
$targetUserId = field('target_user_id') ? (int) field('target_user_id') : null;
$streamId     = field('stream_id') ? (int) field('stream_id') : null;
$roomId       = field('room_id') ? (int) field('room_id') : null;
$reason       = trim((string) field('reason', ''));
$details      = trim((string) field('details', ''));

if ($reason === '') {
    json_error('reason is required', 422);
}

$stmt = $conn->prepare('
    INSERT INTO user_reports (reporter_id, target_user_id, stream_id, room_id, reason, details)
    VALUES (?, ?, ?, ?, ?, ?)
');
$stmt->bind_param('iiiiss', $reporterId, $targetUserId, $streamId, $roomId, $reason, $details);
$stmt->execute();
$reportId = (int) $conn->insert_id;
$stmt->close();

json_success(['report_id' => $reportId, 'status' => 'pending'], 'Report submitted. Our moderation team will review it.', 201);
