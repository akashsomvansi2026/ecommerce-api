<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;

final class PortfolioContentService
{
    private const PROFILE = [
        'FullName' => ['required', 100, null],
        'Title' => ['required', 200, null],
        'ShortBio' => ['string', 1000, ''],
        'Email' => ['email', 255, null],
        'Phone' => ['?phone', 100, null],
        'Birthday' => ['?string', 100, null],
        'Location' => ['string', 200, ''],
        'ProfileImageUrl' => ['?local-url', 500, null],
        'GitHubUrl' => ['url', 500, ''],
        'LinkedInUrl' => ['url', 500, ''],
        'FacebookUrl' => ['?url', 500, null],
        'InstagramUrl' => ['?url', 500, null],
    ];

    public function __construct(private PortfolioRepository $repository, private array $collections) {}

    public function listing(string $module, array $query): array
    {
        [$table, , $order] = $this->collections[$module];
        $conditions = [];
        $parameters = [];
        if ($module === 'skills' && isset($query['category'])) {
            $conditions[] = 'Category = ?';
            $parameters[] = $this->filter($query['category']);
        }
        if ($module === 'projects') {
            if (isset($query['technology'])) {
                $conditions[] = 'EXISTS (SELECT 1 FROM portfolio_ProjectTechnologies t
                    WHERE t.ProjectId = p.Id AND LOCATE(?, t.Name) > 0)';
                $parameters[] = $this->filter($query['technology']);
            }
            if (isset($query['status'])) {
                $conditions[] = 'Status = ?';
                $parameters[] = $this->filter($query['status']);
            }
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $sql = 'SELECT p.* FROM ' . PortfolioRepository::table($table) . " p$where ORDER BY $order, Id";
        $rows = $this->repository->all($sql, $parameters);
        if ($module === 'projects' && $rows) {
            $ids = array_column($rows, 'Id');
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $technologies = [];
            foreach ($this->repository->all(
                "SELECT ProjectId, Name FROM portfolio_ProjectTechnologies WHERE ProjectId IN ($placeholders) ORDER BY Id",
                $ids
            ) as $technology) {
                $technologies[$technology['ProjectId']][] = $technology['Name'];
            }
            foreach ($rows as &$row) {
                $row['Technologies'] = $technologies[$row['Id']] ?? [];
                unset($row['GitHubUrl'], $row['LiveDemoUrl'], $row['CreatedAtUtc'], $row['UpdatedAtUtc']);
            }
            unset($row);
        }
        return array_map(fn (array $row) => $this->contentDto($module, $row), $rows);
    }

    public function find(string $module, int $id): array
    {
        [$table, $name] = $this->collections[$module];
        $row = $this->findRow($table, $id, $name);
        if ($module === 'projects') {
            $row['Technologies'] = array_column($this->repository->all(
                'SELECT Name FROM portfolio_ProjectTechnologies WHERE ProjectId = ? ORDER BY Id',
                [$id]
            ), 'Name');
        }
        return $this->contentDto($module, $row);
    }

    public function save(string $module, ?int $id, array $body): array
    {
        [$table, $name, , $rules] = $this->collections[$module];
        $fields = PortfolioInput::validate($body, $rules);
        return $this->repository->transaction(function () use ($module, $table, $name, $id, $fields) {
            $technologies = $fields['Technologies'] ?? [];
            unset($fields['Technologies']);
            if ($id === null) {
                if (in_array($module, ['projects', 'blog', 'testimonials'], true)) {
                    $fields['CreatedAtUtc'] = gmdate('Y-m-d H:i:s');
                }
                $id = $this->repository->insert($table, $fields);
            } else {
                $this->findRow($table, $id, $name, true);
                if ($module === 'projects') {
                    $fields['UpdatedAtUtc'] = gmdate('Y-m-d H:i:s');
                }
                $this->repository->update($table, $id, $fields);
            }
            if ($module === 'projects') {
                $this->repository->run('DELETE FROM portfolio_ProjectTechnologies WHERE ProjectId = ?', [$id]);
                foreach ($technologies as $technology) {
                    $this->repository->insert('ProjectTechnologies', ['ProjectId' => $id, 'Name' => $technology]);
                }
            }
            return $this->find($module, $id);
        });
    }

    public function delete(string $module, int $id): void
    {
        [$table, $name] = $this->collections[$module];
        $this->deleteRow($table, $id, $name);
    }

    public function profile(?array $body = null): array
    {
        $row = $this->repository->one('SELECT * FROM portfolio_Profiles ORDER BY Id LIMIT 1');
        if ($body === null) {
            if ($row) {
                return self::dto($row);
            }
            $default = ['Id' => 0];
            foreach (self::PROFILE as $field => [$type, , $value]) {
                $default[$field] = $value ?? (str_starts_with($type, '?') ? null : '');
            }
            return self::dto($default);
        }
        $fields = PortfolioInput::validate($body, self::PROFILE);
        if ($row) {
            $this->repository->update('Profiles', $row['Id'], $fields);
        } else {
            $this->repository->insert('Profiles', ['Id' => 1] + $fields);
        }
        return $this->profile();
    }

