<?php

namespace App\Repositories;

use App\Models\Category;
use PDO;
use PDOException;

class CategoryRepository extends BaseRepository
{
    protected function getTableName(): string
    {
        return 'categories';
    }

    public function toObject(array $data): Category
    {
        return new Category($data);
    }

    public function findByName(string $name): ?Category
    {
        return $this->findOneBy(['name' => $name], [PDO::PARAM_STR]);
    }

    public function exists(string $name): bool
    {
        return $this->findByName($name) !== null;
    }

    public function create(array $data, array $types = []): ?object
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO categories (name, description) VALUES (?, ?)'
            );
            $stmt->execute([$data['name'], $data['description'] ?? null]);
            return $this->findByName($data['name']);
        } catch (PDOException $e) {
            error_log($this::class . ' create error: ' . $e->getMessage());
            return null;
        }
    }

    /** Rename a category; job_offers.category_name follows via ON UPDATE CASCADE. */
    public function rename(string $oldName, string $newName, ?string $description): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE categories SET name = ?, description = ? WHERE name = ?'
            );
            return $stmt->execute([$newName, $description, $oldName]);
        } catch (PDOException $e) {
            error_log($this::class . ' rename error: ' . $e->getMessage());
            return false;
        }
    }

    public function hasJobs(string $name): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM job_offers WHERE category_name = ?'
        );
        $stmt->execute([$name]);
        return $stmt->fetchColumn() > 0;
    }

    public function deleteByName(string $name): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM categories WHERE name = ?');
            $stmt->execute([$name]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log($this::class . ' delete error: ' . $e->getMessage());
            return false;
        }
    }

    /** @return array<int, array{name: string, job_count: int}> */
    public function findAllWithJobCount(): array
    {
        $stmt = $this->pdo->query(
            'SELECT c.name, COUNT(j.id) AS job_count
             FROM categories c
             LEFT JOIN job_offers j ON j.category_name = c.name AND j.is_archived = 0
             GROUP BY c.name
             ORDER BY job_count DESC, c.name'
        );
        return array_map(
            fn($row) => ['name' => $row['name'], 'job_count' => (int) $row['job_count']],
            $stmt->fetchAll()
        );
    }
}
