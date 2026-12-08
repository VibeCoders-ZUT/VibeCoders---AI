<?php

namespace App\Tests\Integration;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Repository\WorkoutRepository;
use App\Service\WorkoutHistoryService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class WorkoutHistoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private WorkoutHistoryService $service;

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

        $this->service = new WorkoutHistoryService(
            self::getContainer()->get(WorkoutRepository::class)
        );
    }

    public function testPagesHistoryByTwentyFromNewestToOldest(): void
    {
        $user = $this->createUser('history@example.com');
        for ($i = 1; $i <= 45; $i++) {
            $this->createWorkout($user, 'Trening ' . $i, new DateTimeImmutable('2026-01-01 +' . $i . ' days'));
        }
        $this->entityManager->flush();

        $first = $this->service->getPage($user, 1);
        self::assertSame(45, $first['total']);
        self::assertSame(3, $first['pages']);
        self::assertCount(20, $first['items']);
        self::assertSame('Trening 45', $first['items'][0]['workout']->getName());
        self::assertSame('Trening 26', $first['items'][19]['workout']->getName());
        self::assertSame(1, $first['first']);
        self::assertSame(20, $first['last']);

        $third = $this->service->getPage($user, 3);
        self::assertCount(5, $third['items']);
        self::assertSame('Trening 1', $third['items'][4]['workout']->getName());
        self::assertSame(41, $third['first']);
        self::assertSame(45, $third['last']);
    }

    public function testClampsPageNumberOutsideOfRange(): void
    {
        $user = $this->createUser('clamp@example.com');
        for ($i = 1; $i <= 21; $i++) {
            $this->createWorkout($user, 'Trening ' . $i, new DateTimeImmutable('2026-02-01 +' . $i . ' days'));
        }
        $this->entityManager->flush();

        self::assertSame(1, $this->service->getPage($user, 0)['page']);
        self::assertSame(1, $this->service->getPage($user, -5)['page']);
        self::assertSame(2, $this->service->getPage($user, 99)['page']);
        self::assertCount(1, $this->service->getPage($user, 99)['items']);
    }

    public function testSameDateWorkoutsKeepNewestFirstById(): void
    {
        $user = $this->createUser('sameday@example.com');
        $date = new DateTimeImmutable('2026-03-10');
        $this->createWorkout($user, 'Rano', $date);
        $this->createWorkout($user, 'Wieczorem', $date);
        $this->entityManager->flush();

        $items = $this->service->getPage($user, 1)['items'];

        self::assertSame('Wieczorem', $items[0]['workout']->getName());
        self::assertSame('Rano', $items[1]['workout']->getName());
    }

    public function testSummarizesExercisesSetsAndVolumePerWorkout(): void
    {
        $user = $this->createUser('summary@example.com');
        $bench = $this->createExercise('Wyciskanie sztangi', 'Klatka piersiowa');
        $squat = $this->createExercise('Przysiad', 'Nogi');

        $full = $this->createWorkout($user, 'Pełny', new DateTimeImmutable('2026-04-02'));
        $this->addExercise($full, $bench, [[8, 80.0], [6, 82.5]]);
        $this->addExercise($full, $squat, [[5, 100.0]]);
        $this->createWorkout($user, 'Pusty', new DateTimeImmutable('2026-04-01'));
        $this->entityManager->flush();

        $items = $this->service->getPage($user, 1)['items'];

        self::assertSame('Pełny', $items[0]['workout']->getName());
        self::assertSame(2, $items[0]['exercise_count']);
        self::assertSame(3, $items[0]['set_count']);
        self::assertEqualsWithDelta(8 * 80.0 + 6 * 82.5 + 5 * 100.0, $items[0]['volume'], 0.001);

        self::assertSame('Pusty', $items[1]['workout']->getName());
        self::assertSame(0, $items[1]['exercise_count']);
        self::assertSame(0, $items[1]['set_count']);
        self::assertSame(0.0, $items[1]['volume']);
    }

    public function testShowsOnlyWorkoutsOfRequestedUser(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $this->createWorkout($owner, 'Mój', new DateTimeImmutable('2026-05-01'));
        $this->createWorkout($other, 'Cudzy', new DateTimeImmutable('2026-05-02'));
        $this->entityManager->flush();

        $page = $this->service->getPage($owner, 1);

        self::assertSame(1, $page['total']);
        self::assertSame('Mój', $page['items'][0]['workout']->getName());
    }

    public function testEmptyHistoryHasOneEmptyPage(): void
    {
        $user = $this->createUser('empty@example.com');
        $this->entityManager->flush();

        $page = $this->service->getPage($user, 1);

        self::assertSame([], $page['items']);
        self::assertSame(0, $page['total']);
        self::assertSame(1, $page['pages']);
        self::assertSame(0, $page['first']);
        self::assertSame(0, $page['last']);
    }

    private function createUser(string $email): User
    {
        $user = (new User())->setEmail($email)->setPassword('hashed');
        $this->entityManager->persist($user);

        return $user;
    }

    private function createExercise(string $name, string $group): Exercise
    {
        $exercise = (new Exercise())->setName($name)->setMuscleGroup($group);
        $this->entityManager->persist($exercise);

        return $exercise;
    }

    private function createWorkout(User $user, string $name, DateTimeImmutable $date): Workout
    {
        $workout = (new Workout())->setUser($user)->setName($name)->setDate($date);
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
