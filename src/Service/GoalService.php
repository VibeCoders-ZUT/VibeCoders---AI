<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\GoalRepository;
use App\Repository\ObservationRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

class GoalService
{
    public const TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categoryRepository,
        private readonly GoalRepository $goalRepository,
        private readonly ObservationRepository $observationRepository
    ) {
    }

    public function todayDateString(): string
    {
        return $this->today()->format('Y-m-d');
    }

    /**
     * Tworzy cel dla kategorii użytkownika z wartością docelową i terminem (CEL-1, CEL-2).
     */
    public function createGoal(
        User $user,
        string $categoryInput,
        string $targetInput,
        string $deadlineInput
    ): Goal {
        $this->assertKnownUser($user);

        [$category, $target, $deadline] = $this->validateInput($user, $categoryInput, $targetInput, $deadlineInput);

        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline($deadline);
        // Cel, który już jest spełniony przez zapisane obserwacje, od razu trafia do osiągniętych (CEL-6).
        $goal->setAchieved($this->isMet($goal));

        $this->entityManager->persist($goal);
        $this->entityManager->flush();

        return $goal;
    }

    /**
     * Zmienia kategorię, wartość docelową i termin istniejącego celu (CEL-3).
     */
    public function updateGoal(
        Goal $goal,
        User $user,
        string $categoryInput,
        string $targetInput,
        string $deadlineInput
    ): Goal {
        $this->assertOwnership($goal, $user);

        [$category, $target, $deadline] = $this->validateInput($user, $categoryInput, $targetInput, $deadlineInput);

        $goal
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline($deadline);
        // Zmiana wartości docelowej lub kategorii może zmienić to, czy cel jest już spełniony.
        $goal->setAchieved($this->isMet($goal));

        $this->entityManager->flush();

        return $goal;
    }

    /**
     * Usuwa cel. Kategoria i jej obserwacje zostają bez zmian (CEL-3).
     */
    public function deleteGoal(Goal $goal, User $user): void
    {
        $this->assertOwnership($goal, $user);

        $this->entityManager->wrapInTransaction(function () use ($goal): void {
            $this->entityManager->remove($goal);
            $this->entityManager->flush();
        });
    }

    /**
     * Zapis liczby do pola formularza: przecinek dziesiętny, bez spacji tysięcy i bez zbędnych zer (np. 82,5).
     */
    public function formatForInput(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    /**
     * Oznacza jako osiągnięte cele kategorii, których wartość docelowa została już osiągnięta przez zapisane
     * obserwacje (CEL-6). Wywoływane po zapisie obserwacji. Cel raz osiągnięty nie jest tu cofany. Zwraca liczbę
     * celów oznaczonych jako osiągnięte w tym wywołaniu.
     */
    public function evaluateCategory(Category $category): int
    {
        $categoryId = $category->getId();
        if ($categoryId === null) {
            return 0;
        }

        $summary = $this->observationRepository->summarizeByCategoryIds([$categoryId])[$categoryId] ?? null;
        if ($summary === null) {
            return 0;
        }

        $newlyAchieved = 0;
        foreach ($this->goalRepository->findBy(['category' => $category, 'achieved' => false]) as $goal) {
            if ($this->meetsTarget((float) $goal->getTargetValue(), $summary)) {
                $goal->setAchieved(true);
                $newlyAchieved++;
            }
        }

        if ($newlyAchieved > 0) {
            $this->entityManager->flush();
        }

        return $newlyAchieved;
    }

    /**
     * Cele użytkownika z postępem, rozdzielone na aktywne (od najbliższego terminu) i osiągnięte (CEL-7).
     *
     * @return array{active: list<GoalProgress>, achieved: list<GoalProgress>}
     */
    public function listForUser(User $user): array
    {
        $active = [];
        $achieved = [];

        foreach ($this->buildProgress($this->goalRepository->findByUserOrdered($user)) as $progress) {
            if ($progress->achieved) {
                $achieved[] = $progress;
            } else {
                $active[] = $progress;
            }
        }

        return ['active' => $active, 'achieved' => array_reverse($achieved)];
    }

    /**
     * Wylicza aktualną i docelową wartość oraz postęp dla podanych celów (CEL-4, CEL-5, CEL-8).
     * Dane obserwacji pobiera jednym zapytaniem dla wszystkich kategorii.
     *
     * @param list<Goal> $goals
     *
     * @return list<GoalProgress>
     */
    public function buildProgress(array $goals): array
    {
        $categoryIds = [];
        foreach ($goals as $goal) {
            $id = $goal->getCategory()?->getId();
            if ($id !== null) {
                $categoryIds[$id] = $id;
            }
        }

        $summaries = $this->observationRepository->summarizeByCategoryIds(array_values($categoryIds));
        $today = $this->todayDateString();

        $progress = [];
        foreach ($goals as $goal) {
            $progress[] = $this->progressFor($goal, $summaries[$goal->getCategory()?->getId() ?? 0] ?? null, $today);
        }

        return $progress;
    }

    /**
     * @param array{count: int, first: float, latest: float, min: float, max: float, latest_date: string}|null $summary
     */
    private function progressFor(Goal $goal, ?array $summary, string $today): GoalProgress
    {
        $target = (float) $goal->getTargetValue();
        $achieved = (bool) $goal->isAchieved();
        $daysLeft = $this->daysBetween($today, $goal->getDeadline());

        if ($summary === null) {
            $overdue = !$achieved && $daysLeft < 0;

            return new GoalProgress(
                $goal,
                false,
                null,
                null,
                $target,
                null,
                null,
                null,
                null,
                $achieved,
                $daysLeft,
                $overdue
            );
        }

        $start = $summary['first'];
        $current = $summary['latest'];
        $direction = $target >= $start ? GoalProgress::INCREASE : GoalProgress::DECREASE;
        $met = $achieved || $this->meetsTarget($target, $summary);

        // Odległość od startu do celu i dotychczasowe przesunięcie w stronę celu, w jednym kierunku.
        $span = abs($target - $start);
        $moved = $direction === GoalProgress::INCREASE ? $current - $start : $start - $current;
        $percent = $met ? 100 : (int) floor(max(0.0, min(1.0, $span > 0 ? $moved / $span : 1.0)) * 100);
        $remaining = $met
            ? 0.0
            : round(max(0.0, $direction === GoalProgress::INCREASE ? $target - $current : $current - $target), 2);

        return new GoalProgress(
            $goal,
            true,
            $start,
            $current,
            $target,
            $summary['latest_date'],
            $direction,
            $percent,
            $remaining,
            $met,
            $daysLeft,
            !$met && $daysLeft < 0
        );
    }

    /**
     * Cel jest spełniony, gdy któraś obserwacja sięgnęła wartości docelowej w kierunku od pierwszej obserwacji:
     * przy celu powyżej pierwszej wartości liczy się największa, przy celu poniżej najmniejsza.
     *
     * @param array{count: int, first: float, latest: float, min: float, max: float, latest_date: string} $summary
     */
    private function meetsTarget(float $target, array $summary): bool
    {
        return $target >= $summary['first'] ? $summary['max'] >= $target : $summary['min'] <= $target;
    }

    private function isMet(Goal $goal): bool
    {
        $categoryId = $goal->getCategory()?->getId();
        if ($categoryId === null) {
            return false;
        }

        $summary = $this->observationRepository->summarizeByCategoryIds([$categoryId])[$categoryId] ?? null;

        return $summary !== null && $this->meetsTarget((float) $goal->getTargetValue(), $summary);
    }

    /**
     * Liczba dni od dziś do terminu (ujemna po terminie), liczona na samych datach kalendarzowych.
     */
    private function daysBetween(string $todayDate, ?DateTimeImmutable $deadline): int
    {
        if ($deadline === null) {
            return 0;
        }

        $from = new DateTimeImmutable($todayDate . ' UTC');
        $to = new DateTimeImmutable($deadline->format('Y-m-d') . ' UTC');

        return intdiv($to->getTimestamp() - $from->getTimestamp(), 86400);
    }

    /**
     * @return array{0: Category, 1: float, 2: DateTimeImmutable}
     */
    private function validateInput(User $user, string $categoryInput, string $targetInput, string $deadlineInput): array
    {
        $errors = [];

        $category = null;
        $trimmedCategory = trim($categoryInput);
        if ($trimmedCategory === '') {
            $errors['category'] = 'goal.error.category_required';
        } else {
            $category = $this->findOwnedCategory($user, $trimmedCategory);
            if ($category === null) {
                $errors['category'] = 'goal.error.category_invalid';
            }
        }

        $target = null;
        $trimmedTarget = trim($targetInput);
        if ($trimmedTarget === '') {
            $errors['target'] = 'goal.error.target_required';
        } else {
            $target = $this->parseNumber($trimmedTarget);
            if ($target === null) {
                $errors['target'] = 'goal.error.target_invalid';
            }
        }

        $deadline = null;
        $trimmedDeadline = trim($deadlineInput);
        if ($trimmedDeadline === '') {
            $errors['deadline'] = 'goal.error.deadline_required';
        } else {
            $deadline = $this->parseDate($trimmedDeadline);
            if ($deadline === null) {
                $errors['deadline'] = 'goal.error.deadline_invalid';
            } elseif ($deadline < $this->today()) {
                $errors['deadline'] = 'goal.error.deadline_past';
            }
        }

        if ($errors !== []) {
            throw new FormValidationException($errors);
        }

        /** @var Category $category */
        /** @var float $target */
        /** @var DateTimeImmutable $deadline */
        return [$category, round($target, 2), $deadline];
    }

    /**
     * Zwraca kategorię tylko wtedy, gdy należy do użytkownika. Cudzą kategorię traktuje jak nieistniejącą,
     * żeby nie ujawniać, że o takim identyfikatorze istnieje cudzy rekord.
     */
    private function findOwnedCategory(User $user, string $input): ?Category
    {
        if (!ctype_digit($input)) {
            return null;
        }

        $category = $this->categoryRepository->find((int) $input);
        if (!$category instanceof Category || $category->getUser()?->getId() !== $user->getId()) {
            return null;
        }

        return $category;
    }

    private function parseNumber(string $input): ?float
    {
        $normalized = str_replace([' ', ','], ['', '.'], $input);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $normalized)) {
            return null;
        }

        $number = (float) $normalized;

        return is_finite($number) && abs($number) < 1_000_000_000 ? $number : null;
    }

    private function parseDate(string $input): ?DateTimeImmutable
    {
        $timezone = new DateTimeZone(self::TIMEZONE);

        foreach (['Y-m-d', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $input, $timezone);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $date instanceof DateTimeImmutable
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $input
            ) {
                return $date;
            }
        }

        return null;
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone(self::TIMEZONE));
    }

    private function assertKnownUser(User $user): void
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }
    }

    private function assertOwnership(Goal $goal, User $user): void
    {
        $this->assertKnownUser($user);

        if ($goal->getCategory()?->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('goal.error.access_denied');
        }
    }
}
