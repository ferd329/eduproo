<?php
require_once __DIR__ . '/config.php';

function affiliate_read(string $filename): array {
    $path = DATA_DIR . $filename;
    if (!is_file($path)) return [];
    $items = json_decode((string)file_get_contents($path), true);
    if (!is_array($items)) throw new RuntimeException('No se pudo leer el registro de afiliados.');
    return $items;
}

function affiliate_write(string $filename, array $items): void {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo preparar el programa de afiliados.');
    }
    $path = DATA_DIR . $filename;
    $lock = fopen($path . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('No se pudo actualizar el programa de afiliados.');
    }
    try {
        if (file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('No se pudo actualizar el programa de afiliados.');
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function affiliate_find_code(string $code): ?array {
    $needle = strtoupper(trim($code));
    if ($needle === '') return null;
    foreach (affiliate_read('affiliates.json') as $affiliate) {
        if (strtoupper((string)($affiliate['code'] ?? '')) === $needle
            && ($affiliate['status'] ?? '') === 'activo') return $affiliate;
    }
    return null;
}

function affiliate_validate_order_code(string $code, string $buyerEmail): ?array {
    if (trim($code) === '') return null;
    $affiliate = affiliate_find_code($code);
    if (!$affiliate || strtolower((string)($affiliate['email'] ?? '')) === strtolower(trim($buyerEmail))) return null;
    return $affiliate;
}

function affiliate_record_commission(array $payment): void {
    if (($payment['status'] ?? '') !== 'pagado') return;
    $code = trim((string)($payment['affiliateCode'] ?? ''));
    if ($code === '') return;
    $affiliate = null;
    $affiliateId = (int)($payment['affiliateId'] ?? 0);
    foreach (affiliate_read('affiliates.json') as $candidate) {
        if (($affiliateId > 0 && (int)($candidate['id'] ?? 0) === $affiliateId)
            || ($affiliateId === 0 && strtoupper((string)($candidate['code'] ?? '')) === strtoupper($code)
                && ($candidate['status'] ?? '') === 'activo')) {
            $affiliate = $candidate;
            break;
        }
    }
    if (!$affiliate || strtolower((string)($affiliate['email'] ?? '')) === strtolower((string)($payment['buyerEmail'] ?? ''))) return;
    $commissions = affiliate_read('affiliate-commissions.json');
    foreach ($commissions as $commission) {
        if (($commission['folio'] ?? '') === ($payment['folio'] ?? '')) return;
    }
    $rate = max(1, min(30, (int)($payment['affiliateCommissionPercent'] ?? $affiliate['commissionPercent'] ?? 10)));
    $amount = max(0, (float)($payment['amount'] ?? 0));
    $commissions[] = [
        'id' => bin2hex(random_bytes(12)),
        'folio' => (string)($payment['folio'] ?? ''),
        'affiliateId' => (int)$affiliate['id'],
        'affiliateEmail' => strtolower((string)($payment['affiliateEmail'] ?? $affiliate['email'])),
        'code' => strtoupper($code),
        'itemTitle' => (string)($payment['itemTitle'] ?? ''),
        'saleAmount' => $amount,
        'commissionAmount' => round($amount * $rate / 100, 2),
        'commissionPercent' => $rate,
        'status' => 'pendiente',
        'createdAt' => date('c'),
    ];
    affiliate_write('affiliate-commissions.json', $commissions);
}
