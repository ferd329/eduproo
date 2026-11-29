<?php
// ============================================================
// STUDENT PROGRESS API – Sincronización en servidor de XP,
// rachas, insignias, retos, avance por curso y exámenes
// ============================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function sp_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function sp_err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function sp_read_all(): array {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new \RuntimeException('No se pudo crear DATA_DIR');
    }
    $path = DATA_DIR . 'progress.json';
    if (!file_exists($path)) {
        file_put_contents($path, '{}');
        return [];
    }
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function sp_write_all(array $all): void {
    file_put_contents(
        DATA_DIR . 'progress.json',
        json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

$sessionUser = auth_require_login();
$emailKey = strtolower(trim((string)$sessionUser['email']));
$action = $_GET['action'] ?? 'get';

switch ($action) {
    case 'get':
        $all = sp_read_all();
        $entry = $all[$emailKey] ?? [
            'gamification' => null,
            'courseProgress' => new \stdClass(),
            'examScores' => new \stdClass(),
        ];
        sp_ok(['data' => $entry]);

    case 'save':
        $raw = file_get_contents('php://input');
        $b = $raw ? json_decode($raw, true) : $_POST;
        if (!is_array($b)) sp_err('Payload inválido.');

        $all = sp_read_all();
        $current = $all[$emailKey] ?? [
            'gamification'   => null,
            'courseProgress' => [],
            'examScores'     => [],
        ];

        if (isset($b['gamification']) && is_array($b['gamification'])) {
            $current['gamification'] = $b['gamification'];
        }
        if (isset($b['courseProgress']) && is_array($b['courseProgress'])) {
            $current['courseProgress'] = $b['courseProgress'];
        }
        if (isset($b['examScores']) && is_array($b['examScores'])) {
            $current['examScores'] = $b['examScores'];
        }
        $current['updatedAt'] = date('c');

        $all[$emailKey] = $current;
        sp_write_all($all);
        sp_ok(['data' => $current]);

    default:
        sp_err('Acción desconocida.', 404);
}
