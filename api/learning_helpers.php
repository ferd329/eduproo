<?php
function learning_course_topics(): array {
    return [
        1 => [101, 102, 103, 104, 105],
        2 => [201, 202, 203, 204, 205],
        3 => [301, 302, 303, 304, 305],
        4 => [401, 402, 403, 404, 405],
        5 => [501, 502, 503, 504, 505],
        6 => [601, 602, 603, 604, 605],
    ];
}

function learning_read_json_list(string $filename): array {
    $path = DATA_DIR . $filename;
    if (!is_file($path)) return [];
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function learning_has_course_access(string $email, int $courseId): bool {
    $email = strtolower($email);
    foreach (learning_read_json_list('payments.json') as $payment) {
        if (strtolower((string)($payment['buyerEmail'] ?? '')) !== $email || ($payment['status'] ?? '') !== 'pagado') continue;
        if (($payment['itemType'] ?? '') === 'course' && (int)($payment['itemId'] ?? 0) === $courseId) return true;
        if (($payment['itemType'] ?? '') === 'bundle' && in_array($courseId, array_map('intval', $payment['courseIds'] ?? []), true)) return true;
    }

    $today = date('Y-m-d');
    foreach (learning_read_json_list('subscriptions.json') as $subscription) {
        if (strtolower((string)($subscription['email'] ?? '')) !== $email
            || ($subscription['status'] ?? '') !== 'activa'
            || (!empty($subscription['end']) && $subscription['end'] < $today)) continue;
        if (($subscription['itemType'] ?? '') === 'course' && (int)($subscription['itemId'] ?? 0) === $courseId) return true;
        if (($subscription['itemType'] ?? '') === 'bundle' && in_array($courseId, array_map('intval', $subscription['courseIds'] ?? []), true)) return true;
        if (($subscription['itemType'] ?? '') === 'subscription' && (int)($subscription['itemId'] ?? 0) >= 2) return true;
    }
    return false;
}
