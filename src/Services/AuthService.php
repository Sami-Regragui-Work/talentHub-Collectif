<?php

namespace App\Services;

use App\Core\Csrf;
use App\Models\User;
use App\Repositories\RecruiterRepository;
use App\Repositories\UserRepository;
use PDO;

class AuthService
{
    private UserRepository $user_repo;
    private RecruiterRepository $recruiter_repo;

    public function __construct()
    {
        $this->user_repo = new UserRepository();
        $this->recruiter_repo = new RecruiterRepository();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public function register(array $data): bool
    {
        $email = strtolower(trim($data["email"]));
        if ($this->user_repo->emailExists($email)) {
            return false;
        }

        $userData = [
            'name' => trim($data['name']),
            'email' => $email,
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'role_name' => $data['role_name']
        ];

        $user = $this->user_repo->create($userData, [
            PDO::PARAM_STR,
            PDO::PARAM_STR,
            PDO::PARAM_STR,
            PDO::PARAM_STR
        ]);

        if (!$user) {
            return false;
        }

        if ($data['role_name'] === 'recruiter' && !empty($data['company_name'])) {
            $created = $this->recruiter_repo->create([
                'id' => $user->getId(),
                'company_name' => trim($data['company_name'])
            ]);
            if (!$created) {
                return false;
            }
        }

        return true;
    }

    public function login(string $email, string $password): bool
    {
        $user = $this->user_repo->findByEmail(strtolower(trim($email)));

        if (!$user) {
            return false;
        }

        if (!password_verify($password, $user->getPassword())) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $user->getId();
        $_SESSION['user_role'] = $user->getRole()->getStringName();
        $_SESSION['user_name'] = $user->getName();
        Csrf::rotate();

        return true;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        session_start();
        Csrf::rotate();
    }

    public function isLoggedIn(): bool
    {
        return isset($_SESSION['user_id']);
    }

    public function getCurrentUser(): ?User
    {
        if (!$this->isLoggedIn()) {
            return null;
        }

        return $this->user_repo->findById($_SESSION['user_id']);
    }

    public function getCurrentRole(): ?string
    {
        return $_SESSION['user_role'] ?? null;
    }

    /** Update profile fields of the logged-in user. Returns an error or null. */
    public function updateProfile(array $data): ?string
    {
        $user = $this->getCurrentUser();
        if (!$user) return 'You must be logged in.';

        $email = strtolower(trim($data['email']));
        if ($this->user_repo->emailExistsForOther($email, $user->getId())) {
            return 'Email already exists';
        }

        $fields = [
            'name' => trim($data['name']),
            'email' => $email,
            'headline' => $data['headline'] !== '' ? trim($data['headline']) : null,
            'skills' => $data['skills'] !== '' ? trim($data['skills']) : null,
            'salary_expectation' => $data['salary_expectation'],
        ];
        $this->user_repo->updateProfile($user->getId(), $fields);
        $_SESSION['user_name'] = $fields['name'];

        if ($user->getRole()->getStringName() === 'recruiter'
            && !empty($data['company_name'])) {
            $this->recruiter_repo->updateCompanyName(
                $user->getId(),
                trim($data['company_name'])
            );
        }

        return null;
    }

    /** Change the logged-in user's password. Returns an error or null. */
    public function changePassword(string $current, string $new): ?string
    {
        $user = $this->getCurrentUser();
        if (!$user) return 'You must be logged in.';
        if (!password_verify($current, $user->getPassword())) {
            return 'Current password is incorrect';
        }

        $this->user_repo->updatePassword($user->getId(), $new);
        session_regenerate_id(true);
        Csrf::rotate();
        return null;
    }
}
