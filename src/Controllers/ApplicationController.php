<?php

namespace App\Controllers;

use App\Repositories\ApplicationRepository;
use App\Repositories\JobRepository;
use App\Services\ApplicationService;
use App\Services\AuthService;
use App\Services\CVService;
use App\View;

class ApplicationController
{
    private ApplicationRepository $applicationRepository;
    private JobRepository $jobRepository;
    private ApplicationService $applicationService;
    private CVService $cvService;
    private AuthService $authService;

    public function __construct()
    {
        $this->applicationRepository = new ApplicationRepository();
        $this->jobRepository = new JobRepository();
        $this->applicationService = new ApplicationService();
        $this->cvService = new CVService();
        $this->authService = new AuthService();
    }

    public function create(int $jobId): void
    {
        $user = $this->authService->getCurrentUser();
        $job = $this->jobRepository->findById($jobId);

        if (!$job || $job->getIsArchived()) {
            $_SESSION['errors'] = ["Job not found"];
            header('Location: /jobs');
            exit;
        }

        if ($this->applicationRepository->hasUserApplied($user->getId(), $jobId)) {
            $_SESSION['errors'] = ["You have already applied to this job"];
            header("Location: /jobs/$jobId");
            exit;
        }

        View::render('candidate/applications/create.twig', [
            'user' => $user,
            'job' => $job,
            'profile_cv' => $this->cvService->getLatestCvByUser($user->getId()),
        ]);
    }

    public function store(int $jobId): void
    {
        $user = $this->authService->getCurrentUser();
        $job = $this->jobRepository->findById($jobId);

        if (!$job || $job->getIsArchived()) {
            $_SESSION['errors'] = ["Job not found"];
            header('Location: /jobs');
            exit;
        }
        if ($this->applicationRepository->hasUserApplied($user->getId(), $jobId)) {
            $_SESSION['errors'] = ["You have already applied to this job"];
            header("Location: /jobs/$jobId");
            exit;
        }

        $errors = [];
        $coverLetter = trim($_POST['cover_letter'] ?? '');
        if (strlen($coverLetter) < 50) {
            $errors[] = "Cover letter must be at least 50 characters";
        }

        // A fresh upload wins; otherwise fall back to the profile CV.
        $cv = null;
        $hasUpload = isset($_FILES['cv'])
            && ($_FILES['cv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasUpload) {
            $errors = array_merge($errors, $this->cvService->validateCvFile($_FILES['cv']));
            if (empty($errors)) {
                $cv = $this->cvService->uploadCv($_FILES['cv'], $user->getId());
                if (!$cv) $errors[] = "Failed to upload CV";
            }
        } else {
            $cv = $this->cvService->getLatestCvByUser($user->getId());
            if (!$cv) {
                $errors[] = "CV file is required (upload one here or on your profile)";
            }
        }

        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
            header("Location: /jobs/$jobId/apply");
            exit;
        }

        $application = $this->applicationService->apply(
            $user->getId(),
            $jobId,
            $cv->getId(),
            $coverLetter
        );

        if ($application) {
            $_SESSION['success'] = "Application submitted successfully!";
            header('Location: /candidate/applications');
        } else {
            $_SESSION['errors'] = ["Failed to submit application"];
            header("Location: /jobs/$jobId/apply");
        }
        exit;
    }

    public function candidateApplications(): void
    {
        $user = $this->authService->getCurrentUser();

        View::render('candidate/applications/index.twig', [
            'user' => $user,
            'applications' => $this->applicationRepository->findByUserId($user->getId()),
        ]);
    }

    public function withdraw(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $success = $this->applicationService->withdrawApplication($id, $user->getId());

        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Application withdrawn."
            : ["Only a pending application of yours can be withdrawn"];
        header('Location: /candidate/applications');
        exit;
    }

    public function jobApplications(int $jobId): void
    {
        $user = $this->authService->getCurrentUser();
        $job = $this->ownedJob($jobId, $user->getId());

        View::render('recruiter/applications/index.twig', [
            'user' => $user,
            'job' => $job,
            'applications' => $this->applicationRepository->findByJobOfferId($jobId),
        ]);
    }

    /** Every application received by the recruiter, across their offers. */
    public function recruiterApplications(): void
    {
        $user = $this->authService->getCurrentUser();

        View::render('recruiter/applications/all.twig', [
            'user' => $user,
            'applications' => $this->applicationRepository
                ->findByRecruiterId($user->getId()),
        ]);
    }

    public function show(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $application = $this->ownedApplication($id, $user->getId());

        View::render('recruiter/applications/show.twig', [
            'user' => $user,
            'application' => $application,
        ]);
    }

    public function accept(int $id): void
    {
        $this->changeStatus($id, 'accepted');
    }

    public function reject(int $id): void
    {
        $this->changeStatus($id, 'rejected');
    }

    public function pending(int $id): void
    {
        $this->changeStatus($id, 'pending');
    }

    /** CV download: the owning recruiter or the candidate themselves. */
    public function downloadCV(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $application = $this->applicationRepository->findById($id);

        $allowed = $application && (
            $application->getJob()->getRecruiter()->getId() === $user->getId()
            || $application->getCandidate()->getId() === $user->getId()
        );
        if (!$allowed) {
            $_SESSION['errors'] = ["Unauthorized"];
            header('Location: /jobs');
            exit;
        }

        $cv = $application->getCv();
        $file = $cv ? $this->cvService->downloadCv($cv->getId()) : null;
        if (!$file) {
            $_SESSION['errors'] = ["CV file not found"];
            header('Location: /candidate/applications');
            exit;
        }

        header('Content-Type: ' . $file['mime']);
        header('Content-Disposition: attachment; filename="'
            . str_replace('"', '', $file['filename']) . '"');
        header('Content-Length: ' . filesize($file['path']));
        readfile($file['path']);
        exit;
    }

    private function changeStatus(int $id, string $status): void
    {
        $user = $this->authService->getCurrentUser();
        $application = $this->ownedApplication($id, $user->getId());

        $success = $this->applicationRepository->updateStatus($id, $status) !== null;
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Application marked as {$status}."
            : ["Failed to update application status"];

        $back = $_POST['back'] ?? '';
        header('Location: ' . ($back === 'all'
            ? '/recruiter/applications'
            : "/recruiter/jobs/{$application->getJob()->getId()}/applications"));
        exit;
    }

    private function ownedJob(int $jobId, int $recruiterId)
    {
        $job = $this->jobRepository->findById($jobId);
        if (!$job || $job->getRecruiter()->getId() !== $recruiterId) {
            $_SESSION['errors'] = ["Job not found or unauthorized"];
            header('Location: /recruiter/jobs');
            exit;
        }
        return $job;
    }

    private function ownedApplication(int $id, int $recruiterId)
    {
        $application = $this->applicationRepository->findById($id);
        if (!$application
            || $application->getJob()->getRecruiter()->getId() !== $recruiterId) {
            $_SESSION['errors'] = ["Application not found or unauthorized"];
            header('Location: /recruiter/jobs');
            exit;
        }
        return $application;
    }
}