    public function submitContact(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Name' => ['required', 100, null],
            'Email' => ['email', 255, null],
            'Subject' => ['?string', 200, null],
            'Message' => ['required', 2000, null],
        ]);
        if (trim($fields['Subject'] ?? '') === '') {
            $fields['Subject'] = 'Website Contact Form';
        }
        $id = $this->repository->insert('ContactMessages', $fields + [
            'IsRead' => false, 'CreatedAtUtc' => gmdate('Y-m-d H:i:s'),
        ]);
        return self::dto($this->findRow('ContactMessages', $id, 'Message'));
    }

    public function contactMessages(mixed $read): array
    {
        $where = '';
        $parameters = [];
        if ($read !== null) {
            if (!is_string($read) || !in_array(strtolower($read), ['true', 'false'], true)) {
                throw new PortfolioException(400, 'isRead is invalid.');
            }
            $where = ' WHERE IsRead = ?';
            $parameters[] = strtolower($read) === 'true';
        }
        return array_map(self::dto(...), $this->repository->all(
            "SELECT * FROM portfolio_ContactMessages$where ORDER BY CreatedAtUtc DESC",
            $parameters
        ));
    }

    public function markContactRead(int $id): void
    {
        $this->findRow('ContactMessages', $id, 'Message');
        $this->repository->update('ContactMessages', $id, ['IsRead' => true, 'ReadAtUtc' => gmdate('Y-m-d H:i:s')]);
    }

    public function deleteContact(int $id): void
    {
        $this->deleteRow('ContactMessages', $id, 'Message');
    }

    public function dashboard(): array
    {
        return $this->repository->one('SELECT
            (SELECT COUNT(*) FROM portfolio_Projects) projectCount,
            (SELECT COUNT(*) FROM portfolio_Skills) skillCount,
            (SELECT COUNT(*) FROM portfolio_Experiences) experienceCount,
            (SELECT COUNT(*) FROM portfolio_Educations) educationCount,
            (SELECT COUNT(*) FROM portfolio_Certifications) certificationCount,
            (SELECT COUNT(*) FROM portfolio_ServiceOfferings) serviceCount,
            (SELECT COUNT(*) FROM portfolio_ContactMessages WHERE IsRead = 0) unreadMessageCount,
            (SELECT COUNT(*) FROM portfolio_OnlineClasses) onlineClassCount');
    }

    public static function dto(array $row): array
    {
        $dates = ['StartDate', 'EndDate', 'IssueDate', 'ExpiryDate', 'PublishedDate', 'CreatedAtUtc', 'UpdatedAtUtc', 'ReadAtUtc'];
        $booleans = ['IsCurrent', 'IsFeatured', 'IsRead'];
        $mapped = [];
        foreach ($row as $key => $value) {
            if ($value !== null && in_array($key, $dates, true)) {
                $value = str_replace(' ', 'T', $value) . 'Z';
            }
            $mapped[lcfirst($key)] = in_array($key, $booleans, true) ? (bool) $value : $value;
        }
        return $mapped;
    }

    private function contentDto(string $module, array $row): array
    {
        if ($module === 'testimonials') {
            unset($row['CreatedAtUtc']);
        }
        if ($module === 'blog') {
            $row['Content'] = $this->safeBlogHtml($row['Content']);
        }
        return self::dto($row);
    }

    private function safeBlogHtml(string $content): string
    {
        $content = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $content);
        $content = strip_tags($content, '<p><br><h1><h2><h3><h4><h5><h6><strong><b><em><i><ul><ol><li><pre><code><blockquote><hr>');
        return preg_replace('~<(/?[a-z][a-z0-9]*)\b[^>]*>~i', '<$1>', $content);
    }

    private function filter(mixed $value): string
    {
        if (!is_string($value) || mb_strlen($value) > 500) {
            throw new PortfolioException(400, 'Invalid filter.');
        }
        return $value;
    }

    private function findRow(string $table, int $id, string $name, bool $lock = false): array
    {
        $sql = 'SELECT * FROM ' . PortfolioRepository::table($table) . ' WHERE Id = ?';
        $row = $this->repository->one($sql . ($lock ? ' FOR UPDATE' : ''), [$id]);
        return $row ?? throw new PortfolioException(404, "$name not found.");
    }

    private function deleteRow(string $table, int $id, string $name): void
    {
        $result = $this->repository->run('DELETE FROM ' . PortfolioRepository::table($table) . ' WHERE Id = ?', [$id]);
        if ($result->rowCount() === 0) {
            throw new PortfolioException(404, "$name not found.");
        }
    }
}
