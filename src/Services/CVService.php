<?php

namespace App\Services;

use App\Models\CV;
use App\Repositories\CVRepository;
use PDO;

/**
 * CV uploads are stored in private storage/cvs/<userId>/ (outside public/)
 * and only served through the authorized download route.
 */
class CVService
{
    private CVRepository $cvRepo;
    private string $uploadDir;
    private array $allowedExtensions = ['pdf', 'doc', 'docx'];
    private array $allowedMimes = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        // Some servers report .docx (a zip) with the generic zip mime.
        'application/zip',
    ];
    private int $maxFileSize = 5242880; // 5 MB

    public function __construct()
    {
        $this->cvRepo = new CVRepository();
        $this->uploadDir = __DIR__ . '/../../storage/cvs';
    }

    public function validateCvFile(array $file): array
    {
        $errors = [];

        if (!isset($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = "CV file upload failed";
            return $errors;
        }

        if ($file['size'] > $this->maxFileSize) {
            $errors[] = "CV file size must be less than 5MB";
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $this->allowedExtensions, true)) {
            $errors[] = "Only PDF, DOC, and DOCX files are allowed for the CV";
        }

        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $this->allowedMimes, true)) {
            $errors[] = "CV must be a PDF or Word document";
        }

        return $errors;
    }

    public function uploadCv(array $file, int $userId): ?CV
    {
        if ($this->validateCvFile($file)) {
            return null;
        }

        $userDir = $this->uploadDir . '/' . $userId;
        if (!is_dir($userDir)) {
            mkdir($userDir, 0755, true);
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $filePath = $userDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            error_log("CV upload error: Failed to move file");
            return null;
        }

        $relativePath = 'storage/cvs/' . $userId . '/' . $filename;
        $cv = $this->cvRepo->create([
            'user_id' => $userId,
            'path' => $relativePath,
            'filename' => basename($file['name']),
        ], [PDO::PARAM_INT, PDO::PARAM_STR, PDO::PARAM_STR]);

        if (!$cv) {
            unlink($filePath);
            return null;
        }

        return $cv;
    }

    public function getCv(int $cvId): ?CV
    {
        return $this->cvRepo->findById($cvId);
    }

    public function getCvsByUser(int $userId): array
    {
        return $this->cvRepo->findByUserId($userId);
    }

    public function getLatestCvByUser(int $userId): ?CV
    {
        return $this->cvRepo->findLatestByUserId($userId);
    }

    public function deleteCv(int $cvId): bool
    {
        $cv = $this->cvRepo->findById($cvId);
        if (!$cv) {
            return false;
        }

        $absolutePath = $cv->getAbsolutePath();
        if ($absolutePath && file_exists($absolutePath)) {
            unlink($absolutePath);
        }

        return $this->cvRepo->delete($cvId);
    }

    /** @return array{path: string, filename: string, mime: string}|null */
    public function downloadCv(int $cvId): ?array
    {
        $cv = $this->cvRepo->findById($cvId);
        if (!$cv) {
            return null;
        }

        $absolutePath = $cv->getAbsolutePath();
        // Never serve anything outside the private CV storage directory.
        $storageRoot = realpath($this->uploadDir);
        $realPath = $absolutePath ? realpath($absolutePath) : false;
        if (!$storageRoot || !$realPath || !str_starts_with($realPath, $storageRoot)) {
            return null;
        }

        return [
            'path' => $realPath,
            'filename' => $cv->getFilename() ?: basename($realPath),
            'mime' => mime_content_type($realPath) ?: 'application/octet-stream',
        ];
    }
}
