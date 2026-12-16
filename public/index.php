<?php

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Router;
use App\Controllers\ApplicationController;
use App\Controllers\AuthController;
use App\Controllers\CandidateController;
use App\Controllers\CategoryController;
use App\Controllers\JobController;
use App\Controllers\ProfileController;
use App\Controllers\RecruiterController;
use App\Controllers\AdminController;
use App\Controllers\TagController;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\RoleMiddleware;

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']),
]);

$router = new Router();
$guest = [new GuestMiddleware()];
$auth = [new AuthMiddleware()];
$candidate = [new AuthMiddleware(), new RoleMiddleware('candidate')];
$recruiter = [new AuthMiddleware(), new RoleMiddleware('recruiter')];
$admin = [new AuthMiddleware(), new RoleMiddleware('admin')];

// Public job catalogue (visitors, candidates, recruiters, admins)
$router->addRoute('GET', '/', JobController::class, 'index');
$router->addRoute('GET', '/jobs', JobController::class, 'index');
$router->addRoute('GET', '/jobs/{id}', JobController::class, 'show');

// Auth
$router->addRoute('GET', '/register', AuthController::class, 'showRegister', $guest);
$router->addRoute('POST', '/register', AuthController::class, 'register', $guest);
$router->addRoute('GET', '/login', AuthController::class, 'showLogin', $guest);
$router->addRoute('POST', '/login', AuthController::class, 'login', $guest);
$router->addRoute('POST', '/logout', AuthController::class, 'logout', $auth);

// Profile (any logged-in role) + candidate profile CV
$router->addRoute('GET', '/profile', ProfileController::class, 'show', $auth);
$router->addRoute('POST', '/profile', ProfileController::class, 'update', $auth);
$router->addRoute('POST', '/profile/password', ProfileController::class, 'changePassword', $auth);
$router->addRoute('POST', '/profile/cv', ProfileController::class, 'uploadCv', $candidate);
$router->addRoute('POST', '/profile/cv/{id}/delete', ProfileController::class, 'deleteCv', $candidate);

// Candidate
$router->addRoute('GET', '/candidate/dashboard', CandidateController::class, 'dashboard', $candidate);
$router->addRoute('GET', '/jobs/{id}/apply', ApplicationController::class, 'create', $candidate);
$router->addRoute('POST', '/jobs/{id}/apply', ApplicationController::class, 'store', $candidate);
$router->addRoute('GET', '/candidate/applications', ApplicationController::class, 'candidateApplications', $candidate);
$router->addRoute('POST', '/candidate/applications/{id}/withdraw', ApplicationController::class, 'withdraw', $candidate);

// Recruiter
$router->addRoute('GET', '/recruiter/dashboard', RecruiterController::class, 'dashboard', $recruiter);
$router->addRoute('GET', '/recruiter/jobs', JobController::class, 'recruiterJobs', $recruiter);
$router->addRoute('GET', '/recruiter/jobs/create', JobController::class, 'create', $recruiter);
$router->addRoute('POST', '/recruiter/jobs', JobController::class, 'store', $recruiter);
$router->addRoute('GET', '/recruiter/jobs/{id}/edit', JobController::class, 'edit', $recruiter);
$router->addRoute('POST', '/recruiter/jobs/{id}', JobController::class, 'update', $recruiter);
$router->addRoute('POST', '/recruiter/jobs/{id}/archive', JobController::class, 'delete', $recruiter);
$router->addRoute('POST', '/recruiter/jobs/{id}/restore', JobController::class, 'restoreOwn', $recruiter);
$router->addRoute('GET', '/recruiter/applications', ApplicationController::class, 'recruiterApplications', $recruiter);
$router->addRoute('GET', '/recruiter/jobs/{id}/applications', ApplicationController::class, 'jobApplications', $recruiter);
$router->addRoute('GET', '/recruiter/applications/{id}', ApplicationController::class, 'show', $recruiter);
$router->addRoute('POST', '/recruiter/applications/{id}/accept', ApplicationController::class, 'accept', $recruiter);
$router->addRoute('POST', '/recruiter/applications/{id}/reject', ApplicationController::class, 'reject', $recruiter);
$router->addRoute('POST', '/recruiter/applications/{id}/pending', ApplicationController::class, 'pending', $recruiter);

// CV download (owning recruiter or the candidate; checked in controller)
$router->addRoute('GET', '/applications/{id}/cv', ApplicationController::class, 'downloadCV', $auth);

// Admin
$router->addRoute('GET', '/admin/dashboard', AdminController::class, 'dashboard', $admin);
$router->addRoute('GET', '/admin/jobs', JobController::class, 'adminJobs', $admin);
$router->addRoute('POST', '/admin/jobs/{id}/archive', JobController::class, 'adminArchive', $admin);
$router->addRoute('POST', '/admin/jobs/{id}/restore', JobController::class, 'restore', $admin);

$router->addRoute('GET', '/admin/categories', CategoryController::class, 'index', $admin);
$router->addRoute('GET', '/admin/categories/create', CategoryController::class, 'create', $admin);
$router->addRoute('POST', '/admin/categories', CategoryController::class, 'store', $admin);
$router->addRoute('GET', '/admin/categories/{name}/edit', CategoryController::class, 'edit', $admin);
$router->addRoute('POST', '/admin/categories/{name}', CategoryController::class, 'update', $admin);
$router->addRoute('POST', '/admin/categories/{name}/delete', CategoryController::class, 'delete', $admin);

$router->addRoute('GET', '/admin/tags', TagController::class, 'index', $admin);
$router->addRoute('GET', '/admin/tags/create', TagController::class, 'create', $admin);
$router->addRoute('POST', '/admin/tags', TagController::class, 'store', $admin);
$router->addRoute('GET', '/admin/tags/{name}/edit', TagController::class, 'edit', $admin);
$router->addRoute('POST', '/admin/tags/{name}', TagController::class, 'update', $admin);
$router->addRoute('POST', '/admin/tags/{name}/delete', TagController::class, 'delete', $admin);

$router->dispatch();
