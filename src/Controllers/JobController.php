<?php

namespace App\Controllers;

use App\Repositories\ApplicationRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\JobRepository;
use App\Repositories\TagRepository;
use App\Services\AuthService;
use App\Services\JobService;
use App\View;

class JobController
{
    private JobRepository $jobRepository;
    private CategoryRepository $categoryRepository;
    private TagRepository $tagRepository;
    private ApplicationRepository $applicationRepository;
    private JobService $jobService;
    private AuthService $authService;

    public function __construct()
    {
        $this->jobRepository = new JobRepository();
        $this->categoryRepository = new CategoryRepository();
        $this->tagRepository = new TagRepository();
        $this->applicationRepository = new ApplicationRepository();
        $this->jobService = new JobService();
        $this->authService = new AuthService();
    }

    /** Public catalogue with keyword / category / tag filters (AJAX-friendly). */
    public function index(): void
    {
        $keyword = trim($_GET['q'] ?? '') ?: null;
        $category = trim($_GET['category'] ?? '') ?: null;
        $tags = array_values(array_filter(array_map(
            'trim',
            (array) ($_GET['tags'] ?? [])
        )));

        $jobs = $this->jobRepository->search($keyword, $category, $tags);

        if (($_GET['format'] ?? '') === 'json') {
            header('Content-Type: application/json');
            echo json_encode(array_map(fn($job) => [
                'id' => $job->getId(),
                'title' => $job->getTitle(),
                'description' => $job->getDescription(),
                'salary' => $job->getSalary(),
                'category' => $job->getCategory()->getName(),
                'company' => $job->getRecruiter()->getCompanyName(),
                'tags' => array_map(fn($t) => $t->getName(), $job->getTags()),
                'created_at' => $job->getCreatedAt()->format('Y-m-d'),
            ], $jobs));
            return;
        }

        View::render('jobs/index.twig', [
            'user' => $this->authService->getCurrentUser(),
            'jobs' => $jobs,
            'categories' => $this->categoryRepository->findAll(),
            'tags' => $this->tagRepository->findAll(),
            'filters' => ['q' => $keyword ?? '', 'category' => $category ?? '', 'tags' => $tags],
        ]);
    }

    public function show(int $id): void
    {
        $job = $this->jobRepository->findById($id);

        if (!$job || $job->getIsArchived()) {
            $_SESSION['errors'] = ["Job not found"];
            header('Location: /jobs');
            exit;
        }

        $user = $this->authService->getCurrentUser();
        $hasApplied = $user
            && $user->getRole()->getStringName() === 'candidate'
            && $this->applicationRepository->hasUserApplied($user->getId(), $id);

        View::render('jobs/show.twig', [
            'user' => $user,
            'job' => $job,
            'has_applied' => $hasApplied,
        ]);
    }

    public function recruiterJobs(): void
    {
        $user = $this->authService->getCurrentUser();
        $jobs = $this->jobRepository->findByRecruiterId($user->getId());

        $counts = [];
        foreach ($jobs as $job) {
            $counts[$job->getId()] = $this->applicationRepository
                ->countByJobOfferId($job->getId());
        }

        View::render('recruiter/jobs/index.twig', [
            'user' => $user,
            'jobs' => $jobs,
            'application_counts' => $counts,
        ]);
    }

    public function create(): void
    {
        View::render('recruiter/jobs/create.twig', [
            'user' => $this->authService->getCurrentUser(),
            'categories' => $this->categoryRepository->findAll(),
            'tags' => $this->tagRepository->findAll(),
            'old' => $this->pullOld(),
        ]);
    }

    public function store(): void
    {
        $user = $this->authService->getCurrentUser();
        [$data, $errors] = $this->validateJobInput();

        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
            $_SESSION['old'] = $data;
            header('Location: /recruiter/jobs/create');
            exit;
        }

        $job = $this->jobService->createJob(
            $data['title'],
            $data['description'],
            $data['salary'],
            $data['category_name'],
            $user->getId(),
            $data['tags']
        );

