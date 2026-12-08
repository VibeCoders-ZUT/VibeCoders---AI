<?php

namespace App\Tests\Service;

use App\Repository\ExerciseRepository;
use App\Service\WorkoutExerciseService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutUnusualValuesTest extends TestCase
{
    private WorkoutExerciseService $service;

    protected function setUp(): void
    {
        $this->service = new WorkoutExerciseService(
            $this->createStub(ExerciseRepository::class),
            $this->createStub(ValidatorInterface::class)
        );
    }

    public function testDoesNotWarnOnBoundaryValues300KgAnd50Reps(): void
    {
        $warnings = $this->service->detectUnusualValues([
            [
                'exercise_id' => 1,
                'sets' => [
                    ['repetitions' => '50', 'weight' => '300'],
                    ['repetitions' => '10', 'weight' => '299,5'],
                ],
            ],
        ]);

        self::assertSame([], $warnings);
    }

    public function testDetectsWeightAbove300KgAndRepsAbove50(): void
    {
        $warnings = $this->service->detectUnusualValues([
            [
                'exercise_id' => 1,
                'sets' => [
                    ['repetitions' => '5', 'weight' => '320'],
                    ['repetitions' => '60', 'weight' => '10'],
                ],
            ],
        ]);

        self::assertArrayHasKey('exercises.0.sets.0.weight', $warnings);
        self::assertSame('weight', $warnings['exercises.0.sets.0.weight']['type']);
        self::assertSame('320', $warnings['exercises.0.sets.0.weight']['value']);
        self::assertSame('32,0', $warnings['exercises.0.sets.0.weight']['suggested']);

        self::assertArrayHasKey('exercises.0.sets.1.repetitions', $warnings);
        self::assertSame('repetitions', $warnings['exercises.0.sets.1.repetitions']['type']);
        self::assertSame('60', $warnings['exercises.0.sets.1.repetitions']['value']);
    }

    public function testDetectsCommaDecimalWeightAbove300Kg(): void
    {
        $warnings = $this->service->detectUnusualValues([
            [
                'exercise_id' => 1,
                'sets' => [
                    ['repetitions' => '1', 'weight' => '300,5'],
                ],
            ],
        ]);

        self::assertArrayHasKey('exercises.0.sets.0.weight', $warnings);
        self::assertSame('300,5', $warnings['exercises.0.sets.0.weight']['value']);
    }
}
