<?php
require_once __DIR__ . '/config.php';

function edupro_jwt_secret(): string {
    $configured = getenv('JWT_SECRET') ?: (defined('JWT_SECRET') ? (string)JWT_SECRET : '');
    if ($configured !== '') {
        if (strlen($configured) < 32) throw new RuntimeException('JWT_SECRET debe tener al menos 32 caracteres.');
        return $configured;
    }

    if (!IS_LOCAL_ENV) {
        throw new RuntimeException('Configura JWT_SECRET en el entorno del servidor.');
    }

    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio de datos para JWT.');
    }
    $secretFile = DATA_DIR . 'jwt-secret.key';
    if (!file_exists($secretFile)) {
        $secret = bin2hex(random_bytes(32));
        if (file_put_contents($secretFile, $secret, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar la clave local de firma JWT.');
        }
        @chmod($secretFile, 0600);
    }
    $secret = trim((string)file_get_contents($secretFile));
    if (strlen($secret) < 32) throw new RuntimeException('La clave local de firma JWT no es válida.');
    return $secret;
}

function edupro_jwt_base64url_encode(string $value): string {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function edupro_jwt_base64url_decode(string $value): string|false {
    $padded = strtr($value, '-_', '+/');
    $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
    return base64_decode($padded, true);
}

function edupro_jwt_issue(array $user): string {
    $now = time();
    $header = edupro_jwt_base64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
    $payload = edupro_jwt_base64url_encode(json_encode([
        'iss' => 'edupro-quimica',
        'aud' => 'course-catalog',
        'sub' => (int)$user['id'],
        'role' => (string)$user['role'],
        'iat' => $now,
        'exp' => $now + 900,
    ]));
    $signature = edupro_jwt_base64url_encode(hash_hmac('sha256', $header . '.' . $payload, edupro_jwt_secret(), true));
    return $header . '.' . $payload . '.' . $signature;
}

function edupro_jwt_decode(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $headerJson = edupro_jwt_base64url_decode($encodedHeader);
    $payloadJson = edupro_jwt_base64url_decode($encodedPayload);
    $signature = edupro_jwt_base64url_decode($encodedSignature);
    if ($headerJson === false || $payloadJson === false || $signature === false) return null;

    $header = json_decode($headerJson, true);
    $claims = json_decode($payloadJson, true);
    if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256' || ($header['typ'] ?? '') !== 'JWT' || !is_array($claims)) return null;
    $expected = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, edupro_jwt_secret(), true);
    if (!hash_equals($expected, $signature)) return null;

    $now = time();
    if (($claims['iss'] ?? '') !== 'edupro-quimica'
        || ($claims['aud'] ?? '') !== 'course-catalog'
        || !isset($claims['sub'], $claims['iat'], $claims['exp'])
        || !is_numeric($claims['sub'])
        || (int)$claims['sub'] < 1
        || !is_numeric($claims['iat'])
        || !is_numeric($claims['exp'])
        || (int)$claims['iat'] > $now + 30
        || (int)$claims['exp'] <= $now
    ) {
        return null;
    }
    return $claims;
}

function edupro_jwt_admin(string $token): ?array {
    $claims = edupro_jwt_decode($token);
    if (!$claims || ($claims['role'] ?? '') !== 'admin') return null;

    require_once __DIR__ . '/users.php';
    $user = (new Users())->findById((int)$claims['sub']);
    if (!$user || ($user['status'] ?? '') !== 'activo' || ($user['role'] ?? '') !== 'admin') return null;
    return $user;
}
