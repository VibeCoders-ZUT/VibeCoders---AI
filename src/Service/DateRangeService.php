<?php

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class DateRangeService
{
    /**
     * @return array{from: ?DateTimeImmutable, to: ?DateTimeImmutable}
     */
    public function parse(string $from, string $to): array
    {
        $start = $this->parseDate($from);
        $end = $this->parseDate($to);

        if ($start !== null && $end !== null && $start > $end) {
            throw new InvalidArgumentException(
                'Data początkowa nie może być późniejsza niż końcowa.'
            );
        }

        return [
            'from' => $start,
            'to' => $end,
        ];
    }

    private function parseDate(string $input): ?DateTimeImmutable
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $input,
            new DateTimeZone('Europe/Warsaw')
        );

        if ($date === false || $date->format('Y-m-d') !== $input) {
            throw new InvalidArgumentException(
                'Podano nieprawidłową datę.'
            );
        }

        return $date;
    }
}
