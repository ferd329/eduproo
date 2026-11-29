<?php
// ============================================================
// PAYMENTS API – Catálogo, Checkout Sandbox y Pasarelas
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/affiliate_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    edupro_json_error('Error interno del servidor.', "Error PHP: {$errstr} en {$errfile}:{$errline}");
});
set_exception_handler(function ($e) {
    edupro_json_error('Error interno del servidor.', 'Excepción: ' . $e->getMessage());
});

function pay_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function pay_err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function pay_body(): array {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    return is_array($json) ? $json : $_POST;
}

function ensure_data_file(string $filename): string {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new \RuntimeException('No se pudo crear el directorio de datos.');
    }
    $path = DATA_DIR . $filename;
    if (!file_exists($path)) {
        file_put_contents($path, "[]", LOCK_EX);
    }
    return $path;
}

function read_json_list(string $filename): array {
    $path = ensure_data_file($filename);
    $raw = file_get_contents($path);
    $decoded = $raw ? json_decode($raw, true) : [];
    return is_array($decoded) ? $decoded : [];
}

function write_json_list(string $filename, array $items): void {
    $path = ensure_data_file($filename);
    file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function get_catalog(): array {
    return [
        'courses' => [
            ['id' => 1, 'name' => 'Química Orgánica I: Fundamentos', 'category' => 'Química Orgánica', 'hours' => 60, 'level' => 'Principiante', 'price' => 1800],
            ['id' => 2, 'name' => 'Química Orgánica II: Reacciones Avanzadas', 'category' => 'Química Orgánica', 'hours' => 70, 'level' => 'Avanzado', 'price' => 2200],
            ['id' => 3, 'name' => 'Química Inorgánica I: Tabla Periódica y Enlace', 'category' => 'Química Inorgánica', 'hours' => 55, 'level' => 'Principiante', 'price' => 1600],
            ['id' => 4, 'name' => 'Química Inorgánica II: Compuestos y Reacciones', 'category' => 'Química Inorgánica', 'hours' => 65, 'level' => 'Intermedio', 'price' => 1900],
            ['id' => 5, 'name' => 'Laboratorio de Química Orgánica', 'category' => 'Química Orgánica', 'hours' => 40, 'level' => 'Intermedio', 'price' => 2500],
            ['id' => 6, 'name' => 'Termodinámica Química', 'category' => 'Química Inorgánica', 'hours' => 50, 'level' => 'Avanzado', 'price' => 2100],
        ],
        'plans' => [
            [
                'id' => 1,
                'slug' => 'basico',
                'name' => 'Plan Básico',
                'price' => 299,
                'period' => 'mes',
                'days' => 30,
                'featured' => false,
                'features' => ['Acceso a 1 curso a elección', 'Foros de discusión', 'Certificado digital']
            ],
            [
                'id' => 2,
                'slug' => 'pro',
                'name' => 'Plan Pro',
                'price' => 699,
                'period' => 'mes',
                'days' => 30,
                'featured' => true,
                'features' => ['Acceso a todos los cursos', 'Soporte prioritario', 'Certificados verificados', 'Descargas de material']
            ],
            [
                'id' => 3,
                'slug' => 'anual',
                'name' => 'Plan Anual',
                'price' => 4999,
                'period' => 'año',
                'days' => 365,
                'featured' => false,
                'features' => ['Todo lo del Plan Pro', 'Ahorra 30% frente al pago mensual', 'Acceso anticipado a nuevos cursos']
            ],
        ],
        'bundles' => [
            [
                'id' => 'organic-complete',
                'slug' => 'organic-complete',
                'name' => 'Orgánica completa',
                'price' => 5525,
                'regularPrice' => 6500,
                'discountPercent' => 15,
                'courseIds' => [1, 2, 5],
                'period' => 'acceso permanente',
                'features' => ['Química Orgánica I', 'Química Orgánica II', 'Laboratorio de Química Orgánica'],
            ],
        ],
    ];
}

function find_catalog_item(string $type, string $itemId): ?array {
    $catalog = get_catalog();
    if ($type === 'course') {
        foreach ($catalog['courses'] as $c) {
            if ((string)$c['id'] === $itemId) {
                return ['type' => 'course', 'id' => $c['id'], 'title' => $c['name'], 'price' => $c['price'], 'meta' => $c];
            }
        }
    } elseif ($type === 'subscription') {
        foreach ($catalog['plans'] as $p) {
            if ((string)$p['id'] === $itemId || strtolower($p['slug']) === strtolower($itemId)) {
                return ['type' => 'subscription', 'id' => $p['id'], 'title' => $p['name'] . ' (' . $p['period'] . ')', 'price' => $p['price'], 'meta' => $p];
            }
        }
    } elseif ($type === 'bundle') {
        foreach ($catalog['bundles'] as $bundle) {
            if ((string)$bundle['id'] === $itemId || strtolower($bundle['slug']) === strtolower($itemId)) {
                return ['type' => 'bundle', 'id' => $bundle['id'], 'title' => $bundle['name'], 'price' => $bundle['price'], 'meta' => $bundle];
            }
        }
    }
    return null;
}

function luhn_check(string $digits): bool {
    $sum = 0;
    $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = (int)$digits[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) $n -= 9;
        }
        $sum += $n;
        $alt = !$alt;
    }
    return $sum % 10 === 0;
}

