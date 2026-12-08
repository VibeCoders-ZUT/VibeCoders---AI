<?php

namespace App\Tests\Integration;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Service\WorkoutExerciseService;
use App\Service\WorkoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutTransactionTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $connection = $this->entityManager->getConnection();
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertNotFalse($schema);

        $connection->executeStatement('PRAGMA foreign_keys = ON');
        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $connection->executeStatement($statement);
            }
        }
    }

    public function testCreateAndUpdateWorkoutMaintainForeignKeysAndLeaveZeroOrphans(): void
    {
        $user = (new User())->setEmail('athlete@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $squat = (new Exercise())->setName('Przysiad ze sztangą')->setMuscleGroup('Nogi');

        $this->entityManager->persist($user);
        $this->entityManager->persist($bench);
        $this->entityManager->persist($squat);
        $this->entityManager->flush();

        $validator = self::getContainer()->get(ValidatorInterface::class);
        $exerciseService = new WorkoutExerciseService(
            $this->entityManager->getRepository(Exercise::class),
            $validator
        );
        $service = new WorkoutService($this->entityManager, $validator, $exerciseService);

        $workout = $service->createWorkout($user, 'FBW A', '2026-11-26', [
            [
                'exercise_id' => $bench->getId(),
                'sets' => [
                    ['repetitions' => '8', 'weight' => '80'],
                    ['repetitions' => '6', 'weight' => '82,5'],
                ],
            ],
            [
                'exercise_id' => $squat->getId(),
                'sets' => [
                    ['repetitions' => '5', 'weight' => '100'],
                ],
            ],
        ]);

        $connection = $this->entityManager->getConnection();
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout'));
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout_exercise'));
        self::assertSame(3, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise_set'));

        // Edycja: usunięcie jednego ćwiczenia i zmiana serii w drugim
        $service->updateWorkout($workout, $user, 'FBW A – korekta', '2026-11-27', [
            [
                'exercise_id' => $bench->getId(),
                'sets' => [
                    ['repetitions' => '10', 'weight' => '75'],
                ],
            ],
        ]);

        $this->entityManager->clear();
        $reloaded = $this->entityManager->find(Workout::class, $workout->getId());
        self::assertNotNull($reloaded);
        self::assertSame('FBW A – korekta', $reloaded->getName());
        self::assertCount(1, $reloaded->getWorkoutExercises());
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout_exercise'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise_set'));
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public function testTransactionRollsBackCompletelyWhenFailureOccursMidSave(): void
    {
        $user = (new User())->setEmail('rollback@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $this->entityManager->persist($user);
        $this->entityManager->persist($bench);
        $this->entityManager->flush();

        $setCalls = 0;
        $failingValidator = $this->createStub(ValidatorInterface::class);
        $failingValidator->method('validate')->willReturnCallback(
            static function (object $entity) use (&$setCalls): ConstraintViolationList {
                if ($entity instanceof ExerciseSet) {
                    $setCalls++;
                    if ($setCalls === 2) {
                        return new ConstraintViolationList([
                            new ConstraintViolation('Simulated save error', null, [], $entity, 'weight', null),
                        ]);
                    }
                }

                return new ConstraintViolationList();
            }
        );

        $exerciseService = new WorkoutExerciseService(
            $this->entityManager->getRepository(Exercise::class),
            $failingValidator
        );
        $service = new WorkoutService($this->entityManager, $failingValidator, $exerciseService);

        try {
            $service->createWorkout($user, 'Nieudany trening', '2026-11-26', [
                [
                    'exercise_id' => $bench->getId(),
                    'sets' => [
                        ['repetitions' => '8', 'weight' => '80'],
                        ['repetitions' => '6', 'weight' => '85'],
                    ],
                ],
            ]);
            self::fail('Expected RuntimeException to trigger transaction rollback.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated save error', $exception->getMessage());
        }

        // Błąd w trakcie zapisu nie może pozostawić częściowo zapisanego treningu, ćwiczenia ani serii (NZW-1).
        $connection = $this->entityManager->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout_exercise'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise_set'));
    }
}
