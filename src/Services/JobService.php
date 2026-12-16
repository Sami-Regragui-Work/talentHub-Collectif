<?php

namespace App\Services;

use App\Models\Job;
use App\Repositories\CategoryRepository;
use App\Repositories\JobRepository;
use App\Repositories\RecruiterRepository;
use App\Repositories\TagRepository;
use PDO;

class JobService
{
    private JobRepository $jobRepo;
    private CategoryRepository $categoryRepo;
    private RecruiterRepository $recruiterRepo;
    private TagRepository $tagRepo;

    public function __construct()
    {
        $this->jobRepo = new JobRepository();
        $this->categoryRepo = new CategoryRepository();
        $this->recruiterRepo = new RecruiterRepository();
        $this->tagRepo = new TagRepository();
    }

    public function createJob(
        string $title,
        string $description,
        ?float $salary,
        string $categoryName,
        int $recruiterId,
        array $tagNames = []
    ): ?Job {
        if (!$this->categoryRepo->findByName($categoryName)) {
            return null;
        }
        if (!$this->recruiterRepo->findById($recruiterId)) {
            return null;
        }

        $job = $this->jobRepo->create([
            'title' => $title,
            'description' => $description,
            'salary' => $salary,
            'category_name' => $categoryName,
            'recruiter_id' => $recruiterId,
        ], [
            PDO::PARAM_STR,
            PDO::PARAM_STR,
            $salary === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
            PDO::PARAM_STR,
            PDO::PARAM_INT,
        ]);

        if (!$job) {
            return null;
        }

        $this->jobRepo->attachTags($job->getId(), $this->existingTags($tagNames));
        return $this->jobRepo->findById($job->getId());
    }

    public function updateJob(
        int $jobId,
        string $title,
        string $description,
        ?float $salary,
        string $categoryName,
        array $tagNames = []
    ): bool {
        if (!$this->categoryRepo->findByName($categoryName)) {
            return false;
        }

        $job = $this->jobRepo->update($jobId, [
            'title' => $title,
            'description' => $description,
            'salary' => $salary,
            'category_name' => $categoryName,
        ], [
            PDO::PARAM_STR,
            PDO::PARAM_STR,
            $salary === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
            PDO::PARAM_STR,
        ]);

        if (!$job) {
            return false;
        }

        $this->jobRepo->syncTags($jobId, $this->existingTags($tagNames));
        return true;
    }

    public function archiveJob(int $jobId): bool
    {
        return $this->jobRepo->archive($jobId) !== null;
    }

    public function restoreJob(int $jobId): bool
    {
        return $this->jobRepo->restore($jobId) !== null;
    }

    public function deleteJob(int $jobId): bool
    {
        return $this->jobRepo->delete($jobId);
    }

    public function getActiveJobs(): array
    {
        return $this->jobRepo->findActive();
    }

    public function getArchivedJobs(): array
    {
        return $this->jobRepo->findArchived();
    }

    public function getJobsByRecruiter(int $recruiterId): array
    {
        return $this->jobRepo->findByRecruiterId($recruiterId);
    }

    public function getJobsByCategory(string $categoryName): array
    {
        return $this->jobRepo->findByCategoryName($categoryName);
    }

    public function searchJobs(?string $keyword = null, ?string $categoryName = null, array $tagNames = []): array
    {
        return $this->jobRepo->search($keyword, $categoryName, $tagNames);
    }

    public function getJobWithDetails(int $jobId): ?Job
    {
        return $this->jobRepo->findById($jobId);
    }

    /** Keep only tags that exist, so unknown names cannot break the pivot FK. */
    private function existingTags(array $tagNames): array
    {
        return array_values(array_filter(
            array_unique(array_map('trim', $tagNames)),
            fn($name) => $name !== '' && $this->tagRepo->exists($name)
        ));
    }
}
