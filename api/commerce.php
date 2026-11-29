<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    edupro_json_error('Error interno del servidor.', "Error PHP: {$errstr} en {$errfile}:{$errline}");
});
set_exception_handler(function ($exception) {
    edupro_json_error('Error interno del servidor.', 'Excepción: ' . $exception->getMessage());
});

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function commerce_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function commerce_error(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function commerce_body(): array {
    $decoded = json_decode((string)file_get_contents('php://input'), true);
    return is_array($decoded) ? $decoded : $_POST;
}

function commerce_read_list(string $filename): array {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el almacenamiento de solicitudes.');
    }
    $path = DATA_DIR . $filename;
    if (!file_exists($path) && file_put_contents($path, '[]', LOCK_EX) === false) {
        throw new RuntimeException('No se pudo preparar el almacenamiento de solicitudes.');
    }
    $decoded = json_decode((string)file_get_contents($path), true);
    if (!is_array($decoded)) throw new RuntimeException('El archivo de solicitudes está dañado.');
    return $decoded;
}

function commerce_write_list(string $filename, array $items): void {
    $path = DATA_DIR . $filename;
    if (file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        throw new RuntimeException('No se pudo guardar la solicitud.');
    }
}

function commerce_text(array $body, string $key, int $maxLength): string {
    $value = trim((string)($body[$key] ?? ''));
    if (strlen($value) > $maxLength) commerce_error('Uno de los campos supera la longitud permitida.');
    return $value;
}

function commerce_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function commerce_has_consent(array $body): bool {
    return in_array($body['consent'] ?? null, [true, 1, '1', 'on'], true);
}

function commerce_rate_limit(string $action, string $email): bool {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el control de solicitudes.');
    }
    $handle = fopen(DATA_DIR . 'commerce-rate-limits.json', 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        throw new RuntimeException('No se pudo aplicar el control de solicitudes.');
    }
    $raw = stream_get_contents($handle);
    $limits = $raw ? json_decode($raw, true) : [];
    if (!is_array($limits)) $limits = [];
    $key = hash('sha256', $action . '|' . strtolower($email));
    $now = time();
    $recent = array_values(array_filter($limits[$key] ?? [], static fn($time) => (int)$time > $now - 3600));
    if (count($recent) >= 5) {
        flock($handle, LOCK_UN);
        fclose($handle);
        return false;
    }
    $recent[] = $now;
    $limits[$key] = $recent;
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($limits));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return true;
}

function commerce_send_admin_email(string $subject, string $html): bool {
    return (new Mailer())->send('info@edupro.com.mx', 'Equipo EduPro', $subject, $html);
}

$action = (string)($_GET['action'] ?? '');
$body = commerce_body();

if ($action === 'early_bird') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') commerce_error('Usa POST para registrar tu interés.', 405);
    if (trim((string)($body['website'] ?? '')) !== '') commerce_error('No se pudo procesar la solicitud.');
    if (!commerce_has_consent($body)) commerce_error('Debes aceptar el uso de tu correo para recibir esta notificación.');
    $email = strtolower(commerce_text($body, 'email', 254));
    $course = commerce_text($body, 'course', 120);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $course === '') {
        commerce_error('Escribe un correo válido y el curso que te interesa.');
    }
    if (!commerce_rate_limit('early_bird', $email)) commerce_error('Ya alcanzaste el límite de registros por hoy. Intenta más tarde.', 429);

    $entries = commerce_read_list('early_bird.json');
    $exists = false;
    foreach ($entries as $entry) {
        if (strtolower((string)($entry['email'] ?? '')) === $email
            && strtolower((string)($entry['course'] ?? '')) === strtolower($course)) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        $entries[] = [
            'email' => $email,
            'course' => $course,
            'createdAt' => date('c'),
            'notifiedAt' => null,
        ];
        commerce_write_list('early_bird.json', $entries);
    }

    $safeEmail = commerce_h($email);
    $safeCourse = commerce_h($course);
    $adminSent = commerce_send_admin_email(
        'Nuevo registro de preventa – EduPro',
        "<p>Una persona quiere recibir noticias cuando esté listo un curso.</p><p><strong>Curso:</strong> {$safeCourse}<br><strong>Correo:</strong> {$safeEmail}</p>"
    );
    $studentSent = (new Mailer())->send(
        $email,
        'Estudiante',
        'Te avisaremos cuando esté listo – EduPro',
        "<p>Registramos tu interés en <strong>{$safeCourse}</strong>. Te escribiremos cuando haya novedades.</p>"
    );
    if (!$adminSent) commerce_error('El registro quedó guardado, pero no se pudo notificar al equipo. Revisa la configuración SMTP.', 502);
    commerce_ok([
        'message' => $studentSent
            ? 'Listo. Te avisaremos por correo cuando el curso esté disponible.'
            : 'Tu interés quedó registrado y el equipo fue notificado; no se pudo enviar el correo de confirmación.',
        'confirmationSent' => $studentSent,
        'alreadyRegistered' => $exists,
    ]);
}