        if ($job) {
            $_SESSION['success'] = "Job created successfully!";
            header('Location: /recruiter/jobs');
        } else {
            $_SESSION['errors'] = ["Failed to create job"];
            $_SESSION['old'] = $data;
            header('Location: /recruiter/jobs/create');
        }
        exit;
    }

    public function edit(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $job = $this->ownedJob($id, $user->getId());

        View::render('recruiter/jobs/edit.twig', [
            'user' => $user,
            'job' => $job,
            'categories' => $this->categoryRepository->findAll(),
            'tags' => $this->tagRepository->findAll(),
            'selected_tags' => array_map(fn($t) => $t->getName(), $job->getTags()),
        ]);
    }

    public function update(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $this->ownedJob($id, $user->getId());

        [$data, $errors] = $this->validateJobInput();
        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
            header("Location: /recruiter/jobs/$id/edit");
            exit;
        }

        $success = $this->jobService->updateJob(
            $id,
            $data['title'],
            $data['description'],
            $data['salary'],
            $data['category_name'],
            $data['tags']
        );

        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Job updated successfully!"
            : ["Failed to update job"];
        header('Location: /recruiter/jobs');
        exit;
    }

    /** Recruiter archives (soft-deletes) one of their own offers. */
    public function delete(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $this->ownedJob($id, $user->getId());

        $success = $this->jobService->archiveJob($id);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Job archived successfully!"
            : ["Failed to archive job"];
        header('Location: /recruiter/jobs');
        exit;
    }

    public function restoreOwn(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $this->ownedJob($id, $user->getId());

        $success = $this->jobService->restoreJob($id);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Job restored successfully!"
            : ["Failed to restore job"];
        header('Location: /recruiter/jobs');
        exit;
    }

    /** Admin: every offer, archived included. */
    public function adminJobs(): void
    {
        View::render('admin/jobs/index.twig', [
            'user' => $this->authService->getCurrentUser(),
            'jobs' => $this->jobRepository->findAll(),
        ]);
    }

    public function adminArchive(int $id): void
    {
        $success = $this->jobService->archiveJob($id);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Job archived successfully!"
            : ["Failed to archive job"];
        header('Location: /admin/jobs');
        exit;
    }

    public function restore(int $id): void
    {
        $success = $this->jobService->restoreJob($id);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Job restored successfully!"
            : ["Failed to restore job"];
        header('Location: /admin/jobs');
        exit;
    }

    private function ownedJob(int $id, int $recruiterId)
    {
        $job = $this->jobRepository->findById($id);
        if (!$job || $job->getRecruiter()->getId() !== $recruiterId) {
            $_SESSION['errors'] = ["Job not found or unauthorized"];
            header('Location: /recruiter/jobs');
            exit;
        }
        return $job;
    }

    /** @return array{0: array, 1: string[]} */
    private function validateJobInput(): array
    {
        $errors = [];
        $salaryRaw = trim($_POST['salary'] ?? '');

        $data = [
            'title' => trim($_POST['title'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'salary' => $salaryRaw === '' ? null : (float) $salaryRaw,
            'category_name' => trim($_POST['category_name'] ?? ''),
            'tags' => array_values(array_filter(array_map(
                'trim',
                (array) ($_POST['tags'] ?? [])
            ))),
        ];

        if (strlen($data['title']) < 5) {
            $errors[] = "Job title must be at least 5 characters";
        }
        if (strlen($data['description']) < 20) {
            $errors[] = "Job description must be at least 20 characters";
        }
        if ($data['category_name'] === ''
            || !$this->categoryRepository->exists($data['category_name'])) {
            $errors[] = "Valid category is required";
        }
        if ($salaryRaw !== '' && (!is_numeric($salaryRaw) || (float) $salaryRaw < 0)) {
            $errors[] = "Salary must be a positive number";
        }

        return [$data, $errors];
    }

    private function pullOld(): array
    {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
        return $old;
    }
}
