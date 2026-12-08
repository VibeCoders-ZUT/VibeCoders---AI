<?php

namespace App\Tests\Integration;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Service\WorkoutExerciseService;
use App\Service\WorkoutService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutDeletionTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private WorkoutService $service;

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

        $validator = self::getContainer()->get(ValidatorInterface::class);
        $this->service = new WorkoutService(
            $this->entityManager,
            $validator,
            new WorkoutExerciseService($this->entityManager->getRepository(Exercise::class), $validator)
        );
    }

    public function testDeletingWorkoutRemovesItsExercisesAndSetsAndLeavesNoOrphans(): void
    {
        $user = (new User())->setEmail('delete@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $squat = (new Exercise())->setName('Przysiad')->setMuscleGroup('Nogi');
        $this->entityManager->persist($user);
        $this->entityManager->persist($bench);
        $this->entityManager->persist($squat);

        $toDelete = $this->buildWorkout($user, 'Do usunięcia', '2026-06-01');
        $this->addExercise($toDelete, $bench, [[8, 80.0], [6, 82.5]]);
        $this->addExercise($toDelete, $squat, [[5, 100.0]]);

        $kept = $this->buildWorkout($user, 'Zostaje', '2026-06-02');
        $this->addExercise($kept, $bench, [[10, 60.0]]);
        $this->entityManager->flush();

        $connection = $this->entityManager->getConnection();
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout'));
        self::assertSame(3, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout_exercise'));
        self::assertSame(4, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise_set'));

        $keptId = $kept->getId();
        $this->service->deleteWorkout($toDelete);
        $this->entityManager->clear();

        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout_exercise'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise_set'));
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));

        $survivor = $this->entityManager->find(Workout::class, $keptId);
        self::assertNotNull($survivor);
        self::assertSame('Zostaje', $survivor->getName());
        self::assertSame(1, $survivor->getTotalSetsCount());
    }

    public function testDeletingWorkoutKeepsExercisesFromTheCatalog(): void
    {
        $user = (new User())->setEmail('catalog@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $this->entityManager->persist($user);
        $this->entityManager->persist($bench);

        $workout = $this->buildWorkout($user, 'Jedyny', '2026-07-01');
        $this->addExercise($workout, $bench, [[8, 80.0]]);
        $this->entityManager->flush();

        $this->service->deleteWorkout($workout);

        $connection = $this->entityManager->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM workout'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM exercise'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM user'));
    }

    public function testDeletingEmptyWorkoutWorks(): void
    {
        $user = (new User())->setEmail('empty@example.com')->setPassword('hashed');
        $this->entityManager->persist($user);
        $workout = $this->buildWorkout($user, 'Pusty', '2026-08-01');
        $this->entityManager->flush();

        $this->service->deleteWorkout($workout);

        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM workout'));
    }

    private function buildWorkout(User $user, string $name, string $date): Workout
    {
        $workout = (new Workout())->setUser($user)->setName($name)->setDate(new DateTimeImmutable($date));
        $this->entityManager->persist($workout);

        return $workout;
    }

    /**
     * @param list<array{0: int, 1: float}> $sets
     */
    private function addExercise(Workout $workout, Exercise $exercise, array $sets): void
    {
        $workoutExercise = (new WorkoutExercise())->setExercise($exercise);
        $workout->addWorkoutExercise($workoutExercise);

        foreach ($sets as $index => [$repetitions, $weight]) {
            $workoutExercise->addExerciseSet(
                (new ExerciseSet())
                    ->setSetNumber($index + 1)
                    ->setRepetitions($repetitions)
                    ->setWeight($weight)
            );
        }
    }
}
