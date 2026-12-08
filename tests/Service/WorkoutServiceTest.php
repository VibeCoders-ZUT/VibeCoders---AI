<?php

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Repository\ExerciseRepository;
use App\Service\WorkoutExerciseService;
use App\Service\WorkoutService;
use App\Service\WorkoutValidationException;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutServiceTest extends TestCase
{
    public function testCreateWorkoutSavesDetailsExercisesAndSetsInSingleTransaction(): void
    {
        $user = $this->createUserWithId(1);
        $bench = $this->createExerciseWithId(10, 'Wyciskanie sztangi', 'Klatka piersiowa');

        $exerciseRepo = $this->createStub(ExerciseRepository::class);
        $exerciseRepo->method('findBy')->willReturnMap([
            [['user' => null], null, null, null, [$bench]],
            [['user' => $user], null, null, null, []],
        ]);

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())
            ->method('wrapInTransaction')
            ->willReturnCallback(static fn (callable $cb) => $cb($em));
        $em->expects(self::once())->method('persist');
        $em->expects(self::once())->method('flush');

        $exerciseService = new WorkoutExerciseService($exerciseRepo, $validator);
        $service = new WorkoutService($em, $validator, $exerciseService);

        $workout = $service->createWorkout($user, '  Push – klatka i barki  ', '2026-11-27', [
            [
                'exercise_id' => 10,
                'sets' => [
                    ['repetitions' => '8', 'weight' => '80'],
                    ['repetitions' => '6', 'weight' => '82,5'],
                ],
            ],
        ]);

        self::assertSame($user, $workout->getUser());
        self::assertSame('Push – klatka i barki', $workout->getName());
        self::assertSame('2026-11-27', $workout->getDate()?->format('Y-m-d'));
        self::assertCount(1, $workout->getWorkoutExercises());

        $sets = $workout->getWorkoutExercises()->first()->getExerciseSets();
        self::assertCount(2, $sets);
        self::assertSame(1, $sets[0]->getSetNumber());
        self::assertSame(8, $sets[0]->getRepetitions());
        self::assertSame(80.0, $sets[0]->getWeight());
        self::assertSame(2, $sets[1]->getSetNumber());
        self::assertSame(6, $sets[1]->getRepetitions());
        self::assertSame(82.5, $sets[1]->getWeight());
    }

    public function testUpdateWorkoutChangesDetailsAndExercisesForOwner(): void
    {
        $user = $this->createUserWithId(1);
        $workout = (new Workout())
            ->setUser($user)
            ->setName('Push')
            ->setDate(new DateTimeImmutable('2026-11-20'));

        $exerciseRepo = $this->createStub(ExerciseRepository::class);
        $exerciseRepo->method('findBy')->willReturn([]);

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())
            ->method('wrapInTransaction')
            ->willReturnCallback(static fn (callable $cb) => $cb($em));
        $em->expects(self::exactly(2))->method('flush');

        $exerciseService = new WorkoutExerciseService($exerciseRepo, $validator);
        $service = new WorkoutService($em, $validator, $exerciseService);

        $updated = $service->updateWorkout($workout, $user, 'Pull – plecy i biceps', '26.11.2026', []);

        self::assertSame('Pull – plecy i biceps', $updated->getName());
        self::assertSame('2026-11-26', $updated->getDate()?->format('Y-m-d'));
    }

    public function testCollectsWorkoutAndNegativeSetValidationErrorsTogether(): void
    {
        $user = $this->createUserWithId(1);
        $bench = $this->createExerciseWithId(10, 'Wyciskanie sztangi', 'Klatka piersiowa');

        $exerciseRepo = $this->createStub(ExerciseRepository::class);
        $exerciseRepo->method('findBy')->willReturnMap([
            [['user' => null], null, null, null, [$bench]],
            [['user' => $user], null, null, null, []],
        ]);

        $validator = $this->createStub(ValidatorInterface::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('wrapInTransaction');

        $exerciseService = new WorkoutExerciseService($exerciseRepo, $validator);
        $service = new WorkoutService($em, $validator, $exerciseService);

        try {
            $service->createWorkout($user, '', '2026-11-26', [
                [
                    'exercise_id' => 10,
                    'sets' => [
                        ['repetitions' => '-4', 'weight' => '-82,5'],
                    ],
                ],
            ]);
            self::fail('Expected WorkoutValidationException.');
        } catch (WorkoutValidationException $exception) {
            self::assertSame('workout.error.name_required', $exception->fieldErrors['name'] ?? null);
            self::assertSame(
                'workout.error.reps_negative',
                $exception->fieldErrors['exercises.0.sets.0.repetitions'] ?? null
            );
            self::assertSame(
                'workout.error.weight_negative',
                $exception->fieldErrors['exercises.0.sets.0.weight'] ?? null
            );
            self::assertCount(3, $exception->summaryItems);
        }
    }

    public function testRejectsForeignExerciseAndExerciseWithoutSets(): void
    {
        $user = $this->createUserWithId(1);
        $bench = $this->createExerciseWithId(10, 'Wyciskanie sztangi', 'Klatka piersiowa');

        $exerciseRepo = $this->createStub(ExerciseRepository::class);
        $exerciseRepo->method('findBy')->willReturnMap([
            [['user' => null], null, null, null, [$bench]],
            [['user' => $user], null, null, null, []],
        ]);

        $validator = $this->createStub(ValidatorInterface::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('wrapInTransaction');

        $exerciseService = new WorkoutExerciseService($exerciseRepo, $validator);
        $service = new WorkoutService($em, $validator, $exerciseService);

        try {
            $service->createWorkout($user, 'Trening A', '2026-11-26', [
                ['exercise_id' => 10, 'sets' => []],
                ['exercise_id' => 999, 'sets' => [['repetitions' => '10', 'weight' => '50']]],
            ]);
            self::fail('Expected WorkoutValidationException.');
        } catch (WorkoutValidationException $exception) {
            self::assertSame('workout.error.sets_required', $exception->fieldErrors['exercises.0.sets'] ?? null);
            self::assertSame(
                'workout.error.exercise_invalid',
                $exception->fieldErrors['exercises.1.exercise_id'] ?? null
            );
        }
    }

    public function testAllowsZeroWeightAndParsesBothDecimalSeparators(): void
    {
        $user = $this->createUserWithId(1);
        $pullup = $this->createExerciseWithId(11, 'Podciąganie', 'Plecy');

        $exerciseRepo = $this->createStub(ExerciseRepository::class);
        $exerciseRepo->method('findBy')->willReturnMap([
            [['user' => null], null, null, null, [$pullup]],
            [['user' => $user], null, null, null, []],
        ]);

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb($em));

        $exerciseService = new WorkoutExerciseService($exerciseRepo, $validator);
        $service = new WorkoutService($em, $validator, $exerciseService);

        $workout = $service->createWorkout($user, 'Pull', '2026-11-26', [
            [
                'exercise_id' => 11,
                'sets' => [
                    ['repetitions' => '12', 'weight' => '0'],
                    ['repetitions' => '10', 'weight' => '12.5'],
                    ['repetitions' => '8', 'weight' => '15,25'],
                ],
            ],
        ]);

        $sets = $workout->getWorkoutExercises()->first()->getExerciseSets();
        self::assertSame(0.0, $sets[0]->getWeight());
        self::assertSame(12.5, $sets[1]->getWeight());
        self::assertSame(15.25, $sets[2]->getWeight());
        self::assertSame('15,25', $exerciseService->formatWeight(15.25));
        self::assertSame('80', $exerciseService->formatWeight(80.0));
    }

    public function testUpdateWorkoutDeniesNonOwner(): void
    {
        $owner = $this->createUserWithId(1);
        $other = $this->createUserWithId(2);
        $workout = (new Workout())->setUser($owner)->setName('Push');

        $exerciseService = new WorkoutExerciseService(
            $this->createStub(ExerciseRepository::class),
            $this->createStub(ValidatorInterface::class)
        );
        $service = new WorkoutService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(ValidatorInterface::class),
            $exerciseService
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('workout.error.access_denied');

        $service->updateWorkout($workout, $other, 'Hacked', '2026-11-26', []);
    }

    private function createUserWithId(int $id): User
    {
        $user = (new User())->setEmail("user$id@example.com")->setPassword('hashed');
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private function createExerciseWithId(int $id, string $name, ?string $muscleGroup): Exercise
    {
        $exercise = (new Exercise())->setName($name)->setMuscleGroup($muscleGroup);
        (new ReflectionProperty(Exercise::class, 'id'))->setValue($exercise, $id);

        return $exercise;
    }
}
