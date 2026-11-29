<?php
// ============================================================
// REVIEWS API – Reseñas por curso con cuenta y moderación
// ============================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    edupro_json_error('Error interno del servidor.', "Error PHP: {$errstr} en {$errfile}:{$errline}");
});
set_exception_handler(function ($e) {
    edupro_json_error('Error interno del servidor.', 'Excepción: ' . $e->getMessage());
});

function rev_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function rev_err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function rev_body(): array {
    $raw = file_get_contents('php://input');
    $b = json_decode($raw, true);
    return is_array($b) ? $b : $_POST;
}

function reviews_file(): string {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new \RuntimeException('No se pudo crear el directorio de datos.');
    }
    $path = DATA_DIR . 'reviews.json';
    if (!file_exists($path)) {
        file_put_contents($path, "[]");
    }
    return $path;
}

function read_reviews(): array {
    $raw = file_get_contents(reviews_file());
    $decoded = $raw ? json_decode($raw, true) : [];
    return is_array($decoded) ? $decoded : [];
}

function write_reviews(array $reviews): void {
    file_put_contents(reviews_file(), json_encode(array_values($reviews), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function find_active_reviewer(string $email): ?array {
    $usersPath = DATA_DIR . 'users.json';
    if (!file_exists($usersPath)) return null;
    $users = json_decode((string)file_get_contents($usersPath), true);
    if (!is_array($users)) return null;
    $target = strtolower(trim($email));
    foreach ($users as $u) {
        if (strtolower(trim((string)($u['email'] ?? ''))) === $target && ($u['status'] ?? '') === 'activo') {
            return $u;
        }
    }
    return null;
}

function compute_stats(array $approved): array {
    $byCourse = [];
    $totalSum = 0;
    $totalCount = 0;

    foreach ($approved as $r) {
        $cid = (int)($r['courseId'] ?? 0);
        $rating = max(1, min(5, (int)($r['rating'] ?? 5)));
        $totalSum += $rating;
        $totalCount++;
        if ($cid > 0) {
            if (!isset($byCourse[$cid])) $byCourse[$cid] = ['sum' => 0, 'count' => 0];
            $byCourse[$cid]['sum'] += $rating;
            $byCourse[$cid]['count']++;
        }
    }

    $stats = [];
    foreach ($byCourse as $cid => $acc) {
        $stats[(string)$cid] = [
            'avg'   => round($acc['sum'] / $acc['count'], 1),
            'count' => $acc['count'],
        ];
    }

    return [
        'byCourse' => $stats,
        'overall'  => [
            'avg'   => $totalCount ? round($totalSum / $totalCount, 1) : 0,
            'count' => $totalCount,
        ],
    ];
}

$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $courseId = isset($_GET['courseId']) ? (int)$_GET['courseId'] : 0;
        $reviews = read_reviews();
        $approved = array_values(array_filter(
            $reviews,
            fn($r) => ($r['status'] ?? 'aprobada') === 'aprobada'
        ));
        usort($approved, fn($a, $b) => strcmp($b['createdAt'] ?? '', $a['createdAt'] ?? ''));

        $stats = compute_stats($approved);
        $filtered = $courseId > 0
            ? array_values(array_filter($approved, fn($r) => (int)($r['courseId'] ?? 0) === $courseId))
            : $approved;

        rev_ok([
            'reviews' => $filtered,
            'stats'   => $stats['byCourse'],
            'overall' => $stats['overall'],
        ]);

    case 'create':
        $b = rev_body();
        $name     = trim((string)($b['name'] ?? ''));
        $email    = trim((string)($b['email'] ?? ''));
        $courseId = (int)($b['courseId'] ?? 0);
        $course   = trim((string)($b['course'] ?? ''));
        $comment  = trim((string)($b['comment'] ?? ''));
        $rating   = (int)($b['rating'] ?? 5);

        $reviewer = auth_current_session_user();
        if (!$reviewer) {
            rev_err('Debes iniciar sesión con tu cuenta para poder publicar una reseña.', 401);
        }
        $email = (string)$reviewer['email'];

        if (!$name && $reviewer) $name = $reviewer['name'];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            rev_err('Escribe tu nombre (entre 2 y 80 caracteres).');
        }
        if ($rating < 1 || $rating > 5) {
            rev_err('La calificación debe estar entre 1 y 5 estrellas.');
        }
        if (mb_strlen($comment) < 6 || mb_strlen($comment) > 500) {
            rev_err('Escribe una reseña de entre 6 y 500 caracteres.');
        }

        $reviews = read_reviews();
        $newId = count($reviews) ? (int)max(array_column($reviews, 'id')) + 1 : 1;

        $review = [
            'id'        => $newId,
            'courseId'  => $courseId,
            'course'    => $course ?: 'Plataforma EduPro',
            'name'      => $name,
            'email'     => strtolower($email),
            'rating'    => $rating,
            'comment'   => $comment,
            'status'    => 'pendiente',
            'date'      => date('Y-m-d'),
            'createdAt' => date('c'),
        ];

        $reviews[] = $review;
        write_reviews($reviews);
        rev_ok([
            'message' => 'Reseña enviada. Quedará visible una vez aprobada por el administrador.',
            'review'  => $review,
        ]);

    case 'admin_list':
        auth_require_role(['admin']);
        $reviews = read_reviews();
        usort($reviews, fn($a, $b) => strcmp($b['createdAt'] ?? '', $a['createdAt'] ?? ''));
        rev_ok(['reviews' => $reviews]);

    case 'moderate':
        auth_require_role(['admin']);
        $b = rev_body();
        $id     = (int)($b['id'] ?? 0);
        $status = trim((string)($b['status'] ?? ''));
        if (!$id || !in_array($status, ['aprobada', 'rechazada', 'pendiente'], true)) {
            rev_err('ID o estado de moderación inválido.');
        }
        $reviews = read_reviews();
        $found = false;
        foreach ($reviews as &$r) {
            if ((int)$r['id'] === $id) {
                $r['status'] = $status;
                $found = true;
                break;
            }
        }
        if (!$found) rev_err('Reseña no encontrada.', 404);
        write_reviews($reviews);
        rev_ok(['message' => 'Estado actualizado.']);

    case 'delete':
        auth_require_role(['admin']);
        $b = rev_body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) rev_err('ID requerido.');
        $reviews = array_values(array_filter(read_reviews(), fn($r) => (int)$r['id'] !== $id));
        write_reviews($reviews);
        rev_ok(['message' => 'Reseña eliminada.']);

    default:
        rev_err('Acción desconocida.', 404);
}
