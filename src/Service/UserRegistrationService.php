<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserRegistrationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function register(
        string $email,
        string $password,
        string $passwordConfirmation,
        bool $acceptedPrivacy,
        bool $consentedToMeasurements
    ): User {
        $email = strtolower(trim($email));
        // Zbiera błędy według nazw pól, żeby formularz mógł pokazać je jednocześnie.
        $errors = [];

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            $errors['email'] = 'registration.invalid_email';
        }

        if (
            mb_strlen($password) < 8
            || strlen($password) > 72
            || !preg_match('/\p{L}/u', $password)
            || !preg_match('/[0-9]/', $password)
        ) {
            $errors['password'] = 'registration.password_requirements';
        }
        // Przypisuje błąd do pola „Powtórz hasło”, jeśli jest puste lub oba hasła się różnią.
        if ($passwordConfirmation === '' || $passwordConfirmation !== $password) {
            $errors['password_confirmation'] = 'registration.password_mismatch';
        }
        // Sprawdza obie zgody osobno, żeby każda mogła dostać własny komunikat pod checkboxem.
        if (!$acceptedPrivacy) {
            $errors['accepted_privacy'] = 'registration.privacy_required';
        }

        if (!$consentedToMeasurements) {
            $errors['consented_to_measurements'] = 'registration.consent_required';
        }
// Przerywa rejestrację przed zapisem konta i przekazuje kontrolerowi wszystkie błędy.
        if ($errors !== []) {
            throw new FormValidationException($errors);
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            throw new FormValidationException([
                'email' => 'registration.email_unavailable',
            ]);
        }

        $user = new User();
        $user->setEmail($email);
        $user->setRoles(['ROLE_USER']);

        $user->setPassword(
            $this->passwordHasher->hashPassword($user, $password)
        );

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new FormValidationException(
                ['email' => 'registration.email_unavailable'],
                $exception
            );
        }

        return $user;
    }
}
