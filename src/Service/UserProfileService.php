<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserProfileService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function updateProfile(
        User $user,
        string $email,
        string $currentPassword,
        ?string $newPassword = null
    ): User {
        if (
            !$this->passwordHasher->isPasswordValid(
                $user,
                $currentPassword
            )
        ) {
            throw new \InvalidArgumentException(
                'Nieprawidłowe obecne hasło.'
            );
        }

        $email = strtolower(trim($email));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            throw new \InvalidArgumentException(
                'Nieprawidłowy adres e-mail.'
            );
        }

        $existingUser = $this->userRepository->findOneBy([
            'email' => $email,
        ]);

        if (
            $existingUser !== null
            && $existingUser->getId() !== $user->getId()
        ) {
            throw new \InvalidArgumentException(
                'Nie można użyć podanego adresu e-mail.'
            );
        }

        if ($newPassword !== null && $newPassword !== '') {
            if (
                mb_strlen($newPassword) < 8
                || strlen($newPassword) > 72
                || !preg_match('/\p{L}/u', $newPassword)
                || !preg_match('/[0-9]/', $newPassword)
            ) {
                throw new \InvalidArgumentException(
                    'Nowe hasło nie spełnia wymagań bezpieczeństwa.'
                );
            }

            $user->setPassword(
                $this->passwordHasher->hashPassword(
                    $user,
                    $newPassword
                )
            );
        }

        $user->setEmail($email);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new \InvalidArgumentException(
                'Nie można użyć podanego adresu e-mail.',
                0,
                $exception
            );
        }

        return $user;
    }
}
