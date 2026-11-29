<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function push_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function push_subscriptions(): array {
    $path = DATA_DIR . 'push-subscriptions.json';
    if (!is_file($path)) return [];
    $items = json_decode((string)file_get_contents($path), true);
    if (!is_array($items)) throw new RuntimeException('No se pudieron leer las notificaciones registradas.');
    return $items;
}

function push_save(array $items): void {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el servicio de notificaciones.');
    }
    $path = DATA_DIR . 'push-subscriptions.json';
    $lock = fopen($path . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('No se pudo actualizar la configuración de notificaciones.');
    }
    try {
        if (file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('No se pudo actualizar la configuración de notificaciones.');
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$action = (string)($_GET['action'] ?? '');

if ($action === 'public_key') {
    $key = defined('VAPID_PUBLIC_KEY') ? VAPID_PUBLIC_KEY : '';
    push_response(['ok' => true, 'configured' => $key !== '', 'publicKey' => $key]);
}

$user = auth_require_login();
$body = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];

if ($action === 'subscribe') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') push_response(['ok' => false, 'error' => 'Usa POST para registrar notificaciones.'], 405);
    $subscription = $body['subscription'] ?? null;
    $endpoint = is_array($subscription) ? trim((string)($subscription['endpoint'] ?? '')) : '';
    $keys = is_array($subscription) ? ($subscription['keys'] ?? []) : [];
    if (!filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https'
        || !is_array($keys) || empty($keys['p256dh']) || empty($keys['auth'])) {
        push_response(['ok' => false, 'error' => 'La suscripción del navegador no es válida.'], 400);
    }
    $items = push_subscriptions();
    $hash = hash('sha256', $endpoint);
    $record = [
        'id' => $hash,
        'userId' => (int)$user['id'],
        'subscription' => $subscription,
        'updatedAt' => date('c'),
    ];
    $found = false;
    foreach ($items as $index => $item) {
        if (($item['id'] ?? '') !== $hash) continue;
        $items[$index] = $record;
        $found = true;
        break;
    }
    if (!$found) $items[] = $record;
    push_save($items);
    push_response(['ok' => true, 'message' => 'Este dispositivo quedó registrado para recibir notificaciones.']);
}

if ($action === 'unsubscribe') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') push_response(['ok' => false, 'error' => 'Usa POST para desactivar notificaciones.'], 405);
    $endpoint = trim((string)($body['endpoint'] ?? ''));
    if ($endpoint === '') push_response(['ok' => false, 'error' => 'No se encontró la suscripción del dispositivo.'], 400);
    $hash = hash('sha256', $endpoint);
    $items = array_values(array_filter(push_subscriptions(), static fn($item) =>
        !hash_equals((string)($item['id'] ?? ''), $hash) || (int)($item['userId'] ?? 0) !== (int)$user['id']
    ));
    push_save($items);
    push_response(['ok' => true]);
}

push_response(['ok' => false, 'error' => 'Acción desconocida.'], 404);
