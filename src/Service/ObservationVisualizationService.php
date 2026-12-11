<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use App\Repository\ObservationRepository;
use DateTimeImmutable;
use InvalidArgumentException;

class ObservationVisualizationService
{
    public function __construct(
        private readonly ObservationRepository $observationRepository,
        private readonly ObservationService $observationService,
        private readonly TimeSeriesChartBuilder $chartBuilder
    ) {
    }

    public function getVisualization(
        User $user,
        Category $category,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        array $selectedIds = []
    ): array {
        // Sprawdzenie właściciela kategorii.
        if (
            $user->getId() === null
            || $category->getUser()?->getId() !== $user->getId()
        ) {
            throw new InvalidArgumentException(
                'Brak dostępu do kategorii.'
            );
        }

        // Sprawdzenie poprawności zakresu dat.
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException(
                'Nieprawidłowy zakres dat.'
            );
        }

        // Pobranie obserwacji z wybranego okresu.
        $observations = $this->observationRepository
            ->findChronologicalByCategory(
                $category,
                $from,
                $to
            );
// Dostępne rekordy po zastosowaniu zakresu dat.
        $availableObservations = $observations;

// Ograniczenie wyników do wybranych obserwacji.
        if ($selectedIds !== []) {
            $observations = array_values(array_filter(
                $observations,
                static fn (Observation $observation): bool =>
                in_array($observation->getId(), $selectedIds, true)
            ));
        }
        // Przygotowanie punktów wykresu.
        $points = $this->buildPoints($observations);

        return [
            'rows' => $this->observationService
                ->buildRowsWithDeltas($observations),
            'points' => $points,
            'chart' => $this->chartBuilder->build($points),
            'total' => count($observations),
            'has_data' => $points !== [],
        'available_observations' => $availableObservations,
        ];
    }

    /**
     * @param list<Observation> $observations
     * @return list<array{date: string, value: float}>
     */
    public function buildPoints(array $observations): array
    {
        $points = [];

        foreach ($observations as $observation) {
            $date = $observation->getDate();
            $value = $observation->getValue();

            if ($date === null || $value === null) {
                continue;
            }

            $points[] = [
                'date' => $date->format('Y-m-d'),
                'value' => $value,
            ];
        }

        usort(
            $points,
            static fn (array $a, array $b): int =>
                $a['date'] <=> $b['date']
        );

        return $points;
    }
}
