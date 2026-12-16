<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\TagService;
use App\View;

class TagController
{
    private TagService $tagService;
    private AuthService $authService;

    public function __construct()
    {
        $this->tagService = new TagService();
        $this->authService = new AuthService();
    }

    public function index(): void
    {
        View::render('admin/tags/index.twig', [
            'user' => $this->authService->getCurrentUser(),
            'tags' => $this->tagService->getAllTags(),
        ]);
    }

    public function create(): void
    {
        View::render('admin/tags/create.twig', [
            'user' => $this->authService->getCurrentUser(),
        ]);
    }

    public function store(): void
    {
        $name = trim($_POST['name'] ?? '');

        if (strlen($name) < 2) {
            $_SESSION['errors'] = ["Tag name must be at least 2 characters"];
            header('Location: /admin/tags/create');
            exit;
        }

        $created = $this->tagService->createTag($name);
        $_SESSION[$created ? 'success' : 'errors'] = $created
            ? "Tag created successfully!"
            : ["Failed to create tag. It might already exist."];
        header('Location: /admin/tags');
        exit;
    }

    public function edit(string $name): void
    {
        $tag = $this->tagService->getTag($name);
        if (!$tag) {
            $_SESSION['errors'] = ["Tag not found"];
            header('Location: /admin/tags');
            exit;
        }

        View::render('admin/tags/edit.twig', [
            'user' => $this->authService->getCurrentUser(),
            'tag' => $tag,
        ]);
    }

    public function update(string $name): void
    {
        $newName = trim($_POST['name'] ?? '');

        if (strlen($newName) < 2) {
            $_SESSION['errors'] = ["Tag name must be at least 2 characters"];
            header('Location: /admin/tags/' . urlencode($name) . '/edit');
            exit;
        }

        $success = $this->tagService->updateTag($name, $newName);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Tag updated successfully!"
            : ["Failed to update tag. The new name might already exist."];
        header('Location: /admin/tags');
        exit;
    }

    public function delete(string $name): void
    {
        $success = $this->tagService->deleteTag($name);
        $_SESSION[$success ? 'success' : 'errors'] = $success
            ? "Tag deleted successfully!"
            : ["Failed to delete tag"];
        header('Location: /admin/tags');
        exit;
    }
}
