<?php

namespace App\Repositories;

use App\enumTypes\RoleName;
use App\Models\User;
use Exception;
use PDO;
use PDOException;

class UserRepository extends BaseRepository
{
    private RoleRepository $role_repo;

    public function __construct()
    {
        parent::__construct();
        $this->role_repo = new RoleRepository();
    }

    protected function getTableName(): string
    {
        return 'users';
    }

    public function toObject(array $data): User
    {
        $roleName = RoleName::from($data['role_name']);
        $role = $this->role_repo->findByName($roleName);

        if (!$role) throw new Exception('Role not found for user');

        return new User($data, $role);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email], [PDO::PARAM_STR]);
    }

    public function findByRoleName(string $role_name): array
    {
        return $this->findBy(['role_name' => $role_name], [PDO::PARAM_STR]);
    }

    public function updateProfile(int $id, array $data): void
    {
        $this->assertIdentifiers(array_keys($data));
        $setClause = implode(', ', array_map(fn($f) => "{$f} = ?", array_keys($data)));
        $stmt = $this->pdo->prepare("UPDATE users SET {$setClause} WHERE id = ?");
        $stmt->execute([...array_values($data), $id]);
    }

    public function updatePassword(int $id, string $password): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public function emailExistsForOther(string $email, int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$email, $id]);
        return $stmt->fetchColumn() > 0;
    }

    public function emailExists(string $email): bool
    {
        try {
            $sql = <<<SQL
            SELECT COUNT(*)
            FROM users
            WHERE email = ?
            SQL;

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $email, PDO::PARAM_STR);
            $stmt->execute();

            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log($this::class . ' emailExists error: ' . $e->getMessage());
            return false;
        }
    }
}
