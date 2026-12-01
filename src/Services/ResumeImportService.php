<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use stdClass;

final class ResumeImportService
{
    private const COLLECTIONS = [
        'educations' => ['education', 'educationsImported', ['Institution', 'Degree', 'StartDate']],
        'experiences' => ['experience', 'experiencesImported', ['Company', 'Position', 'StartDate']],
        'skills' => ['skills', 'skillsImported', ['Name', 'Category']],
        'projects' => ['projects', 'projectsImported', ['Title']],
    ];

    public function __construct(
        private PortfolioRepository $repository,
        private PortfolioContentService $content,
        private array $collections
    ) {}

    public function upload(array $file, mixed $replace): array
    {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['name'] ?? null)
            || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            throw new PortfolioException(400, 'Resume import file could not be read.');
        }
        $size = filesize($file['tmp_name']);
        if (!$size || $size > 5000000) {
            throw new PortfolioException(400, 'Resume import file must be between 1 byte and 5 MB.');
        }
        if (!in_array($replace, ['true', 'false', '1', '0'], true)) {
            throw new PortfolioException(400, 'replaceExisting is invalid.');
        }
        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($type === 'pdf' && (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) === 'application/pdf') {
            $data = $this->parsePdf($file['tmp_name']);
        } elseif ($type === 'json') {
            $data = json_decode(file_get_contents($file['tmp_name']));
            if (!$data instanceof stdClass) {
                throw new PortfolioException(400, 'Invalid JSON resume format.');
            }
        } else {
            throw new PortfolioException(400, 'Please upload a text-based PDF resume.');
        }
        return $this->import(array_change_key_case((array) $data), in_array($replace, ['true', '1'], true));
    }

    private function import(array $body, bool $replace): array
    {
        $profile = $body['profile'] ?? null;
        if ($profile !== null && !$profile instanceof stdClass) {
            throw new PortfolioException(400, 'Invalid resume profile.');
        }
        $prepared = [];
        foreach (self::COLLECTIONS as $key => [$collection]) {
            $section = $body[$key] ?? [];
            if (!is_array($section) || !array_is_list($section) || count($section) > 500) {
                throw new PortfolioException(400, "Invalid resume $key section.");
            }
            foreach ($section as $item) {
                if (!$item instanceof stdClass) {
                    throw new PortfolioException(400, "Invalid item in $key.");
                }
                $values = array_change_key_case((array) $item);
                $values = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $values);
                $prepared[$key][] = PortfolioInput::validate($values, $this->collections[$collection][3]);
            }
        }
        if ($profile === null && !$prepared) {
            throw new PortfolioException(400, 'The resume contains no portfolio data.');
        }
        return $this->repository->transaction(function () use ($replace, $profile, $prepared) {
            $result = ['replacedExisting' => $replace, 'profilesUpdated' => 0, 'educationsImported' => 0,
                'experiencesImported' => 0, 'skillsImported' => 0, 'projectsImported' => 0, 'skippedDuplicates' => 0];
            if ($profile !== null) {
                $this->content->profile(array_change_key_case((array) $profile));
                $result['profilesUpdated'] = 1;
            }
            foreach (self::COLLECTIONS as $key => [$collection, $count, $identity]) {
                $table = $this->collections[$collection][0];
                $quoted = PortfolioRepository::table($table);
                if ($replace) {
                    $this->repository->run("DELETE FROM $quoted");
                }
                $seen = [];
                if (!$replace && !empty($prepared[$key])) {
                    foreach ($this->repository->all('SELECT ' . implode(', ', $identity) . " FROM $quoted") as $row) {
                        $seen[$this->identity($row, $identity)] = true;
                    }
                }
                foreach ($prepared[$key] ?? [] as $row) {
                    $fingerprint = $this->identity($row, $identity);
                    if (!$replace && isset($seen[$fingerprint])) {
                        $result['skippedDuplicates']++;
                        continue;
                    }
                    $technologies = $row['Technologies'] ?? [];
                    unset($row['Technologies']);
                    if ($key === 'projects') {
                        $row['CreatedAtUtc'] = gmdate('Y-m-d H:i:s');
                    }
                    $id = $this->repository->insert($table, $row);
                    foreach ($technologies as $name) {
                        if (trim($name) !== '') {
                            $this->repository->insert('ProjectTechnologies', ['ProjectId' => $id, 'Name' => trim($name)]);
                        }
                    }
                    $seen[$fingerprint] = true;
                    $result[$count]++;
                }
            }
            return $result;
        });
    }

    private function identity(array $row, array $columns): string
    {
        return json_encode(array_map(
            static fn (string $column) => $column === 'StartDate'
                ? substr($row[$column], 0, 10) : mb_strtolower(trim($row[$column])),
            $columns
        ), JSON_THROW_ON_ERROR);
    }

    private function parsePdf(string $path): stdClass
    {
        $extractor = $_ENV['PORTFOLIO_PDFTOTEXT'] ?? '';
        if ($extractor === '' || !is_file($extractor) || !function_exists('proc_open')) {
            throw new PortfolioException(503, 'PDF text extraction is unavailable. Use a JSON resume or configure the PDF extractor.');
        }
        $output = tempnam(sys_get_temp_dir(), 'portfolio-pdf-');
        if ($output === false) {
            throw new \RuntimeException('Could not create extraction output.');
        }
        try {
            $sink = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $process = proc_open(
                [$extractor, '-layout', '-enc', 'UTF-8', '-l', '20', $path, $output],
                [0 => ['file', $sink, 'r'], 1 => ['file', $sink, 'a'], 2 => ['file', $sink, 'a']],
                $pipes,
                null,
                []
            );
            if (!is_resource($process)) {
                throw new PortfolioException(503, 'Could not start PDF extraction.');
            }
            $deadline = time() + 10;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                usleep(50000);
            } while (time() < $deadline);
            if ($status['running']) {
                proc_terminate($process);
            }
            proc_close($process);
            clearstatcache(true, $output);
            if ($status['running'] || $status['exitcode'] !== 0 || filesize($output) > 1000000) {
                throw new PortfolioException(400, 'Resume PDF could not be parsed.');
            }
            return $this->parseText(file_get_contents($output));
        } finally {
            unlink($output);
        }
    }

    private function parseText(string $text): stdClass
    {
        $lines = preg_split('/\R/u', $text);
        $sections = ['header' => []];
        $section = 'header';
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            if ($line === '') {
                continue;
            }
            $heading = strtolower(rtrim($line, ':'));
            $next = match ($heading) {
                'summary', 'professional summary', 'objective', 'about', 'profile' => 'summary',
                'skills', 'technical skills' => 'skills',
                'experience', 'professional experience', 'work experience', 'employment' => 'experiences',
                'education', 'academics qualification', 'academic qualification' => 'educations',
                'projects', 'portfolio projects' => 'projects',
                'declaration', 'personal biography', 'personal interest and hobbies' => 'other',
                default => null,
            };
            if ($next !== null) {
                $section = $next;
                continue;
            }
            $sections[$section][] = $line;
        }
        $header = $sections['header'];
        $fullName = preg_replace('/^name:\s*/i', '', $header[0] ?? '');
        $title = preg_replace('/^title:\s*/i', '', $header[1] ?? '');
        preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', implode(' ', $header), $email);
        if (!$fullName || !$title || !$email) {
            throw new PortfolioException(400, 'Resume PDF needs a name, title and email in the header.');
        }
        $profile = ['fullName' => $fullName, 'title' => $title, 'email' => $email[0],
            'shortBio' => mb_substr(implode(' ', $sections['summary'] ?? []), 0, 1000)];
        foreach ($header as $line) {
            if (preg_match('/^(phone|mobile|location|address):\s*(.+)$/i', $line, $match)) {
                $profile[in_array(strtolower($match[1]), ['phone', 'mobile'], true) ? 'phone' : 'location'] = $match[2];
            }
            if (preg_match('~https?://(?:www\.)?(github|linkedin)\.com/\S+~i', $line, $match)) {
                $profile[strtolower($match[1]) === 'github' ? 'gitHubUrl' : 'linkedInUrl'] = $match[0];
            }
        }
        $result = (object) ['profile' => (object) $profile, 'skills' => [], 'experiences' => [], 'educations' => [], 'projects' => []];
        foreach ($sections['skills'] ?? [] as $line) {
            $parts = explode(':', $line, 2);
            $category = count($parts) === 2 ? array_shift($parts) : 'General';
            foreach (preg_split('/[,;|•]/u', $parts[0]) as $name) {
                if (mb_strlen(trim($name)) >= 2) {
                    $result->skills[] = (object) ['name' => trim($name), 'category' => trim($category),
                        'proficiencyLevel' => 80, 'sortOrder' => count($result->skills) + 1];
                }
            }
        }
        foreach (['experiences', 'educations', 'projects'] as $key) {
            foreach ($sections[$key] ?? [] as $line) {
                $parts = array_map('trim', explode('|', $line));
                if (count($parts) < 5) {
                    throw new PortfolioException(400, "Use pipe-delimited $key rows from the resume format guide, or upload JSON.");
                }
                $dates = $key === 'projects' ? [gmdate('Y-m-d'), null] : $this->dateRange($parts[3]);
                $row = match ($key) {
                    'experiences' => ['position' => $parts[0], 'company' => $parts[1], 'location' => $parts[2],
                        'description' => $parts[4], 'isCurrent' => $dates[1] === null],
                    'educations' => ['degree' => $parts[0], 'institution' => $parts[1], 'fieldOfStudy' => $parts[2],
                        'grade' => $parts[4], 'description' => $parts[5] ?? null],
                    'projects' => ['title' => $parts[0], 'technologies' => array_map('trim', explode(',', $parts[1])),
                        'liveDemoUrl' => $parts[2] ?: null, 'gitHubUrl' => $parts[3] ?: null, 'description' => $parts[4]],
                };
                $result->{$key}[] = (object) ($row + ['startDate' => $dates[0], 'endDate' => $dates[1]]);
            }
        }
        return $result;
    }

    private function dateRange(string $input): array
    {
        $parts = preg_split('/\s+(?:-|–|to)\s+/iu', $input, 2);
        $dates = [];
        foreach ($parts as $part) {
            if (preg_match('/^(present|current|now)$/iD', $part)) {
                $dates[] = null;
                continue;
            }
            if (preg_match('/^\d{4}$/D', $part)) {
                $part .= '-01-01';
            } elseif (preg_match('/^[a-z]{3,9} \d{4}$/iD', $part)) {
                $part = '1 ' . $part;
            }
            $timestamp = strtotime($part . ' UTC');
            if ($timestamp === false) {
                throw new PortfolioException(400, 'Invalid resume date range.');
            }
            $dates[] = gmdate('Y-m-d', $timestamp);
        }
        if (!$dates[0]) {
            throw new PortfolioException(400, 'A start date is required.');
        }
        return [$dates[0], $dates[1] ?? null];
    }
}
