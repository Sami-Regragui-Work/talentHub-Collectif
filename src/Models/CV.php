<?php

namespace App\Models;

class CV
{
    private int $id;
    private ?string $path;
    private ?string $filename;
    private ?int $userId;

    public function __construct(array $data)
    {
        $this->id = (int) $data['id'];
        $this->path = $data['path'] ?? null;
        $this->filename = $data['filename'] ?? null;
        $this->userId = isset($data['user_id']) ? (int) $data['user_id'] : null;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getPath(): ?string
    {
        return $this->path;
    }

    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setPath(?string $path): void
    {
        $this->path = $path;
    }

    public function setFilename(?string $filename): void
    {
        $this->filename = $filename;
    }


    public function getAbsolutePath(): string
    {
        if ($this->path === null) {
            return '';
        }
        return __DIR__ . '/../../' . ltrim($this->path, '/');
    }
}