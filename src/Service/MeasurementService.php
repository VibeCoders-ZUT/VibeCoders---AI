<?php

namespace App\Service;

use App\Entity\Measurement;
use App\Entity\User;
use App\Repository\MeasurementRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class MeasurementService
{
    public const TIMEZONE = 'Europe/Warsaw';
    public const MIN_TYPICAL_WEIGHT = 30.0;
    public const MAX_TYPICAL_WEIGHT = 250.0;
    public const MAX_TYPICAL_WEIGHT_DELTA = 5.0;

    /** @var list<string> */
    public const VALUE_FIELDS = ['weight', 'arm', 'chest', 'waist', 'thigh'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MeasurementRepository $measurementRepository,
        private readonly ValidatorInterface $validator
    ) {
    }

    public function todayDateString(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $rawInput
     *
     * @return array{
     *     date: DateTimeImmutable,
     *     weight: ?float,
     *     arm: ?float,
     *     chest: ?float,
     *     waist: ?float,
     *     thigh: ?float
     * }
     */
    public function validateInput(array $rawInput): array
    {
        $errors = [];

        $rawDate = trim((string) ($rawInput['date'] ?? ''));
        $parsedDate = $this->parseDate($rawDate);
        if ($parsedDate === null) {
            $errors['date'] = $rawDate === ''
                ? 'measurement.error.date_required'
                : 'measurement.error.date_invalid';
        }

        $parsedValues = [];
        $hasAnyProvided = false;

        foreach (self::VALUE_FIELDS as $field) {
            $raw = trim((string) ($rawInput[$field] ?? ''));
            if ($raw === '') {
                $parsedValues[$field] = null;
                continue;
            }

            $hasAnyProvided = true;
            $parsed = $this->parsePositiveNumber($raw);
            if ($parsed['error'] !== null) {
                $errors[$field] = $parsed['error'];
                $parsedValues[$field] = null;
            } else {
                $parsedValues[$field] = $parsed['value'];
            }
        }

        if (!$hasAnyProvided) {
            $errors['values'] = 'measurement.error.at_least_one_value';
        }

        if ($errors !== []) {
            throw new FormValidationException($errors);
        }

        /** @var DateTimeImmutable $parsedDate */
        return [
            'date' => $parsedDate,
            'weight' => $parsedValues['weight'],
            'arm' => $parsedValues['arm'],
            'chest' => $parsedValues['chest'],
            'waist' => $parsedValues['waist'],
            'thigh' => $parsedValues['thigh'],
        ];
    }

    /**
     * Wykrywa nietypową masę ciała (<30 kg lub >250 kg) oraz zmianę >5 kg względem
     * poprzedniego pomiaru bez blokowania zapisu (POM-10, BUŻ-2, BUŻ-3).
     *
     * @return list<array{
     *     type: 'weight_low'|'weight_high'|'weight_delta_up'|'weight_delta_down',
     *     message_key: string,
     *     params: array<string, string>
     * }>
     */
    public function detectWeightWarnings(
        User $user,
        DateTimeImmutable $date,
        ?float $weight,
        ?int $excludeId = null
    ): array {
        if ($weight === null) {
            return [];
        }

        $warnings = [];

        if ($weight < self::MIN_TYPICAL_WEIGHT) {
            $warnings[] = [
                'type' => 'weight_low',
                'message_key' => 'measurement.warning.weight_low',
                'params' => [
                    '%value%' => $this->formatDecimal($weight),
                ],
            ];
        } elseif ($weight > self::MAX_TYPICAL_WEIGHT) {
            $warnings[] = [
                'type' => 'weight_high',
                'message_key' => 'measurement.warning.weight_high',
                'params' => [
                    '%value%' => $this->formatDecimal($weight),
                ],
            ];
        }

        $previous = $this->measurementRepository->findPreviousWeightMeasurement($user, $date, $excludeId);
        if ($previous !== null && $previous->getWeight() !== null) {
            $previousWeight = $previous->getWeight();
            $delta = round($weight - $previousWeight, 2);
            $absDelta = abs($delta);

            if ($absDelta > self::MAX_TYPICAL_WEIGHT_DELTA) {
                $warnings[] = [
                    'type' => $delta > 0 ? 'weight_delta_up' : 'weight_delta_down',
                    'message_key' => $delta > 0
                        ? 'measurement.warning.weight_delta_up'
                        : 'measurement.warning.weight_delta_down',
                    'params' => [
                        '%delta%' => $this->formatDecimal($absDelta),
                        '%previous%' => $this->formatDecimal($previousWeight),
                        '%previous_date%' => $previous->getDate()?->format('d.m.Y') ?? '',
                    ],
                ];
            }
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $rawInput
     */
    public function createMeasurement(User $user, array $rawInput): Measurement
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        $validated = $this->validateInput($rawInput);

        $measurement = (new Measurement())
            ->setUser($user)
            ->setDate($validated['date'])
            ->setWeight($validated['weight'])
            ->setArm($validated['arm'])
            ->setChest($validated['chest'])
            ->setWaist($validated['waist'])
            ->setThigh($validated['thigh']);

        $this->assertEntityValid($measurement);

        $this->entityManager->persist($measurement);
        $this->entityManager->flush();

        return $measurement;
    }

    /**
     * @param array<string, mixed> $rawInput
     */
    public function updateMeasurement(Measurement $measurement, User $user, array $rawInput): Measurement
    {
        $this->assertOwnership($measurement, $user);

        $validated = $this->validateInput($rawInput);

        $measurement
            ->setDate($validated['date'])
            ->setWeight($validated['weight'])
            ->setArm($validated['arm'])
            ->setChest($validated['chest'])
            ->setWaist($validated['waist'])
            ->setThigh($validated['thigh']);

        $this->assertEntityValid($measurement);

        $this->entityManager->flush();

        return $measurement;
    }

    public function deleteMeasurement(Measurement $measurement, User $user): void
    {
        $this->assertOwnership($measurement, $user);

        $this->entityManager->wrapInTransaction(function () use ($measurement): void {
            $this->entityManager->remove($measurement);
            $this->entityManager->flush();
        });
    }

    /**
     * @return array<string, string>
     */
    public function extractFormValues(Measurement $measurement): array
    {
        return [
            'date' => $measurement->getDate()?->format('Y-m-d') ?? $this->todayDateString(),
            'weight' => $this->formatDecimal($measurement->getWeight()),
            'arm' => $this->formatDecimal($measurement->getArm()),
            'chest' => $this->formatDecimal($measurement->getChest()),
            'waist' => $this->formatDecimal($measurement->getWaist()),
            'thigh' => $this->formatDecimal($measurement->getThigh()),
        ];
    }

    /**
     * @param array<string, mixed> $rawInput
     *
     * @return array<string, string>
     */
    public function normalizeFormValues(array $rawInput, ?string $defaultDate = null): array
    {
        $values = [
            'date' => trim((string) ($rawInput['date'] ?? ($defaultDate ?? $this->todayDateString()))),
        ];

        foreach (self::VALUE_FIELDS as $field) {
            $values[$field] = trim((string) ($rawInput[$field] ?? ''));
        }

        return $values;
    }

    public function formatDecimal(?float $value): string
    {
        if ($value === null) {
            return '';
        }

        $formatted = number_format($value, 2, ',', '');
        $formatted = rtrim($formatted, '0');

        return rtrim($formatted, ',');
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
     * @return array{value: ?float, error: ?string}
     */
    private function parsePositiveNumber(string $raw): array
    {
        $normalized = str_replace([' ', ','], ['', '.'], $raw);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $normalized)) {
            return ['value' => null, 'error' => 'measurement.error.invalid_number'];
        }

        $number = (float) $normalized;
        if ($number < 0) {
            return ['value' => null, 'error' => 'measurement.error.negative'];
        }

        if ($number <= 0.0) {
            return ['value' => null, 'error' => 'measurement.error.must_be_positive'];
        }

        return ['value' => round($number, 2), 'error' => null];
    }

    private function assertOwnership(Measurement $measurement, User $user): void
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        if ($measurement->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('measurement.error.access_denied');
        }
    }

    private function assertEntityValid(Measurement $measurement): void
    {
        $violations = $this->validator->validate($measurement);
        if (count($violations) > 0) {
            throw new \RuntimeException((string) $violations[0]->getMessage());
        }
    }
}
