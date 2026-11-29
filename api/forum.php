<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/learning_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function forum_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function forum_body(): array {
    $body = json_decode((string)file_get_contents('php://input'), true);
    return is_array($body) ? $body : $_POST;
}

function forum_read(string $filename): array {
    $path = DATA_DIR . $filename;
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el foro.');
    }
    if (!is_file($path)) return [];
    $data = json_decode((string)file_get_contents($path), true);
    if (!is_array($data)) throw new RuntimeException('El almacenamiento del foro no se puede leer.');
    return $data;
}

function forum_write(string $filename, array $data): void {
    $path = DATA_DIR . $filename;
    $handle = fopen($path . '.lock', 'c');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        throw new RuntimeException('No se pudo guardar el mensaje.');
    }
    try {
        $storedData = $filename === 'forum-rate-limits.json' ? $data : array_values($data);
        if (file_put_contents($path, json_encode($storedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar el mensaje.');
        }
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function forum_course_access(array $user, int $courseId): void {
    if ($courseId < 1 || $courseId > 6) forum_response(['ok' => false, 'error' => 'Curso inválido.'], 400);
    if (($user['role'] ?? '') !== 'admin' && !learning_has_course_access((string)$user['email'], $courseId)) {
        forum_response(['ok' => false, 'error' => 'Necesitas acceso activo a este curso para participar en su foro.'], 403);
    }
}

$action = (string)($_GET['action'] ?? '');
$user = auth_require_login();

if ($action === 'list') {
    $courseId = (int)($_GET['courseId'] ?? 0);
    forum_course_access($user, $courseId);
    $posts = array_values(array_filter(
        forum_read('forum_posts.json'),
        static fn($post) => (int)($post['courseId'] ?? 0) === $courseId && ($post['status'] ?? 'visible') === 'visible'
    ));
    usort($posts, static fn($a, $b) => strcmp((string)($a['createdAt'] ?? ''), (string)($b['createdAt'] ?? '')));
    forum_response(['ok' => true, 'posts' => array_slice($posts, -100)]);
}

if ($action === 'create') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') forum_response(['ok' => false, 'error' => 'Usa POST para publicar.'], 405);
    $body = forum_body();
    $courseId = (int)($body['courseId'] ?? 0);
    forum_course_access($user, $courseId);
    $message = trim((string)($body['message'] ?? ''));
    if (mb_strlen($message) < 2 || mb_strlen($message) > 1000) {
        forum_response(['ok' => false, 'error' => 'El mensaje debe tener entre 2 y 1000 caracteres.'], 400);
    }

    $limits = forum_read('forum-rate-limits.json');
    $now = time();
    $key = (string)(int)$user['id'];
    $recent = array_values(array_filter($limits[$key] ?? [], static fn($time) => (int)$time > $now - 3600));
    if (count($recent) >= 20) forum_response(['ok' => false, 'error' => 'Alcanzaste el límite de publicaciones por hora.'], 429);
    $recent[] = $now;
    $limits[$key] = $recent;
    forum_write('forum-rate-limits.json', $limits);

    $posts = forum_read('forum_posts.json');
    $posts[] = [
        'id' => bin2hex(random_bytes(12)),
        'courseId' => $courseId,
        'userId' => (int)$user['id'],
        'authorName' => trim((string)($user['name'] ?? 'Estudiante')),
        'message' => $message,
        'status' => 'visible',
        'createdAt' => date('c'),
    ];
    forum_write('forum_posts.json', $posts);
    forum_response(['ok' => true, 'message' => 'Tu mensaje se publicó en el foro.']);
}

if ($action === 'delete') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') forum_response(['ok' => false, 'error' => 'Usa POST para eliminar.'], 405);
    $body = forum_body();
    $id = trim((string)($body['id'] ?? ''));
    if (!preg_match('/^[a-f0-9]{24}$/', $id)) forum_response(['ok' => false, 'error' => 'Mensaje inválido.'], 400);
    $posts = forum_read('forum_posts.json');
    $found = false;
    foreach ($posts as $index => $post) {
        if (($post['id'] ?? '') !== $id) continue;
        if (($user['role'] ?? '') !== 'admin' && (int)($post['userId'] ?? 0) !== (int)$user['id']) {
            forum_response(['ok' => false, 'error' => 'Solo puedes eliminar tus propios mensajes.'], 403);
        }
        unset($posts[$index]);
        $found = true;
        break;
    }
    if (!$found) forum_response(['ok' => false, 'error' => 'Mensaje no encontrado.'], 404);
    forum_write('forum_posts.json', $posts);
    forum_response(['ok' => true, 'message' => 'Mensaje eliminado.']);
}

if ($action === 'admin_list') {
    auth_require_role(['admin']);
    $posts = forum_read('forum_posts.json');
    usort($posts, static fn($a, $b) => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? '')));
    forum_response(['ok' => true, 'posts' => array_slice($posts, 0, 500)]);
}

forum_response(['ok' => false, 'error' => 'Acción desconocida.'], 404);
