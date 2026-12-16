<?php

namespace App\Models;

use DateTimeImmutable;

class User
{
    private int $id;
    private string $name;
    private string $email;
    private string $password;
    private readonly DateTimeImmutable $created_at;
    private ?DateTimeImmutable $updated_at;

    private ?string $headline;
    private ?string $skills;
    private ?float $salaryExpectation;

    private readonly Role $role;

    public function __construct(array $data, Role $role)
    {
        $this->id = (int) $data["id"];
        $this->name = (string) $data["name"];
        $this->email = (string) $data["email"];
        $this->setPassword((string) $data["password"]);
        $this->created_at = new DateTimeImmutable($data["created_at"]);
        $this->updated_at = isset($data["updated_at"]) ? new DateTimeImmutable($data["updated_at"]) : null;

        $this->headline = $data["headline"] ?? null;
        $this->skills = $data["skills"] ?? null;
        $this->salaryExpectation = isset($data["salary_expectation"]) ? (float) $data["salary_expectation"] : null;

        $this->role = $role;
    }

    public function getId(): int
    {
        return $this->id;
    }
    public function getName(): string
    {
        return $this->name;
    }
    public function getEmail(): string
    {
        return $this->email;
    }
    public function getPassword(): string
    {
        return $this->password;
    }
    public function getRole(): Role
    {
        return $this->role;
    }
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->created_at;
    }
    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updated_at;
    }

    public function getHeadline(): ?string
    {
        return $this->headline;
    }
    public function getSkills(): ?string
    {
        return $this->skills;
    }
    /** @return string[] */
    public function getSkillList(): array
    {
        if (!$this->skills) return [];
        return array_values(array_filter(array_map('trim', explode(',', $this->skills))));
    }
    public function getSalaryExpectation(): ?float
    {
        return $this->salaryExpectation;
    }

    public function setId(int $id): void
    {
        $this->id = $id;
    }
    public function setName(string $name): void
    {
        $this->name = $name;
    }
    public function setEmail(string $email): void
    {
        $this->email = $email;
    }
    public function setPassword(string $password): void
    {
        $this->password = str_starts_with($password, "$2y") ? $password : password_hash($password, PASSWORD_DEFAULT);
    }
    public function setUpdatedAt(?DateTimeImmutable $updated_at): void
    {
        $this->updated_at = $updated_at;
    }
}
