<?php

namespace App\Service;

use App\Entity\User;
use DateTimeImmutable;
use InvalidArgumentException;

class BodyStatisticsService
{
    public function __construct(
        private readonly StatisticsDataService $dataService,
        private readonly TimeSeriesChartBuilder $chartBuilder
    ) {
    }

    /**
     * Przygotowuje statystyki masy ciała i obwodow.
     */
    public function getStatistics(
        User $user,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException(
                'Nieprawidłowy zakres dat.'
            );
        }

        $statistics = [];

        foreach (StatisticsDataService::MEASUREMENTS as $key => $measurement) {
            $points = $this->dataService->getMeasurementPoints(
                $user,
                $key,
                $from,
                $to
            );

            $count = count($points);

            $first = $points[0] ?? null;
            $latest = $count > 0 ? $points[$count - 1] : null;

            $change = $count > 1
                ? round($latest['value'] - $first['value'], 2)
                : null;

            $statistics[$key] = [
                'label' => $measurement['label'],
                'unit' => $measurement['unit'],
                'points' => $points,
                'chart' => $this->chartBuilder->build($points),
                'count' => $count,
                'first' => $first,
                'latest' => $latest,
                'change' => $change,
                'has_data' => $count > 0,
            ];
        }

        return $statistics;
    }
}
