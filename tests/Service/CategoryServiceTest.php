<?php

namespace App\Tests\Service;

use App\Entity\Category;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Service\CategoryService;
use App\Service\FormValidationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CategoryServiceTest extends TestCase
{
    public function testCreateAndRenameCategory(): void
    {
        $user = $this->createUserWithId(1);
        $repo = $this->createStub(CategoryRepository::class);
        $repo->method('existsByUserAndName')->willReturn(false);

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::exactly(2))->method('flush');

        $service = new CategoryService($em, $repo, $validator);

        $category = $service->createCategory($user, '  Wyciskanie na ławce  ');
        self::assertSame('Wyciskanie na ławce', $category->getName());
        self::assertSame($user, $category->getUser());

        $service->renameCategory($category, $user, 'Wyciskanie na ławce – maks.');
        self::assertSame('Wyciskanie na ławce – maks.', $category->getName());
    }

    public function testRejectsEmptyTooLongAndDuplicateCategoryNames(): void
    {
        $user = $this->createUserWithId(1);
        $repo = $this->createStub(CategoryRepository::class);
        $repo->method('existsByUserAndName')->willReturn(true);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $service = new CategoryService($em, $repo, $this->createStub(ValidatorInterface::class));

        foreach (
            [
                ['', 'category.error.name_required'],
                [str_repeat('a', 256), 'category.error.name_too_long'],
                ['Masa ciała', 'category.error.duplicate_name'],
            ] as [$input, $expectedError]
        ) {
            try {
                $service->createCategory($user, $input);
                self::fail('Expected FormValidationException.');
            } catch (FormValidationException $exception) {
                self::assertSame($expectedError, $exception->errors['name'] ?? null);
            }
        }
    }

    public function testDeniesRenamingOrDeletingForeignCategory(): void
    {
        $owner = $this->createUserWithId(1);
        $other = $this->createUserWithId(2);
        $category = (new Category())->setUser($owner)->setName('Masa ciała');

        $service = new CategoryService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(CategoryRepository::class),
            $this->createStub(ValidatorInterface::class)
        );

        try {
            $service->renameCategory($category, $other, 'Zmieniona');
            self::fail('Expected access denied.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('category.error.access_denied', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('category.error.access_denied');
        $service->deleteCategory($category, $other);
    }

    private function createUserWithId(int $id): User
    {
        $user = (new User())->setEmail("cat-user-$id@example.com")->setPassword('hashed');
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
