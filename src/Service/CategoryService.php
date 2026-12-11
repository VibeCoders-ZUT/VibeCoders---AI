<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\User;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CategoryService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categoryRepository,
        private readonly ValidatorInterface $validator
    ) {
    }

    public function createCategory(User $user, string $name): Category
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        $trimmed = $this->validateName($user, $name);

        $category = (new Category())
            ->setUser($user)
            ->setName($trimmed);

        $this->assertEntityValid($category);

        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    public function renameCategory(Category $category, User $user, string $name): Category
    {
        $this->assertOwnership($category, $user);

        $trimmed = $this->validateName($user, $name, $category->getId());
        $category->setName($trimmed);

        $this->assertEntityValid($category);

        $this->entityManager->flush();

        return $category;
    }

    /**
     * Usuwa kategorię wraz ze wszystkimi przypisanymi do niej obserwacjami (i celami) w jednej transakcji (KAT-4).
     */
    public function deleteCategory(Category $category, User $user): void
    {
        $this->assertOwnership($category, $user);

        $this->entityManager->wrapInTransaction(function () use ($category): void {
            $this->entityManager->remove($category);
            $this->entityManager->flush();
        });
    }

    private function validateName(User $user, string $name, ?int $excludeId = null): string
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            throw new FormValidationException(['name' => 'category.error.name_required']);
        }

        if (mb_strlen($trimmed) > 255) {
            throw new FormValidationException(['name' => 'category.error.name_too_long']);
        }

        if ($this->categoryRepository->existsByUserAndName($user, $trimmed, $excludeId)) {
            throw new FormValidationException(['name' => 'category.error.duplicate_name']);
        }

        return $trimmed;
    }

    private function assertOwnership(Category $category, User $user): void
    {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException('form.unknown_user');
        }

        if ($category->getUser()?->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('category.error.access_denied');
        }
    }

    private function assertEntityValid(Category $category): void
    {
        $violations = $this->validator->validate($category);
        if (count($violations) > 0) {
            throw new \RuntimeException((string) $violations[0]->getMessage());
        }
    }
}
