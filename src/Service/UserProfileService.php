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
        ?string $newPassword = null,
        ?string $newPasswordConfirmation = null
    ): User {
        if (
            !$this->passwordHasher->isPasswordValid(
                $user,
                $currentPassword
            )
        ) {
            throw new FormValidationException(['current_password' => 'profile.invalid_current_password']);
        }

        $email = strtolower(trim($email));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            throw new FormValidationException(['email' => 'form.invalid_email']);
        }

        $existingUser = $this->userRepository->findOneBy([
            'email' => $email,
        ]);

        if (
            $existingUser !== null
            && $existingUser->getId() !== $user->getId()
        ) {
            throw new FormValidationException(['email' => 'profile.email_unavailable']);
        }

        if ($newPassword !== null && $newPassword !== '') {
            if (
                mb_strlen($newPassword) < 8
                || strlen($newPassword) > 72
                || !preg_match('/\p{L}/u', $newPassword)
                || !preg_match('/[0-9]/', $newPassword)
            ) {
                throw new FormValidationException(['new_password' => 'profile.invalid_new_password']);
            }

            if (
                $newPasswordConfirmation !== null
                && $newPassword !== $newPasswordConfirmation
            ) {
                throw new FormValidationException(['new_password_confirmation' => 'profile.password_mismatch']);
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
            throw new FormValidationException(['email' => 'profile.email_unavailable'], $exception);
        }

        return $user;
    }
}
