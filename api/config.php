<?php
// ============================================================
// CONFIGURACIÓN GLOBAL (Local XAMPP y Producción)
// ============================================================

date_default_timezone_set('America/Mexico_City');

// ── Detección de entorno ──────────────────────────────────
$httpHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$hostOnly = preg_replace('/:\d+$/', '', $httpHost);
$isLocal  = PHP_SAPI === 'cli'
    || $hostOnly === 'localhost'
    || $hostOnly === '127.0.0.1'
    || $hostOnly === '::1';

define('IS_LOCAL_ENV', $isLocal);

// Para sobreescribir llaves/secretos en producción sin editar este archivo,
// puedes crear api/config.local.php con define('STRIPE_SECRET_KEY', '...');
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// ── SMTP y admin ──────────────────────────────────────────
// Las claves reales viven en api/config.local.php (no se sirve por HTTP)
// o en variables de entorno del hosting. Aquí no hay secretos por defecto.
if (!defined('MAIL_HOST'))      define('MAIL_HOST',     getenv('MAIL_HOST') ?: 'smtp.gmail.com');
if (!defined('MAIL_PORT'))      define('MAIL_PORT',     (int)(getenv('MAIL_PORT') ?: 587));
if (!defined('MAIL_USERNAME'))  define('MAIL_USERNAME', getenv('MAIL_USERNAME') ?: '');
if (!defined('MAIL_PASSWORD'))  define('MAIL_PASSWORD', getenv('MAIL_PASSWORD') ?: '');
if (!defined('MAIL_FROM'))      define('MAIL_FROM',     getenv('MAIL_FROM') ?: (MAIL_USERNAME ?: ''));
if (!defined('MAIL_FROM_NAME')) define('MAIL_FROM_NAME',getenv('MAIL_FROM_NAME') ?: 'EduPro Química');

if (!defined('ADMIN_EMAIL'))    define('ADMIN_EMAIL',    getenv('ADMIN_EMAIL') ?: '');
if (!defined('ADMIN_PASSWORD')) define('ADMIN_PASSWORD', getenv('ADMIN_PASSWORD') ?: '');
if (!defined('ADMIN_NAME'))     define('ADMIN_NAME',     'Administrador');

// ── URL Base dinámica (funciona en localhost y dominio real) ─
if (!defined('BASE_URL')) {
    if (IS_LOCAL_ENV) {
        define('BASE_URL', 'http://localhost/' . basename(dirname(__DIR__)));
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $basePath = preg_replace('#/api$#', '', $scriptDir);
        $basePath = ($basePath === '/' || $basePath === '\\') ? '' : rtrim($basePath, '/');
        define('BASE_URL', $scheme . '://' . $httpHost . $basePath);
    }
}

if (!defined('DATA_DIR')) {
    $configuredDataDir = getenv('APP_DATA_DIR') ?: (__DIR__ . DIRECTORY_SEPARATOR . 'data');
    define('DATA_DIR', rtrim($configuredDataDir, '\\/') . DIRECTORY_SEPARATOR);
}

// ── Pasarelas de Pago ─────────────────────────────────────
if (!defined('MP_ACCESS_TOKEN'))   define('MP_ACCESS_TOKEN',   getenv('MP_ACCESS_TOKEN') ?: '');
if (!defined('MP_WEBHOOK_SECRET')) define('MP_WEBHOOK_SECRET', getenv('MP_WEBHOOK_SECRET') ?: '');
if (!defined('STRIPE_SECRET_KEY')) define('STRIPE_SECRET_KEY', getenv('STRIPE_SECRET_KEY') ?: '');
// En producción desactiva pagos de prueba sandbox; en localhost queda activo para pruebas.
if (!defined('ALLOW_SANDBOX_PAYMENTS')) define('ALLOW_SANDBOX_PAYMENTS', IS_LOCAL_ENV);

// ── Sesión segura ─────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ── Helpers de autorización en servidor ───────────────────
function auth_current_session_user(): ?array {
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid <= 0) return null;
    $usersPath = DATA_DIR . 'users.json';
    if (!file_exists($usersPath)) return null;
    $users = json_decode((string)file_get_contents($usersPath), true);
    if (!is_array($users)) return null;
    foreach ($users as $u) {
        if ((int)($u['id'] ?? 0) === $uid && ($u['status'] ?? '') === 'activo') {
            unset($u['password'], $u['token'], $u['token_exp']);
            return $u;
        }
    }
    return null;
}

function auth_require_login(): array {
    $user = auth_current_session_user();
    if (!$user) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Sesión no válida o expirada. Inicia sesión nuevamente.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $user;
}

function auth_require_role(array $allowedRoles): array {
    $user = auth_require_login();
    if (!in_array($user['role'] ?? '', $allowedRoles, true)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes permisos suficientes para realizar esta acción.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $user;
}

function edupro_send_cors(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '') return;
    $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
    $hostOnly = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($originHost !== '' && $originHost === $hostOnly) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }
}

function edupro_json_error(string $publicMessage, string $detail, int $code = 500): void {
    if (!IS_LOCAL_ENV) {
        error_log('[EduPro] ' . $detail);
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($code);
    }
    $message = IS_LOCAL_ENV ? $detail : $publicMessage;
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!IS_LOCAL_ENV) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

edupro_send_cors();
