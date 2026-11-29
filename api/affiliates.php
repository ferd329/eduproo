<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/affiliate_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function affiliates_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function affiliates_body(): array {
    $body = json_decode((string)file_get_contents('php://input'), true);
    return is_array($body) ? $body : $_POST;
}

function affiliate_make_code(array $affiliates): string {
    do {
        $code = 'AFF' . strtoupper(bin2hex(random_bytes(4)));
        $exists = false;
        foreach ($affiliates as $affiliate) {
            if (strtoupper((string)($affiliate['code'] ?? '')) === $code) {
                $exists = true;
                break;
            }
        }
    } while ($exists);
    return $code;
}

$action = (string)($_GET['action'] ?? '');

if ($action === 'apply') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') affiliates_response(['ok' => false, 'error' => 'Usa POST para solicitar afiliación.'], 405);
    $user = auth_require_login();
    $body = affiliates_body();
    $consent = in_array($body['termsAccepted'] ?? null, [true, 1, '1', 'on'], true);
    if (!$consent) affiliates_response(['ok' => false, 'error' => 'Debes aceptar las condiciones del programa.'], 400);
    $affiliates = affiliate_read('affiliates.json');
    foreach ($affiliates as $affiliate) {
        if ((int)($affiliate['userId'] ?? 0) === (int)$user['id']) {
            affiliates_response(['ok' => true, 'affiliate' => $affiliate, 'message' => 'Ya existe una solicitud para esta cuenta.']);
        }
    }
    $affiliate = [
        'id' => count($affiliates) ? (int)max(array_column($affiliates, 'id')) + 1 : 1,
        'userId' => (int)$user['id'],
        'name' => (string)($user['name'] ?? ''),
        'email' => strtolower((string)$user['email']),
        'status' => 'pendiente',
        'code' => null,
        'commissionPercent' => 10,
        'createdAt' => date('c'),
    ];
    $affiliates[] = $affiliate;
    affiliate_write('affiliates.json', $affiliates);
    affiliates_response(['ok' => true, 'affiliate' => $affiliate, 'message' => 'Solicitud enviada. El equipo revisará tu perfil antes de activar el enlace.']);
}

if ($action === 'info') {
    $user = auth_require_login();
    $affiliate = null;
    foreach (affiliate_read('affiliates.json') as $item) {
        if ((int)($item['userId'] ?? 0) === (int)$user['id']) {
            $affiliate = $item;
            break;
        }
    }
    $commissions = array_values(array_filter(
        affiliate_read('affiliate-commissions.json'),
        static fn($item) => (int)($item['affiliateId'] ?? 0) === (int)($affiliate['id'] ?? 0)
    ));
    affiliates_response(['ok' => true, 'affiliate' => $affiliate, 'commissions' => $commissions]);
}

if ($action === 'admin_list') {
    auth_require_role(['admin']);
    affiliates_response([
        'ok' => true,
        'affiliates' => affiliate_read('affiliates.json'),
        'commissions' => affiliate_read('affiliate-commissions.json'),
    ]);
}

if ($action === 'admin_moderate') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') affiliates_response(['ok' => false, 'error' => 'Usa POST para revisar solicitudes.'], 405);
    auth_require_role(['admin']);
    $body = affiliates_body();
    $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($body['status'] ?? '');
    if (!$id || !in_array($status, ['activo', 'rechazado'], true)) affiliates_response(['ok' => false, 'error' => 'Solicitud o estado inválido.'], 400);
    $affiliates = affiliate_read('affiliates.json');
    $found = false;
    foreach ($affiliates as &$affiliate) {
        if ((int)($affiliate['id'] ?? 0) !== $id) continue;
        $affiliate['status'] = $status;
        $affiliate['reviewedAt'] = date('c');
        if ($status === 'activo' && empty($affiliate['code'])) $affiliate['code'] = affiliate_make_code($affiliates);
        $found = true;
        break;
    }
    unset($affiliate);
    if (!$found) affiliates_response(['ok' => false, 'error' => 'Solicitud no encontrada.'], 404);
    affiliate_write('affiliates.json', $affiliates);
    affiliates_response(['ok' => true]);
}

if ($action === 'admin_mark_paid') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') affiliates_response(['ok' => false, 'error' => 'Usa POST para actualizar comisiones.'], 405);
    auth_require_role(['admin']);
    $body = affiliates_body();
    $id = trim((string)($body['id'] ?? ''));
    $commissions = affiliate_read('affiliate-commissions.json');
    $found = false;
    foreach ($commissions as &$commission) {
        if (($commission['id'] ?? '') !== $id || ($commission['status'] ?? '') !== 'pendiente') continue;
        $commission['status'] = 'pagada';
        $commission['paidAt'] = date('c');
        $found = true;
        break;
    }
    unset($commission);
    if (!$found) affiliates_response(['ok' => false, 'error' => 'Comisión pendiente no encontrada.'], 404);
    affiliate_write('affiliate-commissions.json', $commissions);
    affiliates_response(['ok' => true]);
}

affiliates_response(['ok' => false, 'error' => 'Acción desconocida.'], 404);
