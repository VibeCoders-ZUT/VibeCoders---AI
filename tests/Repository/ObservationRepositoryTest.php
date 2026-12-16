<?php

namespace App\Tests\Repository;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use App\Repository\ObservationRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ObservationRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ObservationRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(Observation::class);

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

    public function testSummarizesFirstLatestMinMaxAndCountPerCategory(): void
    {
        $user = $this->createUser('summary@example.com');
        $bench = $this->createCategory($user, 'Wyciskanie');
        $weight = $this->createCategory($user, 'Masa ciała');

        // Wpisy zapisane w losowej kolejności, żeby sprawdzić, że liczy się data, a nie id.
        $this->observe($bench, '2026-05-01', 80.0);
        $this->observe($bench, '2026-03-01', 70.0);
        $this->observe($bench, '2026-07-01', 77.5);
        $this->observe($weight, '2026-03-04', 84.2);
        $this->observe($weight, '2026-11-25', 80.6);
        $this->entityManager->flush();

        $summary = $this->repository->summarizeByCategoryIds([$bench->getId(), $weight->getId()]);

        self::assertSame(
            [
                'count' => 3, 'first' => 70.0, 'latest' => 77.5,
                'min' => 70.0, 'max' => 80.0, 'latest_date' => '2026-07-01',
            ],
            $summary[$bench->getId()]
        );
        self::assertSame(
            [
                'count' => 2, 'first' => 84.2, 'latest' => 80.6,
                'min' => 80.6, 'max' => 84.2, 'latest_date' => '2026-11-25',
            ],
            $summary[$weight->getId()]
        );
    }

    public function testSameDateObservationsAreOrderedById(): void
    {
        $user = $this->createUser('sameday@example.com');
        $category = $this->createCategory($user, 'Podciąganie');

        $this->observe($category, '2026-06-10', 5.0);
        $this->observe($category, '2026-06-10', 9.0);
        $this->observe($category, '2026-06-10', 7.0);
        $this->entityManager->flush();

        $summary = $this->repository->summarizeByCategoryIds([$category->getId()]);

        self::assertSame(5.0, $summary[$category->getId()]['first']);
        self::assertSame(7.0, $summary[$category->getId()]['latest']);
        self::assertSame(3, $summary[$category->getId()]['count']);
    }

    public function testCategoriesWithoutObservationsAreMissingFromTheResult(): void
    {
        $user = $this->createUser('empty@example.com');
        $filled = $this->createCategory($user, 'Z danymi');
        $empty = $this->createCategory($user, 'Bez danych');
        $this->observe($filled, '2026-01-01', 10.0);
        $this->entityManager->flush();

        $summary = $this->repository->summarizeByCategoryIds([$filled->getId(), $empty->getId()]);

        self::assertArrayHasKey($filled->getId(), $summary);
        self::assertArrayNotHasKey($empty->getId(), $summary);
    }

    public function testNegativeValuesAndEmptyInputAreHandled(): void
    {
        $user = $this->createUser('negative@example.com');
        $category = $this->createCategory($user, 'Temperatura');
        $this->observe($category, '2026-01-01', -3.5);
        $this->observe($category, '2026-02-01', 4.0);
        $this->entityManager->flush();

        $summary = $this->repository->summarizeByCategoryIds([$category->getId()]);

        self::assertSame(-3.5, $summary[$category->getId()]['min']);
        self::assertSame(4.0, $summary[$category->getId()]['max']);
        self::assertSame([], $this->repository->summarizeByCategoryIds([]));
    }

    public function testDoesNotMixObservationsOfOtherCategories(): void
    {
        $user = $this->createUser('isolation@example.com');
        $first = $this->createCategory($user, 'Pierwsza');
        $second = $this->createCategory($user, 'Druga');
        $this->observe($first, '2026-01-01', 1.0);
        $this->observe($second, '2026-01-01', 1000.0);
        $this->entityManager->flush();

        $summary = $this->repository->summarizeByCategoryIds([$first->getId()]);

        self::assertSame([$first->getId()], array_keys($summary));
        self::assertSame(1.0, $summary[$first->getId()]['max']);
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

    private function observe(Category $category, string $date, float $value): void
    {
        $this->entityManager->persist(
            (new Observation())->setCategory($category)->setDate(new DateTimeImmutable($date))->setValue($value)
        );
        $this->entityManager->flush();
    }
}
