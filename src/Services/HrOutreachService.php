<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;

final class HrOutreachService
{
    public function __construct(private PortfolioRepository $repository, private SmtpService $smtp) {}

    public function send(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'CompanyName' => ['required', 100, null], 'HrEmail' => ['email', 255, null],
            'JobTitle' => ['required', 100, null], 'Subject' => ['required', 200, null],
            'CoverLetter' => ['required', 5000, null], 'ResumeUrl' => ['?local-url', 500, null],
            'ResumeFileName' => ['?string', 255, null], 'SendEmail' => ['bool', 0, true],
        ]);
        $sendEmail = $fields['SendEmail'];
        unset($fields['SendEmail']);
        $status = 'Sent';
        $message = null;
        if ($sendEmail) {
            $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            $role = $escape($fields['JobTitle']);
            $company = $escape($fields['CompanyName']);
            $letter = nl2br($escape($fields['CoverLetter']));
            $resume = $fields['ResumeUrl'] ?? '';
            $link = preg_match('~^https?://~i', $resume) ? '<p><a href="' . $escape($resume) . '">Resume</a></p>' : '';
            $root = $_ENV['PORTFOLIO_UPLOAD_ROOT'] ?? '';
            $files = new PortfolioFileService($this->repository, $root !== '' ? $root : dirname(__DIR__, 2) . '/storage/uploads');
            $attachment = str_starts_with($resume, '/uploads/') ? $files->resumeAttachment($resume, $fields['ResumeFileName']) : null;
            if (!$this->smtp->send(
                $fields['HrEmail'], $fields['Subject'], "<h2>Job Application: $role</h2><p>$company</p><div>$letter</div>$link",
                'Akash Dreamer', $attachment
            )) {
                $status = 'Failed';
                $message = 'SMTP delivery failed.';
            }
        }
        $id = $this->repository->insert('HrOutreachLogs', $fields + [
            'Status' => $status, 'ErrorMessage' => $message, 'SentAtUtc' => gmdate('Y-m-d H:i:s'),
        ]);
        if ($status === 'Failed') {
            throw new PortfolioException(400, 'Failed to send email: ' . $message);
        }
        return $this->detail($id);
    }

    public function list(array $query): array
    {
        $fields = PortfolioInput::validate(array_change_key_case($query), [
            'Status' => ['?string', 20, null], 'Search' => ['?string', 255, null],
        ]);
        $clauses = [];
        $values = [];
        $status = strtolower(trim($fields['Status'] ?? ''));
        if ($status !== '' && $status !== 'all') {
            $clauses[] = 'LOWER(Status) = ?';
            $values[] = $status;
        }
        $search = mb_strtolower(trim($fields['Search'] ?? ''));
        if ($search !== '') {
            $clauses[] = '(LOCATE(?, LOWER(CompanyName)) > 0 OR LOCATE(?, LOWER(HrEmail)) > 0
                OR LOCATE(?, LOWER(JobTitle)) > 0 OR LOCATE(?, LOWER(Subject)) > 0)';
            array_push($values, $search, $search, $search, $search);
        }
        $where = $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
        return array_map($this->dto(...), $this->repository->all(
            "SELECT * FROM portfolio_HrOutreachLogs$where ORDER BY SentAtUtc DESC, Id DESC", $values
        ));
    }

    public function detail(int $id): array
    {
        $row = $this->repository->one('SELECT * FROM portfolio_HrOutreachLogs WHERE Id = ?', [$id]);
        return $this->dto($row ?? throw new PortfolioException(404, 'Outreach log entry not found.'));
    }

    public function delete(int $id): void
    {
        if (!$this->repository->run('DELETE FROM portfolio_HrOutreachLogs WHERE Id = ?', [$id])->rowCount()) {
            throw new PortfolioException(404, 'HR outreach log entry not found.');
        }
    }

    public function stats(): array
    {
        $row = $this->repository->one("SELECT COUNT(*) AS totalSent, COUNT(DISTINCT LOWER(CompanyName)) AS totalCompanies,
            COALESCE(SUM(LOWER(Status) = 'sent'),0) AS successfulDelivered,
            COALESCE(SUM(LOWER(Status) = 'failed'),0) AS failedAttempts,
            MAX(SentAtUtc) AS LastSentAtUtc FROM portfolio_HrOutreachLogs");
        foreach (['totalSent', 'totalCompanies', 'successfulDelivered', 'failedAttempts'] as $field) {
            $row[$field] = (int) $row[$field];
        }
        return $this->dto($row);
    }

    public function templates(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2) . '/config/outreach-templates.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private function dto(array $row): array
    {
        foreach (['SentAtUtc', 'LastSentAtUtc'] as $date) {
            if (isset($row[$date])) {
                $row[$date] = str_replace(' ', 'T', $row[$date]) . 'Z';
            }
        }
        return PortfolioContentService::dto($row);
    }
}