if ($action === 'newsletter_subscribe') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') commerce_error('Usa POST para suscribirte al boletín.', 405);
    if (trim((string)($body['website'] ?? '')) !== '') commerce_error('No se pudo procesar la solicitud.');
    if (!commerce_has_consent($body)) commerce_error('Acepta recibir novedades por correo para suscribirte.');
    $email = strtolower(commerce_text($body, 'email', 254));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) commerce_error('Escribe un correo electrónico válido.');
    if (!commerce_rate_limit('newsletter_subscribe', $email)) {
        commerce_error('Ya alcanzaste el límite de registros por hoy. Intenta más tarde.', 429);
    }

    $subscribers = commerce_read_list('newsletter.json');
    foreach ($subscribers as $subscriber) {
        if (strtolower((string)($subscriber['email'] ?? '')) === $email) {
            commerce_ok(['message' => 'Este correo ya está suscrito.']);
        }
    }

    $subscribers[] = [
        'email' => $email,
        'consent' => true,
        'createdAt' => date('c'),
    ];
    commerce_write_list('newsletter.json', $subscribers);
    commerce_ok(['message' => 'Gracias. Tu correo quedó registrado para recibir novedades de EduPro Química.']);
}

if ($action === 'b2b_quote') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') commerce_error('Usa POST para solicitar una cotización.', 405);
    if (trim((string)($body['website'] ?? '')) !== '') commerce_error('No se pudo procesar la solicitud.');
    if (!commerce_has_consent($body)) commerce_error('Debes aceptar el uso de tus datos para responder a esta solicitud.');
    $name = commerce_text($body, 'name', 120);
    $company = commerce_text($body, 'company', 160);
    $email = strtolower(commerce_text($body, 'email', 254));
    $phone = commerce_text($body, 'phone', 40);
    $rfc = strtoupper(commerce_text($body, 'rfc', 13));
    $message = commerce_text($body, 'message', 1200);
    $productId = commerce_text($body, 'product', 32);
    $students = filter_var($body['students'] ?? null, FILTER_VALIDATE_INT);
    $products = [
        '1' => ['name' => 'Química Orgánica I: Fundamentos', 'price' => 1800],
        '2' => ['name' => 'Química Orgánica II: Reacciones Avanzadas', 'price' => 2200],
        '3' => ['name' => 'Química Inorgánica I: Tabla Periódica y Enlace', 'price' => 1600],
        '4' => ['name' => 'Química Inorgánica II: Compuestos y Reacciones', 'price' => 1900],
        '5' => ['name' => 'Laboratorio de Química Orgánica', 'price' => 2500],
        '6' => ['name' => 'Termodinámica Química', 'price' => 2100],
        'organic-complete' => ['name' => 'Orgánica completa (3 cursos)', 'price' => 5525],
    ];
    if ($name === '' || $company === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $students === false || $students < 2 || $students > 500 || !isset($products[$productId])) {
        commerce_error('Revisa el nombre, empresa, correo, producto y cantidad de personas (2–500).');
    }
    if ($rfc !== '' && !preg_match('/^[A-Z&]{3,4}[0-9]{6}[A-Z0-9]{3}$/', $rfc)) {
        commerce_error('El RFC no tiene un formato válido.');
    }
    if (!commerce_rate_limit('b2b_quote', $email)) commerce_error('Ya alcanzaste el límite de solicitudes por hoy. Intenta más tarde.', 429);

    $product = $products[$productId];
    $estimate = $product['price'] * $students;
    $wantsInvoice = !empty($body['invoice']) ? 'Sí' : 'No';
    $html = '<p><strong>Empresa:</strong> ' . commerce_h($company) . '</p>'
        . '<p><strong>Contacto:</strong> ' . commerce_h($name) . '<br><strong>Correo:</strong> ' . commerce_h($email)
        . '<br><strong>Teléfono:</strong> ' . commerce_h($phone) . '</p>'
        . '<p><strong>Curso:</strong> ' . commerce_h($product['name']) . '<br><strong>Personas:</strong> ' . $students
        . '<br><strong>Estimado preliminar:</strong> $' . number_format($estimate, 2) . ' MXN<br><strong>Solicita factura:</strong> ' . $wantsInvoice
        . '<br><strong>RFC:</strong> ' . commerce_h($rfc ?: 'No proporcionado') . '</p>'
        . '<p><strong>Comentarios:</strong><br>' . nl2br(commerce_h($message ?: 'Sin comentarios')) . '</p>';
    if (!commerce_send_admin_email('Solicitud de capacitación empresarial – EduPro', $html)) {
        commerce_error('No se pudo enviar tu solicitud. Revisa la configuración SMTP o intenta más tarde.', 502);
    }
    $confirmation = (new Mailer())->send(
        $email,
        $name,
        'Recibimos tu solicitud empresarial – EduPro',
        '<p>Gracias. El equipo de EduPro recibió tu solicitud para <strong>' . commerce_h($product['name']) . '</strong>.</p>'
            . '<p>El estimado preliminar es $' . number_format($estimate, 2) . ' MXN; una persona del equipo confirmará la cotización, condiciones para grupos y facturación.</p>'
    );
    commerce_ok([
        'message' => $confirmation
            ? 'Solicitud enviada. El estimado es preliminar; el equipo confirmará el precio y la facturación.'
            : 'El equipo recibió tu solicitud. No se pudo enviar el correo de confirmación.',
        'estimate' => $estimate,
        'currency' => 'MXN',
        'confirmationSent' => $confirmation,
    ]);
}

