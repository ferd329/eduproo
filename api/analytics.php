<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function analytics_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function analytics_read(): array {
    $path = DATA_DIR . 'analytics-events.json';
    if (!is_file($path)) return [];
    $events = json_decode((string)file_get_contents($path), true);
    if (!is_array($events)) throw new RuntimeException('No se pudo leer el registro de analítica.');
    return $events;
}

function analytics_store(array $event): void {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el registro de analítica.');
    }
    $path = DATA_DIR . 'analytics-events.json';
    $lock = fopen($path . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('No se pudo guardar el evento.');
    }
    try {
        $events = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
        if (!is_array($events)) $events = [];
        $events[] = $event;
        if (count($events) > 20000) $events = array_slice($events, -20000);
        if (file_put_contents($path, json_encode($events, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar el evento.');
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$action = (string)($_GET['action'] ?? '');

if ($action === 'track') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') analytics_response(['ok' => false, 'error' => 'Usa POST para registrar eventos.'], 405);
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) analytics_response(['ok' => false, 'error' => 'Evento inválido.'], 400);
    $event = trim((string)($body['event'] ?? ''));
    $page = trim((string)($body['page'] ?? ''));
    $allowedEvents = ['page_view', 'course_open', 'checkout_start', 'coupon_apply', 'discussion_post'];
    $allowedPages = ['index.html', 'curso.html', 'checkout.html', 'dashboard.html', 'empresas.html', 'ayuda.html', 'blog.html', 'faq.html'];
    if (!in_array($event, $allowedEvents, true) || !in_array($page, $allowedPages, true)) {
        analytics_response(['ok' => false, 'error' => 'Evento o página no permitidos.'], 400);
    }
    $courseId = filter_var($body['courseId'] ?? null, FILTER_VALIDATE_INT);
    if ($courseId !== false && ($courseId < 1 || $courseId > 6)) {
        analytics_response(['ok' => false, 'error' => 'Curso inválido.'], 400);
    }
    analytics_store([
        'event' => $event,
        'page' => $page,
        'courseId' => $courseId === false ? null : $courseId,
        'createdAt' => date('c'),
    ]);
    analytics_response(['ok' => true]);
}

if ($action === 'report') {
    auth_require_role(['admin']);
    $cutoff = strtotime('-30 days');
    $events = array_values(array_filter(analytics_read(), static function ($event) use ($cutoff) {
        $time = strtotime((string)($event['createdAt'] ?? ''));
        return $time !== false && $time >= $cutoff;
    }));
    $eventCounts = [];
    $pageCounts = [];
    $courseCounts = [];
    $dailyCounts = [];
    foreach ($events as $event) {
        $name = (string)($event['event'] ?? 'unknown');
        $page = (string)($event['page'] ?? 'unknown');
        $eventCounts[$name] = ($eventCounts[$name] ?? 0) + 1;
        if ($name === 'page_view') $pageCounts[$page] = ($pageCounts[$page] ?? 0) + 1;
        if (!empty($event['courseId'])) {
            $course = (string)(int)$event['courseId'];
            $courseCounts[$course] = ($courseCounts[$course] ?? 0) + 1;
        }
        $day = substr((string)($event['createdAt'] ?? ''), 0, 10);
        if ($day !== '') $dailyCounts[$day] = ($dailyCounts[$day] ?? 0) + 1;
    }
    arsort($pageCounts);
    ksort($dailyCounts);
    analytics_response([
        'ok' => true,
        'periodDays' => 30,
        'totalEvents' => count($events),
        'pageViews' => (int)($eventCounts['page_view'] ?? 0),
        'eventCounts' => $eventCounts,
        'topPages' => $pageCounts,
        'courseViews' => $courseCounts,
        'daily' => $dailyCounts,
        'consentRequired' => true,
    ]);
}

analytics_response(['ok' => false, 'error' => 'Acción desconocida.'], 404);
