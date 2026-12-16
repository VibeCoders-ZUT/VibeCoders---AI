<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\Workout;
use App\Repository\WorkoutRepository;
use DateTimeImmutable;

class WorkoutHistoryService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly WorkoutRepository $workoutRepository
    ) {
    }

    /**
     * Zwraca stronę historii treningów użytkownika od najnowszego, po 20 na stronę (TRE-7, TRE-10, WYD-5).
     * Numer strony spoza zakresu jest przycinany do pierwszej lub ostatniej strony.
     *
     * @return array{
     *     items: list<array{workout: Workout, exercise_count: int, set_count: int, volume: float}>,
     *     page: int,
     *     pages: int,
     *     total: int,
     *     per_page: int,
     *     first: int,
     *     last: int
     * }
     */
    public function getPage(
        User $user,
        int $requestedPage,
        ?string $search = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $total = $this->workoutRepository->countByUser($user, $search, $from, $to);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $requestedPage), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $workouts = $this->workoutRepository->findPageByUser(
            $user,
            $offset,
            self::PER_PAGE,
            null,
            $search,
            $from,
            $to
        );

        $ids = [];
        foreach ($workouts as $workout) {
            $ids[] = (int) $workout->getId();
        }
        $summaries = $this->workoutRepository->summarizeByIds($ids);

        $emptySummary = ['exercise_count' => 0, 'set_count' => 0, 'volume' => 0.0];
        $items = [];
        foreach ($workouts as $workout) {
            $summary = $summaries[(int) $workout->getId()] ?? $emptySummary;
            $items[] = ['workout' => $workout] + $summary;
        }

        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'per_page' => self::PER_PAGE,
            'first' => $total === 0 ? 0 : $offset + 1,
            'last' => $offset + count($items),
        ];
    }
}
