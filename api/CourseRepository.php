<?php

final class CourseRepository {
    public function __construct(private PDO $database) {}

    public function all(): array {
        $rows = $this->database
            ->query('SELECT id, name, category, instructor, description, hours, level, price, status, created_at, updated_at FROM courses ORDER BY id')
            ->fetchAll();
        return array_map([$this, 'normalize'], $rows);
    }

    public function find(int $id): ?array {
        $statement = $this->database->prepare(
            'SELECT id, name, category, instructor, description, hours, level, price, status, created_at, updated_at FROM courses WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return $row ? $this->normalize($row) : null;
    }

    public function create(array $course): array {
        $statement = $this->database->prepare(
            'INSERT INTO courses (name, category, instructor, description, hours, level, price, status)
             VALUES (:name, :category, :instructor, :description, :hours, :level, :price, :status)'
        );
        $statement->execute($course);
        return $this->find((int)$this->database->lastInsertId());
    }

    public function update(int $id, array $course): ?array {
        $statement = $this->database->prepare(
            'UPDATE courses
             SET name = :name, category = :category, instructor = :instructor,
                 description = :description, hours = :hours, level = :level,
                 price = :price, status = :status
             WHERE id = :id'
        );
        $statement->execute($course + ['id' => $id]);
        return $this->find($id);
    }

    public function delete(int $id): bool {
        $statement = $this->database->prepare('DELETE FROM courses WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() > 0;
    }

    private function normalize(array $row): array {
        $row['id'] = (int)$row['id'];
        $row['hours'] = (int)$row['hours'];
        $row['price'] = (float)$row['price'];
        return $row;
    }
}
