<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\View;

class AuthController
{
    private AuthService $auth_service;

    public function __construct()
    {
        $this->auth_service = new AuthService();
    }

    private function redirectToDashboard(): void
    {
        $role = $this->auth_service->getCurrentRole();
        header("Location: /{$role}/dashboard");
        exit;
    }

    public function showRegister(): void
    {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
        View::render('auth/register.twig', ['old' => $old]);
    }

    public function register(): void
    {
        $errors = [];

        if (empty(trim($_POST['name'] ?? ''))) {
            $errors[] = "Name is required";
        }
        if (empty($_POST['email']) || !filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Valid email is required";
        }
        if (empty($_POST['password']) || strlen($_POST['password']) < 6) {
            $errors[] = "Password must be at least 6 characters";
        }
        if (empty($_POST['role']) || !in_array($_POST['role'], ['candidate', 'recruiter'], true)) {
            $errors[] = "Valid role is required";
        }
        if (($_POST['role'] ?? '') === 'recruiter' && empty(trim($_POST['company_name'] ?? ''))) {
            $errors[] = "Company name is required for recruiters";
        }

        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
            $_SESSION['old'] = $this->oldInput();
            header('Location: /register');
            exit;
        }

        $data = [
            'name' => $_POST['name'],
            'email' => $_POST['email'],
            'password' => $_POST['password'],
            'role_name' => $_POST['role'],
            'company_name' => $_POST['company_name'] ?? null,
        ];

        if (!$this->auth_service->register($data)) {
            $_SESSION['errors'] = ["Email already exists"];
            $_SESSION['old'] = $this->oldInput();
            header('Location: /register');
            exit;
        }

        $_SESSION['success'] = "Registration successful! Please login.";
        header('Location: /login');
        exit;
    }

    public function showLogin(): void
    {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
        View::render('auth/login.twig', ['old' => $old]);
    }

    public function login(): void
    {
        if (empty($_POST['email']) || empty($_POST['password'])) {
            $_SESSION['errors'] = ["Email and password are required"];
            $_SESSION['old'] = ['email' => $_POST['email'] ?? ''];
            header('Location: /login');
            exit;
        }

        if (!$this->auth_service->login($_POST['email'], $_POST['password'])) {
            $_SESSION['errors'] = ["Invalid email or password"];
            $_SESSION['old'] = ['email' => $_POST['email']];
            header('Location: /login');
            exit;
        }

        $this->redirectToDashboard();
    }

    public function logout(): void
    {
        $this->auth_service->logout();
        $_SESSION['success'] = "You have been logged out.";
        header('Location: /login');
        exit;
    }

    private function oldInput(): array
    {
        return [
            'name' => $_POST['name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'role' => $_POST['role'] ?? '',
            'company_name' => $_POST['company_name'] ?? '',
        ];
    }
}
