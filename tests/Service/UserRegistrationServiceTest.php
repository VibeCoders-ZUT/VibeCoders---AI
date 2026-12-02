<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\UserRegistrationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserRegistrationServiceTest extends TestCase
{
    private function createService(
        ?User $existingUser = null
    ): UserRegistrationService {
        $entityManager = $this->createStub(
            EntityManagerInterface::class
        );

        $repository = $this->createStub(
            UserRepository::class
        );

        $repository->method('findOneBy')
            ->willReturn($existingUser);

        $passwordHasher = $this->createStub(
            UserPasswordHasherInterface::class
        );

        $passwordHasher->method('hashPassword')
            ->willReturn('hashed_password');

        return new UserRegistrationService(
            $entityManager,
            $repository,
            $passwordHasher
        );
    }

    public function testValidRegistration(): void
    {
        $service = $this->createService();

        $user = $service->register(
            'USER@example.com',
            'Password123',
            'Password123',
            true,
            true
        );

        self::assertSame(
            'user@example.com',
            $user->getEmail()
        );

        self::assertSame(
            'hashed_password',
            $user->getPassword()
        );

        self::assertContains(
            'ROLE_USER',
            $user->getRoles()
        );

        self::assertNotContains(
            'ROLE_ADMIN',
            $user->getRoles()
        );
    }

    public function testInvalidEmail(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->register(
            'invalid-email',
            'Password123',
            'Password123',
            true,
            true
        );
    }

    public function testShortPassword(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->register(
            'user@example.com',
            'Abc1',
            'Abc1',
            true,
            true
        );
    }

    public function testPasswordWithoutNumber(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->register(
            'user@example.com',
            'Password',
            'Password',
            true,
            true
        );
    }

    public function testPasswordWithoutLetter(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->register(
            'user@example.com',
            '123456789',
            '123456789',
            true,
            true
        );
    }

    public function testTermsNotAccepted(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->register(
            'user@example.com',
            'Password123',
            'Password123',
            false,
            true
        );
    }

    public function testDuplicateEmail(): void
    {
        $existingUser = new User();
        $existingUser->setEmail('user@example.com');

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService($existingUser)->register(
            'user@example.com',
            'Password123',
            'Password123',
            true,
            true
        );
    }
}
