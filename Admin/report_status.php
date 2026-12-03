<?php

/**
 * POST /Admin/report_status.php   (Authorization: Bearer <admin token>)
 * Body: { "report_id": 1, "status": "reviewed|resolved|pending", "block_target"?: false }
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
require_permission($account, 'users', 'edit');

$reportId    = (int) (field('report_id') ?? field('id') ?? 0);
$status      = strtolower(trim((string) field('status', 'resolved')));
$blockTarget = (bool) field('block_target', false);

if ($reportId <= 0 || !in_array($status, ['pending', 'reviewed', 'resolved'], true)) {
    json_error('Valid report_id and status are required', 422);
}

$stmt = $conn->prepare('UPDATE user_reports SET status = ? WHERE id = ?');
$stmt->bind_param('si', $status, $reportId);
$stmt->execute();
$stmt->close();

if ($blockTarget) {
    $stmt = $conn->prepare('SELECT target_user_id FROM user_reports WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $reportId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row && !empty($row['target_user_id'])) {
        $tid = (int) $row['target_user_id'];
        $stmt = $conn->prepare("UPDATE users SET status = 'blocked' WHERE id = ?");
        $stmt->bind_param('i', $tid);
        $stmt->execute();
        $stmt->close();
    }
}

json_success(['report_id' => $reportId, 'status' => $status], 'Report updated');
