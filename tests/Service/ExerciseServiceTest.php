<?php

namespace App\Tests\Service;

use App\Data\ExerciseCatalog;
use App\Entity\Exercise;
use App\Entity\User;
use App\Repository\ExerciseRepository;
use App\Service\ExerciseService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class ExerciseServiceTest extends TestCase
{
    private function createUser(int $id = 1): User
    {
        $user = new User();

        $property = new ReflectionProperty(User::class, 'id');
        $property->setValue($user, $id);

        return $user;
    }

    private function createExercise(
        string $name,
        ?string $muscleGroup = null,
        ?User $user = null
    ): Exercise {
        $exercise = new Exercise();
        $exercise->setName($name);
        $exercise->setMuscleGroup($muscleGroup);
        $exercise->setUser($user);

        return $exercise;
    }

    private function createService(
        array $exercises = []
    ): ExerciseService {
        $entityManager = $this->createStub(
            EntityManagerInterface::class
        );

        $repository = $this->createStub(
            ExerciseRepository::class
        );

        $repository->method('findBy')
            ->willReturnCallback(
                static function (array $criteria) use (
                    $exercises
                ): array {
                    return array_values(array_filter(
                        $exercises,
                        static fn (Exercise $exercise): bool =>
                            $exercise->getUser() === $criteria['user']
                    ));
                }
            );

        return new ExerciseService(
            $entityManager,
            $repository
        );
    }

    public function testDefaultCatalogContainsAtLeast20Exercises(): void
    {
        $names = [];

        foreach (ExerciseCatalog::EXERCISES as $exercises) {
            $names = array_merge($names, $exercises);
        }

        self::assertGreaterThanOrEqual(20, count($names));

        self::assertCount(
            count($names),
            array_unique($names)
        );
    }

    public function testUserSeesOnlyAvailableExercises(): void
    {
        $user = $this->createUser(1);
        $otherUser = $this->createUser(2);

        $default = $this->createExercise('Pompki');
        $own = $this->createExercise('Deska', 'Brzuch', $user);
        $other = $this->createExercise('Wykroki', 'Nogi', $otherUser);

        $result = $this->createService([
            $default,
            $own,
            $other,
        ])->getAvailableExercises($user);

        self::assertCount(2, $result);
        self::assertContains($default, $result);
        self::assertContains($own, $result);
        self::assertNotContains($other, $result);
    }

    public function testPolishAlphabetSorting(): void
    {
        $names = [
            'Żuraw',
            'Ławka',
            'Lina',
            'Ściąganie',
            'Suwnica',
        ];

        $exercises = array_map(
            fn (string $name): Exercise =>
                $this->createExercise($name),
            $names
        );

        $result = $this->createService($exercises)
            ->getAvailableExercises($this->createUser());

        self::assertSame(
            ['Lina', 'Ławka', 'Suwnica', 'Ściąganie', 'Żuraw'],
            array_map(
                static fn (Exercise $exercise): string =>
                    $exercise->getName(),
                $result
            )
        );
    }

    public function testSearchingExercises(): void
    {
        $result = $this->createService([
            $this->createExercise('Ściąganie drążka'),
            $this->createExercise('Martwy ciąg'),
        ])->getAvailableExercises(
            $this->createUser(),
            'ŚCIĄGANIE'
        );

        self::assertCount(1, $result);

        self::assertSame(
            'Ściąganie drążka',
            $result[0]->getName()
        );
    }

    public function testFilteringByMuscleGroup(): void
    {
        $result = $this->createService([
            $this->createExercise('Pompki', 'Klatka piersiowa'),
            $this->createExercise('Przysiady', 'Nogi'),
        ])->getAvailableExercises(
            $this->createUser(),
            '',
            'Nogi'
        );

        self::assertCount(1, $result);

        self::assertSame(
            'Przysiady',
            $result[0]->getName()
        );
    }

    public function testCreatingCustomExercise(): void
    {
        $user = $this->createUser();

        $exercise = $this->createService()
            ->createCustomExercise(
                $user,
                '  Własne ćwiczenie  ',
                'Plecy'
            );

        self::assertSame(
            'Własne ćwiczenie',
            $exercise->getName()
        );

        self::assertSame(
            'Plecy',
            $exercise->getMuscleGroup()
        );

        self::assertSame(
            $user,
            $exercise->getUser()
        );
    }

    public function testEmptyNameIsRejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->createCustomExercise(
            $this->createUser(),
            '   '
        );
    }

    public function testTooLongNameIsRejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->createCustomExercise(
            $this->createUser(),
            str_repeat('a', 256)
        );
    }

    public function testTooLongMuscleGroupIsRejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->createCustomExercise(
            $this->createUser(),
            'Ćwiczenie',
            str_repeat('a', 101)
        );
    }

    public function testDuplicateExerciseIsRejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService([
            $this->createExercise('Pompki'),
        ])->createCustomExercise(
            $this->createUser(),
            'POMPKI'
        );
    }

    public function testUserWithoutIdIsRejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->getAvailableExercises(
            new User()
        );
    }
}
