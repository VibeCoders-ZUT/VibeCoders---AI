<?php

namespace App\Service;

use App\Entity\Goal;

/**
 * Stan realizacji jednego celu: wartość startowa (pierwsza obserwacja), aktualna (ostatnia), docelowa oraz postęp.
 * Brak obserwacji w kategorii oznacza brak danych: wartości pochodzące z obserwacji i procent są wtedy puste (CEL-8).
 */
final readonly class GoalProgress
{
    public const INCREASE = 'increase';
    public const DECREASE = 'decrease';

    public function __construct(
        public Goal $goal,
        public bool $hasData,
        public ?float $start,
        public ?float $current,
        public float $target,
        public ?string $latestDate,
        public ?string $direction,
        public ?int $percent,
        public ?float $remaining,
        public bool $achieved,
        public int $daysLeft,
        public bool $overdue
    ) {
    }
}
