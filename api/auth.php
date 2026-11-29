<?php
// ============================================================
// AUTH API – Autenticación, registro y recuperación
// ============================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    edupro_json_error('Error interno del servidor.', "Error PHP: {$errstr} en {$errfile}:{$errline}");
});

set_exception_handler(function ($e) {
    edupro_json_error('Error interno del servidor.', 'Excepción: ' . $e->getMessage());
});
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/mailer.php';

function auth_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function auth_err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function auth_body(): array {
    $raw = file_get_contents('php://input');
    $json = $raw ? json_decode($raw, true) : null;
    return is_array($json) ? $json : $_POST;
}

function sanitize_user(array $user): array {
    unset($user['password'], $user['token'], $user['token_exp']);
    return $user;
}

function start_user_session(array $user): void {
    session_regenerate_id(true);
    $_SESSION['uid']   = (int)$user['id'];
    $_SESSION['role']  = (string)$user['role'];
    $_SESSION['email'] = (string)$user['email'];
    $_SESSION['name']  = (string)$user['name'];
}

$action = $_GET['action'] ?? '';
$users  = new Users();

switch ($action) {
    case 'test':
        if (!IS_LOCAL_ENV) {
            auth_err('No disponible.', 404);
        }
        auth_ok([
            'status' => 'API auth funcionando',
            'php'    => PHP_VERSION,
        ]);

    case 'login':
        $b        = auth_body();
        $email    = trim((string)($b['email'] ?? ''));
        $password = (string)($b['password'] ?? '');

        if ($email === '' || $password === '') {
            auth_err('Ingresa tu correo y contraseña.');
        }

        $existing = $users->findByEmail($email);
        if ($existing && ($existing['status'] ?? '') !== 'activo') {
            auth_err('Tu cuenta está inactiva. Contacta al administrador.', 403);
        }

        $user = $users->verify($email, $password);
        if (!$user) {
            auth_err('Correo o contraseña incorrectos.', 401);
        }

        start_user_session($user);
        auth_ok(['user' => sanitize_user($user)]);

    case 'register':
        $b         = auth_body();
        $name      = trim((string)($b['name'] ?? ''));
        $email     = trim((string)($b['email'] ?? ''));
        $password  = (string)($b['password'] ?? '');
        $password2 = isset($b['password2']) ? (string)$b['password2'] : null;

        if (mb_strlen($name) < 2) {
            auth_err('Ingresa tu nombre completo (mínimo 2 caracteres).');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            auth_err('Ingresa un correo electrónico válido.');
        }
        if (strlen($password) < 12) {
            auth_err('La contraseña debe tener al menos 12 caracteres.');
        }
        if ($password2 !== null && $password !== $password2) {
            auth_err('Las contraseñas no coinciden.');
        }

        foreach ($users->getAll() as $existingUser) {
            if (($existingUser['role'] ?? '') === 'estudiante') {
                auth_err('El registro está limitado: ya existe la única cuenta de estudiante.', 409);
            }
        }

        $user = $users->create($name, $email, $password, 'estudiante');
        if (!$user) {
            auth_err('Este correo ya está registrado.', 409);
        }

        $mailSent = false;
        try {
            $mailer   = new Mailer();
            $mailSent = $mailer->welcomeStudent($user['email'], $user['name']);
        } catch (\Throwable $e) {
            error_log('[Auth] Error enviando correo de bienvenida: ' . $e->getMessage());
        }

        start_user_session($user);
        auth_ok([
            'user'      => sanitize_user($user),
            'mail_sent' => $mailSent,
        ]);

    case 'verify':
        $uid = (int)($_SESSION['uid'] ?? 0);
        if ($uid <= 0) {
            auth_err('No hay sesión activa.', 401);
        }
        $user = $users->findById($uid);
        if (!$user || ($user['status'] ?? '') !== 'activo') {
            auth_err('Sesión no válida o usuario inactivo.', 401);
        }
        auth_ok(['user' => sanitize_user($user)]);

    case 'update_profile':
        $sessionUser = auth_require_login();
        $b = auth_body();
        $name = trim((string)($b['name'] ?? ''));
        $avatarColor = trim((string)($b['avatarColor'] ?? ''));
        $allowedColors = ['#2563eb', '#0284c7', '#1d4ed8', '#0369a1', '#1e40af', '#075985'];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            auth_err('El nombre debe tener entre 2 y 120 caracteres.');
        }
        if (!in_array($avatarColor, $allowedColors, true)) {
            auth_err('Selecciona un color de avatar válido.');
        }
        $updated = $users->updateUser((int)$sessionUser['id'], [
            'name' => $name,
            'avatarColor' => $avatarColor,
        ]);
        if (!$updated) auth_err('No se pudo actualizar el perfil.', 500);
        $_SESSION['name'] = $name;
        auth_ok(['user' => sanitize_user($updated)]);

    case 'change_password':
        $sessionUser = auth_require_login();
        $b = auth_body();
        $currentPassword = (string)($b['currentPassword'] ?? '');
        $newPassword = (string)($b['password'] ?? '');
        $password2 = (string)($b['password2'] ?? '');
        if (strlen($newPassword) < 12) auth_err('La nueva contraseña debe tener al menos 12 caracteres.');
        if ($newPassword !== $password2) auth_err('Las contraseñas nuevas no coinciden.');
        $storedUser = $users->findById((int)$sessionUser['id']);
        if (!$storedUser || !password_verify($currentPassword, (string)($storedUser['password'] ?? ''))) {
            auth_err('La contraseña actual no es correcta.', 403);
        }
        $updated = $users->updateUser((int)$sessionUser['id'], ['password' => $newPassword]);
        if (!$updated) auth_err('No se pudo cambiar la contraseña.', 500);
        auth_ok(['message' => 'Contraseña actualizada correctamente.']);

    case 'logout':
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        auth_ok(['message' => 'Sesión cerrada.']);

    case 'forgot':
        $b     = auth_body();
        $email = trim((string)($b['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            auth_err('Ingresa un correo electrónico válido.');
        }

        $user = $users->findByEmail($email);
        if (!$user) {
            auth_err('No existe una cuenta registrada con ese correo.', 404);
        }

        $token = $users->setResetToken($email);
        if (!$token) {
            auth_err('No se pudo generar el token de recuperación.', 500);
        }

        $mailSent = false;
        try {
            $mailer   = new Mailer();
            $mailSent = $mailer->resetPassword($user['email'], $user['name'], $token);
        } catch (\Throwable $e) {
            error_log('[Auth] Error enviando correo de recuperación: ' . $e->getMessage());
        }

        if (!$mailSent) {
            auth_err('No se pudo enviar el correo de recuperación. Verifica la configuración SMTP.', 500);
        }

        auth_ok(['message' => 'Enlace de recuperación enviado.']);

    case 'reset':
        $b         = auth_body();
        $email     = trim((string)($b['email'] ?? ''));
        $token     = trim((string)($b['token'] ?? ''));
        $password  = (string)($b['password'] ?? '');
        $password2 = isset($b['password2']) ? (string)$b['password2'] : null;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $token === '') {
            auth_err('Enlace de recuperación inválido.');
        }
        if (strlen($password) < 12) {
            auth_err('La contraseña debe tener al menos 12 caracteres.');
        }
        if ($password2 !== null && $password !== $password2) {
            auth_err('Las contraseñas no coinciden.');
        }

        if (!$users->resetPassword($email, $token, $password)) {
            auth_err('El enlace es inválido o ha expirado.', 400);
        }

        auth_ok(['message' => 'Contraseña actualizada correctamente.']);

    default:
        auth_err('Acción desconocida.', 404);
}
