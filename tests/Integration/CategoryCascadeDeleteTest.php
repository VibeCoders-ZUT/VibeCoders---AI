<?php

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\Observation;
use App\Entity\User;
use App\Service\CategoryService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CategoryCascadeDeleteTest extends KernelTestCase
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

    public function testDeletingCategoryCascadesObservationsAndGoalsWithoutOrphans(): void
    {
        $user = (new User())->setEmail('cascade@example.com')->setPassword('hashed');
        $catDelete = (new Category())->setUser($user)->setName('Czas planku');
        $catKeep = (new Category())->setUser($user)->setName('Wyciskanie');

        $o1 = (new Observation())
            ->setCategory($catDelete)
            ->setDate(new DateTimeImmutable('2026-11-20'))
            ->setValue(90.0);
        $o2 = (new Observation())
            ->setCategory($catDelete)
            ->setDate(new DateTimeImmutable('2026-11-23'))
            ->setValue(95.0);
        $goal = (new Goal())
            ->setCategory($catDelete)
            ->setTargetValue(120.0)
            ->setDeadline(new DateTimeImmutable('2027-01-01'))
            ->setAchieved(false);
        $oKeep = (new Observation())
            ->setCategory($catKeep)
            ->setDate(new DateTimeImmutable('2026-11-26'))
            ->setValue(85.0);

        foreach ([$user, $catDelete, $catKeep, $o1, $o2, $goal, $oKeep] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $service = new CategoryService(
            $this->entityManager,
            $this->entityManager->getRepository(Category::class),
            self::getContainer()->get(ValidatorInterface::class)
        );

        $service->deleteCategory($catDelete, $user);

        $connection = $this->entityManager->getConnection();
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM category'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM observation'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM goal'));
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
    }
}
