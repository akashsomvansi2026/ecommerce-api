<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use stdClass;

final class OnlineClassService
{
    private const TABLE = 'OnlineClasses';
    private const RULES = [
        'Title' => ['required', 200, null],
        'Description' => ['?string', 4000, ''],
        'Subject' => ['?string', 100, ''],
        'InstructorName' => ['?string', 200, ''],
        'InstructorTitle' => ['?string', 200, ''],
        'ThumbnailUrl' => ['?local-url', 500, ''],
        'Theme' => ['?string', 100, 'theme-vibrant-light'],
        'Slug' => ['?string', 300, ''],
        'IsPublished' => ['bool', 0, false],
    ];

    public function __construct(private PortfolioRepository $repository) {}

    public function list(array $query): array
    {
        $page = $this->pageNumber($query['page'] ?? 1, 100000, 'page');
        $size = $this->pageNumber($query['pageSize'] ?? 12, 100, 'pageSize');
        $filters = PortfolioInput::validate(array_change_key_case($query), [
            'Search' => ['?string', 500, null], 'Status' => ['?string', 20, null],
        ]);
        $clauses = ['1 = 1'];
        $values = [];
        if (trim($filters['Search'] ?? '') !== '') {
            $term = mb_strtolower($filters['Search']);
            $clauses[] = '(LOCATE(?, LOWER(Title)) > 0 OR LOCATE(?, LOWER(Subject)) > 0
                OR LOCATE(?, LOWER(InstructorName)) > 0)';
            $values = [$term, $term, $term];
        }
        $status = strtolower($filters['Status'] ?? '');
        if (in_array($status, ['published', 'draft'], true)) {
            $clauses[] = 'IsPublished = ?';
            $values[] = $status === 'published';
        }
        $conditions = implode(' AND ', $clauses);
        $rows = $this->repository->all(
            "SELECT * FROM portfolio_OnlineClasses WHERE $conditions ORDER BY UpdatedAt DESC, Id DESC LIMIT ? OFFSET ?",
            [...$values, $size, ($page - 1) * $size]
        );
        $total = (int) $this->repository->one("SELECT COUNT(*) AS total FROM portfolio_OnlineClasses WHERE $conditions", $values)['total'];
        return ['success' => true, 'data' => array_map(fn (array $row) => $this->dto($row, false), $rows),
            'total' => $total, 'page' => $page, 'pageSize' => $size, 'totalPages' => (int) ceil($total / $size)];
    }

    public function detail(int $id): array
    {
        return $this->dto($this->find($id));
    }

    public function publicClass(string $slug): array
    {
        $row = $this->repository->one(
            'SELECT * FROM portfolio_OnlineClasses WHERE Slug = ? AND IsPublished = 1 ORDER BY Id LIMIT 1',
            [$slug]
        );
        return $this->dto($row ?? throw new PortfolioException(404, 'Class not found or not published.'));
    }

    public function save(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, self::RULES);
        foreach ($fields as $key => $value) {
            if (is_string($value) || $value === null) {
                $fields[$key] = trim($value ?? '');
            }
        }
        $fields['Theme'] = $fields['Theme'] !== '' ? $fields['Theme'] : 'theme-vibrant-light';
        $slides = $body['slides'] ?? [];
        if (!is_array($slides) || !array_is_list($slides) || count($slides) > 500) {
            throw new PortfolioException(400, 'Invalid class slides.');
        }
        foreach ($slides as $slide) {
            if (!$slide instanceof stdClass || !is_string($slide->type ?? 'cover') || trim($slide->type ?? 'cover') === '') {
                throw new PortfolioException(400, 'Each slide requires a valid type.');
            }
        }
        $fields['SlidesJson'] = json_encode($slides, JSON_THROW_ON_ERROR);
        if (strlen($fields['SlidesJson']) > 2000000) {
            throw new PortfolioException(400, 'Class slides exceed the size limit.');
        }
        return $this->store($id, $fields);
    }

    public function duplicate(int $id): array
    {
        $fields = $this->find($id);
        unset($fields['Id'], $fields['CreatedAt'], $fields['UpdatedAt']);
        $fields['Title'] = mb_substr($fields['Title'], 0, 193) . ' (Copy)';
        $fields['Slug'] = '';
        $fields['IsPublished'] = false;
        return $this->store(null, $fields);
    }

    public function delete(int $id): void
    {
        if ($this->repository->run('DELETE FROM portfolio_OnlineClasses WHERE Id = ?', [$id])->rowCount() === 0) {
            throw new PortfolioException(404, 'Online class not found.');
        }
    }

    private function store(?int $id, array $fields): array
    {
        $slugInput = $fields['Slug'] ?: $fields['Title'];
        $baseSlug = preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($slugInput));
        $baseSlug = trim(preg_replace('/[ _-]+/', '-', mb_substr($baseSlug, 0, 280)), '-') ?: 'class';
        $slug = $baseSlug;
        $suffix = 2;
        return $this->repository->transaction(function () use ($id, $fields, $baseSlug, $slug, $suffix) {
            if ($id !== null) {
                $this->find($id, true);
            }
            while ($this->repository->one(
                'SELECT Id FROM portfolio_OnlineClasses WHERE Slug = ? AND Id <> ? FOR UPDATE',
                [$slug, $id ?? 0]
            )) {
                $slug = "$baseSlug-$suffix";
                $suffix++;
            }
            $fields['Slug'] = $slug;
            $fields['UpdatedAt'] = gmdate('Y-m-d H:i:s');
            if ($id === null) {
                $id = $this->repository->insert(self::TABLE, $fields + ['CreatedAt' => $fields['UpdatedAt']]);
            } else {
                $this->repository->update(self::TABLE, $id, $fields);
            }
            return $this->detail($id);
        });
    }

    private function find(int $id, bool $lock = false): array
    {
        $sql = 'SELECT * FROM portfolio_OnlineClasses WHERE Id = ?';
        return $this->repository->one($sql . ($lock ? ' FOR UPDATE' : ''), [$id])
            ?? throw new PortfolioException(404, 'Online class not found.');
    }

    private function dto(array $row, bool $detail = true): array
    {
        $slides = json_decode($row['SlidesJson']);
        $slides = is_array($slides) ? $slides : [];
        unset($row['SlidesJson']);
        $row['IsPublished'] = (bool) $row['IsPublished'];
        $row['CreatedAt'] = str_replace(' ', 'T', $row['CreatedAt']) . 'Z';
        $row['UpdatedAt'] = str_replace(' ', 'T', $row['UpdatedAt']) . 'Z';
        $row['SlideCount'] = count($slides);
        $row['PublicUrl'] = '/class/' . $row['Slug'];
        if ($detail) {
            $row['Slides'] = $slides;
        } else {
            unset($row['Description'], $row['InstructorTitle']);
        }
        return PortfolioContentService::dto($row);
    }

    private function pageNumber(mixed $input, int $max, string $name): int
    {
        $value = is_int($input) || is_string($input) ? filter_var($input, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]) : false;
        return $value === false ? throw new PortfolioException(400, "Invalid $name.") : $value;
    }
}
