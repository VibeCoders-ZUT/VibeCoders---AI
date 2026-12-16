<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\UserProfileService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserProfileServiceTest extends TestCase
{
    private function createUser(int $id = 1): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setPassword('old_hash');
        $user->setRoles(['ROLE_USER']);

        $property = new ReflectionProperty(User::class, 'id');
        $property->setValue($user, $id);

        return $user;
    }

    private function createService(
        bool $validPassword = true,
        ?User $existingUser = null
    ): UserProfileService {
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

        $passwordHasher->method('isPasswordValid')
            ->willReturn($validPassword);

        $passwordHasher->method('hashPassword')
            ->willReturn('new_hash');

        return new UserProfileService(
            $entityManager,
            $repository,
            $passwordHasher
        );
    }

    public function testChangeEmail(): void
    {
        $user = $this->createUser();

        $result = $this->createService()->updateProfile(
            $user,
            'NEW@example.com',
            'Password123'
        );

        self::assertSame(
            'new@example.com',
            $result->getEmail()
        );
    }

    public function testChangePassword(): void
    {
        $user = $this->createUser();

        $result = $this->createService()->updateProfile(
            $user,
            'user@example.com',
            'Password123',
            'NewPassword123'
        );

        self::assertSame(
            'new_hash',
            $result->getPassword()
        );
    }

    public function testInvalidCurrentPassword(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService(false)->updateProfile(
            $this->createUser(),
            'new@example.com',
            'WrongPassword'
        );
    }

    public function testInvalidEmail(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->updateProfile(
            $this->createUser(),
            'invalid-email',
            'Password123'
        );
    }

    public function testDuplicateEmail(): void
    {
        $otherUser = $this->createUser(2);
        $otherUser->setEmail('taken@example.com');

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService(true, $otherUser)->updateProfile(
            $this->createUser(),
            'taken@example.com',
            'Password123'
        );
    }

    public function testInvalidNewPassword(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createService()->updateProfile(
            $this->createUser(),
            'user@example.com',
            'Password123',
            'abc'
        );
    }

    public function testRolesRemainUnchanged(): void
    {
        $user = $this->createUser();
        $user->setRoles(['ROLE_ADMIN']);

        $result = $this->createService()->updateProfile(
            $user,
            'new@example.com',
            'Password123'
        );

        self::assertContains(
            'ROLE_ADMIN',
            $result->getRoles()
        );
    }

    public function testPasswordRemainsUnchanged(): void
    {
        $user = $this->createUser();

        $result = $this->createService()->updateProfile(
            $user,
            'new@example.com',
            'Password123'
        );

        self::assertSame(
            'old_hash',
            $result->getPassword()
        );
    }

    public function testKeepingOwnEmail(): void
    {
        $user = $this->createUser();

        $result = $this->createService(true, $user)
            ->updateProfile(
                $user,
                'user@example.com',
                'Password123'
            );

        self::assertSame(
            'user@example.com',
            $result->getEmail()
        );
    }

    public function testMismatchedNewPasswordConfirmationIsRejected(): void
    {
        $this->expectException(
            \App\Service\FormValidationException::class
        );

        $this->createService()->updateProfile(
            $this->createUser(),
            'user@example.com',
            'Password123',
            'NewPassword123',
            'DifferentPassword123'
        );
    }
}
