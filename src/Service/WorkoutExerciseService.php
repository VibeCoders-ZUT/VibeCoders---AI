<?php

namespace App\Service;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Repository\ExerciseRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutExerciseService
{
    public const UNUSUAL_WEIGHT_THRESHOLD = 300.0;
    public const UNUSUAL_REPS_THRESHOLD = 50;

    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly ValidatorInterface $validator
    ) {
    }

    /**
     * Waliduje strukturę ćwiczeń i serii, dopisując błędy do przekazanych tablic.
     *
     * @param array<int|string, mixed> $exercisesInput
     * @param array<string, string> $fieldErrors
     * @param list<array{
     *     target: string,
     *     label_key: string,
     *     label_params: array<string, mixed>,
     *     message_key: string
     * }> $summaryItems
     *
     * @return list<array{
     *     exercise: Exercise,
     *     sets: list<array{set_number: int, repetitions: int, weight: float}>
     * }>
     */
    public function validateExercises(
        User $user,
        array $exercisesInput,
        array &$fieldErrors,
        array &$summaryItems
    ): array {
        $accessibleExercises = $this->indexAccessibleExercises($user);
        $validatedExercises = [];

        foreach (array_values($exercisesInput) as $exerciseIndex => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $exerciseId = isset($entry['exercise_id']) ? (int) $entry['exercise_id'] : 0;
            $exercise = $accessibleExercises[$exerciseId] ?? null;

            if ($exercise === null) {
                $fieldErrors["exercises.$exerciseIndex.exercise_id"] = 'workout.error.exercise_invalid';
                $summaryItems[] = [
                    'target' => "workout-exercise-$exerciseIndex",
                    'label_key' => 'workout.summary.exercise_item',
                    'label_params' => ['%number%' => $exerciseIndex + 1],
                    'message_key' => 'workout.error.exercise_invalid',
                ];
                continue;
            }

            $rawSets = isset($entry['sets']) && is_array($entry['sets'])
                ? array_values($entry['sets'])
                : [];

            if ($rawSets === []) {
                $fieldErrors["exercises.$exerciseIndex.sets"] = 'workout.error.sets_required';
                $summaryItems[] = [
                    'target' => "workout-exercise-$exerciseIndex",
                    'label_key' => 'workout.summary.exercise_named',
                    'label_params' => ['%exercise%' => (string) $exercise->getName()],
                    'message_key' => 'workout.error.sets_required',
                ];
                continue;
            }

            $validatedSets = [];

            foreach ($rawSets as $setIndex => $rawSet) {
                if (!is_array($rawSet)) {
                    $rawSet = [];
                }

                $setNumber = $setIndex + 1;
                $rawReps = trim((string) ($rawSet['repetitions'] ?? ''));
                $rawWeight = trim((string) ($rawSet['weight'] ?? ''));

                $reps = $this->validateSetRepetitions(
                    $rawReps,
                    $exerciseIndex,
                    $setIndex,
                    $setNumber,
                    (string) $exercise->getName(),
                    $fieldErrors,
                    $summaryItems
                );

                $weight = $this->validateSetWeight(
                    $rawWeight,
                    $exerciseIndex,
                    $setIndex,
                    $setNumber,
                    (string) $exercise->getName(),
                    $fieldErrors,
                    $summaryItems
                );

                if ($reps !== null && $weight !== null) {
                    $validatedSets[] = [
                        'set_number' => $setNumber,
                        'repetitions' => $reps,
                        'weight' => round($weight, 2),
                    ];
                }
            }

            $validatedExercises[] = [
                'exercise' => $exercise,
                'sets' => $validatedSets,
            ];
        }

        return $validatedExercises;
    }

    /**
     * Przypisuje zwalidowane ćwiczenia i serie do encji treningu (wywoływane wewnątrz transakcji).
     *
     * @param list<array{
     *     exercise: Exercise,
     *     sets: list<array{set_number: int, repetitions: int, weight: float}>
     * }> $validatedExercises
     */
    public function attachValidatedExercises(Workout $workout, array $validatedExercises): void
    {
        foreach ($validatedExercises as $item) {
            $workoutExercise = new WorkoutExercise();
            $workoutExercise->setExercise($item['exercise']);
            $workout->addWorkoutExercise($workoutExercise);

            foreach ($item['sets'] as $setData) {
                $set = new ExerciseSet();
                $set->setSetNumber($setData['set_number']);
                $set->setRepetitions($setData['repetitions']);
                $set->setWeight($setData['weight']);
                $workoutExercise->addExerciseSet($set);

                $violations = $this->validator->validate($set);
                if (count($violations) > 0) {
                    throw new \RuntimeException((string) $violations[0]->getMessage());
                }
            }
        }
    }

    public function formatWeight(float $weight): string
    {
        $formatted = number_format($weight, 2, ',', '');
        $formatted = rtrim($formatted, '0');

        return rtrim($formatted, ',');
    }

    /**
     * @return list<array{
     *     exercise_id: int,
     *     exercise_name: string,
     *     muscle_group: ?string,
     *     sets: list<array{repetitions: string, weight: string}>
     * }>
     */
    public function extractFormExercises(Workout $workout): array
    {
        $result = [];

        foreach ($workout->getWorkoutExercises() as $workoutExercise) {
            $exercise = $workoutExercise->getExercise();
            if ($exercise === null || $exercise->getId() === null) {
                continue;
            }

            $sets = [];
            foreach ($workoutExercise->getExerciseSets() as $set) {
                $sets[] = [
                    'repetitions' => (string) ($set->getRepetitions() ?? 0),
                    'weight' => $this->formatWeight($set->getWeight() ?? 0.0),
                ];
            }

            $result[] = [
                'exercise_id' => $exercise->getId(),
                'exercise_name' => (string) $exercise->getName(),
                'muscle_group' => $exercise->getMuscleGroup(),
                'sets' => $sets,
            ];
        }

        return $result;
    }

    /**
     * @param array<int|string, mixed> $rawExercises
     *
     * @return list<array{
     *     exercise_id: int,
     *     exercise_name: string,
     *     muscle_group: ?string,
     *     sets: list<array{repetitions: string, weight: string}>
     * }>
     */
    public function normalizeSubmittedExercises(array $rawExercises, User $user): array
    {
        $catalog = $this->indexAccessibleExercises($user);
        $normalized = [];

        foreach (array_values($rawExercises) as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $exerciseId = isset($entry['exercise_id']) ? (int) $entry['exercise_id'] : 0;
            $exercise = $catalog[$exerciseId] ?? null;

            $sets = [];
            $rawSets = isset($entry['sets']) && is_array($entry['sets']) ? array_values($entry['sets']) : [];

            foreach ($rawSets as $rawSet) {
                if (!is_array($rawSet)) {
                    continue;
                }

                $sets[] = [
                    'repetitions' => trim((string) ($rawSet['repetitions'] ?? '')),
                    'weight' => trim((string) ($rawSet['weight'] ?? '')),
                ];
            }

            $normalized[] = [
                'exercise_id' => $exerciseId,
                'exercise_name' => $exercise?->getName() ?? '',
                'muscle_group' => $exercise?->getMuscleGroup(),
                'sets' => $sets,
            ];
        }

        return $normalized;
    }

    public function parseWeight(string $raw): ?float
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $normalized = str_replace([' ', ','], ['', '.'], $trimmed);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $normalized)) {
            return null;
        }

        return (float) $normalized;
    }

    public function parseRepetitions(string $raw): ?int
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || !preg_match('/^-?\d+$/', $trimmed)) {
            return null;
        }

        return (int) $trimmed;
    }

    /**
     * Wykrywa nietypowe wartości (>300 kg lub >50 powtórzeń), które wymagają
     * potwierdzenia bez blokowania zapisu (ĆW-10, BUŻ-2).
     *
     * @param array<int|string, mixed> $exercisesInput
     *
     * @return array<string, array{
     *     type: 'weight'|'repetitions',
     *     value: string,
     *     suggested: ?string
     * }>
     */
    public function detectUnusualValues(array $exercisesInput): array
    {
        $warnings = [];

        foreach (array_values($exercisesInput) as $exerciseIndex => $entry) {
            if (!is_array($entry) || !isset($entry['sets']) || !is_array($entry['sets'])) {
                continue;
            }

            foreach (array_values($entry['sets']) as $setIndex => $rawSet) {
                if (!is_array($rawSet)) {
                    continue;
                }

                $reps = $this->parseRepetitions((string) ($rawSet['repetitions'] ?? ''));
                if ($reps !== null && $reps > self::UNUSUAL_REPS_THRESHOLD) {
                    $warnings["exercises.$exerciseIndex.sets.$setIndex.repetitions"] = [
                        'type' => 'repetitions',
                        'value' => (string) $reps,
                        'suggested' => null,
                    ];
                }

                $weight = $this->parseWeight((string) ($rawSet['weight'] ?? ''));
                if ($weight !== null && $weight > self::UNUSUAL_WEIGHT_THRESHOLD) {
                    $warnings["exercises.$exerciseIndex.sets.$setIndex.weight"] = [
                        'type' => 'weight',
                        'value' => $this->formatWeight($weight),
                        'suggested' => number_format($weight / 10, 1, ',', ''),
                    ];
                }
            }
        }

        return $warnings;
    }

    /**
     * @param array<string, string> $fieldErrors
     * @param list<array{
     *     target: string,
     *     label_key: string,
     *     label_params: array<string, mixed>,
     *     message_key: string
     * }> $summaryItems
     */
    private function validateSetRepetitions(
        string $rawReps,
        int $exerciseIndex,
        int $setIndex,
        int $setNumber,
        string $exerciseName,
        array &$fieldErrors,
        array &$summaryItems
    ): ?int {
        $fieldKey = "exercises.$exerciseIndex.sets.$setIndex.repetitions";
        $target = "exercise-$exerciseIndex-set-$setIndex-repetitions";

        if ($rawReps === '') {
            $fieldErrors[$fieldKey] = 'workout.error.reps_required';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.summary.reps_missing',
            ];

            return null;
        }

        $reps = $this->parseRepetitions($rawReps);
        if ($reps === null) {
            $fieldErrors[$fieldKey] = 'workout.error.reps_invalid';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.error.reps_invalid',
            ];

            return null;
        }

        if ($reps < 0) {
            $fieldErrors[$fieldKey] = 'workout.error.reps_negative';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.summary.reps_negative',
            ];

            return null;
        }

        return $reps;
    }

    /**
     * @param array<string, string> $fieldErrors
     * @param list<array{
     *     target: string,
     *     label_key: string,
     *     label_params: array<string, mixed>,
     *     message_key: string
     * }> $summaryItems
     */
    private function validateSetWeight(
        string $rawWeight,
        int $exerciseIndex,
        int $setIndex,
        int $setNumber,
        string $exerciseName,
        array &$fieldErrors,
        array &$summaryItems
    ): ?float {
        $fieldKey = "exercises.$exerciseIndex.sets.$setIndex.weight";
        $target = "exercise-$exerciseIndex-set-$setIndex-weight";

        if ($rawWeight === '') {
            $fieldErrors[$fieldKey] = 'workout.error.weight_required';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.summary.weight_missing',
            ];

            return null;
        }

        $weight = $this->parseWeight($rawWeight);
        if ($weight === null) {
            $fieldErrors[$fieldKey] = 'workout.error.weight_invalid';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.error.weight_invalid',
            ];

            return null;
        }

        if ($weight < 0) {
            $fieldErrors[$fieldKey] = 'workout.error.weight_negative';
            $summaryItems[] = [
                'target' => $target,
                'label_key' => 'workout.summary.exercise_set',
                'label_params' => ['%exercise%' => $exerciseName, '%set%' => $setNumber],
                'message_key' => 'workout.summary.weight_negative',
            ];

            return null;
        }

        return $weight;
    }

    /**
     * @return array<int, Exercise>
     */
    private function indexAccessibleExercises(User $user): array
    {
        $exercises = array_merge(
            $this->exerciseRepository->findBy(['user' => null]),
            $this->exerciseRepository->findBy(['user' => $user])
        );

        $indexed = [];
        foreach ($exercises as $exercise) {
            if ($exercise->getId() !== null) {
                $indexed[$exercise->getId()] = $exercise;
            }
        }

        return $indexed;
    }
}
