<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use Throwable;

final class PortfolioFileService
{
    private const MIME = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif' => ['image/gif'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
        'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'zip' => ['application/zip'], 'mp4' => ['video/mp4'], 'avi' => ['video/x-msvideo'],
        'mov' => ['video/quicktime'], 'mkv' => ['video/x-matroska'], 'webm' => ['video/webm'],
        '3gp' => ['video/3gpp'], 'mpeg' => ['video/mpeg'], 'mpg' => ['video/mpeg'],
    ];

    public function __construct(private PortfolioRepository $repository, private string $root) {}

    public function upload(array $files, string $module, bool $activateResume = false): array
    {
        if (!$files || count($files) > 20 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/D', $module)) {
            throw new PortfolioException(400, 'Provide valid files and a module.');
        }
        $validated = array_map($this->validateUpload(...), $files);
        if (array_sum(array_column($validated, 'FileSize')) > 50000000) {
            throw new PortfolioException(413, 'Request exceeds 50 MB.');
        }
        $stored = [];
        try {
            return $this->repository->transaction(function () use ($validated, $module, $activateResume, &$stored) {
                $results = [];
                $relativeDirectory = "$module/" . gmdate('Y/m');
                $directory = $this->root . DIRECTORY_SEPARATOR . $relativeDirectory;
                if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
                    throw new \RuntimeException('Could not initialize the upload directory.');
                }
                $realRoot = realpath($this->root);
                $realDirectory = realpath($directory);
                if (!$realRoot || !$realDirectory || !str_starts_with($realDirectory, $realRoot . DIRECTORY_SEPARATOR)) {
                    throw new \RuntimeException('Invalid upload directory.');
                }
                foreach ($validated as $file) {
                    $name = bin2hex(random_bytes(16)) . $file['Extension'];
                    $relative = "$relativeDirectory/$name";
                    $path = $realDirectory . DIRECTORY_SEPARATOR . $name;
                    if (!move_uploaded_file($file['temporaryPath'], $path)) {
                        throw new \RuntimeException('Unable to store upload.');
                    }
                    $stored[] = $path;
                    unset($file['temporaryPath']);
                    $url = '/uploads/' . $relative;
                    $id = $this->repository->insert('Files', $file + [
                        'FileName' => $name, 'StoragePath' => $relative, 'PublicUrl' => $url,
                        'Module' => $module, 'CreatedOn' => gmdate('Y-m-d H:i:s'),
                        'IsActive' => true, 'IsDeleted' => false,
                    ]);
                    $results[] = ['success' => true, 'publicUrl' => $url, 'fileName' => $name,
                        'module' => $module, 'fileSize' => $file['FileSize'], 'fileId' => $id];
                }
                if ($activateResume) {
                    (new PortfolioSettingsService($this->repository))->setResumeUrl($results[0]['publicUrl']);
                }
                return $results;
            });
        } catch (Throwable $error) {
            foreach ($stored as $path) {
                unlink($path);
            }
            throw $error;
        }
    }

    public function list(array $query): array
    {
        $page = $this->positive($query['pageNumber'] ?? 1, 100000, 'pageNumber');
        $size = $this->positive($query['pageSize'] ?? 10, 100, 'pageSize');
        $where = ['IsDeleted = 0'];
        $values = [];
        foreach (['search' => 'LOCATE(?, OriginalFileName) > 0', 'module' => 'Module = ?', 'fileType' => 'Extension = ?'] as $name => $clause) {
            if (isset($query[$name]) && $query[$name] !== '') {
                $where[] = $clause;
                $values[] = PortfolioInput::validate([strtolower($name) => $query[$name]], [$name => ['string', 255, null]])[$name];
            }
        }
        foreach (['dateFrom' => 'CreatedOn >= ?', 'dateTo' => 'CreatedOn <= ?'] as $name => $clause) {
            if (isset($query[$name])) {
                $where[] = $clause;
                $values[] = PortfolioInput::validate([strtolower($name) => $query[$name]], [$name => ['date', 0, null]])[$name];
            }
        }
        $conditions = implode(' AND ', $where);
        return array_map($this->metadata(...), $this->repository->all(
            "SELECT * FROM portfolio_Files WHERE $conditions ORDER BY CreatedOn DESC, Id DESC LIMIT ? OFFSET ?",
            [...$values, $size, ($page - 1) * $size]
        ));
    }

    public function module(string $module): array
    {
        return array_map($this->metadata(...), $this->repository->all(
            'SELECT * FROM portfolio_Files WHERE Module = ? AND IsDeleted = 0 ORDER BY Id',
            [strtolower($module)]
        ));
    }

    public function details(int $id): array
    {
        return $this->metadata($this->find($id));
    }

    public function delete(int $id, bool $permanent): array
    {
        if (!$permanent) {
            $this->find($id);
            $this->repository->update('Files', $id, ['IsDeleted' => true, 'DeletedOn' => gmdate('Y-m-d H:i:s')]);
            return ['success' => true, 'message' => "File $id soft deleted."];
        }
        $staged = null;
        $path = null;
        try {
            $this->repository->transaction(function () use ($id, &$path, &$staged) {
                $file = $this->repository->one('SELECT * FROM portfolio_Files WHERE Id = ? FOR UPDATE', [$id]);
                if (!$file) {
                    throw new PortfolioException(404, "File with ID $id not found.");
                }
                $path = $this->path($file);
                if ($path !== null) {
                    $temporary = $path . '.deleted-' . bin2hex(random_bytes(12));
                    if (!rename($path, $temporary)) {
                        throw new \RuntimeException('Unable to stage uploaded file deletion.');
                    }
                    $staged = $temporary;
                }
                $this->repository->run('DELETE FROM portfolio_Files WHERE Id = ?', [$id]);
            });
        } catch (Throwable $error) {
            if ($staged !== null && !rename($staged, $path)) {
                error_log('Could not restore staged portfolio file.');
            }
            throw $error;
        }
        if ($staged !== null && !unlink($staged)) {
            error_log('Could not remove staged portfolio file.');
        }
        return ['success' => true, 'message' => "File $id permanently deleted."];
    }

    public function serveDownload(int $id): void
    {
        $this->serve($this->find($id), true);
    }

    public function serveUpload(string $uri): void
    {
        $file = $this->repository->one(
            'SELECT * FROM portfolio_Files WHERE PublicUrl = ? AND IsActive = 1 AND IsDeleted = 0',
            [$uri]
        );
        if (!$file) {
            throw new PortfolioException(404, 'File not found.');
        }
        $this->serve($file, false);
    }

    public function resume(bool $info): ?array
    {
        $settings = $this->repository->one('SELECT ResumeUrl FROM portfolio_SiteSettings ORDER BY Id LIMIT 1');
        $url = trim($settings['ResumeUrl'] ?? '');
        $external = preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL);
        $file = $this->repository->one(
            "SELECT * FROM portfolio_Files WHERE Module IN ('resume', 'resumes')
             AND IsActive = 1 AND IsDeleted = 0 ORDER BY CreatedOn DESC, Id DESC LIMIT 1"
        );
        $default = $_ENV['PORTFOLIO_RESUME_URL'] ?? '';
        if ($default !== '' && (!preg_match('~^https?://~i', $default) || !filter_var($default, FILTER_VALIDATE_URL))) {
            throw new \RuntimeException('Invalid PORTFOLIO_RESUME_URL.');
        }
        if ($info) {
            return [
                'url' => $url !== '' ? $url : ($file ? '/api/resume' : $default),
                'fileName' => $file['OriginalFileName'] ?? 'Akash_Singh_Resume.pdf',
                'source' => $url !== '' ? 'custom_url' : ($file ? 'uploaded_file' : 'default'),
                'updatedAt' => isset($file['CreatedOn']) ? self::iso($file['CreatedOn']) : gmdate('Y-m-d\TH:i:s\Z'),
            ];
        }
        if (!$external && $file && $this->path($file) !== null) {
            $this->serve($file, true);
            return null;
        }
        $destination = $external ? $url : $default;
        if ($destination === '') {
            throw new PortfolioException(404, 'Resume not found.');
        }
        header('Location: ' . $destination, true, 302);
        return null;
    }

    public function resumeAttachment(string $url, ?string $name): ?array
    {
        $file = $this->repository->one('SELECT * FROM portfolio_Files WHERE PublicUrl = ? AND IsActive = 1 AND IsDeleted = 0', [$url]);
        $path = $file ? $this->path($file) : null;
        if ($path === null || filesize($path) > 5000000
            || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf') {
            return null;
        }
        $data = file_get_contents($path);
        return $data === false ? null : ['name' => $name ?: $file['OriginalFileName'], 'data' => $data];
    }

    private function find(int $id): array
    {
        return $this->repository->one('SELECT * FROM portfolio_Files WHERE Id = ? AND IsDeleted = 0', [$id])
            ?? throw new PortfolioException(404, "File with ID $id not found.");
    }

    private function path(array $file): ?string
    {
        $root = realpath($this->root);
        $relative = $file['StoragePath'];
        if (!$root || !preg_match('~^[a-z0-9_-]+/(?:[0-9]{4}/[0-9]{2}/)?[a-f0-9]{32}\.[a-z0-9]+$~D', $relative)) {
            return null;
        }
        $path = realpath($root . DIRECTORY_SEPARATOR . $relative);
        return $path && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path) ? $path : null;
    }

    private function serve(array $file, bool $attachment): void
    {
        $path = $this->path($file);
        if ($path === null || !($stream = fopen($path, 'rb'))) {
            throw new PortfolioException(404, 'Physical file not found on disk.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = ltrim($file['Extension'], '.') ?: pathinfo($path, PATHINFO_EXTENSION);
        $servedType = in_array($mime, self::MIME[$extension] ?? [], true) ? $mime : 'application/octet-stream';
        header('Content-Type: ' . $servedType);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox");
        $inline = str_starts_with($servedType, 'image/') || str_starts_with($servedType, 'video/');
        $disposition = !$attachment && $inline ? 'inline' : 'attachment';
        header("Content-Disposition: $disposition; filename*=UTF-8''" . rawurlencode($file['OriginalFileName']));
        header('Content-Length: ' . fstat($stream)['size']);
        fpassthru($stream);
        fclose($stream);
    }

    private function metadata(array $row): array
    {
        unset($row['StoragePath']);
        foreach (['CreatedOn', 'ModifiedOn', 'DeletedOn'] as $field) {
            if ($row[$field] !== null) {
                $row[$field] = self::iso($row[$field]);
            }
        }
        foreach (['IsDeleted', 'IsActive'] as $field) {
            $row[$field] = (bool) $row[$field];
        }
        return PortfolioContentService::dto($row);
    }

    private function validateUpload(array $file): array
    {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_string($file['name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            throw new PortfolioException(400, 'No valid file uploaded.');
        }
        $name = basename(str_replace('\\', '/', $file['name']));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $size = filesize($file['tmp_name']);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($size < 1 || $size > 50000000 || !preg_match('//u', $name) || mb_strlen($name) > 255
            || !in_array($mime, self::MIME[$extension] ?? [], true)) {
            throw new PortfolioException(400, 'Invalid file size, name or content type.');
        }
        return ['temporaryPath' => $file['tmp_name'], 'OriginalFileName' => $name,
            'Extension' => ".$extension", 'ContentType' => $mime, 'FileSize' => $size];
    }

    private function positive(mixed $value, int $max, string $field): int
    {
        $number = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]) : false;
        return $number === false ? throw new PortfolioException(400, "$field is invalid.") : $number;
    }

    private static function iso(string $date): string
    {
        return str_replace(' ', 'T', $date) . 'Z';
    }
}
