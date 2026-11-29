<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/CourseRepository.php';
require_once __DIR__ . '/jwt.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

set_exception_handler(static function (Throwable $error): void {
    edupro_json_error(
        'No se pudo completar la operación del catálogo.',
        'Error en API de cursos: ' . $error->getMessage()
    );
});

function courses_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function courses_body(): array {
    $decoded = json_decode((string)file_get_contents('php://input'), true);
    return is_array($decoded) ? $decoded : [];
}

function courses_validate(array $input): array {
    $name = trim((string)($input['name'] ?? ''));
    $category = trim((string)($input['category'] ?? ''));
    $instructor = trim((string)($input['instructor'] ?? ''));
    $description = trim((string)($input['description'] ?? ''));
    $level = trim((string)($input['level'] ?? ''));
    $status = trim((string)($input['status'] ?? ''));
    $hours = filter_var($input['hours'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($name === '' || mb_strlen($name) > 160) courses_response(['ok' => false, 'error' => 'El nombre es obligatorio y no debe exceder 160 caracteres.'], 422);
    if ($category === '' || mb_strlen($category) > 100) courses_response(['ok' => false, 'error' => 'La categoría es obligatoria y no debe exceder 100 caracteres.'], 422);
    if ($instructor === '' || mb_strlen($instructor) > 120) courses_response(['ok' => false, 'error' => 'El instructor es obligatorio y no debe exceder 120 caracteres.'], 422);
    if ($description === '' || mb_strlen($description) > 3000) courses_response(['ok' => false, 'error' => 'La descripción es obligatoria y no debe exceder 3000 caracteres.'], 422);
    if ($hours === false || $hours < 1 || $hours > 1000) courses_response(['ok' => false, 'error' => 'Las horas deben estar entre 1 y 1000.'], 422);
    if (!in_array($level, ['Principiante', 'Intermedio', 'Avanzado'], true)) courses_response(['ok' => false, 'error' => 'Selecciona un nivel válido.'], 422);
    if (!in_array($status, ['activo', 'inactivo'], true)) courses_response(['ok' => false, 'error' => 'Selecciona un estado válido.'], 422);
    if ($price === false || !is_finite((float)$price) || $price < 0 || $price > 1000000) courses_response(['ok' => false, 'error' => 'El precio debe estar entre 0 y 1,000,000.'], 422);

    return [
        'name' => $name,
        'category' => $category,
        'instructor' => $instructor,
        'description' => $description,
        'hours' => $hours,
        'level' => $level,
        'price' => round((float)$price, 2),
        'status' => $status,
    ];
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    header('Allow: GET, POST, PUT, DELETE, OPTIONS');
    http_response_code(204);
    exit;
}

$repository = new CourseRepository(edupro_database());

if ($method === 'GET') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    $payload = ['ok' => true];
    if (isset($_GET['id'])) {
        if ($id === false || $id < 1) courses_response(['ok' => false, 'error' => 'Identificador de curso inválido.'], 400);
        $course = $repository->find($id);
        if (!$course) courses_response(['ok' => false, 'error' => 'No se encontró el curso.'], 404);
        $payload['course'] = $course;
    } else {
        $payload['courses'] = $repository->all();
    }

    $currentUser = auth_current_session_user();
    if ($currentUser && ($currentUser['role'] ?? '') === 'admin') {
        if (empty($_SESSION['courses_csrf_token'])) {
            $_SESSION['courses_csrf_token'] = bin2hex(random_bytes(32));
        }
        $payload['csrfToken'] = $_SESSION['courses_csrf_token'];
        $payload['accessToken'] = edupro_jwt_issue($currentUser);
    }
    courses_response($payload);
}

if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE, OPTIONS');
    courses_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
    if (!edupro_jwt_admin(trim($matches[1]))) {
        courses_response(['ok' => false, 'error' => 'El token de administrador no es válido o expiró.'], 401);
    }
} else {
    auth_require_role(['admin']);
}
$csrfToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$sessionToken = (string)($_SESSION['courses_csrf_token'] ?? '');
if ($csrfToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
    courses_response(['ok' => false, 'error' => 'La sesión del formulario expiró. Recarga el catálogo e inténtalo de nuevo.'], 419);
}

if ($method === 'POST') {
    courses_response(['ok' => true, 'course' => $repository->create(courses_validate(courses_body()))], 201);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id < 1) courses_response(['ok' => false, 'error' => 'Identificador de curso inválido.'], 400);

if ($method === 'PUT') {
    $course = $repository->update($id, courses_validate(courses_body()));
    if (!$course) courses_response(['ok' => false, 'error' => 'No se encontró el curso.'], 404);
    courses_response(['ok' => true, 'course' => $course]);
}

if (!$repository->delete($id)) courses_response(['ok' => false, 'error' => 'No se encontró el curso.'], 404);
courses_response(['ok' => true, 'deletedId' => $id]);
