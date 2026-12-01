<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;

final class RegistrationService
{
    public function __construct(
        private PortfolioRepository $repository,
        private RazorpayService $payments,
        private SmtpService $mail
    ) {}

    public function submit(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'FullName' => ['required', 100, null], 'Email' => ['email', 255, null],
            'Mobile' => ['required', 15, null], 'Gender' => ['required', 10, null],
            'Address' => ['required', 500, null], 'TransactionId' => ['required', 100, null],
            'CouponCode' => ['?string', 50, null], 'RazorpayOrderId' => ['required', 100, null],
            'RazorpaySignature' => ['required', 64, null],
        ]);
        $transaction = $fields['TransactionId'];
        $amount = RazorpayService::price($fields['CouponCode']);
        $this->payments->requireCaptured($fields['RazorpayOrderId'], $transaction, $fields['RazorpaySignature'], $amount * 100);
        unset($fields['RazorpayOrderId'], $fields['RazorpaySignature']);
        $fields['CouponCode'] = $fields['CouponCode'] === null ? null : strtoupper(trim($fields['CouponCode']));
        $lock = hash('sha256', 'portfolio-registration:' . $transaction);
        if ((int) $this->repository->one('SELECT GET_LOCK(?, 5) AS Locked', [$lock])['Locked'] !== 1) {
            throw new PortfolioException(503, 'Unable to register payment. Please retry shortly.');
        }
        try {
            $result = $this->repository->transaction(function () use ($fields, $transaction, $amount) {
                if ($this->repository->one('SELECT Id FROM portfolio_Registrations WHERE TransactionId = ?', [$transaction])) {
                    throw new PortfolioException(400, 'This payment has already been used for a registration.');
                }
                $id = $this->repository->insert('Registrations', $fields + [
                    'AmountPayable' => $amount, 'PaymentMethod' => 'Razorpay',
                    'Status' => 'pending', 'CreatedAtUtc' => gmdate('Y-m-d H:i:s'),
                ]);
                return $this->detail($id);
            });
        } finally {
            $this->repository->run('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        $this->notify($result);
        return $result;
    }

    public function list(mixed $status): array
    {
        $fields = PortfolioInput::validate(['status' => $status], ['Status' => ['?string', 50, null]]);
        $condition = $fields['Status'] !== null && $fields['Status'] !== '' ? ' WHERE Status = ?' : '';
        $values = $condition ? [$fields['Status']] : [];
        return array_map(PortfolioContentService::dto(...), $this->repository->all(
            "SELECT * FROM portfolio_Registrations$condition ORDER BY CreatedAtUtc DESC, Id DESC",
            $values
        ));
    }

    public function detail(int $id): array
    {
        $row = $this->repository->one('SELECT * FROM portfolio_Registrations WHERE Id = ?', [$id]);
        return PortfolioContentService::dto($row ?? throw new PortfolioException(404, 'Registration not found.'));
    }

    public function status(int $id, array $body): void
    {
        $fields = PortfolioInput::validate($body, [
            'Status' => ['required', 50, null], 'AdminNotes' => ['?string', 2000, null],
        ]);
        $this->detail($id);
        $this->repository->update('Registrations', $id, $fields + ['UpdatedAtUtc' => gmdate('Y-m-d H:i:s')]);
    }

    public function delete(int $id): void
    {
        if (!$this->repository->run('DELETE FROM portfolio_Registrations WHERE Id = ?', [$id])->rowCount()) {
            throw new PortfolioException(404, 'Registration not found.');
        }
    }

    public function stats(): array
    {
        $row = $this->repository->one("SELECT COUNT(*) AS totalRegistrations,
            COALESCE(SUM(Status = 'pending'), 0) AS pendingCount,
            COALESCE(SUM(Status = 'approved'), 0) AS approvedCount,
            COALESCE(SUM(Status = 'rejected'), 0) AS rejectedCount,
            COALESCE(SUM(CASE WHEN Status = 'approved' THEN AmountPayable ELSE 0 END), 0) AS totalRevenue
            FROM portfolio_Registrations");
        return array_map(static fn ($count) => (int) $count, $row);
    }

    private function notify(array $registration): void
    {
        $name = htmlspecialchars($registration['fullName'], ENT_QUOTES, 'UTF-8');
        $transaction = htmlspecialchars($registration['transactionId'], ENT_QUOTES, 'UTF-8');
        $id = (int) $registration['id'];
        $amount = (int) $registration['amountPayable'];
        $admin = $_ENV['REGISTRATION_ADMIN_EMAIL'] ?? $_ENV['SMTP_USERNAME'] ?? '';
        try {
            $userSent = $this->mail->send(
                $registration['email'],
                'Master Class Registration Confirmed',
                "<p>Hi $name, your registration #$id was received.</p><p>Amount: Rs $amount via Razorpay ($transaction).</p>"
            );
            $adminSent = $admin === '' || $this->mail->send(
                $admin,
                "New Master Class Registration #$id",
                "<p>$name submitted registration #$id for Rs $amount via Razorpay ($transaction).</p>",
                'Akash Portfolio'
            );
            if (!$userSent || !$adminSent) {
                error_log("Registration $id notification delivery failed.");
            }
        } catch (\Throwable) {
            error_log("Registration $id notification delivery failed.");
        }
    }
}
