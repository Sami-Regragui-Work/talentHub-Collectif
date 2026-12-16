<?php

namespace App\Controllers;

use App\Repositories\RecruiterRepository;
use App\Services\AuthService;
use App\Services\CVService;
use App\View;

class ProfileController
{
    private AuthService $authService;
    private CVService $cvService;
    private RecruiterRepository $recruiterRepository;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->cvService = new CVService();
        $this->recruiterRepository = new RecruiterRepository();
    }

    public function show(): void
    {
        $user = $this->authService->getCurrentUser();
        $recruiter = $user->getRole()->getStringName() === 'recruiter'
            ? $this->recruiterRepository->findById($user->getId())
            : null;

        View::render('profile/show.twig', [
            'user' => $user,
            'recruiter' => $recruiter,
            'profile_cv' => $this->cvService->getLatestCvByUser($user->getId()),
        ]);
    }

    public function update(): void
    {
        $user = $this->authService->getCurrentUser();
        $errors = [];

        if (empty(trim($_POST['name'] ?? ''))) {
            $errors[] = "Name is required";
        }
        if (empty($_POST['email']) || !filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Valid email is required";
        }
        $salaryRaw = trim($_POST['salary_expectation'] ?? '');
        if ($salaryRaw !== '' && (!is_numeric($salaryRaw) || (float) $salaryRaw < 0)) {
            $errors[] = "Salary expectation must be a positive number";
        }
        if ($user->getRole()->getStringName() === 'recruiter'
            && empty(trim($_POST['company_name'] ?? ''))) {
            $errors[] = "Company name is required for recruiters";
        }

        if (empty($errors)) {
            $error = $this->authService->updateProfile([
                'name' => $_POST['name'],
                'email' => $_POST['email'],
                'headline' => trim($_POST['headline'] ?? ''),
                'skills' => trim($_POST['skills'] ?? ''),
                'salary_expectation' => $salaryRaw === '' ? null : (float) $salaryRaw,
                'company_name' => trim($_POST['company_name'] ?? ''),
            ]);
            if ($error) $errors[] = $error;
        }

        $_SESSION[$errors ? 'errors' : 'success'] = $errors
            ?: "Profile updated successfully.";
        header('Location: /profile');
        exit;
    }

    public function changePassword(): void
    {
        $errors = [];

        if (empty($_POST['current_password'])) {
            $errors[] = "Current password is required";
        }
        if (empty($_POST['new_password']) || strlen($_POST['new_password']) < 6) {
            $errors[] = "New password must be at least 6 characters";
        }
        if (($_POST['new_password'] ?? '') !== ($_POST['new_password_confirmation'] ?? '')) {
            $errors[] = "New password confirmation does not match";
        }

        if (empty($errors)) {
            $error = $this->authService->changePassword(
                $_POST['current_password'],
                $_POST['new_password']
            );
            if ($error) $errors[] = $error;
        }

        $_SESSION[$errors ? 'errors' : 'success'] = $errors
            ?: "Password changed successfully.";
        header('Location: /profile');
        exit;
    }

    /** Candidate uploads/replaces the CV kept on their profile. */
    public function uploadCv(): void
    {
        $user = $this->authService->getCurrentUser();

        $errors = isset($_FILES['cv'])
            ? $this->cvService->validateCvFile($_FILES['cv'])
            : ["CV file is required"];

        if (empty($errors) && !$this->cvService->uploadCv($_FILES['cv'], $user->getId())) {
            $errors[] = "Failed to upload CV";
        }

        $_SESSION[$errors ? 'errors' : 'success'] = $errors
            ?: "CV uploaded successfully.";
        header('Location: /profile');
        exit;
    }

    public function deleteCv(int $id): void
    {
        $user = $this->authService->getCurrentUser();
        $cv = $this->cvService->getCv($id);

        $success = $cv
            && $cv->getUserId() === $user->getId()
            && $this->cvService->deleteCv($id);

        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "CV deleted."
            : ["CV not found or unauthorized"];
        header('Location: /profile');
        exit;
    }
}
