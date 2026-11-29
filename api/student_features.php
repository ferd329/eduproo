<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function student_features_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function student_features_read(): array {
    $path = DATA_DIR . 'wishlists.json';
    if (!is_file($path)) return [];
    $items = json_decode((string)file_get_contents($path), true);
    if (!is_array($items)) throw new RuntimeException('No se pudo leer tu lista de deseos.');
    return $items;
}

function student_features_write(array $items): void {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar tu lista de deseos.');
    }
    $path = DATA_DIR . 'wishlists.json';
    $lock = fopen($path . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('No se pudo actualizar tu lista de deseos.');
    }
    try {
        if (file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('No se pudo actualizar tu lista de deseos.');
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$user = auth_require_login();
$action = (string)($_GET['action'] ?? '');

if ($action === 'wishlist') {
    $items = student_features_read();
    foreach ($items as $item) {
        if ((int)($item['userId'] ?? 0) === (int)$user['id']) {
            student_features_response(['ok' => true, 'courseIds' => array_values(array_map('intval', $item['courseIds'] ?? []))]);
        }
    }
    student_features_response(['ok' => true, 'courseIds' => []]);
}

if ($action === 'wishlist_set') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') student_features_response(['ok' => false, 'error' => 'Usa POST para actualizar tu lista.'], 405);
    $body = json_decode((string)file_get_contents('php://input'), true);
    $ids = is_array($body) ? ($body['courseIds'] ?? null) : null;
    if (!is_array($ids) || count($ids) > 6) student_features_response(['ok' => false, 'error' => 'La lista de cursos no es válida.'], 400);
    foreach ($ids as $id) {
        if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || (int)$id < 1 || (int)$id > 6) {
            student_features_response(['ok' => false, 'error' => 'La lista contiene un curso inválido.'], 400);
        }
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $items = student_features_read();
    $found = false;
    foreach ($items as $index => $item) {
        if ((int)($item['userId'] ?? 0) !== (int)$user['id']) continue;
        $items[$index] = ['userId' => (int)$user['id'], 'courseIds' => $ids, 'updatedAt' => date('c')];
        $found = true;
        break;
    }
    if (!$found) $items[] = ['userId' => (int)$user['id'], 'courseIds' => $ids, 'updatedAt' => date('c')];
    student_features_write($items);
    student_features_response(['ok' => true, 'courseIds' => $ids]);
}

student_features_response(['ok' => false, 'error' => 'Acción desconocida.'], 404);
