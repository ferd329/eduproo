<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/learning_helpers.php';

header('Content-Type: application/json; charset=utf-8');
set_exception_handler(static function (Throwable $error): void {
    error_log('[EduPro certificates] ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo procesar el certificado.'], JSON_UNESCAPED_UNICODE);
});

function certificate_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function certificate_error(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function certificate_body(): array {
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function certificate_courses(): array {
    return [
        1 => ['name' => 'Química Orgánica I: Fundamentos', 'hours' => 60],
        2 => ['name' => 'Química Orgánica II: Reacciones Avanzadas', 'hours' => 70],
        3 => ['name' => 'Química Inorgánica I: Tabla Periódica y Enlace', 'hours' => 55],
        4 => ['name' => 'Química Inorgánica II: Compuestos y Reacciones', 'hours' => 65],
        5 => ['name' => 'Laboratorio de Química Orgánica', 'hours' => 40],
        6 => ['name' => 'Termodinámica Química', 'hours' => 50],
    ];
}

function certificate_write_list(string $filename, array $items): void {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio de datos.');
    }
    $path = DATA_DIR . $filename;
    $handle = fopen($path, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        throw new RuntimeException('No se pudo bloquear el archivo de certificados.');
    }
    rewind($handle);
    if (!ftruncate($handle, 0)
        || fwrite($handle, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false
        || !fflush($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        throw new RuntimeException('No se pudieron guardar los certificados.');
    }
    flock($handle, LOCK_UN);
    fclose($handle);
}

function certificate_public_record(array $certificate): array {
    return [
        'code' => $certificate['code'],
        'studentName' => $certificate['studentName'],
        'courseId' => (int)$certificate['courseId'],
        'courseName' => $certificate['courseName'],
        'hours' => (int)$certificate['hours'],
        'score' => (int)$certificate['score'],
        'issuedAt' => $certificate['issuedAt'],
        'template' => $certificate['template'],
        'emailSentAt' => $certificate['emailSentAt'] ?? null,
        'pdfReady' => !empty($certificate['pdfFile']) && is_file(DATA_DIR . 'certificates' . DIRECTORY_SEPARATOR . $certificate['pdfFile']),
    ];
}

function certificate_template_clean(array $template): array {
    $courseId = filter_var($template['courseId'] ?? 0, FILTER_VALIDATE_INT);
    if ($courseId === false || !isset(certificate_courses()[$courseId])) certificate_error('Curso de plantilla no válido.');
    $color = (string)($template['color'] ?? '#2563eb');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) certificate_error('Color de plantilla no válido.');
    $title = trim(strip_tags((string)($template['title'] ?? 'Certificado de finalización')));
    $body = trim(strip_tags((string)($template['body'] ?? '')));
    $logo = trim((string)($template['logo'] ?? ''));
    $signer = trim(strip_tags((string)($template['signer'] ?? '')));
    $signerRole = trim(strip_tags((string)($template['signerRole'] ?? '')));
    if ($title === '' || $body === '' || strlen($title) > 120 || strlen($body) > 1000) {
        certificate_error('El título o el texto de la plantilla no es válido.');
    }
    if (strlen($logo) > 500 || ($logo !== '' && !preg_match('/^(https?:\/\/|\/(?!\/)|\.\.?\/)[^\s<>"\']*$/i', $logo))) {
        certificate_error('La dirección del logotipo no es válida.');
    }
    if (strlen($signer) > 100 || strlen($signerRole) > 100) certificate_error('Los datos de firma son demasiado largos.');
    return [
        'id' => $courseId,
        'courseId' => $courseId,
        'title' => $title,
        'body' => $body,
        'signer' => $signer,
        'signerRole' => $signerRole,
        'color' => $color,
        'logo' => $logo,
    ];
}

function certificate_default_template(int $courseId): array {
    return [
        'id' => $courseId,
        'courseId' => $courseId,
        'title' => 'Certificado de finalización',
        'body' => 'Se certifica que [NOMBRE_ESTUDIANTE] completó satisfactoriamente [NOMBRE_CURSO] y aprobó la evaluación final.',
        'signer' => 'EduPro Química',
        'signerRole' => 'Dirección académica',
        'color' => '#2563eb',
        'logo' => '',
    ];
}

function certificate_learning_record(string $email, int $courseId): array {
    $all = learning_read_json_list('learning.json');
    return $all[strtolower($email)]['courses'][(string)$courseId] ?? [];
}

function certificate_load_index(): array {
    return learning_read_json_list('certificates.json');
}

function certificate_save_pdf(string $code, string $binary): string {
    $directory = DATA_DIR . 'certificates';
    if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio privado de certificados.');
    }
    $filename = $code . '.pdf';
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    $tempPath = $path . '.tmp';
    if (file_put_contents($tempPath, $binary, LOCK_EX) === false || !rename($tempPath, $path)) {
        if (is_file($tempPath)) unlink($tempPath);
        throw new RuntimeException('No se pudo guardar el PDF del certificado.');
    }
    return $filename;
}

function certificate_find(array $certificates, string $code): ?int {
    foreach ($certificates as $index => $certificate) {
        if (hash_equals(strtoupper((string)($certificate['code'] ?? '')), strtoupper($code))) return $index;
    }
    return null;
}

$action = (string)($_GET['action'] ?? 'verify');
$body = certificate_body();
$courseCatalog = certificate_courses();

if ($action === 'verify') {
    $code = strtoupper(trim((string)($_GET['code'] ?? '')));
    if (!preg_match('/^EDU-[A-F0-9]{12}$/', $code)) certificate_error('Código de verificación inválido.', 404);
    $index = certificate_find(certificate_load_index(), $code);
    if ($index === null) certificate_error('No se encontró un certificado con ese código.', 404);
    certificate_ok(['certificate' => certificate_public_record(certificate_load_index()[$index])]);
}

if ($action === 'templates_list') {
    auth_require_role(['admin']);
    certificate_ok(['templates' => learning_read_json_list('certificate_templates.json')]);
}

if ($action === 'template_save') {
    auth_require_role(['admin']);
    if (!is_array($body['template'] ?? null)) certificate_error('La plantilla enviada no es válida.');
    $template = certificate_template_clean($body['template']);
    $templates = learning_read_json_list('certificate_templates.json');
    $found = false;
    foreach ($templates as $index => $existing) {
        if ((int)($existing['courseId'] ?? 0) === (int)$template['courseId']) {
            $templates[$index] = $template;
            $found = true;
            break;
        }
    }
    if (!$found) $templates[] = $template;
    certificate_write_list('certificate_templates.json', $templates);
    certificate_ok(['template' => $template]);
}

if ($action === 'template_delete') {
    auth_require_role(['admin']);
    $courseId = filter_var($body['courseId'] ?? 0, FILTER_VALIDATE_INT);
    if ($courseId === false || !isset($courseCatalog[$courseId])) certificate_error('Curso de plantilla no válido.');
    $templates = array_values(array_filter(
        learning_read_json_list('certificate_templates.json'),
        static fn($template) => (int)($template['courseId'] ?? 0) !== $courseId
    ));
    certificate_write_list('certificate_templates.json', $templates);
    certificate_ok();
}

if ($action === 'issue') {
    $user = auth_require_login();
    if (($user['role'] ?? '') === 'admin') certificate_error('Las cuentas de administrador no reciben certificados de estudiante.', 403);
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $courseId = filter_var($body['courseId'] ?? 0, FILTER_VALIDATE_INT);
    if ($courseId === false || !isset($courseCatalog[$courseId])) certificate_error('Curso no válido.');
    if (!learning_has_course_access($email, $courseId)) certificate_error('Se requiere una inscripción activa para emitir el certificado.', 403);
    $certificates = certificate_load_index();
    foreach ($certificates as $certificate) {
        if (strtolower((string)($certificate['email'] ?? '')) === $email && (int)($certificate['courseId'] ?? 0) === $courseId) {
            certificate_ok(['certificate' => certificate_public_record($certificate)]);
        }
    }
    $progress = certificate_learning_record($email, $courseId);
    $requiredTopics = learning_course_topics()[$courseId];
    $completed = array_map('intval', $progress['completedTopicIds'] ?? []);
    if (count(array_intersect($requiredTopics, $completed)) !== count($requiredTopics)) {
        certificate_error('Completa todas las lecciones antes de solicitar el certificado.', 409);
    }
    $score = (int)($progress['bestExamScore'] ?? 0);
    if ($score < 70) certificate_error('Aprueba el examen final con al menos 70/100 antes de solicitar el certificado.', 409);

    $template = certificate_default_template($courseId);
    foreach (learning_read_json_list('certificate_templates.json') as $savedTemplate) {
        if ((int)($savedTemplate['courseId'] ?? 0) === $courseId) {
            $template = certificate_template_clean($savedTemplate);
            break;
        }
    }
    $certificate = [
        'code' => 'EDU-' . strtoupper(bin2hex(random_bytes(6))),
        'email' => $email,
        'studentName' => trim((string)($user['name'] ?? 'Estudiante')),
        'courseId' => $courseId,
        'courseName' => $courseCatalog[$courseId]['name'],
        'hours' => $courseCatalog[$courseId]['hours'],
        'score' => $score,
        'issuedAt' => date('c'),
        'template' => $template,
        'pdfFile' => null,
        'emailSentAt' => null,
    ];
    $certificates[] = $certificate;
    certificate_write_list('certificates.json', $certificates);
    certificate_ok(['certificate' => certificate_public_record($certificate)]);
}

if ($action === 'list') {
    $user = auth_require_login();
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $certificates = array_values(array_filter(
        certificate_load_index(),
        static fn($certificate) => strtolower((string)($certificate['email'] ?? '')) === $email
    ));
    certificate_ok(['certificates' => array_map('certificate_public_record', $certificates)]);
}

if ($action === 'download') {
    $user = auth_require_login();
    $code = strtoupper(trim((string)($_GET['code'] ?? '')));
    $certificates = certificate_load_index();
    $index = certificate_find($certificates, $code);
    if ($index === null || strtolower((string)($certificates[$index]['email'] ?? '')) !== strtolower((string)($user['email'] ?? ''))) {
        certificate_error('No se encontró el certificado.', 404);
    }
    $filename = (string)($certificates[$index]['pdfFile'] ?? '');
    $path = DATA_DIR . 'certificates' . DIRECTORY_SEPARATOR . basename($filename);
    if ($filename === '' || !is_file($path)) certificate_error('El PDF aún no está disponible. Abre el curso para generar el certificado.', 404);
    header_remove('Content-Type');
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="certificado-' . $code . '.pdf"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($action === 'email') {
    $user = auth_require_login();
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $code = strtoupper(trim((string)($body['code'] ?? '')));
    $pdfBase64 = (string)($body['pdfBase64'] ?? '');
    $certificates = certificate_load_index();
    $index = certificate_find($certificates, $code);
    if ($index === null || strtolower((string)($certificates[$index]['email'] ?? '')) !== $email) {
        certificate_error('No se encontró el certificado de esta cuenta.', 404);
    }
    if (!empty($certificates[$index]['emailSentAt'])) {
        certificate_ok(['emailSent' => true, 'alreadySent' => true]);
    }
    if (strlen($pdfBase64) > 7 * 1024 * 1024) certificate_error('El PDF supera el tamaño máximo permitido.');
    $binary = $pdfBase64 !== '' ? base64_decode($pdfBase64, true) : false;
    if ($binary === false || strlen($binary) > 5 * 1024 * 1024 || substr($binary, 0, 5) !== '%PDF-') {
        certificate_error('No se recibió un PDF válido para el certificado.');
    }
    $filename = certificate_save_pdf($code, $binary);
    $certificates[$index]['pdfFile'] = $filename;
    certificate_write_list('certificates.json', $certificates);
    $certificate = $certificates[$index];
    $verifyUrl = BASE_URL . '/verificar-certificado.html?code=' . rawurlencode($code);
    $safeName = htmlspecialchars((string)$certificate['studentName'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCourse = htmlspecialchars((string)$certificate['courseName'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($verifyUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<p>Hola ' . $safeName . ',</p><p>Adjuntamos tu certificado de <strong>' . $safeCourse . '</strong>.</p>'
        . '<p>Verifica su autenticidad con el código <strong>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong> en '
        . '<a href="' . $safeUrl . '">' . $safeUrl . '</a>.</p>';
    $sent = (new Mailer())->send(
        $email,
        (string)($user['name'] ?? ''),
        'Tu certificado de EduPro Química',
        $html,
        ['filename' => 'certificado-' . $code . '.pdf', 'content' => $binary, 'mimeType' => 'application/pdf']
    );
    if ($sent) {
        $certificates[$index]['emailSentAt'] = date('c');
        certificate_write_list('certificates.json', $certificates);
    }
    certificate_ok(['emailSent' => $sent, 'pdfReady' => true]);
}

certificate_error('Acción desconocida.', 404);
