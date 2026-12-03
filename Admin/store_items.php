<?php

/**
 * /Admin/store_items.php   (Authorization: Bearer <admin token>)
 *   GET    -> list store items (frames, rides, badges, bubbles)
 *   POST   -> create item { name, type, coins, days, image_url? }
 *   PUT    -> ?id=5 update item
 *   DELETE -> ?id=5 delete item
 */

require_once __DIR__ . '/../utils/cors.php';
require_once __DIR__ . '/../utils/db.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/validation.php';
require_once __DIR__ . '/../utils/auth.php';

$conn = db();
$account = require_admin($conn);
require_permission($account, 'gifts', $_SERVER['REQUEST_METHOD'] === 'GET' ? 'view' : 'edit');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $res = $conn->query('SELECT * FROM store_items ORDER BY id DESC');
    $items = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    json_success(['items' => $items], 'Store items loaded');
}

if ($method === 'POST') {
    $name     = trim((string) field('name', ''));
    $type     = strtolower(trim((string) field('type', 'frame')));
    $coins    = max(0, (int) field('coins', 100));
    $days     = max(1, (int) field('days', 30));
    $imageUrl = trim((string) field('image_url', '✨'));
    $active   = (int) field('active', 1);

    if ($name === '') json_error('name is required', 422);
    if (!in_array($type, ['frame', 'ride', 'entry', 'badge', 'bubble'], true)) {
        $type = 'frame';
    }

    $stmt = $conn->prepare('INSERT INTO store_items (name, type, coins, days, image_url, active) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('ssiisi', $name, $type, $coins, $days, $imageUrl, $active);
    $stmt->execute();
    $id = (int) $conn->insert_id;
    $stmt->close();

    json_success(['id' => $id], 'Store item created', 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($_GET['id'] ?? field('id', 0));
    if ($id <= 0) json_error('id is required', 422);

    $name     = trim((string) field('name', ''));
    $type     = strtolower(trim((string) field('type', 'frame')));
    $coins    = max(0, (int) field('coins', 100));
    $days     = max(1, (int) field('days', 30));
    $imageUrl = trim((string) field('image_url', '✨'));
    $active   = (int) field('active', 1);

    $stmt = $conn->prepare('UPDATE store_items SET name = ?, type = ?, coins = ?, days = ?, image_url = ?, active = ? WHERE id = ?');
    $stmt->bind_param('ssiisii', $name, $type, $coins, $days, $imageUrl, $active, $id);
    $stmt->execute();
    $stmt->close();

    json_success(['id' => $id], 'Store item updated');
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? field('id', 0));
    if ($id <= 0) json_error('id is required', 422);

    $stmt = $conn->prepare('DELETE FROM store_items WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    json_success(['id' => $id], 'Store item deleted');
}

json_error('Method not allowed', 405);
