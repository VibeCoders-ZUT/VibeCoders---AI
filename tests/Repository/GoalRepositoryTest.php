<?php

namespace App\Tests\Repository;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\User;
use App\Repository\GoalRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GoalRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private GoalRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(Goal::class);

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

    public function testReturnsOnlyOwnGoalsOrderedByDeadlineThenId(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $bench = $this->createCategory($owner, 'Wyciskanie');
        $weight = $this->createCategory($owner, 'Masa ciała');
        $foreign = $this->createCategory($other, 'Cudza');

        $late = $this->createGoal($bench, 100.0, '2027-06-30');
        $soonFirst = $this->createGoal($weight, 78.0, '2027-01-15');
        $soonSecond = $this->createGoal($bench, 90.0, '2027-01-15');
        $this->createGoal($foreign, 5.0, '2027-01-01');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $goals = $this->repository->findByUserOrdered($owner);

        self::assertSame(
            [$soonFirst->getId(), $soonSecond->getId(), $late->getId()],
            array_map(static fn (Goal $goal): ?int => $goal->getId(), $goals)
        );
    }

    public function testCategoriesAreFetchedTogetherWithGoals(): void
    {
        $user = $this->createUser('queries@example.com');
        for ($i = 1; $i <= 4; $i++) {
            $this->createGoal($this->createCategory($user, 'Kategoria ' . $i), (float) $i, '2027-01-0' . $i);
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        $goals = $this->repository->findByUserOrdered($user);

        self::assertCount(4, $goals);
        $unitOfWork = $this->entityManager->getUnitOfWork();
        foreach ($goals as $goal) {
            // Wczytana kategoria oznacza brak dodatkowego zapytania na każdy cel (N+1).
            self::assertFalse($unitOfWork->isUninitializedObject($goal->getCategory()));
        }
    }

    public function testUserWithoutGoalsGetsEmptyList(): void
    {
        $user = $this->createUser('nogoals@example.com');
        $this->entityManager->flush();

        self::assertSame([], $this->repository->findByUserOrdered($user));
    }

    private function createUser(string $email): User
    {
        $user = (new User())->setEmail($email)->setPassword('hashed');
        $this->entityManager->persist($user);

        return $user;
    }

    private function createCategory(User $user, string $name): Category
    {
        $category = (new Category())->setUser($user)->setName($name);
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    private function createGoal(Category $category, float $target, string $deadline): Goal
    {
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline(new DateTimeImmutable($deadline));
        $this->entityManager->persist($goal);
        $this->entityManager->flush();

        return $goal;
    }
}
