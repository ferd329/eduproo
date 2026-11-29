<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/learning_helpers.php';

header('Content-Type: application/json; charset=utf-8');
set_exception_handler(static function (Throwable $error): void {
    error_log('[EduPro learning] ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo guardar o recuperar el progreso.'], JSON_UNESCAPED_UNICODE);
});

function learning_ok(array $data = []): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function learning_error(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function learning_body(): array {
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function learning_exam_answers(): array {
    return [
        1 => [2, 1, 1, 1, 1],
        2 => [1, 1, 1, 0, 1],
        3 => [1, 1, 2, 2, 1],
        4 => [1, 1, 2, 1, 1],
        5 => [1, 1, 1, 1, 1],
        6 => [2, 1, 2, 1, 1],
    ];
}

function learning_exam_answer_key(int $courseId): array {
    $answers = learning_exam_answers()[$courseId];
    foreach (learning_read_json_list('quizzes.json') as $question) {
        if ((int)($question['courseId'] ?? 0) !== $courseId || ($question['quizType'] ?? '') !== 'exam') continue;
        $options = $question['options'] ?? [];
        $answer = filter_var($question['answer'] ?? null, FILTER_VALIDATE_INT);
        if (!is_array($options) || count($options) < 2 || $answer === false || $answer < 0 || $answer >= count($options)) continue;
        $answers[] = $answer;
    }
    return $answers;
}

function learning_read_all(): array {
    $path = DATA_DIR . 'learning.json';
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio de datos.');
    }
    if (!is_file($path)) return [];
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function learning_update(callable $update): array {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio de datos.');
    }
    $handle = fopen(DATA_DIR . 'learning.json', 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        throw new RuntimeException('No se pudo bloquear el archivo de progreso.');
    }
    rewind($handle);
    $decoded = json_decode((string)stream_get_contents($handle), true);
    $all = is_array($decoded) ? $decoded : [];
    $result = $update($all);
    rewind($handle);
    if (!ftruncate($handle, 0)
        || fwrite($handle, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false
        || !fflush($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        throw new RuntimeException('No se pudo guardar el progreso.');
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $result;
}

$user = auth_require_login();
$email = strtolower(trim((string)($user['email'] ?? '')));
$action = (string)($_GET['action'] ?? 'get');
$body = learning_body();
$courseIdInput = $body['courseId'] ?? $_GET['courseId'] ?? 0;
$courseId = filter_var($courseIdInput, FILTER_VALIDATE_INT);
$courseTopics = learning_course_topics();

if ($action === 'get') {
    learning_ok(['courses' => learning_read_all()[$email]['courses'] ?? new stdClass()]);
}

if ($courseId === false || !isset($courseTopics[$courseId])) learning_error('Curso no válido.');
if (!learning_has_course_access($email, $courseId)) learning_error('Necesitas una compra o suscripción activa para registrar avance.', 403);

if ($action === 'topic_update') {
    $topicId = filter_var($body['topicId'] ?? 0, FILTER_VALIDATE_INT);
    if (!in_array($topicId, $courseTopics[$courseId], true)) learning_error('Lección no válida.');
    $completed = array_key_exists('completed', $body)
        ? filter_var($body['completed'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
        : false;
    $viewed = array_key_exists('viewed', $body)
        ? filter_var($body['viewed'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
        : false;
    if ($completed === null || $viewed === null) learning_error('El estado de la lección no es válido.');

    $courseProgress = learning_update(function (array &$all) use ($email, $courseId, $topicId, $completed, $viewed): array {
        if (!isset($all[$email]['courses']) || !is_array($all[$email]['courses'])) $all[$email]['courses'] = [];
        $progress = $all[$email]['courses'][(string)$courseId] ?? [];
        $viewedIds = array_values(array_unique(array_map('intval', $progress['viewedTopicIds'] ?? [])));
        $completedIds = array_values(array_unique(array_map('intval', $progress['completedTopicIds'] ?? [])));
        if ($viewed || $completed) $viewedIds[] = $topicId;
        $completedIds = $completed
            ? array_merge($completedIds, [$topicId])
            : array_values(array_diff($completedIds, [$topicId]));
        $progress['viewedTopicIds'] = array_values(array_unique($viewedIds));
        $progress['completedTopicIds'] = array_values(array_unique($completedIds));
        $progress['updatedAt'] = date('c');
        $all[$email]['courses'][(string)$courseId] = $progress;
        return $progress;
    });
    learning_ok(['progress' => $courseProgress]);
}

if ($action === 'exam_submit') {
    $answerKey = learning_exam_answer_key($courseId);
    $answers = $body['answers'] ?? null;
    if (!is_array($answers) || count($answers) < count($answerKey)) learning_error('Responde las preguntas del examen antes de enviarlo.');
    $answers = array_slice(array_values($answers), 0, count($answerKey));
    foreach ($answers as $answer) {
        if (!is_int($answer) && !(is_string($answer) && ctype_digit($answer))) learning_error('Las respuestas del examen no son válidas.');
        if ((int)$answer < 0 || (int)$answer > 3) learning_error('Las respuestas del examen no son válidas.');
    }
    $hits = 0;
    foreach ($answerKey as $index => $correctAnswer) {
        if ((int)$answers[$index] === $correctAnswer) $hits++;
    }
    $score = (int)round(($hits / count($answerKey)) * 100);
    $result = learning_update(function (array &$all) use ($email, $courseId, $score, $courseTopics, $answerKey): array {
        if (!isset($all[$email]['courses']) || !is_array($all[$email]['courses'])) $all[$email]['courses'] = [];
        $progress = $all[$email]['courses'][(string)$courseId] ?? [];
        $bestScore = max((int)($progress['bestExamScore'] ?? 0), $score);
        $progress['lastExamScore'] = $score;
        $progress['bestExamScore'] = $bestScore;
        $progress['updatedAt'] = date('c');
        $all[$email]['courses'][(string)$courseId] = $progress;
        $completed = array_map('intval', $progress['completedTopicIds'] ?? []);
        return [
            'score' => $score,
            'bestScore' => $bestScore,
            'passed' => $score >= 70,
            'questionCount' => count($answerKey),
            'certificateEligible' => $bestScore >= 70
                && count(array_intersect($courseTopics[$courseId], $completed)) === count($courseTopics[$courseId]),
        ];
    });
    learning_ok($result);
}

learning_error('Acción desconocida.', 404);
