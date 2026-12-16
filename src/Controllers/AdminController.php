<?php

namespace App\Controllers;

use App\Interfaces\DashboardInterface;
use App\Repositories\CategoryRepository;
use App\Repositories\JobRepository;
use App\Repositories\RecruiterRepository;
use App\Repositories\TagRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\View;

class AdminController implements DashboardInterface
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    public function dashboard(): void
    {
        $userRepo = new UserRepository();
        $jobRepo = new JobRepository();
        $categoryRepo = new CategoryRepository();
        $tagRepo = new TagRepository();
        $recruiterRepo = new RecruiterRepository();

        View::render('admin/dashboard.twig', [
            'user' => $this->authService->getCurrentUser(),
            'users' => count($userRepo->findAll()),
            'candidates' => count($userRepo->findByRoleName('candidate')),
            'recruiters' => count($userRepo->findByRoleName('recruiter')),
            'active_recruiters' => count($recruiterRepo->findActiveRecruiters()),
            'active_jobs' => count($jobRepo->findActive()),
            'archived_jobs' => count($jobRepo->findArchived()),
            'categories_with_count' => $categoryRepo->findAllWithJobCount(),
            'popular_tags' => $tagRepo->findPopular(5),
        ]);
    }
}
