<?php

namespace App\Libraries;

use DateTimeImmutable;
use InvalidArgumentException;

final class QueryFilters
{
    private static function text(mixed $raw): string
    {
        if ($raw === null) {
            return '';
        }
        if (is_int($raw)) {
            return (string) $raw;
        }
        return AttendanceRules::text($raw);
    }

    /**
     * @param list<string> $allowed
     */
    public static function enum(
        mixed $raw,
        array $allowed,
        ?string $default = null,
        bool $strict = false,
        string $errorMessage = 'Filter tidak valid.'
    ): ?string {
        $value = self::text($raw);
        if ($value === '') {
            return $default;
        }
        if (in_array($value, $allowed, true)) {
            return $value;
        }
        if ($strict) {
            throw new InvalidArgumentException($errorMessage);
        }
        return $default;
    }

    public static function positiveInt(
        mixed $raw,
        bool $strict = false,
        string $errorMessage = 'Parameter tidak valid.'
    ): ?int {
        $value = self::text($raw);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^[1-9]\d{0,8}$/D', $value) === 1) {
            return (int) $value;
        }
        if ($strict) {
            throw new InvalidArgumentException($errorMessage);
        }
        return null;
    }

    public static function flag(mixed $raw): ?int
    {
        $value = self::text($raw);
        if ($value === '1') {
            return 1;
        }
        if ($value === '0') {
            return 0;
        }
        return null;
    }

    public static function search(mixed $raw, int $maxLength = 100): ?string
    {
        $value = self::text($raw);
        if ($value === '') {
            return null;
        }
        return mb_substr($value, 0, $maxLength);
    }

    public static function page(mixed $raw, bool $strict = true): int
    {
        $value = self::text($raw);
        if ($value === '') {
            return 1;
        }
        return self::positiveInt($value, $strict, 'Halaman tidak valid.') ?? 1;
    }

    public static function month(mixed $raw, string $default, bool $strict = true): string
    {
        $value = self::text($raw);
        if ($value === '') {
            return $default;
        }
        if (preg_match('/^\d{4}-\d{2}$/D', $value) !== 1) {
            if ($strict) {
                throw new InvalidArgumentException('Bulan tidak valid.');
            }
            return $default;
        }
        try {
            AttendanceRules::date($value . '-01');
        } catch (InvalidArgumentException $e) {
            if ($strict) {
                throw new InvalidArgumentException('Bulan tidak valid.');
            }
            return $default;
        }
        return $value;
    }

    /**
     * @param array{strict?: bool, swapOnReverse?: bool, maxDate?: ?string, maxDays?: ?int, orderError?: string} $options
     * @return array{date_from: ?string, date_to: ?string}
     */
    public static function dateRange(mixed $rawFrom, mixed $rawTo, array $options = []): array
    {
        $strict = (bool) ($options['strict'] ?? true);
        $swapOnReverse = (bool) ($options['swapOnReverse'] ?? false);
        $maxDate = $options['maxDate'] ?? null;
        $maxDays = $options['maxDays'] ?? null;
        $orderError = (string) ($options['orderError'] ?? 'Tanggal awal tidak boleh setelah tanggal akhir.');

        $parseDate = static function (mixed $raw) use ($strict): ?string {
            $value = self::text($raw);
            if ($value === '') {
                return null;
            }
            try {
                return AttendanceRules::date($value);
            } catch (InvalidArgumentException $e) {
                if ($strict) {
                    throw $e;
                }
                return null;
            }
        };

        $from = $parseDate($rawFrom);
        $to = $parseDate($rawTo);

        if ($from !== null && $to !== null && $from > $to) {
            if ($swapOnReverse) {
                [$from, $to] = [$to, $from];
            } elseif ($strict) {
                throw new InvalidArgumentException($orderError);
            }
        }

        if ($maxDate !== null && $strict) {
            if (($from !== null && $from > $maxDate) || ($to !== null && $to > $maxDate)) {
                throw new InvalidArgumentException('Rentang tanggal tidak boleh di masa depan.');
            }
        }

        if ($maxDays !== null && $strict && $from !== null && $to !== null) {
            if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days >= $maxDays) {
                throw new InvalidArgumentException("Rentang tanggal maksimal {$maxDays} hari.");
            }
        }

        return [
            'date_from' => $from,
            'date_to' => $to,
        ];
    }

    /**
     * Shared parser for Task monitoring list and CSV export.
     *
     * @return array{status: ?string, user_id: ?int, date_from: ?string, date_to: ?string, search: ?string}
     */
    public static function taskFilters(array $query, bool $strict = false): array
    {
        if ($strict) {
            $status = self::enum(
                $query['status'] ?? 'all',
                ['all', 'pending', 'approved', 'revision'],
                'all',
                true,
                'Filter ekspor tugas tidak valid.'
            );
            $userId = self::positiveInt($query['user_id'] ?? '', true, 'Filter ekspor tugas tidak valid.');
            $range = self::dateRange($query['date_from'] ?? '', $query['date_to'] ?? '', [
                'strict' => true,
                'swapOnReverse' => false,
                'orderError' => 'Tanggal awal tidak boleh setelah tanggal akhir.',
            ]);
        } else {
            $status = self::enum(
                $query['status'] ?? '',
                ['pending', 'approved', 'revision'],
                null,
                false
            );
            $userId = self::positiveInt($query['user_id'] ?? '', false);
            $range = self::dateRange($query['date_from'] ?? '', $query['date_to'] ?? '', [
                'strict' => false,
                'swapOnReverse' => true,
            ]);
        }

        return [
            'status' => $status,
            'user_id' => $userId,
            'date_from' => $range['date_from'],
            'date_to' => $range['date_to'],
            'search' => self::search($query['search'] ?? '', 100),
        ];
    }
}
