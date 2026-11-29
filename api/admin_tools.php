<?php
// ============================================================
// ADMIN TOOLS API – Quizzes, CRM, Reportes, Bitácora y Respaldos
// ============================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return false;
    edupro_json_error('Error interno del servidor.', "Error PHP: {$errstr} en {$errfile}:{$errline}");
});

set_exception_handler(function ($e) {
    edupro_json_error('Error interno del servidor.', 'Excepción: ' . $e->getMessage());
});
require_once __DIR__ . '/users.php';

function at_ok(array $data = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function at_err(string $msg, int $code = 400): void {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function at_body(): array {
    $raw = file_get_contents('php://input');
    $json = $raw ? json_decode($raw, true) : null;
    return is_array($json) ? $json : $_POST;
}

function at_ensure_dir(string $dir): void {
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        throw new \RuntimeException('No se pudo crear el directorio: ' . $dir);
    }
}

function at_read_json(string $filename, array $default = []): array {
    at_ensure_dir(DATA_DIR);
    $path = DATA_DIR . $filename;
    if (!file_exists($path)) {
        file_put_contents($path, json_encode($default, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $default;
    }
    $raw = file_get_contents($path);
    $decoded = $raw ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : $default;
}

function at_write_json(string $filename, array $data): void {
    at_ensure_dir(DATA_DIR);
    file_put_contents(
        DATA_DIR . $filename,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

function at_append_audit(string $actor, string $role, string $actionName, string $entity, string $detail): void {
    $logs = at_read_json('audit_log.json', []);
    array_unshift($logs, [
        'id'        => count($logs) ? ((int)$logs[0]['id'] + 1) : 1,
        'actor'     => $actor ?: 'Administrador',
        'role'      => $role ?: 'admin',
        'action'    => $actionName,
        'entity'    => $entity,
        'detail'    => $detail,
        'createdAt' => date('c'),
    ]);
    $logs = array_slice($logs, 0, 500);
    at_write_json('audit_log.json', $logs);
}

function backups_dir(): string {
    $dir = DATA_DIR . 'backups/';
    at_ensure_dir($dir);
    $ht = $dir . '.htaccess';
    if (!file_exists($ht)) {
        file_put_contents($ht, "Require all denied\n");
    }
    return $dir;
}

function create_backup_snapshot(string $trigger = 'manual', string $actor = 'Sistema'): array {
    $dir = backups_dir();
    $files = ['users.json', 'payments.json', 'subscriptions.json', 'reviews.json', 'crm.json', 'quizzes.json', 'audit_log.json'];
    $collections = [];
    foreach ($files as $f) {
        $collections[$f] = at_read_json($f, []);
    }
    $stamp = date('Y-m-d_H-i-s');
    $filename = "backup_{$stamp}.json";
    $payload = [
        'createdAt'   => date('c'),
        'trigger'     => $trigger,
        'actor'       => $actor,
        'collections' => $collections,
    ];
    file_put_contents($dir . $filename, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    // Mantener últimos 30 respaldos
    $all = glob($dir . 'backup_*.json') ?: [];
    rsort($all);
    foreach (array_slice($all, 30) as $old) {
        @unlink($old);
    }

    return [
        'file'      => $filename,
        'createdAt' => $payload['createdAt'],
        'trigger'   => $trigger,
        'actor'     => $actor,
        'sizeBytes' => filesize($dir . $filename),
    ];
}

function list_backups(): array {
    $dir = backups_dir();
    $files = glob($dir . 'backup_*.json') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $path) {
        $raw = @file_get_contents($path);
        $meta = $raw ? json_decode($raw, true) : [];
        $out[] = [
            'file'      => basename($path),
            'createdAt' => $meta['createdAt'] ?? date('c', filemtime($path)),
            'trigger'   => $meta['trigger'] ?? 'manual',
            'actor'     => $meta['actor'] ?? 'Sistema',
            'sizeBytes' => filesize($path),
        ];
    }
    return $out;
}

function get_backup_config(): array {
    $cfg = at_read_json('backup_config.json', [
        'enabled'       => true,
        'intervalHours' => 24,
        'lastAutoAt'    => null,
    ]);
    return [
        'enabled'       => (bool)($cfg['enabled'] ?? true),
        'intervalHours' => max(1, (int)($cfg['intervalHours'] ?? 24)),
        'lastAutoAt'    => $cfg['lastAutoAt'] ?? null,
    ];
}

$action = $_GET['action'] ?? '';
$usersRepo = new Users();

if (!in_array($action, ['quizzes_list', 'banner_get'], true)) {
    auth_require_role(['admin']);
}

switch ($action) {
    case 'banner_get':
        at_ok(['banner' => at_read_json('banner_config.json', [
            'enabled' => true,
            'interval' => 5000,
            'slides' => [
                ['image' => 'assets/img/course-1.webp', 'title' => '', 'link' => '#cursos'],
                ['image' => 'assets/img/course-3.webp', 'title' => '', 'link' => '#cursos'],
                ['image' => 'assets/img/course-5.webp', 'title' => '', 'link' => '#cursos'],
            ],
        ])]);

    case 'banner_save':
        $b = at_body();
        $slides = is_array($b['slides'] ?? null) ? $b['slides'] : [];
        $cleanSlides = [];
        foreach ($slides as $slide) {
            if (!is_array($slide)) continue;
            $image = trim((string)($slide['image'] ?? ''));
            if ($image === '') continue;
            $cleanSlides[] = [
                'image' => $image,
                'title' => trim((string)($slide['title'] ?? '')),
                'link' => trim((string)($slide['link'] ?? '#cursos')),
            ];
        }
        $cfg = [
            'enabled' => (bool)($b['enabled'] ?? true),
            'interval' => max(3000, min(30000, (int)($b['interval'] ?? 5000))),
            'slides' => array_slice($cleanSlides, 0, 10),
        ];
        at_write_json('banner_config.json', $cfg);
        $actor = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole = trim((string)($b['actorRole'] ?? 'admin'));
        at_append_audit($actor, $aRole, 'Configurar banner', 'Sitio Web', count($cleanSlides) . ' imágenes configuradas');
        at_ok(['banner' => $cfg]);

    case 'banner_upload':
        $b = at_body();
        $dataUrl = (string)($b['data'] ?? '');
        if (!preg_match('/^data:(image\/(?:jpeg|png|webp));base64,(.+)$/is', $dataUrl, $m)) {
            at_err('Solo se permiten imágenes JPG, PNG o WebP.');
        }
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) > 4 * 1024 * 1024) {
            at_err('La imagen no es válida o supera 4 MB.');
        }
        $mime = strtolower($m[1]);
        $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'banner';
        at_ensure_dir($uploadDir);
        $filename = 'banner_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!file_put_contents($uploadDir . DIRECTORY_SEPARATOR . $filename, $binary)) {
            at_err('No se pudo guardar la imagen.', 500);
        }
        at_ok(['image' => 'assets/banner/' . $filename]);

    case 'overview':
        at_ok([
            'users'         => $usersRepo->getAll(),
            'payments'      => at_read_json('payments.json', []),
            'subscriptions' => at_read_json('subscriptions.json', []),
            'reviews'       => at_read_json('reviews.json', []),
            'crm'           => at_read_json('crm.json', []),
            'quizzes'       => at_read_json('quizzes.json', []),
            'audit'         => at_read_json('audit_log.json', []),
            'backups'       => list_backups(),
            'backupConfig'  => get_backup_config(),
        ]);

    // ── ROLES Y USUARIOS REALES ───────────────────────────
    case 'user_save':
        $b      = at_body();
        $id     = (int)($b['id'] ?? 0);
        $name   = trim((string)($b['name'] ?? ''));
        $email  = trim((string)($b['email'] ?? ''));
        $role   = trim((string)($b['role'] ?? 'estudiante'));
        $status = trim((string)($b['status'] ?? 'activo'));
        $pass   = (string)($b['password'] ?? '');
        $actor  = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole  = trim((string)($b['actorRole'] ?? 'admin'));

        $allowedRoles = ['estudiante', 'instructor', 'soporte', 'admin'];
        if (!in_array($role, $allowedRoles, true)) {
            at_err('Rol inválido.');
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            at_err('Nombre y correo válido son requeridos.');
        }
        if ($id > 0 && $pass !== '' && strlen($pass) < 12) {
            at_err('La contraseña debe tener al menos 12 caracteres.');
        }

        if ($id > 0) {
            $updated = $usersRepo->updateUser($id, [
                'name'     => $name,
                'email'    => $email,
                'role'     => $role,
                'status'   => $status,
                'password' => $pass,
            ]);
            if (!$updated) at_err('Usuario no encontrado.', 404);
            at_append_audit($actor, $aRole, 'Actualizar usuario/rol', 'Usuarios', "{$name} ({$email}) -> rol: {$role}, estado: {$status}");
            at_ok(['user' => $updated]);
        } else {
            if (strlen($pass) < 12) at_err('La contraseña debe tener al menos 12 caracteres.');
            $pwd = $pass;
            $created = $usersRepo->create($name, $email, $pwd, $role);
            if (!$created) at_err('El correo ya está registrado en users.json.', 409);
            unset($created['password'], $created['token'], $created['token_exp']);
            at_append_audit($actor, $aRole, 'Crear usuario', 'Usuarios', "{$name} ({$email}) con rol {$role}");
            at_ok(['user' => $created]);
        }

    // ── CRM BÁSICO ────────────────────────────────────────
    case 'crm_list':
        at_ok(['crm' => at_read_json('crm.json', [])]);

    case 'crm_save':
        $b      = at_body();
        $email  = strtolower(trim((string)($b['email'] ?? '')));
        $name   = trim((string)($b['name'] ?? ''));
        $stage  = trim((string)($b['stage'] ?? 'activo'));
        $tags   = is_array($b['tags'] ?? null) ? $b['tags'] : [];
        $notes  = trim((string)($b['notes'] ?? ''));
        $nextFollowUp = trim((string)($b['nextFollowUp'] ?? ''));
        $actor  = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole  = trim((string)($b['actorRole'] ?? 'admin'));

        if ($email === '') at_err('Correo del alumno requerido.');

        $cleanTags = array_values(array_unique(array_filter(array_map(fn($t) => trim((string)$t), $tags))));
        $crm = at_read_json('crm.json', []);
        $found = false;
        foreach ($crm as &$row) {
            if (strtolower($row['email'] ?? '') === $email) {
                $row['name'] = $name ?: ($row['name'] ?? $email);
                $row['stage'] = $stage;
                $row['tags'] = $cleanTags;
                $row['notes'] = $notes;
                $row['nextFollowUp'] = $nextFollowUp;
                $row['updatedAt'] = date('c');
                $found = true;
                break;
            }
        }
        if (!$found) {
            $crm[] = [
                'email'        => $email,
                'name'         => $name ?: $email,
                'stage'        => $stage,
                'tags'         => $cleanTags,
                'notes'        => $notes,
                'nextFollowUp' => $nextFollowUp,
                'updatedAt'    => date('c'),
            ];
        }
        at_write_json('crm.json', $crm);
        at_append_audit($actor, $aRole, 'Actualizar CRM', 'CRM', "Seguimiento de {$email}: etapa {$stage}");
        at_ok(['crm' => $crm]);

    // ── CONSTRUCTOR DE QUIZZES ────────────────────────────
    case 'quizzes_list':
        $courseId = isset($_GET['courseId']) ? (int)$_GET['courseId'] : 0;
        $list = at_read_json('quizzes.json', []);
        if ($courseId > 0) {
            $list = array_values(array_filter($list, fn($q) => (int)($q['courseId'] ?? 0) === $courseId));
        }
        at_ok(['quizzes' => $list]);

    case 'quiz_save':
        $b           = at_body();
        $id          = (int)($b['id'] ?? 0);
        $courseId    = (int)($b['courseId'] ?? 0);
        $quizType    = in_array($b['quizType'] ?? '', ['exercise', 'exam'], true) ? $b['quizType'] : 'exercise';
        $question    = trim((string)($b['q'] ?? ''));
        $options     = is_array($b['options'] ?? null) ? array_values(array_map(fn($o) => trim((string)$o), $b['options'])) : [];
        $answer      = (int)($b['answer'] ?? 0);
        $explanation = trim((string)($b['explanation'] ?? ''));
        $actor       = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole       = trim((string)($b['actorRole'] ?? 'admin'));

        if ($courseId <= 0 || $question === '' || count($options) < 2) {
            at_err('Curso, pregunta y al menos 2 opciones son requeridos.');
        }
        $options = array_values(array_filter($options, fn($o) => $o !== ''));
        if (count($options) < 2 || $answer < 0 || $answer >= count($options)) {
            at_err('Selecciona una opción de respuesta válida.');
        }

        $quizzes = at_read_json('quizzes.json', []);
        if ($id > 0) {
            $updated = false;
            foreach ($quizzes as &$qz) {
                if ((int)$qz['id'] === $id) {
                    $qz['courseId']    = $courseId;
                    $qz['quizType']    = $quizType;
                    $qz['q']           = $question;
                    $qz['options']     = $options;
                    $qz['answer']      = $answer;
                    $qz['explanation'] = $explanation;
                    $qz['updatedAt']   = date('c');
                    $updated = true;
                    break;
                }
            }
            if (!$updated) at_err('Pregunta no encontrada.', 404);
            at_append_audit($actor, $aRole, 'Editar pregunta', 'Quizzes', "Curso #{$courseId} ({$quizType}): " . mb_substr($question, 0, 60));
        } else {
            $newId = count($quizzes) ? (int)max(array_column($quizzes, 'id')) + 1 : 1;
            $quizzes[] = [
                'id'          => $newId,
                'courseId'    => $courseId,
                'quizType'    => $quizType,
                'q'           => $question,
                'options'     => $options,
                'answer'      => $answer,
                'explanation' => $explanation,
                'createdAt'   => date('c'),
            ];
            at_append_audit($actor, $aRole, 'Crear pregunta', 'Quizzes', "Curso #{$courseId} ({$quizType}): " . mb_substr($question, 0, 60));
        }
        at_write_json('quizzes.json', array_values($quizzes));
        at_ok(['quizzes' => array_values($quizzes)]);

    case 'quiz_delete':
        $b     = at_body();
        $id    = (int)($b['id'] ?? 0);
        $actor = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole = trim((string)($b['actorRole'] ?? 'admin'));
        if ($id <= 0) at_err('ID requerido.');
        $quizzes = array_values(array_filter(at_read_json('quizzes.json', []), fn($q) => (int)($q['id'] ?? 0) !== $id));
        at_write_json('quizzes.json', $quizzes);
        at_append_audit($actor, $aRole, 'Eliminar pregunta', 'Quizzes', "Pregunta #{$id}");
        at_ok(['quizzes' => $quizzes]);

    // ── BITÁCORA DE CAMBIOS ───────────────────────────────
    case 'audit_list':
        at_ok(['audit' => at_read_json('audit_log.json', [])]);

    case 'audit_add':
        $b = at_body();
        at_append_audit(
            trim((string)($b['actor'] ?? 'Administrador')),
            trim((string)($b['role'] ?? 'admin')),
            trim((string)($b['action'] ?? 'Cambio')),
            trim((string)($b['entity'] ?? 'Sistema')),
            trim((string)($b['detail'] ?? ''))
        );
        at_ok(['audit' => at_read_json('audit_log.json', [])]);

    // ── RESPALDOS AUTOMÁTICOS ─────────────────────────────
    case 'backup_list':
        at_ok(['backups' => list_backups(), 'backupConfig' => get_backup_config()]);

    case 'backup_config_save':
        $b        = at_body();
        $enabled  = (bool)($b['enabled'] ?? true);
        $interval = max(1, (int)($b['intervalHours'] ?? 24));
        $actor    = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole    = trim((string)($b['actorRole'] ?? 'admin'));

        $cfg = get_backup_config();
        $cfg['enabled'] = $enabled;
        $cfg['intervalHours'] = $interval;
        at_write_json('backup_config.json', $cfg);
        at_append_audit($actor, $aRole, 'Configurar respaldos', 'Respaldos', ($enabled ? 'Activado' : 'Desactivado') . " cada {$interval}h");
        at_ok(['backupConfig' => $cfg]);

    case 'backup_create':
        $b     = at_body();
        $actor = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole = trim((string)($b['actorRole'] ?? 'admin'));
        $snap  = create_backup_snapshot('manual', $actor);
        at_append_audit($actor, $aRole, 'Crear respaldo', 'Respaldos', $snap['file']);
        at_ok(['backup' => $snap, 'backups' => list_backups()]);

    case 'backup_auto':
        $cfg = get_backup_config();
        $created = null;
        if ($cfg['enabled']) {
            $lastTs = $cfg['lastAutoAt'] ? strtotime($cfg['lastAutoAt']) : 0;
            if (!$lastTs || (time() - $lastTs) >= ($cfg['intervalHours'] * 3600)) {
                $created = create_backup_snapshot('automatico', 'AutoScheduler');
                $cfg['lastAutoAt'] = date('c');
                at_write_json('backup_config.json', $cfg);
                at_append_audit('AutoScheduler', 'sistema', 'Respaldo automático', 'Respaldos', $created['file']);
            }
        }
        at_ok(['created' => $created, 'backups' => list_backups(), 'backupConfig' => $cfg]);

    case 'backup_download':
        $file = basename((string)($_GET['file'] ?? ''));
        if (!preg_match('/^backup_[0-9_-]+\.json$/', $file)) {
            at_err('Nombre de respaldo inválido.');
        }
        $path = backups_dir() . $file;
        if (!file_exists($path)) {
            at_err('Respaldo no encontrado.', 404);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        readfile($path);
        exit;

    case 'backup_restore':
        $b     = at_body();
        $file  = basename((string)($b['file'] ?? ''));
        $actor = trim((string)($b['actor'] ?? 'Administrador'));
        $aRole = trim((string)($b['actorRole'] ?? 'admin'));
        if (!preg_match('/^backup_[0-9_-]+\.json$/', $file)) {
            at_err('Nombre de respaldo inválido.');
        }
        $path = backups_dir() . $file;
        if (!file_exists($path)) {
            at_err('Respaldo no encontrado.', 404);
        }
        $payload = json_decode((string)file_get_contents($path), true);
        $collections = $payload['collections'] ?? null;
        if (!is_array($collections)) {
            at_err('El archivo de respaldo está corrupto.');
        }
        create_backup_snapshot('pre_restore', $actor);
        $allowedFiles = ['users.json', 'payments.json', 'subscriptions.json', 'reviews.json', 'crm.json', 'quizzes.json', 'audit_log.json'];
        foreach ($allowedFiles as $f) {
            if (isset($collections[$f]) && is_array($collections[$f])) {
                at_write_json($f, $collections[$f]);
            }
        }
        at_append_audit($actor, $aRole, 'Restaurar respaldo', 'Respaldos', $file);
        at_ok(['message' => 'Base de datos restaurada correctamente.', 'backups' => list_backups()]);

    default:
        at_err('Acción desconocida.', 404);
}
