<?php

namespace App\Repositories;

use App\Models\Application;
use Exception;
use PDO;
use PDOException;

class ApplicationRepository extends BaseRepository
{
    private CVRepository $cv_repo;
    private UserRepository $user_repo;
    private JobRepository $job_repo;

    public function __construct()
    {
        parent::__construct();
        $this->cv_repo = new CVRepository();
        $this->user_repo = new UserRepository();
        $this->job_repo = new JobRepository();
    }

    protected function getTableName(): string
    {
        return 'applications';
    }

    public function toObject(array $data): Application
    {
        $candidate = $this->user_repo->findById($data['user_id']);
        if (!$candidate) {
            throw new Exception('Candidate not found for application');
        }

        $job = $this->job_repo->findById($data['job_offer_id']);
        if (!$job) {
            throw new Exception('Job not found for application');
        }

        $cv = null;
        if ($data['cv_id']) {
            $cv = $this->cv_repo->findById($data['cv_id']);
        }

        return new Application($data, $candidate, $job, $cv);
    }

    public function findByUserId(int $userId): array
    {
        return $this->findBy(['user_id' => $userId], [PDO::PARAM_INT]);
    }

    public function findByJobOfferId(int $jobOfferId): array
    {
        return $this->findBy(['job_offer_id' => $jobOfferId], [PDO::PARAM_INT]);
    }

    public function findByStatus(string $status): array
    {
        return $this->findBy(['status' => $status], [PDO::PARAM_STR]);
    }

    public function findPending(): array
    {
        return $this->findByStatus('pending');
    }

    public function findAccepted(): array
    {
        return $this->findByStatus('accepted');
    }

    public function findRejected(): array
    {
        return $this->findByStatus('rejected');
    }

    public function updateStatus(int $id, string $status): ?Application
    {
        if (!in_array($status, ['pending', 'accepted', 'rejected'])) {
            return null;
        }

        return $this->update($id, ['status' => $status], [PDO::PARAM_STR]);
    }

    public function hasUserApplied(int $userId, int $jobOfferId): bool
    {
        try {
            $sql = <<<SQL
            SELECT COUNT(*)
            FROM applications
            WHERE user_id = ? AND job_offer_id = ?
            SQL;

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $jobOfferId, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log($this::class . ' hasUserApplied error: ' . $e->getMessage());
            return false;
        }
    }

    public function findByRecruiterId(int $recruiterId): array
    {
        return $this->findByRecruiter($recruiterId, null);
    }

    public function findPendingByRecruiterId(int $recruiterId): array
    {
        return $this->findByRecruiter($recruiterId, 'pending');
    }

    private function findByRecruiter(int $recruiterId, ?string $status): array
    {
        try {
            $sql = 'SELECT a.* FROM applications a
                    INNER JOIN job_offers j ON j.id = a.job_offer_id
                    WHERE j.recruiter_id = ?';
            $params = [$recruiterId];
            if ($status !== null) {
                $sql .= ' AND a.status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY a.applied_at DESC';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return array_map(fn($row) => $this->toObject($row), $stmt->fetchAll());
        } catch (PDOException $e) {
            error_log($this::class . ' findByRecruiter error: ' . $e->getMessage());
            return [];
        }
    }

    public function countByJobOfferId(int $jobOfferId): int
    {
        try {
            $sql = <<<SQL
            SELECT COUNT(*)
            FROM applications
            WHERE job_offer_id = ?
            SQL;

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $jobOfferId, PDO::PARAM_INT);
            $stmt->execute();

            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log($this::class . ' countByJobOfferId error: ' . $e->getMessage());
            return 0;
        }
    }
}
