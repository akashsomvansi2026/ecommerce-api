<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Exceptions\PortfolioException;
use DateTimeImmutable;
use DateTimeZone;

final class PortfolioInput
{
    public static function body(): array
    {
        $data = json_decode(file_get_contents('php://input'));
        if (!$data instanceof \stdClass) {
            throw new PortfolioException(400, 'Expected a JSON object.');
        }
        return array_change_key_case((array) $data);
    }

    public static function validate(array $body, array $rules): array
    {
        $result = [];
        foreach ($rules as $field => [$type, $length, $default]) {
            $key = strtolower($field);
            $value = array_key_exists($key, $body) ? $body[$key] : $default;
            $result[$field] = self::field($field, $value, $type, $length);
        }
        return $result;
    }

    private static function field(string $field, mixed $value, string $type, int $limit): mixed
    {
        if (str_starts_with($type, '?') && $value === null) {
            return null;
        }
        $type = ltrim($type, '?');
        if ($type === 'date' && is_string($value) && preg_match(
            '/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2}(?:\.\d{1,7})?(?:Z|[+-]\d{2}:\d{2})?)?$/D',
            $value
        )) {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            if (!DateTimeImmutable::getLastErrors()) {
                return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
            }
        }
        $valid = match ($type) {
            'int' => is_int($value) && $value >= -2147483648 && $value <= 2147483647,
            'decimal' => (is_int($value) || is_float($value)) && is_finite((float) $value)
                && abs($value) <= 1000000000,
            'percent' => is_int($value) && $value >= 0 && $value <= 100,
            'bool' => is_bool($value),
            'list' => is_array($value) && count($value) <= 100 && array_is_list($value)
                && count(array_filter($value, static fn ($item) => is_string($item) && mb_strlen($item) <= $limit)) === count($value),
            'string', 'required', 'email', 'url', 'local-url', 'phone' => is_string($value)
                && mb_strlen($value) <= $limit && self::validString($value, $type),
            default => false,
        };
        if (!$valid) {
            throw new PortfolioException(400, "$field is invalid.");
        }
        return $value;
    }

    private static function validString(string $value, string $type): bool
    {
        return match ($type) {
            'required' => trim($value) !== '',
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url', 'local-url' => $value === ''
                || (preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL) !== false)
                || ($type === 'local-url' && preg_match('~^/(?!/)[^\x00-\x20\x7f]+$~D', $value) && !str_contains($value, "\\") ),
            'phone' => trim($value) === '' || (preg_match('/^[0-9+(). x-]+$/iD', $value) && preg_match('/\d/', $value)),
            default => true,
        };
    }
}
