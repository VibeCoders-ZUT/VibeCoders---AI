<?php

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;

class DateRangeService
{
    /**
     * @return array{from: ?DateTimeImmutable, to: ?DateTimeImmutable}
     */
    public function parse(string $from, string $to): array
    {
        $start = $this->parseDate($from, 'from');
        $end = $this->parseDate($to, 'to');

        if ($start !== null && $end !== null && $start > $end) {
            throw new FormValidationException(['to' => 'Data początkowa nie może być późniejsza niż końcowa.']);
        }

        return [
            'from' => $start,
            'to' => $end,
        ];
    }

    private function parseDate(string $input, string $field): ?DateTimeImmutable
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $input)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $input, new DateTimeZone('Europe/Warsaw'))
            : false;

        if ($date === false || $date->format('Y-m-d') !== $input) {
            throw new FormValidationException([$field => 'Podano nieprawidłową datę.']);
        }

        return $date;
    }
}
