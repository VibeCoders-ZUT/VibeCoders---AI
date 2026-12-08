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
        private readonly ValidatorInterface $validator
    ) {
    }

    public function todayDateString(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    public function createWorkout(User $user, string $name, string $dateInput): Workout
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        [$trimmedName, $parsedDate] = $this->validateWorkoutDetails($name, $dateInput);

        $workout = new Workout();
        $workout->setUser($user);
        $workout->setName($trimmedName);
        $workout->setDate($parsedDate);

        $violations = $this->validator->validate($workout);
        if (count($violations) > 0) {
            throw new \RuntimeException((string) $violations[0]->getMessage());
        }

        $this->entityManager->persist($workout);
        $this->entityManager->flush();

        return $workout;
    }

    public function updateWorkout(Workout $workout, User $user, string $name, string $dateInput): Workout
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        if ($workout->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('workout.error.access_denied');
        }

        [$trimmedName, $parsedDate] = $this->validateWorkoutDetails($name, $dateInput);

        $workout->setName($trimmedName);
        $workout->setDate($parsedDate);

        $violations = $this->validator->validate($workout);
        if (count($violations) > 0) {
            throw new \RuntimeException((string) $violations[0]->getMessage());
        }

        $this->entityManager->flush();

        return $workout;
    }

    /**
     * @return array{0: string, 1: DateTimeImmutable}
     */
    public function validateWorkoutDetails(string $name, string $dateInput): array
    {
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

        if ($fieldErrors !== []) {
            throw new WorkoutValidationException($fieldErrors, $summaryItems);
        }

        /** @var DateTimeImmutable $parsedDate */
        return [$trimmedName, $parsedDate];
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
}
