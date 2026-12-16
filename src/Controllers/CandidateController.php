<?php

namespace App\Controllers;

use App\Interfaces\DashboardInterface;
use App\Repositories\ApplicationRepository;
use App\Repositories\JobRepository;
use App\Services\AuthService;
use App\View;

class CandidateController implements DashboardInterface
{
    private AuthService $authService;
    private ApplicationRepository $applicationRepository;
    private JobRepository $jobRepository;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->applicationRepository = new ApplicationRepository();
        $this->jobRepository = new JobRepository();
    }

    public function dashboard(): void
    {
        $user = $this->authService->getCurrentUser();
        $applications = $this->applicationRepository->findByUserId($user->getId());

        $counts = ['pending' => 0, 'accepted' => 0, 'rejected' => 0];
        foreach ($applications as $application) {
            $counts[$application->getStatus()]++;
        }

        // Recommended: active offers tagged with one of the candidate's
        // skills, or paying at least their salary expectation.
        $recommended = [];
        $skills = $user->getSkillList();
        $expectation = $user->getSalaryExpectation();
        if ($skills || $expectation) {
            $appliedIds = array_map(
                fn($a) => $a->getJob()->getId(),
                $applications
            );
            foreach ($this->jobRepository->findActive() as $job) {
                if (in_array($job->getId(), $appliedIds, true)) continue;
                $tagNames = array_map(fn($t) => $t->getName(), $job->getTags());
                $skillMatch = (bool) array_intersect(
                    array_map('strtolower', $skills),
                    array_map('strtolower', $tagNames)
                );
                $salaryMatch = $expectation !== null
                    && $job->getSalary() !== null
                    && $job->getSalary() >= $expectation;
                if ($skillMatch || $salaryMatch) {
                    $recommended[] = $job;
                }
            }
        }

        View::render('candidate/dashboard.twig', [
            'user' => $user,
            'counts' => $counts,
            'total_applications' => count($applications),
            'recommended' => array_slice($recommended, 0, 5),
        ]);
    }
}
