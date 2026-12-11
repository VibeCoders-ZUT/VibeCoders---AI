<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use Collator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Zwraca kategorie użytkownika posortowane wg polskiego alfabetu (KAT-5, LOK-9).
     *
     * @return list<Category>
     */
    public function findByUserOrdered(User $user): array
    {
        /** @var list<Category> $categories */
        $categories = $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        $collator = new Collator('pl_PL');
        usort(
            $categories,
            static fn (Category $a, Category $b): int => $collator->compare(
                (string) $a->getName(),
                (string) $b->getName()
            )
        );

        return array_values($categories);
    }

    /**
     * Zwraca podsumowania kategorii użytkownika z liczbą obserwacji oraz najnowszym wpisem (KAT-5).
     *
     * @return list<array{
     *     category: Category,
     *     observation_count: int,
     *     latest_observation: ?Observation
     * }>
     */
    public function findSummariesByUser(User $user): array
    {
        $categories = $this->findByUserOrdered($user);
        if ($categories === []) {
            return [];
        }

        $observationRepository = $this->getEntityManager()->getRepository(Observation::class);

        $summaries = [];
        foreach ($categories as $category) {
            /** @var list<Observation> $observations */
            $observations = $observationRepository->createQueryBuilder('o')
                ->andWhere('o.category = :category')
                ->setParameter('category', $category)
                ->orderBy('o.date', 'DESC')
                ->addOrderBy('o.id', 'DESC')
                ->getQuery()
                ->getResult();

            $summaries[] = [
                'category' => $category,
                'observation_count' => count($observations),
                'latest_observation' => $observations[0] ?? null,
            ];
        }

        return $summaries;
    }

    public function existsByUserAndName(User $user, string $name, ?int $excludeId = null): bool
    {
        $normalized = mb_strtolower(trim($name));

        foreach ($this->findBy(['user' => $user]) as $existing) {
            if ($excludeId !== null && $existing->getId() === $excludeId) {
                continue;
            }
            if (mb_strtolower((string) $existing->getName()) === $normalized) {
                return true;
            }
        }

        return false;
    }
}