function http_json_post(string $url, array $headers, string $body): array {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    return ['status' => $status, 'body' => $resp !== false ? $resp : ''];
}

function http_json_get(string $url, array $headers): array {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    return ['status' => $status, 'body' => $resp !== false ? $resp : ''];
}

function mp_signature_is_valid(string $dataId): bool {
    if (!defined('MP_WEBHOOK_SECRET') || MP_WEBHOOK_SECRET === '') return false;
    $signatureHeader = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? '');
    $requestId = (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    if ($signatureHeader === '' || $requestId === '') return false;

    $parts = [];
    foreach (explode(',', $signatureHeader) as $part) {
        $pair = explode('=', trim($part), 2);
        if (count($pair) === 2) $parts[$pair[0]] = $pair[1];
    }
    if (empty($parts['ts']) || empty($parts['v1'])) return false;

    $manifest = 'id:' . strtolower($dataId) . ';request-id:' . $requestId . ';ts:' . $parts['ts'] . ';';
    $expected = hash_hmac('sha256', $manifest, MP_WEBHOOK_SECRET);
    return hash_equals($expected, $parts['v1']);
}

function find_mp_order_index(array $payments, string $externalReference): ?int {
    foreach ($payments as $index => $payment) {
        if (($payment['gateway'] ?? '') === 'mercadopago'
            && hash_equals((string)($payment['gatewayOrderRef'] ?? ''), $externalReference)) {
            return $index;
        }
    }
    return null;
}

