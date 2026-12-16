<?php

namespace App;

use App\Core\Csrf;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class View
{
    private static ?Environment $twig = null;

    public static function getTwig(): Environment
    {
        if (self::$twig === null) {
            $loader = new FilesystemLoader(__DIR__ . '/Views');
            self::$twig = new Environment($loader);
        }

        return self::$twig;
    }

    public static function render(string $template, array $data = []): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();

        // Flash messages: set by controllers before a redirect, shown once.
        if (!array_key_exists('flash_errors', $data)) {
            $data['flash_errors'] = $_SESSION['errors'] ?? [];
            unset($_SESSION['errors']);
        }
        if (!array_key_exists('flash_success', $data)) {
            $data['flash_success'] = $_SESSION['success'] ?? null;
            unset($_SESSION['success']);
        }

        $data['csrf_token'] = Csrf::token();
        $data['current_role'] = $_SESSION['user_role'] ?? null;
        $data['current_name'] = $_SESSION['user_name'] ?? null;

        echo self::getTwig()->render($template, $data);
    }
}
