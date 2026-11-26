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
        bool $acceptedTerms
    ): User {
        $email = strtolower(trim($email));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            throw new \InvalidArgumentException(
                'Nieprawidłowy adres e-mail.'
            );
        }

        if (
            mb_strlen($password) < 8
            || strlen($password) > 72
            || !preg_match('/\p{L}/u', $password)
            || !preg_match('/[0-9]/', $password)
        ) {
            throw new \InvalidArgumentException(
                'Hasło musi zawierać minimum 8 znaków, literę i cyfrę '
                . 'oraz nie może przekraczać 72 bajtów.'
            );
        }

        if (!$acceptedTerms) {
            throw new \InvalidArgumentException(
                'Musisz zaakceptować wymagane zasady.'
            );
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            throw new \InvalidArgumentException(
                'Nie można utworzyć konta z podanym adresem e-mail.'
            );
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
            throw new \InvalidArgumentException(
                'Nie można utworzyć konta z podanym adresem e-mail.',
                0,
                $exception
            );
        }

        return $user;
    }
}
