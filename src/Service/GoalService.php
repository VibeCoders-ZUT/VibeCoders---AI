<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\User;
use App\Repository\CategoryRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

class GoalService
{
    public const TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categoryRepository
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
