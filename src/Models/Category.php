<?php

namespace App\Models;

class Category
{
    private readonly string $name;
    private ?string $description;

    public function __construct(array $data)
    {
        $this->name = (string) $data['name'];
        $this->description = $data['description'] ?? null;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }
}
