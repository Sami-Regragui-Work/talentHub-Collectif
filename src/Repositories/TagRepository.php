<?php

namespace App\Repositories;

use App\Models\Tag;
use PDO;
use PDOException;

class TagRepository extends BaseRepository
{
    protected function getTableName(): string
    {
        return 'tags';
    }

    public function toObject(array $data): Tag
    {
        return new Tag($data);
    }

    public function findByName(string $name): ?Tag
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
            $stmt = $this->pdo->prepare('INSERT INTO tags (name) VALUES (?)');
            $stmt->execute([$data['name']]);
            return $this->findByName($data['name']);
        } catch (PDOException $e) {
            error_log($this::class . ' create error: ' . $e->getMessage());
            return null;
        }
    }

    /** Rename a tag; job_offer_tags.tag_name follows via ON UPDATE CASCADE. */
    public function rename(string $oldName, string $newName): bool
    {
        try {
            $stmt = $this->pdo->prepare('UPDATE tags SET name = ? WHERE name = ?');
            return $stmt->execute([$newName, $oldName]);
        } catch (PDOException $e) {
            error_log($this::class . ' rename error: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteByName(string $name): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM tags WHERE name = ?');
            $stmt->execute([$name]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log($this::class . ' delete error: ' . $e->getMessage());
            return false;
        }
    }

    /** @return array<int, array{name: string, job_count: int}> */
    public function findPopular(int $limit = 10): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.name, COUNT(jot.job_offer_id) AS job_count
             FROM tags t
             LEFT JOIN job_offer_tags jot ON jot.tag_name = t.name
             GROUP BY t.name
             ORDER BY job_count DESC, t.name
             LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(
            fn($row) => ['name' => $row['name'], 'job_count' => (int) $row['job_count']],
            $stmt->fetchAll()
        );
    }

    public function findByJobOfferId(int $jobOfferId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.* FROM tags t
             INNER JOIN job_offer_tags jot ON jot.tag_name = t.name
             WHERE jot.job_offer_id = ?'
        );
        $stmt->execute([$jobOfferId]);
        return array_map(fn($row) => $this->toObject($row), $stmt->fetchAll());
    }
}
