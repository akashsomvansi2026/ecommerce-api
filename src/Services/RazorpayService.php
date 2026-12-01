<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;

final class RazorpayService
{
    public static function price(?string $coupon): int
    {
        return match (strtoupper(trim($coupon ?? ''))) {
            'GROW199', 'EARLYBIRD' => 199,
            'STUDENT50' => 500,
            'REALPAY99' => 1,
            default => 999,
        };
    }

    public function order(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Amount' => ['int', 0, null], 'Currency' => ['required', 3, 'INR'],
            'CouponCode' => ['?string', 50, null], 'Receipt' => ['?string', 40, null],
        ]);
        $expected = self::price($fields['CouponCode']) * 100;
        if ($fields['Amount'] !== $expected || $fields['Currency'] !== 'INR') {
            throw new PortfolioException(400, 'Order amount or currency does not match registration pricing.');
        }
        $receipt = trim($fields['Receipt'] ?? '');
        [$status, $order] = $this->request('orders', [
            'amount' => $expected,
            'currency' => 'INR',
            'receipt' => $receipt !== '' ? $receipt : 'mc_' . (int) (microtime(true) * 1000),
        ]);
        if ($status === 401) {
            throw new PortfolioException(401, 'Razorpay authentication failed.');
        }
        if ($status < 200 || $status >= 300) {
            throw new PortfolioException(500, 'Unable to create payment order.');
        }
        if (!is_string($order['id'] ?? null) || $order['id'] === ''
            || ($order['amount'] ?? null) !== $expected || ($order['currency'] ?? null) !== 'INR') {
            throw new PortfolioException(500, 'Invalid payment order response.');
        }
        return ['orderId' => $order['id'], 'amount' => $expected, 'currency' => 'INR'];
    }

    public function verify(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'RazorpayOrderId' => ['required', 100, null], 'RazorpayPaymentId' => ['required', 100, null],
            'RazorpaySignature' => ['required', 64, null],
        ]);
        $this->checkSignature($fields['RazorpayOrderId'], $fields['RazorpayPaymentId'], $fields['RazorpaySignature']);
        return ['verified' => true];
    }

    public function requireCaptured(string $order, string $payment, string $signature, int $paise): void
    {
        $this->checkSignature($order, $payment, $signature);
        [$status, $result] = $this->request('payments/' . rawurlencode($payment));
        if ($status < 200 || $status >= 300 || !$result) {
            throw new PortfolioException(502, 'Unable to verify payment. Please retry shortly.');
        }
        if (($result['id'] ?? null) !== $payment || ($result['order_id'] ?? null) !== $order
            || ($result['status'] ?? null) !== 'captured' || ($result['currency'] ?? null) !== 'INR'
            || ($result['amount'] ?? null) !== $paise || ($result['amount_refunded'] ?? null) !== 0) {
            throw new PortfolioException(400, 'A captured, unrefunded payment for the registration amount is required.');
        }
    }

    private function checkSignature(string $order, string $payment, string $signature): void
    {
        $secret = $this->secret();
        $expected = hash_hmac('sha256', "$order|$payment", $secret);
        if (!preg_match('/^order_[A-Za-z0-9]+$/D', $order) || !preg_match('/^pay_[A-Za-z0-9]+$/D', $payment)
            || !hash_equals($expected, $signature)) {
            throw new PortfolioException(400, 'Payment signature verification failed.');
        }
    }

    private function secret(): string
    {
        $secret = $_ENV['RAZORPAY_KEY_SECRET'] ?? '';
        if ($secret === '') {
            throw new PortfolioException(500, 'Payment gateway is not configured.');
        }
        return $secret;
    }

    private function request(string $path, ?array $payload = null): array
    {
        $id = $_ENV['RAZORPAY_KEY_ID'] ?? '';
        if ($id === '') {
            throw new PortfolioException(500, 'Payment gateway is not configured.');
        }
        $curl = curl_init('https://api.razorpay.com/v1/' . $path);
        $response = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERNAME => $id, CURLOPT_PASSWORD => $this->secret(),
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 12,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 262144) {
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($payload !== null) {
            curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
        }
        if (!curl_exec($curl)) {
            return [0, null];
        }
        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode($response, true)];
    }
}
