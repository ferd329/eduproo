<?php
require_once __DIR__ . '/../../api/database.php';
require_once __DIR__ . '/../../api/CourseRepository.php';
require_once __DIR__ . '/../../api/jwt.php';

function assert_same_value($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', received ' . var_export($actual, true));
    }
}

$database = edupro_database();
$repository = new CourseRepository($database);
$token = edupro_jwt_issue(['id' => 1, 'role' => 'admin']);
$claims = edupro_jwt_decode($token);
assert_same_value(1, $claims['sub'] ?? null, 'A signed JWT must retain its subject.');
assert_same_value('admin', $claims['role'] ?? null, 'A signed JWT must retain its role.');
$tamperedParts = explode('.', $token);
$tamperedParts[2] = ($tamperedParts[2][0] === 'A' ? 'B' : 'A') . substr($tamperedParts[2], 1);
assert_same_value(null, edupro_jwt_decode(implode('.', $tamperedParts)), 'A modified JWT signature must be rejected.');

$database->beginTransaction();

try {
    $created = $repository->create([
        'name' => 'Curso de prueba automatizada',
        'category' => 'Pruebas',
        'instructor' => 'Equipo de pruebas',
        'description' => 'Registro temporal para comprobar el CRUD.',
        'hours' => 12,
        'level' => 'Intermedio',
        'price' => 321.5,
        'status' => 'activo',
    ]);

    assert_same_value('Curso de prueba automatizada', $repository->find($created['id'])['name'], 'Create/read must persist the course.');
    $updated = $repository->update($created['id'], [
        'name' => 'Curso actualizado',
        'category' => 'Pruebas',
        'instructor' => 'Equipo de pruebas',
        'description' => 'Registro temporal para comprobar el CRUD.',
        'hours' => 16,
        'level' => 'Avanzado',
        'price' => 500,
        'status' => 'inactivo',
    ]);
    assert_same_value('Curso actualizado', $updated['name'], 'Update must return the changed record.');
    assert_same_value(true, $repository->delete($created['id']), 'Delete must remove an existing record.');
    assert_same_value(null, $repository->find($created['id']), 'Deleted record must no longer be readable.');

    echo "CourseRepository CRUD and JWT tests passed.\n";
} finally {
    $database->rollBack();
}
