<?php

/**
 * POST /Admin/audio_room_end.php   (Authorization: Bearer <admin token>)
 * Body: { "room_id": 105 }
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
$account = require_admin($conn);
require_permission($account, 'streams', 'edit');

$roomId = (int) (field('room_id') ?? field('id') ?? 0);
if ($roomId <= 0) {
    json_error('room_id is required', 422);
}

$stmt = $conn->prepare("UPDATE audio_rooms SET status = 'ended', ended_at = NOW() WHERE id = ?");
$stmt->bind_param('i', $roomId);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

if ($affected === 0) {
    json_error('Audio room not found', 404);
}

$stmt = $conn->prepare('DELETE FROM room_seats WHERE room_id = ?');
$stmt->bind_param('i', $roomId);
$stmt->execute();
$stmt->close();

json_success(['room_id' => $roomId, 'status' => 'ended'], 'Audio room ended by admin');
