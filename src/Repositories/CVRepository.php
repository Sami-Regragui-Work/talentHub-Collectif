<?php

namespace App\Repositories;

use App\Models\CV;
use PDO;

class CVRepository extends BaseRepository
{
    protected function getTableName(): string
    {
        return 'cvs';
    }

    public function toObject(array $data): CV
    {
        return new CV($data);
    }

    public function findByUserId(int $userId): array
    {
        return $this->findBy(['user_id' => $userId], [PDO::PARAM_INT]);
    }

    public function findLatestByUserId(int $userId): ?CV
    {
        $cvs = $this->findByUserId($userId);
        if (!$cvs) return null;
        return $cvs[array_key_last($cvs)];
    }
}