function with_payment_lock(callable $callback) {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new \RuntimeException('No se pudo crear el directorio de datos.');
    }
    $lock = fopen(DATA_DIR . 'payments.lock', 'c');
    if ($lock === false) throw new \RuntimeException('No se pudo bloquear el registro de pagos.');
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new \RuntimeException('No se pudo bloquear el registro de pagos.');
    }
    try {
        return $callback();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function reconcile_mp_payment(string $paymentId, ?string $expectedReference = null): array {
    if (!defined('MP_ACCESS_TOKEN') || MP_ACCESS_TOKEN === '') {
        throw new \RuntimeException('Mercado Pago no está configurado.');
    }
    if (!preg_match('/^\d+$/', $paymentId)) {
        throw new \RuntimeException('Identificador de pago inválido.');
    }

    $response = http_json_get(
        'https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId),
        ['Authorization: Bearer ' . MP_ACCESS_TOKEN, 'Accept: application/json']
    );
    $providerPayment = json_decode($response['body'], true);
    if ($response['status'] !== 200 || !is_array($providerPayment)) {
        throw new \RuntimeException('No se pudo verificar el pago directamente con Mercado Pago.');
    }

    $externalReference = trim((string)($providerPayment['external_reference'] ?? ''));
    if ($externalReference === '' || ($expectedReference !== null && !hash_equals($expectedReference, $externalReference))) {
        throw new \RuntimeException('El pago no coincide con la orden esperada.');
    }

    $providerStatus = (string)($providerPayment['status'] ?? '');
    $statusMap = [
        'approved' => 'pagado',
        'pending' => 'pendiente',
        'in_process' => 'pendiente',
        'rejected' => 'rechazado',
        'cancelled' => 'cancelado',
        'refunded' => 'reembolsado',
        'charged_back' => 'contracargo',
    ];
    $status = $statusMap[$providerStatus] ?? 'pendiente';

    $result = with_payment_lock(function () use ($externalReference, $expectedReference, $paymentId, $providerPayment, $status, $providerStatus) {
        $payments = read_json_list('payments.json');
        $orderIndex = find_mp_order_index($payments, $externalReference);
        if ($orderIndex === null) {
            throw new \RuntimeException('No existe una orden para este pago.');
        }
        $order = $payments[$orderIndex];
        if ($expectedReference !== null && !hash_equals($expectedReference, (string)$order['gatewayOrderRef'])) {
            throw new \RuntimeException('El pago no coincide con la orden esperada.');
        }
        if (strtoupper((string)($providerPayment['currency_id'] ?? '')) !== 'MXN'
            || abs((float)($providerPayment['transaction_amount'] ?? 0) - (float)$order['amount']) > 0.01) {
            throw new \RuntimeException('El importe o la moneda del pago no coincide con la orden.');
        }

        if (!empty($order['settledPaymentId']) && !hash_equals((string)$order['settledPaymentId'], $paymentId)) {
            throw new \RuntimeException('La orden ya fue asociada a otro pago.');
        }

        $order['gatewayStatus'] = $providerStatus;
        $order['gatewayPaymentId'] = $paymentId;
        $order['updatedAt'] = date('c');
        $order['status'] = $status;
        $subs = read_json_list('subscriptions.json');
        $subIndex = null;
        foreach ($subs as $index => $sub) {
            if (($sub['folio'] ?? '') === ($order['folio'] ?? '')) {
                $subIndex = $index;
                break;
            }
        }

        if ($status === 'pagado') {
            $order['settledPaymentId'] = $paymentId;
            if ($subIndex === null) {
                $item = find_catalog_item((string)$order['itemType'], (string)$order['itemId']);
                if (!$item) throw new \RuntimeException('El producto de la orden ya no existe.');
                $days = $item['type'] === 'subscription' ? (int)($item['meta']['days'] ?? 30) : 3650;
                $subs[] = [
                    'id' => count($subs) ? (int)max(array_column($subs, 'id')) + 1 : 1,
                    'folio' => $order['folio'],
                    'email' => strtolower((string)$order['buyerEmail']),
                    'buyerName' => (string)$order['buyerName'],
                    'itemType' => $item['type'],
                    'itemId' => $item['id'],
                    'itemTitle' => $item['title'],
                    'courseIds' => $item['type'] === 'bundle' ? $item['meta']['courseIds'] : [],
                    'start' => date('Y-m-d'),
                    'end' => date('Y-m-d', strtotime('+' . $days . ' days')),
                    'status' => 'activa',
                ];
                $subIndex = array_key_last($subs);
            } else {
                $subs[$subIndex]['status'] = 'activa';
            }
            replace_plan_subscription(
                $subs,
                isset($order['changeFromSubscriptionId']) ? (int)$order['changeFromSubscriptionId'] : null,
                (string)$order['folio']
            );
            write_json_list('subscriptions.json', $subs);
        } elseif (in_array($status, ['reembolsado', 'contracargo'], true) && $subIndex !== null) {
            $subs[$subIndex]['status'] = 'cancelada';
            write_json_list('subscriptions.json', $subs);
        }

        $payments[$orderIndex] = $order;
        write_json_list('payments.json', $payments);
        return ['payment' => $order, 'subscription' => $subIndex !== null ? $subs[$subIndex] : null];
    });
    if ($status === 'pagado') {
        issue_referral_reward($result['payment']);
        affiliate_record_commission($result['payment']);
    }
    return $result;
}

function find_active_user_by_email(string $email): ?array {
    $path = DATA_DIR . 'users.json';
    if (!file_exists($path)) return null;
    $raw = file_get_contents($path);
    $users = $raw ? json_decode($raw, true) : [];
    if (!is_array($users)) return null;
    $target = strtolower(trim($email));
    foreach ($users as $u) {
        if (strtolower(trim((string)($u['email'] ?? ''))) === $target && ($u['status'] ?? '') === 'activo') {
            return $u;
        }
    }
    return null;
}

function require_authenticated_buyer(string $email): array {
    $session = auth_current_session_user();
    if (!$session) {
        pay_err('Debes iniciar sesión para poder comprar un curso o suscripción.', 401);
    }
    $sessionEmail = strtolower((string)($session['email'] ?? ''));
    if ($sessionEmail !== strtolower($email) && ($session['role'] ?? '') !== 'admin') {
        pay_err('El correo de compra debe ser el de tu sesión.', 403);
    }
    return $session;
}

function validate_plan_change(string $email, $rawId): ?int {
    if ($rawId === null || $rawId === '') return null;
    $id = filter_var($rawId, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) pay_err('La suscripción que quieres cambiar no es válida.');
    foreach (read_json_list('subscriptions.json') as $subscription) {
        if ((int)($subscription['id'] ?? 0) !== $id) continue;
        if (strtolower((string)($subscription['email'] ?? '')) !== strtolower($email)
            || ($subscription['status'] ?? '') !== 'activa'
            || ($subscription['itemType'] ?? '') !== 'subscription'
            || (!empty($subscription['end']) && $subscription['end'] < date('Y-m-d'))) {
            pay_err('No se puede cambiar esa suscripción: no está activa en tu cuenta.');
        }
        return $id;
    }
    pay_err('No se encontró la suscripción que quieres cambiar.', 404);
}

function replace_plan_subscription(array &$subscriptions, ?int $oldId, string $newFolio): void {
    if (!$oldId) return;
    foreach ($subscriptions as &$subscription) {
        if ((int)($subscription['id'] ?? 0) !== $oldId || ($subscription['status'] ?? '') !== 'activa') continue;
        $subscription['status'] = 'reemplazada';
        $subscription['replacedAt'] = date('c');
        $subscription['replacedByFolio'] = $newFolio;
        break;
    }
    unset($subscription);
}

function buyer_has_paid_purchase(string $email): bool {
    if ($email === '') return false;
    foreach (read_json_list('payments.json') as $payment) {
        if (strtolower((string)($payment['buyerEmail'] ?? '')) === strtolower($email)
            && ($payment['status'] ?? '') === 'pagado') {
            return true;
        }
    }
    return false;
}

function resolve_discount_coupon(string $code, string $buyerEmail = '', string $itemType = ''): ?array {
    $clean = strtoupper(trim($code));
    if ($clean === '') return null;
    if ($itemType === 'bundle') return null;

    foreach (read_json_list('coupons.json') as $coupon) {
        if (strtoupper((string)($coupon['code'] ?? '')) !== $clean || empty($coupon['enabled'])) continue;
        $allowedTypes = $coupon['allowedTypes'] ?? [];
        if ($allowedTypes && !in_array($itemType, $allowedTypes, true)) return null;
        return ['code' => $clean, 'percent' => (int)$coupon['percent'], 'type' => 'campaign'];
    }

    if ($buyerEmail === '') return null;
    $referrals = read_json_list('referrals.json');
    foreach ($referrals as $referral) {
        if (strtoupper((string)($referral['rewardCode'] ?? '')) === $clean
            && strtolower((string)($referral['email'] ?? '')) === strtolower($buyerEmail)) {
            return [
                'code' => $clean,
                'percent' => 10,
                'type' => 'referral_reward',
            ];
        }
    }
    if (buyer_has_paid_purchase($buyerEmail)) return null;
    foreach ($referrals as $referral) {
        if (strtoupper((string)($referral['code'] ?? '')) === $clean
            && strtolower((string)($referral['email'] ?? '')) !== strtolower($buyerEmail)) {
            foreach (read_json_list('payments.json') as $payment) {
                if (strtolower((string)($payment['buyerEmail'] ?? '')) === strtolower($buyerEmail)
                    && ($payment['couponType'] ?? '') === 'referral') {
                    return null;
                }
            }
            return [
                'code' => $clean,
                'percent' => 10,
                'type' => 'referral',
                'referrerEmail' => strtolower((string)$referral['email']),
            ];
        }
    }
    return null;
}

function get_or_create_referral(string $email): array {
    $email = strtolower(trim($email));
    return with_payment_lock(function () use ($email) {
        $referrals = read_json_list('referrals.json');
        foreach ($referrals as $referral) {
            if (strtolower((string)($referral['email'] ?? '')) === $email) return $referral;
        }
        do {
            $code = 'EDU' . strtoupper(bin2hex(random_bytes(3)));
            $exists = false;
            foreach ($referrals as $referral) {
                if (strtoupper((string)($referral['code'] ?? '')) === $code) {
                    $exists = true;
                    break;
                }
            }
        } while ($exists);
        $referral = [
            'email' => $email,
            'code' => $code,
            'rewardCode' => null,
            'createdAt' => date('c'),
        ];
        $referrals[] = $referral;
        write_json_list('referrals.json', $referrals);
        return $referral;
    });
}

function issue_referral_reward(array $payment): void {
    $email = strtolower((string)($payment['referrerEmail'] ?? ''));
    if ($email === '') return;
    with_payment_lock(function () use ($email) {
        $referrals = read_json_list('referrals.json');
        foreach ($referrals as $index => $referral) {
            if (strtolower((string)($referral['email'] ?? '')) !== $email || !empty($referral['rewardCode'])) continue;
            do {
                $code = 'AMIGO' . strtoupper(bin2hex(random_bytes(3)));
                $exists = false;
                foreach ($referrals as $candidate) {
                    if (strtoupper((string)($candidate['code'] ?? '')) === $code
                        || strtoupper((string)($candidate['rewardCode'] ?? '')) === $code) {
                        $exists = true;
                        break;
                    }
                }
            } while ($exists);
            $referrals[$index]['rewardCode'] = $code;
            $referrals[$index]['rewardCreatedAt'] = date('c');
            write_json_list('referrals.json', $referrals);
            return;
        }
    });
}

$action = $_GET['action'] ?? '';
$catalog = get_catalog();

switch ($action) {

    // ── CATÁLOGO Y CONFIGURACIÓN DE MÉTODOS ───────────────
    case 'catalog':
        $promotions = [];
        foreach (read_json_list('coupons.json') as $coupon) {
            if (empty($coupon['enabled']) || empty($coupon['public'])
                || (!empty($coupon['endsAt']) && strtotime((string)$coupon['endsAt']) < time())) continue;
            $allowedTypes = is_array($coupon['allowedTypes'] ?? null) ? $coupon['allowedTypes'] : [];
            $promotions[] = [
                'code' => strtoupper((string)($coupon['code'] ?? '')),
                'percent' => (int)($coupon['percent'] ?? 0),
                'title' => trim((string)($coupon['title'] ?? 'Descuento especial')),
                'description' => trim((string)($coupon['description'] ?? '')),
                'allowedTypes' => array_values(array_intersect($allowedTypes, ['course', 'subscription'])),
            ];
        }
        pay_ok([
            'currency' => 'MXN',
            'courses' => $catalog['courses'],
            'plans' => $catalog['plans'],
            'bundles' => $catalog['bundles'],
            'promotions' => $promotions,
            'gateways' => [
                'sandbox' => (bool)ALLOW_SANDBOX_PAYMENTS,
                'mercadopago' => MP_ACCESS_TOKEN !== '' && MP_WEBHOOK_SECRET !== '',
                'stripe' => false,
                'installments' => [3, 6, 9, 12],
            ],
            'methods' => [
                ['id' => 'card', 'name' => 'Tarjeta Crédito / Débito', 'fee' => 'Sin comisión extra'],
                ['id' => 'spei', 'name' => 'Transferencia SPEI', 'gateway' => 'Mercado Pago'],
                ['id' => 'oxxo', 'name' => 'Pago en efectivo (OXXO)', 'gateway' => 'Mercado Pago'],
            ],
        ]);

    case 'validate_coupon':
        $session = auth_require_login();
        $b = pay_body();
        $type = trim((string)($b['itemType'] ?? ''));
        $item = find_catalog_item($type, trim((string)($b['itemId'] ?? '')));
        if (!$item) pay_err('Selecciona un curso o plan válido.', 404);
        $couponCode = trim((string)($b['couponCode'] ?? ''));
        $coupon = resolve_discount_coupon($couponCode, (string)$session['email'], $type);
        if (!$coupon) {
            pay_err($type === 'bundle'
                ? 'Los cupones no se acumulan con el 15% del paquete.'
                : 'El código no es válido para esta cuenta o ya no es elegible.');
        }
        $amount = max(1, (int)round((float)$item['price'] * (1 - ((int)$coupon['percent'] / 100))));
        pay_ok([
            'coupon' => $coupon['code'],
            'discountPercent' => (int)$coupon['percent'],
            'amount' => $amount,
            'currency' => 'MXN',
        ]);

    case 'referral_info':
        $session = auth_require_login();
        $referral = get_or_create_referral((string)$session['email']);
        pay_ok([
            'referralCode' => $referral['code'],
            'rewardCode' => $referral['rewardCode'] ?? null,
            'discountPercent' => 10,
        ]);

    case 'cancel_subscription':
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') pay_err('Usa POST para cancelar una suscripción.', 405);
        $session = auth_require_login();
        $body = pay_body();
        $id = filter_var($body['subscriptionId'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) pay_err('Selecciona una suscripción válida.');
        $updated = with_payment_lock(function () use ($session, $id) {
            $subscriptions = read_json_list('subscriptions.json');
            foreach ($subscriptions as &$subscription) {
                if ((int)($subscription['id'] ?? 0) !== $id
                    || strtolower((string)($subscription['email'] ?? '')) !== strtolower((string)$session['email'])) continue;
                if (($subscription['itemType'] ?? '') !== 'subscription' || ($subscription['status'] ?? '') !== 'activa'
                    || (!empty($subscription['end']) && $subscription['end'] < date('Y-m-d'))) {
                    pay_err('Esta suscripción no se puede cancelar.');
                }
                if (empty($subscription['cancelAtPeriodEnd'])) {
                    $subscription['cancelAtPeriodEnd'] = true;
                    $subscription['cancelRequestedAt'] = date('c');
                }
                $result = $subscription;
                unset($subscription);
                write_json_list('subscriptions.json', $subscriptions);
                return $result;
            }
            unset($subscription);
            pay_err('No se encontró la suscripción en tu cuenta.', 404);
        });
        pay_ok([
            'subscription' => $updated,
            'message' => 'Se registró tu solicitud de no renovar. El acceso sigue activo hasta la fecha de vencimiento; estos planes no generan cobros automáticos.',
        ]);

    // ── PROCESAR PAGO (SANDBOX / LOCAL) ───────────────────
    case 'pay':
        if (!ALLOW_SANDBOX_PAYMENTS) {
            pay_err('El pago de prueba solo funciona en el servidor local. En el sitio público usa Mercado Pago o Stripe.', 403);
        }
        $b = pay_body();
        $type   = trim((string)($b['itemType'] ?? ''));
        $itemId = trim((string)($b['itemId'] ?? ''));
        $method = trim((string)($b['method'] ?? 'card'));
        $name   = trim((string)($b['buyerName'] ?? ''));
        $email  = trim((string)($b['buyerEmail'] ?? ''));
        $couponRaw = trim((string)($b['couponCode'] ?? ''));
        $affiliateCodeRaw = trim((string)($b['affiliateCode'] ?? ''));

        if (!in_array($type, ['course', 'subscription', 'bundle'], true)) {
            pay_err('Tipo de compra inválido (usa course, subscription o bundle).');
        }
        $item = find_catalog_item($type, $itemId);
        if (!$item) {
            pay_err('El curso o plan seleccionado no existe.', 404);
        }
        if (!$name) pay_err('Ingresa el nombre completo del titular.');
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            pay_err('Ingresa un correo electrónico válido para tu comprobante.');
        }
        require_authenticated_buyer($email);
        $changeFromId = validate_plan_change($email, $b['changeFromSubscriptionId'] ?? null);
        if ($changeFromId && $type !== 'subscription') pay_err('Solo puedes cambiar a otro plan de suscripción.');
        $affiliate = $affiliateCodeRaw !== '' ? affiliate_validate_order_code($affiliateCodeRaw, $email) : null;
        if ($affiliateCodeRaw !== '' && !$affiliate) pay_err('El enlace de afiliado no es válido.');

        $coupon = resolve_discount_coupon($couponRaw, $email, $type);
        if ($couponRaw !== '' && !$coupon) {
            pay_err($type === 'bundle'
                ? 'Los cupones no se acumulan con el 15% del paquete.'
                : 'El código no es válido para esta cuenta o ya no es elegible.');
        }
        $originalPrice = (float)($item['meta']['regularPrice'] ?? $item['price']);
        $basePrice = (float)$item['price'];
        $couponPercent = $coupon ? (int)$coupon['percent'] : 0;
        $discountPercent = $originalPrice > 0
            ? (int)round((1 - ($basePrice * (1 - ($couponPercent / 100)) / $originalPrice)) * 100)
            : 0;
        $finalPrice = $couponPercent > 0
            ? max(1, (int)round($basePrice * (1 - ($couponPercent / 100))))
            : $basePrice;

        $details = [];
        $status = 'pagado';

        if ($method === 'card') {
            $cardNumber = preg_replace('/\D+/', '', (string)($b['cardNumber'] ?? ''));
            $cardExp    = trim((string)($b['cardExp'] ?? ''));
            $cardCvv    = preg_replace('/\D+/', '', (string)($b['cardCvv'] ?? ''));
            $cardHolder = trim((string)($b['cardHolder'] ?? $name));

            if (strlen($cardNumber) < 13 || strlen($cardNumber) > 19 || !luhn_check($cardNumber)) {
                pay_err('Número de tarjeta inválido. Puedes usar la tarjeta de prueba 4242 4242 4242 4242.');
            }
            if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $cardExp, $mExp)) {
                pay_err('Fecha de expiración inválida. Usa el formato MM/AA.');
            }
            $expYear  = 2000 + (int)$mExp[2];
            $expMonth = (int)$mExp[1];
            $nowYear  = (int)date('Y');
            $nowMonth = (int)date('n');
            if ($expYear < $nowYear || ($expYear === $nowYear && $expMonth < $nowMonth)) {
                pay_err('La tarjeta está vencida.');
            }
            if (strlen($cardCvv) < 3 || strlen($cardCvv) > 4) {
                pay_err('Código de seguridad (CVV) inválido.');
            }

            $brand = str_starts_with($cardNumber, '4') ? 'Visa'
                : (str_starts_with($cardNumber, '5') ? 'Mastercard'
                : (str_starts_with($cardNumber, '3') ? 'American Express' : 'Tarjeta'));
            $details = [
                'brand'  => $brand,
                'last4'  => substr($cardNumber, -4),
                'holder' => $cardHolder,
            ];
        } elseif ($method === 'spei') {
            $details = [
                'bank'      => 'STP / EduPro MX',
                'clabe'     => '646180110400' . str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT),
                'reference' => 'SPEI-' . strtoupper(bin2hex(random_bytes(3))),
            ];
        } elseif ($method === 'oxxo') {
            $details = [
                'store'     => 'OXXO Pay',
                'reference' => '9300' . str_pad((string)random_int(1000000000, 9999999999), 10, '0', STR_PAD_LEFT),
            ];
        } else {
            pay_err('Método de pago no soportado.');
        }

        $payments = read_json_list('payments.json');
        $newId = count($payments) ? (int)max(array_column($payments, 'id')) + 1 : 1;
        $folio = 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $record = [
            'id'              => $newId,
            'folio'           => $folio,
            'itemType'        => $item['type'],
            'itemId'          => $item['id'],
            'itemTitle'       => $item['title'],
            'originalAmount'  => $originalPrice,
            'baseAmount'      => $basePrice,
            'couponCode'      => $coupon ? $coupon['code'] : null,
            'couponType'      => $coupon['type'] ?? null,
            'discountPercent' => $discountPercent,
            'amount'          => $finalPrice,
            'currency'        => 'MXN',
            'method'     => $method,
            'details'    => $details,
            'buyerName'  => $name,
            'buyerEmail' => $email,
            'status'     => $status,
            'mode'       => 'sandbox',
            'createdAt'  => date('c'),
        ];
        if ($type === 'bundle') $record['courseIds'] = $item['meta']['courseIds'];
        if (($coupon['type'] ?? '') === 'referral') {
            $record['referralCode'] = $coupon['code'];
            $record['referrerEmail'] = $coupon['referrerEmail'];
        }
        if ($affiliate) {
            $record['affiliateCode'] = strtoupper((string)$affiliate['code']);
            $record['affiliateId'] = (int)$affiliate['id'];
            $record['affiliateEmail'] = strtolower((string)$affiliate['email']);
            $record['affiliateCommissionPercent'] = (int)($affiliate['commissionPercent'] ?? 10);
        }
        if ($changeFromId) $record['changeFromSubscriptionId'] = $changeFromId;
        $payments[] = $record;
        write_json_list('payments.json', $payments);

        // Registrar suscripción / acceso activo
        $subs = read_json_list('subscriptions.json');
        $subId = count($subs) ? (int)max(array_column($subs, 'id')) + 1 : 1;
        $days = $type === 'subscription' ? (int)($item['meta']['days'] ?? 30) : 3650;
        $subRecord = [
            'id'        => $subId,
            'folio'     => $folio,
            'email'     => strtolower($email),
            'buyerName' => $name,
            'itemType'  => $item['type'],
            'itemId'    => $item['id'],
            'itemTitle' => $item['title'],
            'courseIds' => $item['type'] === 'bundle' ? $item['meta']['courseIds'] : [],
            'start'     => date('Y-m-d'),
            'end'       => date('Y-m-d', strtotime("+{$days} days")),
            'status'    => 'activa',
        ];
        $subs[] = $subRecord;
        replace_plan_subscription($subs, $changeFromId, $folio);
        write_json_list('subscriptions.json', $subs);
        if (($coupon['type'] ?? '') === 'referral') issue_referral_reward($record);
        affiliate_record_commission($record);

        // Enviar correo de confirmación si SMTP funciona (sin bloquear)
        try {
            $mailer = new Mailer();
            $amountFmt = number_format((float)$finalPrice, 2);
            $html = "<p>Hola <strong>" . htmlspecialchars($name) . "</strong>,</p>"
                  . "<p>Tu pago fue aprobado correctamente.</p>"
                  . "<p><strong>Folio:</strong> {$folio}<br>"
                  . "<strong>Concepto:</strong> " . htmlspecialchars($item['title']) . "<br>"
                  . "<strong>Total:</strong> \${$amountFmt} MXN<br>"
                  . "<strong>Método:</strong> " . strtoupper($method) . "</p>";
            $mailer->send($email, $name, "Comprobante de pago {$folio} – EduPro Química", $html);
        } catch (\Throwable $e) {
            error_log('[Payments Mailer] ' . $e->getMessage());
        }

        pay_ok([
            'message'      => '¡Pago procesado con éxito!',
            'payment'      => $record,
            'subscription' => $subRecord,
        ]);

    // ── PASARELAS REALES (MERCADO PAGO / STRIPE) ──────────
    case 'create_gateway_checkout':
        $b = pay_body();
        $gateway = trim((string)($b['gateway'] ?? ''));
        $type    = trim((string)($b['itemType'] ?? ''));
        $itemId  = trim((string)($b['itemId'] ?? ''));
        $email   = trim((string)($b['buyerEmail'] ?? ''));
        $couponRaw = trim((string)($b['couponCode'] ?? ''));
        $affiliateCodeRaw = trim((string)($b['affiliateCode'] ?? ''));

        $item = find_catalog_item($type, $itemId);
        if (!$item) pay_err('Producto o suscripción inválido.', 404);
        $buyer = require_authenticated_buyer($email);
        $changeFromId = validate_plan_change($email, $b['changeFromSubscriptionId'] ?? null);
        if ($changeFromId && $type !== 'subscription') pay_err('Solo puedes cambiar a otro plan de suscripción.');
        $affiliate = $affiliateCodeRaw !== '' ? affiliate_validate_order_code($affiliateCodeRaw, $email) : null;
        if ($affiliateCodeRaw !== '' && !$affiliate) pay_err('El enlace de afiliado no es válido.');

        if ($gateway === 'mercadopago') {
            $token = defined('MP_ACCESS_TOKEN') ? MP_ACCESS_TOKEN : '';
            if (!$token || !MP_WEBHOOK_SECRET) {
                pay_err('Mercado Pago requiere configurar el Access Token y el secreto de firma del webhook en el servidor.', 503);
            }
            $coupon = resolve_discount_coupon($couponRaw, $email, $type);
            if ($couponRaw !== '' && !$coupon) {
                pay_err($type === 'bundle'
                    ? 'Los cupones no se acumulan con el 15% del paquete.'
                    : 'El código no es válido para esta cuenta o ya no es elegible.');
            }
            $originalPrice = (float)($item['meta']['regularPrice'] ?? $item['price']);
            $basePrice = (float)$item['price'];
            $couponPercent = $coupon ? (int)$coupon['percent'] : 0;
            $discountPercent = $originalPrice > 0
                ? (int)round((1 - ($basePrice * (1 - ($couponPercent / 100)) / $originalPrice)) * 100)
                : 0;
            $finalPrice = $couponPercent > 0
                ? max(1, (int)round($basePrice * (1 - ($couponPercent / 100))))
                : $basePrice;
            $externalReference = 'EDU-' . strtoupper(bin2hex(random_bytes(16)));
            $folio = 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $webhookUrl = BASE_URL . '/api/payments.php?action=mercadopago_webhook';
            $successUrl = BASE_URL . '/checkout.html?status=success&external_reference=' . rawurlencode($externalReference);
            $failureUrl = BASE_URL . '/checkout.html?status=failure&external_reference=' . rawurlencode($externalReference);
            $pendingUrl = BASE_URL . '/checkout.html?status=pending&external_reference=' . rawurlencode($externalReference);
            $payload = json_encode([
                'items' => [[
                    'title'       => $item['title'],
                    'quantity'    => 1,
                    'currency_id' => 'MXN',
                    'unit_price'  => $finalPrice,
                ]],
                'payer' => ['email' => strtolower($email)],
                'payment_methods' => ['installments' => 12],
                'external_reference' => $externalReference,
                'notification_url' => $webhookUrl,
                'auto_return' => 'approved',
                'back_urls' => [
                    'success' => $successUrl,
                    'failure' => $failureUrl,
                    'pending' => $pendingUrl,
                ],
            ], JSON_UNESCAPED_UNICODE);
            $res = http_json_post(
                'https://api.mercadopago.com/checkout/preferences',
                ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
                $payload
            );
            $data = json_decode($res['body'], true);
            $isTestCredential = str_starts_with(MP_ACCESS_TOKEN, 'TEST-');
            $url = $isTestCredential
                ? ($data['sandbox_init_point'] ?? $data['init_point'] ?? null)
                : ($data['init_point'] ?? null);
            if ($res['status'] < 200 || $res['status'] >= 300 || !$url) {
                error_log('[EduPro Payments] Mercado Pago preference error: ' . $res['body']);
                pay_err('No se pudo crear la preferencia en Mercado Pago.', 502);
            }

            $order = [
                'folio' => $folio,
                'gateway' => 'mercadopago',
                'gatewayOrderRef' => $externalReference,
                'gatewayPreferenceId' => (string)($data['id'] ?? ''),
                'itemType' => $item['type'],
                'itemId' => $item['id'],
                'itemTitle' => $item['title'],
                'originalAmount' => $originalPrice,
                'baseAmount' => $basePrice,
                'couponCode' => $coupon ? $coupon['code'] : null,
                'couponType' => $coupon['type'] ?? null,
                'discountPercent' => $discountPercent,
                'amount' => $finalPrice,
                'currency' => 'MXN',
                'method' => 'mercadopago',
                'buyerName' => (string)($buyer['name'] ?? ''),
                'buyerEmail' => strtolower($email),
                'status' => 'pendiente',
                'mode' => $isTestCredential ? 'sandbox' : 'live',
                'createdAt' => date('c'),
            ];
            if ($type === 'bundle') $order['courseIds'] = $item['meta']['courseIds'];
            if (($coupon['type'] ?? '') === 'referral') {
                $order['referralCode'] = $coupon['code'];
                $order['referrerEmail'] = $coupon['referrerEmail'];
            }
            if ($affiliate) {
                $order['affiliateCode'] = strtoupper((string)$affiliate['code']);
                $order['affiliateId'] = (int)$affiliate['id'];
                $order['affiliateEmail'] = strtolower((string)$affiliate['email']);
                $order['affiliateCommissionPercent'] = (int)($affiliate['commissionPercent'] ?? 10);
            }
            if ($changeFromId) $order['changeFromSubscriptionId'] = $changeFromId;
            $order = with_payment_lock(function () use ($order) {
                $payments = read_json_list('payments.json');
                $order['id'] = count($payments) ? (int)max(array_column($payments, 'id')) + 1 : 1;
                $payments[] = $order;
                write_json_list('payments.json', $payments);
                return $order;
            });
            pay_ok(['checkoutUrl' => $url, 'gateway' => 'mercadopago']);
        }

        pay_err('Pasarela desconocida.');

    case 'mercadopago_webhook':
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            exit;
        }
        $webhookBody = pay_body();
        $topic = strtolower((string)($_GET['type'] ?? $webhookBody['type'] ?? $_GET['topic'] ?? ''));
        if ($topic !== 'payment') {
            http_response_code(200);
            exit;
        }
        $paymentId = trim((string)($_GET['data.id'] ?? $_GET['data_id'] ?? $webhookBody['data']['id'] ?? ''));
        if ($paymentId === '' || !mp_signature_is_valid($paymentId)) {
            http_response_code(401);
            exit;
        }
        reconcile_mp_payment($paymentId);
        http_response_code(200);
        exit;

    case 'verify_mp_return':
        $session = auth_require_login();
        $b = pay_body();
        $paymentId = trim((string)($b['paymentId'] ?? ''));
        $externalReference = trim((string)($b['externalReference'] ?? ''));
        if ($paymentId === '' || $externalReference === '') {
            pay_err('No se pudo identificar el pago para verificarlo.', 400);
        }
        $orders = read_json_list('payments.json');
        $orderIndex = find_mp_order_index($orders, $externalReference);
        if ($orderIndex === null) pay_err('No se encontró la orden.', 404);
        $order = $orders[$orderIndex];
        if (($session['role'] ?? '') !== 'admin'
            && strtolower((string)$order['buyerEmail']) !== strtolower((string)$session['email'])) {
            pay_err('No puedes verificar una orden de otra cuenta.', 403);
        }
        $result = reconcile_mp_payment($paymentId, $externalReference);
        pay_ok($result);

    // ── CONSULTAR COMPRAS DEL USUARIO ─────────────────────
    case 'my_purchases':
        $session = auth_require_login();
        $email = strtolower(trim((string)($_GET['email'] ?? '')));
        if (!$email) $email = strtolower((string)$session['email']);
        if (($session['role'] ?? '') !== 'admin' && strtolower((string)$session['email']) !== $email) {
            pay_err('No puedes consultar compras de otra cuenta.', 403);
        }
        $payments = array_values(array_filter(
            read_json_list('payments.json'),
            fn($p) => strtolower($p['buyerEmail'] ?? '') === $email
        ));
        $subs = array_values(array_filter(
            read_json_list('subscriptions.json'),
            fn($s) => strtolower($s['email'] ?? '') === $email
        ));
        pay_ok(['payments' => $payments, 'subscriptions' => $subs]);

    // ── LISTAR PAGOS (ADMIN) ──────────────────────────────
    case 'list':
        auth_require_role(['admin']);
        pay_ok([
            'payments' => read_json_list('payments.json'),
            'subscriptions' => read_json_list('subscriptions.json'),
        ]);

    default:
        pay_err('Acción desconocida: ' . htmlspecialchars($action), 404);
}
