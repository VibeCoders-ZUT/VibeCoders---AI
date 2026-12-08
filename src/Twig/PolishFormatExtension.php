<?php

namespace App\Twig;

use DateTimeInterface;
use IntlDateFormatter;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class PolishFormatExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('pl_number', $this->formatNumber(...)),
            new TwigFilter('pl_weekday', $this->formatWeekday(...)),
        ];
    }

    /**
     * Liczba z przecinkiem dziesiętnym i spacją co trzy cyfry, bez zbędnych zer (LOK-5): 82,5 oraz 1 802.
     */
    public function formatNumber(int|float|string|null $value, int $maxDecimals = 2): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $formatted = number_format((float) $value, $maxDecimals, ',', "\u{00A0}");
        if (str_contains($formatted, ',')) {
            $formatted = rtrim(rtrim($formatted, '0'), ',');
        }

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * Nazwa dnia tygodnia po polsku, np. „czwartek”.
     */
    public function formatWeekday(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        $formatter = new IntlDateFormatter(
            'pl_PL',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $date->getTimezone(),
            IntlDateFormatter::GREGORIAN,
            'EEEE'
        );

        return (string) $formatter->format($date);
    }
}
