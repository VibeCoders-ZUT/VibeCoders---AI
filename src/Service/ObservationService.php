<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ObservationService
{
    public const TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly GoalService $goalService
    ) {
    }

    public function todayDateString(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    public function createObservation(
        Category $category,
        User $user,
        string $dateInput,
        string $valueInput
    ): Observation {
        $this->assertCategoryOwnership($category, $user);

        [$date, $value] = $this->validateInput($dateInput, $valueInput);

        $observation = (new Observation())
            ->setCategory($category)
            ->setDate($date)
            ->setValue($value);

        $this->assertEntityValid($observation);

        $this->entityManager->persist($observation);
        $this->entityManager->flush();
        // Zapisana obserwacja może spełniać wartość docelową celu kategorii (CEL-6).
        $this->goalService->evaluateCategory($category);

        return $observation;
    }

    public function updateObservation(
        Observation $observation,
        User $user,
        string $dateInput,
        string $valueInput
    ): Observation {
        $category = $observation->getCategory();
        if ($category === null) {
            throw new \InvalidArgumentException('observation.error.access_denied');
        }

        $this->assertCategoryOwnership($category, $user);

        [$date, $value] = $this->validateInput($dateInput, $valueInput);

        $observation
            ->setDate($date)
            ->setValue($value);

        $this->assertEntityValid($observation);

        $this->entityManager->flush();
        $this->goalService->evaluateCategory($category);

        return $observation;
    }

    public function deleteObservation(Observation $observation, User $user): void
    {
        $category = $observation->getCategory();
        if ($category === null) {
            throw new \InvalidArgumentException('observation.error.access_denied');
        }

        $this->assertCategoryOwnership($category, $user);

        $this->entityManager->wrapInTransaction(function () use ($observation): void {
            $this->entityManager->remove($observation);
            $this->entityManager->flush();
        });
    }

    /**
     * Wylicza neutralną zmianę wartości względem poprzedniego chronologicznie wpisu (lista DESC).
     *
     * @param list<Observation> $observationsDesc
     *
     * @return list<array{observation: Observation, delta: ?float}>
     */
    public function buildRowsWithDeltas(array $observationsDesc): array
    {
        $rows = [];
        $count = count($observationsDesc);

        for ($i = 0; $i < $count; $i++) {
            $current = $observationsDesc[$i];
            $previous = $observationsDesc[$i + 1] ?? null;

            $delta = null;
            if (
                $previous !== null
                && $current->getValue() !== null
                && $previous->getValue() !== null
            ) {
                $delta = round($current->getValue() - $previous->getValue(), 2);
                if ($delta == 0.0) {
                    $delta = 0.0;
                }
            }

            $rows[] = [
                'observation' => $current,
                'delta' => $delta,
            ];
        }

        return $rows;
    }

    public function formatDecimal(float $value): string
    {
        $formatted = number_format($value, 2, ',', '');
        $formatted = rtrim($formatted, '0');

        return rtrim($formatted, ',');
    }

    /**
     * @return array{0: DateTimeImmutable, 1: float}
     */
    private function validateInput(string $dateInput, string $valueInput): array
    {
        $errors = [];

        $trimmedDate = trim($dateInput);
        $date = $this->parseDate($trimmedDate);
        if ($date === null) {
            $errors['date'] = $trimmedDate === ''
                ? 'observation.error.date_required'
                : 'observation.error.date_invalid';
        }

        $trimmedValue = trim($valueInput);
        $value = null;
        if ($trimmedValue === '') {
            $errors['value'] = 'observation.error.value_required';
        } else {
            $value = $this->parseNumber($trimmedValue);
            if ($value === null) {
                $errors['value'] = 'observation.error.value_invalid';
            }
        }

        if ($errors !== []) {
            throw new FormValidationException($errors);
        }

        /** @var DateTimeImmutable $date */
        /** @var float $value */
        return [$date, round($value, 2)];
    }

    private function parseDate(string $input): ?DateTimeImmutable
    {
        if ($input === '') {
            return null;
        }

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

    private function parseNumber(string $input): ?float
    {
        $normalized = str_replace([' ', ','], ['', '.'], $input);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $normalized)) {
            return null;
        }

        return (float) $normalized;
    }

    private function assertCategoryOwnership(Category $category, User $user): void
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        if ($category->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('observation.error.access_denied');
        }
    }

    private function assertEntityValid(Observation $observation): void
    {
        $violations = $this->validator->validate($observation);
        if (count($violations) > 0) {
            throw new \RuntimeException((string) $violations[0]->getMessage());
        }
    }
}
