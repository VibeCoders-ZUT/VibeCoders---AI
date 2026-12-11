<?php

namespace App\Tests\Repository;

use App\Entity\Measurement;
use App\Entity\User;
use App\Repository\MeasurementRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class MeasurementRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MeasurementRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(Measurement::class);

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

    public function testFindByUserReturnsChronologicalHistoryIsolatedPerUser(): void
    {
        $userA = (new User())->setEmail('a@example.com')->setPassword('hashed');
        $userB = (new User())->setEmail('b@example.com')->setPassword('hashed');
        $m1 = (new Measurement())->setUser($userA)->setDate(new DateTimeImmutable('2026-10-01'))->setWeight(81.5);
        $m2 = (new Measurement())->setUser($userA)->setDate(new DateTimeImmutable('2026-11-15'))->setWeight(80.6);
        $m3 = (new Measurement())->setUser($userA)->setDate(new DateTimeImmutable('2026-11-20'))->setArm(37.5);
        $other = (new Measurement())->setUser($userB)->setDate(new DateTimeImmutable('2026-11-25'))->setWeight(70.0);

        foreach ([$userA, $userB, $m1, $m2, $m3, $other] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $all = $this->repository->findByUser($userA);
        self::assertCount(3, $all);
        self::assertSame('2026-11-20', $all[0]->getDate()?->format('Y-m-d'));
        self::assertSame('2026-11-15', $all[1]->getDate()?->format('Y-m-d'));
        self::assertSame('2026-10-01', $all[2]->getDate()?->format('Y-m-d'));

        $filtered = $this->repository->findByUser(
            $userA,
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-18')
        );
        self::assertCount(1, $filtered);
        self::assertSame(80.6, $filtered[0]->getWeight());

        // Poprzedni pomiar masy względem 2026-11-25 pomija rekord bez masy (m3) i zwraca m2 (80,6)
        $previousWeight = $this->repository->findPreviousWeightMeasurement(
            $userA,
            new DateTimeImmutable('2026-11-25')
        );
        self::assertNotNull($previousWeight);
        self::assertSame(80.6, $previousWeight->getWeight());

        // Podczas edycji m2 poprzednim pomiarem masy jest m1 (81,5)
        $beforeM2 = $this->repository->findPreviousWeightMeasurement(
            $userA,
            new DateTimeImmutable('2026-11-15'),
            $m2->getId()
        );
        self::assertNotNull($beforeM2);
        self::assertSame(81.5, $beforeM2->getWeight());
    }
}
