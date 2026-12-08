<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\Workout;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutService
{
    public const TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly WorkoutExerciseService $workoutExerciseService
    ) {
    }

    public function todayDateString(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /**
     * Tworzy trening wraz z ćwiczeniami i seriami w jednej transakcji SQLite (NZW-1, DAN-4, DAN-7).
     *
     * @param array<int|string, mixed> $exercisesInput
     */
    public function createWorkout(
        User $user,
        string $name,
        string $dateInput,
        array $exercisesInput = []
    ): Workout {
        $workout = new Workout();
        $workout->setUser($user);

        return $this->saveWorkout($workout, $user, $name, $dateInput, $exercisesInput, true);
    }

    /**
     * Aktualizuje trening oraz jego ćwiczenia i serie w jednej transakcji SQLite (NZW-1, DAN-4, DAN-7).
     *
     * @param array<int|string, mixed> $exercisesInput
     */
    public function updateWorkout(
        Workout $workout,
        User $user,
        string $name,
        string $dateInput,
        array $exercisesInput = []
    ): Workout {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        if ($workout->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('workout.error.access_denied');
        }

        return $this->saveWorkout($workout, $user, $name, $dateInput, $exercisesInput, false);
    }

    /**
     * Waliduje wszystkie dane treningu, ćwiczeń i serii bez zapisu do bazy.
     *
     * @param array<int|string, mixed> $exercisesInput
     */
    public function validateSubmission(
        User $user,
        string $name,
        string $dateInput,
        array $exercisesInput = []
    ): void {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        $this->collectAndValidate($user, $name, $dateInput, $exercisesInput);
    }

    public function parseDate(string $input): ?DateTimeImmutable
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $timezone = new DateTimeZone(self::TIMEZONE);

        foreach (['Y-m-d', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $trimmed, $timezone);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $date instanceof DateTimeImmutable
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $trimmed
            ) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Usuwa trening razem z jego ćwiczeniami i seriami w jednej transakcji (TRE-6, DAN-4, DAN-7).
     */
    public function deleteWorkout(Workout $workout): void
    {
        $this->entityManager->wrapInTransaction(function () use ($workout): void {
            $this->entityManager->remove($workout);
            $this->entityManager->flush();
        });
    }

    /**
     * @param array<int|string, mixed> $exercisesInput
     */
    private function saveWorkout(
        Workout $workout,
        User $user,
        string $name,
        string $dateInput,
        array $exercisesInput,
        bool $isNew
    ): Workout {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        [$trimmedName, $parsedDate, $validatedExercises] = $this->collectAndValidate(
            $user,
            $name,
            $dateInput,
            $exercisesInput
        );

        return $this->entityManager->wrapInTransaction(
            function () use ($workout, $user, $trimmedName, $parsedDate, $validatedExercises, $isNew): Workout {
                $workout->setName($trimmedName);
                $workout->setDate($parsedDate);
                $workout->setUser($user);

                if (!$isNew) {
                    foreach ($workout->getWorkoutExercises()->toArray() as $existingExercise) {
                        $workout->removeWorkoutExercise($existingExercise);
                    }
                    $this->entityManager->flush();
                }

                $this->workoutExerciseService->attachValidatedExercises($workout, $validatedExercises);

                $violations = $this->validator->validate($workout);
                if (count($violations) > 0) {
                    throw new \RuntimeException((string) $violations[0]->getMessage());
                }

                if ($isNew) {
                    $this->entityManager->persist($workout);
                }

                $this->entityManager->flush();

                return $workout;
            }
        );
    }

    /**
     * @param array<int|string, mixed> $exercisesInput
     *
     * @return array{
     *     0: string,
     *     1: DateTimeImmutable,
     *     2: list<array{
     *         exercise: \App\Entity\Exercise,
     *         sets: list<array{set_number: int, repetitions: int, weight: float}>
     *     }>
     * }
     */
    private function collectAndValidate(
        User $user,
        string $name,
        string $dateInput,
        array $exercisesInput
    ): array {
        $fieldErrors = [];
        $summaryItems = [];

        $trimmedName = trim($name);
        if ($trimmedName === '') {
            $fieldErrors['name'] = 'workout.error.name_required';
            $summaryItems[] = [
                'target' => 'workout-name',
                'label_key' => 'workout.field.name',
                'label_params' => [],
                'message_key' => 'workout.summary.field_required',
            ];
        } elseif (mb_strlen($trimmedName) > 255) {
            $fieldErrors['name'] = 'workout.error.name_too_long';
            $summaryItems[] = [
                'target' => 'workout-name',
                'label_key' => 'workout.field.name',
                'label_params' => [],
                'message_key' => 'workout.error.name_too_long',
            ];
        }

        $parsedDate = $this->parseDate($dateInput);
        if ($parsedDate === null) {
            $dateErrorKey = trim($dateInput) === ''
                ? 'workout.error.date_required'
                : 'workout.error.date_invalid';
            $fieldErrors['date'] = $dateErrorKey;
            $summaryItems[] = [
                'target' => 'workout-date',
                'label_key' => 'workout.field.date',
                'label_params' => [],
                'message_key' => trim($dateInput) === ''
                    ? 'workout.summary.field_required'
                    : 'workout.error.date_invalid',
            ];
        }

        $validatedExercises = $this->workoutExerciseService->validateExercises(
            $user,
            $exercisesInput,
            $fieldErrors,
            $summaryItems
        );

        if ($fieldErrors !== []) {
            throw new WorkoutValidationException($fieldErrors, $summaryItems);
        }

        /** @var DateTimeImmutable $parsedDate */
        return [$trimmedName, $parsedDate, $validatedExercises];
    }
}
