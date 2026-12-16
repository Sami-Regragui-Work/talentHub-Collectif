<?php

namespace App\Controllers;

use App\Interfaces\DashboardInterface;
use App\Repositories\RecruiterRepository;
use App\Services\AuthService;
use App\Services\RecruiterService;
use App\View;

class RecruiterController implements DashboardInterface
{
    private AuthService $authService;
    private RecruiterService $recruiterService;
    private RecruiterRepository $recruiterRepository;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->recruiterService = new RecruiterService();
        $this->recruiterRepository = new RecruiterRepository();
    }

    public function dashboard(): void
    {
        $user = $this->authService->getCurrentUser();

        View::render('recruiter/dashboard.twig', [
            'user' => $user,
            'recruiter' => $this->recruiterRepository->findById($user->getId()),
            'stats' => $this->recruiterService->getRecruiterStats($user->getId()),
        ]);
    }
}
