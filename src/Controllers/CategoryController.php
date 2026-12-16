<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\CategoryService;
use App\View;

class CategoryController
{
    private CategoryService $categoryService;
    private AuthService $authService;

    public function __construct()
    {
        $this->categoryService = new CategoryService();
        $this->authService = new AuthService();
    }

    public function index(): void
    {
        View::render('admin/categories/index.twig', [
            'user' => $this->authService->getCurrentUser(),
            'categories' => $this->categoryService->getAllCategories(),
        ]);
    }

    public function create(): void
    {
        View::render('admin/categories/create.twig', [
            'user' => $this->authService->getCurrentUser(),
        ]);
    }

    public function store(): void
    {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '') ?: null;

        if (strlen($name) < 2) {
            $_SESSION['errors'] = ["Category name must be at least 2 characters"];
            header('Location: /admin/categories/create');
            exit;
        }

        $created = $this->categoryService->createCategory($name, $description);
        $_SESSION[$created ? 'success' : 'errors'] = $created
            ? "Category created successfully!"
            : ["Failed to create category. It might already exist."];
        header('Location: /admin/categories');
        exit;
    }

    public function edit(string $name): void
    {
        $category = $this->categoryService->getCategory($name);
        if (!$category) {
            $_SESSION['errors'] = ["Category not found"];
            header('Location: /admin/categories');
            exit;
        }

        View::render('admin/categories/edit.twig', [
            'user' => $this->authService->getCurrentUser(),
            'category' => $category,
        ]);
    }

    public function update(string $name): void
    {
        $newName = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '') ?: null;

        if (strlen($newName) < 2) {
            $_SESSION['errors'] = ["Category name must be at least 2 characters"];
            header('Location: /admin/categories/' . urlencode($name) . '/edit');
            exit;
        }

        $success = $this->categoryService->updateCategory($name, $newName, $description);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Category updated successfully!"
            : ["Failed to update category. The new name might already exist."];
        header('Location: /admin/categories');
        exit;
    }

    public function delete(string $name): void
    {
        $success = $this->categoryService->deleteCategory($name);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Category deleted successfully!"
            : ["Failed to delete category: it still has job offers"];
        header('Location: /admin/categories');
        exit;
    }
}
