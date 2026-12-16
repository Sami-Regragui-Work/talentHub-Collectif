<?php

namespace App\Repositories;

use App\enumTypes\RoleName;
use App\Models\Recruiter;
use Exception;
use PDO;
use PDOException;

class RecruiterRepository extends BaseRepository
{
    private RoleRepository $role_repo;

    public function __construct()
    {
        parent::__construct();
        $this->role_repo = new RoleRepository();
    }

    protected function getTableName(): string
    {
        return 'recruiters';
    }

    public function toObject(array $data): Recruiter
    {
        try {
            $sql = <<<SQL
            SELECT u.*, r.company_name
            FROM users u
            INNER JOIN recruiters r ON u.id = r.id
            WHERE r.id = ?
            SQL;

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $data['id'], PDO::PARAM_INT);
            $stmt->execute();
            $fullData = $stmt->fetch();

            if (!$fullData) {
                throw new Exception('User data not found for recruiter');
            }

            $roleName = RoleName::from($fullData['role_name']);
            $role = $this->role_repo->findByName($roleName);

            if (!$role) {
                throw new Exception('Role not found for recruiter');
            }

            $recruiterData = [
                'id' => $fullData['id'],
                'name' => $fullData['name'],
                'email' => $fullData['email'],
                'password' => $fullData['password'],
                'created_at' => $fullData['created_at'],
                'role_name' => $fullData['role_name'],
                'company_name' => $fullData['company_name']
            ];

            return new Recruiter($recruiterData, $role);
        } catch (PDOException $e) {
            error_log($this::class . ' toObject error: ' . $e->getMessage());
            throw $e;
        }
    }

    public function exists(int $id): bool
    {
        return $this->findById($id) !== null;
    }

    /** The primary key is the user id, so lastInsertId() cannot be used. */
    public function create(array $data, array $types = []): ?object
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO recruiters (id, company_name) VALUES (?, ?)'
            );
            $stmt->execute([$data['id'], $data['company_name']]);
            return $this->findById((int) $data['id']);
        } catch (PDOException $e) {
            error_log($this::class . ' create error: ' . $e->getMessage());
            return null;
        }
    }

    public function updateCompanyName(int $userId, string $companyName): bool
    {
        $stmt = $this->pdo->prepare('UPDATE recruiters SET company_name = ? WHERE id = ?');
        return $stmt->execute([$companyName, $userId]);
    }

    /** Recruiters with at least one active (non-archived) offer. */
    public function findActiveRecruiters(): array
    {
        $stmt = $this->pdo->query(
            'SELECT DISTINCT r.* FROM recruiters r
             INNER JOIN job_offers j ON j.recruiter_id = r.id
             WHERE j.is_archived = 0'
        );
        return array_map(fn($row) => $this->toObject($row), $stmt->fetchAll());
    }

    private function count(string $sql, int $userId): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function getJobCount(int $userId): int
    {
        return $this->count('SELECT COUNT(*) FROM job_offers WHERE recruiter_id = ?', $userId);
    }

    public function getActiveJobCount(int $userId): int
    {
        return $this->count(
            'SELECT COUNT(*) FROM job_offers WHERE recruiter_id = ? AND is_archived = 0',
            $userId
        );
    }

    public function getApplicationCount(int $userId): int
    {
        return $this->count(
            'SELECT COUNT(*) FROM applications a
             INNER JOIN job_offers j ON j.id = a.job_offer_id
             WHERE j.recruiter_id = ?',
            $userId
        );
    }

    public function getPendingApplicationCount(int $userId): int
    {
        return $this->count(
            "SELECT COUNT(*) FROM applications a
             INNER JOIN job_offers j ON j.id = a.job_offer_id
             WHERE j.recruiter_id = ? AND a.status = 'pending'",
            $userId
        );
    }
}
