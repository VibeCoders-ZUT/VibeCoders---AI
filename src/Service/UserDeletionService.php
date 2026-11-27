<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserDeletionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function deleteAccount(
        User $user,
        string $password,
        bool $confirmed
    ): void {
        if (!$confirmed) {
            throw new \InvalidArgumentException(
                'Musisz potwierdzić usunięcie konta.'
            );
        }

        if (
            !$this->passwordHasher->isPasswordValid(
                $user,
                $password
            )
        ) {
            throw new \InvalidArgumentException(
                'Nieprawidłowe hasło.'
            );
        }

        $userId = $user->getId();

        if ($userId === null) {
            throw new \InvalidArgumentException(
                'Użytkownik nie istnieje.'
            );
        }

        $connection = $this->entityManager->getConnection();

        $connection->transactional(
            function (Connection $connection) use ($userId): void {
                $connection->delete('workout', [
                    'user_id' => $userId,
                ]);

                $connection->delete('exercise', [
                    'user_id' => $userId,
                ]);

                $connection->delete('measurement', [
                    'user_id' => $userId,
                ]);

                $connection->delete('category', [
                    'user_id' => $userId,
                ]);

                $deleted = $connection->delete('user', [
                    'id' => $userId,
                ]);

                if ($deleted !== 1) {
                    throw new \RuntimeException(
                        'Nie udało się usunąć konta.'
                    );
                }
            }
        );

        $this->entityManager->clear();
    }
}