if ($action === 'early_bird_list') {
    auth_require_role(['admin']);
    commerce_ok(['entries' => commerce_read_list('early_bird.json')]);
}

if ($action === 'early_bird_notify') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') commerce_error('Usa POST para enviar la notificación.', 405);
    auth_require_role(['admin']);
    $course = commerce_text($body, 'course', 120);
    $message = commerce_text($body, 'message', 1200);
    if ($course === '' || $message === '') commerce_error('Escribe el curso y el mensaje de disponibilidad.');
    $entries = commerce_read_list('early_bird.json');
    $matched = 0;
    $sent = 0;
    foreach ($entries as $index => $entry) {
        if (strtolower((string)($entry['course'] ?? '')) !== strtolower($course)) continue;
        $matched++;
        if ((new Mailer())->send(
            (string)$entry['email'],
            'Estudiante',
            'El curso que te interesaba ya está disponible – EduPro',
            '<p>Hola,</p><p>' . nl2br(commerce_h($message)) . '</p><p>Curso: <strong>' . commerce_h($course) . '</strong></p>'
        )) {
            $entries[$index]['notifiedAt'] = date('c');
            $sent++;
        }
    }
    if ($matched === 0) commerce_error('No hay registros para ese curso.', 404);
    commerce_write_list('early_bird.json', $entries);
    commerce_ok(['sent' => $sent, 'failed' => $matched - $sent]);
}

commerce_error('Acción de comercio desconocida.', 404);
