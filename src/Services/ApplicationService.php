<?php

namespace App\Services;

use App\Models\Application;
use App\Repositories\ApplicationRepository;
use App\Repositories\JobRepository;
use App\Repositories\UserRepository;
use PDO;

class ApplicationService
{
    private ApplicationRepository $applicationRepo;
    private JobRepository $jobRepo;
    private UserRepository $userRepo;

    public function __construct()
    {
        $this->applicationRepo = new ApplicationRepository();
        $this->jobRepo = new JobRepository();
        $this->userRepo = new UserRepository();
    }

    public function apply(
        int $userId,
        int $jobOfferId,
        ?int $cvId = null,
        ?string $coverLetter = null
    ): ?Application {
        if (!$this->userRepo->findById($userId)) {
            return null;
        }

        $job = $this->jobRepo->findById($jobOfferId);
        if (!$job || !$job->isActive()) {
            return null;
        }

        if ($this->applicationRepo->hasUserApplied($userId, $jobOfferId)) {
            return null;
        }

        return $this->applicationRepo->create([
            'user_id' => $userId,
            'job_offer_id' => $jobOfferId,
            'cv_id' => $cvId,
            'cover_letter' => $coverLetter,
            'status' => 'pending',
        ], [
            PDO::PARAM_INT,
            PDO::PARAM_INT,
            $cvId === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
            $coverLetter === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
            PDO::PARAM_STR,
        ]);
    }

    public function acceptApplication(int $applicationId): bool
    {
        return $this->applicationRepo->updateStatus($applicationId, 'accepted') !== null;
    }

    public function rejectApplication(int $applicationId): bool
    {
        return $this->applicationRepo->updateStatus($applicationId, 'rejected') !== null;
    }

    public function getApplicationsByCandidate(int $userId): array
    {
        return $this->applicationRepo->findByUserId($userId);
    }

    public function getApplicationsByJob(int $jobOfferId): array
    {
        return $this->applicationRepo->findByJobOfferId($jobOfferId);
    }

    public function getApplicationsByRecruiter(int $recruiterId): array
    {
        return $this->applicationRepo->findByRecruiterId($recruiterId);
    }

    public function getPendingApplications(int $recruiterId): array
    {
        return $this->applicationRepo->findPendingByRecruiterId($recruiterId);
    }

    public function getApplicationWithDetails(int $applicationId): ?Application
    {
        return $this->applicationRepo->findById($applicationId);
    }

    public function hasApplied(int $userId, int $jobOfferId): bool
    {
        return $this->applicationRepo->hasUserApplied($userId, $jobOfferId);
    }

    public function withdrawApplication(int $applicationId, int $userId): bool
    {
        $application = $this->applicationRepo->findById($applicationId);

        if (!$application || $application->getCandidate()->getId() !== $userId) {
            return false;
        }

        if (!$application->isPending()) {
            return false;
        }

        return $this->applicationRepo->delete($applicationId);
    }
}
