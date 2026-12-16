<?php

namespace App\Services;

use App\Models\Category;
use App\Repositories\CategoryRepository;

class CategoryService
{
    private CategoryRepository $categoryRepo;

    public function __construct()
    {
        $this->categoryRepo = new CategoryRepository();
    }

    public function createCategory(string $name, ?string $description = null): ?Category
    {
        if ($this->categoryRepo->findByName($name)) {
            return null;
        }

        return $this->categoryRepo->create([
            'name' => $name,
            'description' => $description,
        ]);
    }

    public function updateCategory(string $oldName, string $newName, ?string $description = null): bool
    {
        if (!$this->categoryRepo->findByName($oldName)) {
            return false;
        }

        if ($oldName !== $newName && $this->categoryRepo->findByName($newName)) {
            return false;
        }

        return $this->categoryRepo->rename($oldName, $newName, $description);
    }

    /** A category that still has job offers cannot be deleted. */
    public function deleteCategory(string $name): bool
    {
        if ($this->categoryRepo->hasJobs($name)) {
            return false;
        }

        return $this->categoryRepo->deleteByName($name);
    }

    public function getAllCategories(): array
    {
        return $this->categoryRepo->findAll();
    }

    public function getCategory(string $name): ?Category
    {
        return $this->categoryRepo->findByName($name);
    }

    public function getCategoriesWithJobCount(): array
    {
        return $this->categoryRepo->findAllWithJobCount();
    }

    public function categoryExists(string $name): bool
    {
        return $this->categoryRepo->findByName($name) !== null;
    }
}
