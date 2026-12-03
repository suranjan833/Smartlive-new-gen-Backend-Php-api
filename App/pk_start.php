<?php

/**
 * POST /App/pk_start.php   (Authorization: Bearer <token>)
 * Body: { "stream1_id": 1, "stream2_id": 2, "duration_seconds"?: 120 }
 * Starts a PK battle between two live streams (or creates a match).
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

$stream1Id = (int) field('stream1_id', 0);
$stream2Id = (int) field('stream2_id', 0);
$duration  = max(60, min(600, (int) field('duration_seconds', 120)));

$host1Id = (int) $user['id'];
$host2Id = (int) field('host2_id', 0);

if ($stream1Id > 0) {
    $stmt = $conn->prepare('SELECT user_id FROM streams WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $stream1Id);
    $stmt->execute();
    $s1 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($s1) $host1Id = (int) $s1['user_id'];
}

if ($stream2Id > 0 && $host2Id <= 0) {
    $stmt = $conn->prepare('SELECT user_id FROM streams WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $stream2Id);
    $stmt->execute();
    $s2 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($s2) $host2Id = (int) $s2['user_id'];
}

if ($host2Id <= 0) {
    $host2Id = $host1Id;
}

$stmt = $conn->prepare('
    INSERT INTO pk_battles (stream1_id, stream2_id, host1_id, host2_id, duration_seconds, status)
    VALUES (?, ?, ?, ?, ?, "live")
');
$stmt->bind_param('iiiii', $stream1Id, $stream2Id, $host1Id, $host2Id, $duration);
$stmt->execute();
$battleId = (int) $conn->insert_id;
$stmt->close();

json_success([
    'battle_id'        => $battleId,
    'stream1_id'       => $stream1Id,
    'stream2_id'       => $stream2Id,
    'host1_id'         => $host1Id,
    'host2_id'         => $host2Id,
    'score1'           => 0,
    'score2'           => 0,
    'duration_seconds' => $duration,
    'status'           => 'live',
], 'PK battle started', 201);
