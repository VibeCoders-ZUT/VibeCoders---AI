<?php

namespace App\Tests\Integration;

use App\Entity\User;
use App\Service\UserDeletionService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserDeletionServiceTest extends TestCase
{
    private Connection $connection;
    private User $user;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        $this->connection->executeStatement(
            'PRAGMA foreign_keys = ON'
        );

        $schema = file_get_contents(
            dirname(__DIR__, 2) . '/database/schema.sql'
        );

        self::assertNotFalse($schema);

        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $this->connection->executeStatement($statement);
            }
        }

        $this->connection->insert('user', [
            'id' => 1,
            'email' => 'user@example.com',
            'roles' => '["ROLE_USER"]',
            'password' => 'test_hash',
        ]);

        $this->connection->insert('user', [
            'id' => 2,
            'email' => 'other@example.com',
            'roles' => '["ROLE_USER"]',
            'password' => 'other_hash',
        ]);

        $this->user = new User();
        $this->user->setEmail('user@example.com');
        $this->user->setPassword('test_hash');

        $property = new ReflectionProperty(User::class, 'id');
        $property->setValue($this->user, 1);

        $this->insertTestData();
    }

    private function insertTestData(): void
    {
        $this->connection->insert('exercise', [
            'id' => 1,
            'name' => 'Wyciskanie sztangi',
            'user_id' => null,
        ]);

        $this->connection->insert('exercise', [
            'id' => 2,
            'name' => 'Prywatne cwiczenie',
            'user_id' => 1,
        ]);

        $this->connection->insert('exercise', [
            'id' => 3,
            'name' => 'Cwiczenie innego uzytkownika',
            'user_id' => 2,
        ]);

        foreach ([1, 2] as $id) {
            $this->connection->insert('workout', [
                'id' => $id,
                'name' => 'Trening',
                'date' => '2026-11-27',
                'user_id' => $id,
            ]);

            $this->connection->insert('workout_exercise', [
                'id' => $id,
                'workout_id' => $id,
                'exercise_id' => $id + 1,
            ]);

            $this->connection->insert('exercise_set', [
                'id' => $id,
                'repetitions' => 10,
                'weight' => 60,
                'set_number' => 1,
                'workout_exercise_id' => $id,
            ]);

            $this->connection->insert('measurement', [
                'id' => $id,
                'date' => '2026-11-27',
                'weight' => 84,
                'user_id' => $id,
            ]);

            $this->connection->insert('category', [
                'id' => $id,
                'name' => 'Masa ciala',
                'user_id' => $id,
            ]);

            $this->connection->insert('observation', [
                'id' => $id,
                'date' => '2026-11-27',
                'value' => 84,
                'category_id' => $id,
            ]);

            $this->connection->insert('goal', [
                'id' => $id,
                'target_value' => 90,
                'deadline' => '2027-01-01',
                'achieved' => 0,
                'category_id' => $id,
            ]);
        }
    }

    private function createService(
        bool $validPassword = true
    ): UserDeletionService {
        $entityManager = $this->createStub(
            EntityManagerInterface::class
        );

        $entityManager->method('getConnection')
            ->willReturn($this->connection);

        $passwordHasher = $this->createStub(
            UserPasswordHasherInterface::class
        );

        $passwordHasher->method('isPasswordValid')
            ->willReturn($validPassword);

        return new UserDeletionService(
            $entityManager,
            $passwordHasher
        );
    }

    public function testAccountAndRelatedDataAreDeleted(): void
    {
        $this->createService()->deleteAccount(
            $this->user,
            'Password123',
            true
        );

        $tables = [
            'user',
            'workout',
            'workout_exercise',
            'exercise_set',
            'measurement',
            'category',
            'observation',
            'goal',
        ];

        foreach ($tables as $table) {
            self::assertSame(
                0,
                (int) $this->connection->fetchOne(
                    "SELECT COUNT(*) FROM $table WHERE id = 1"
                )
            );

            self::assertSame(
                1,
                (int) $this->connection->fetchOne(
                    "SELECT COUNT(*) FROM $table WHERE id = 2"
                )
            );
        }

        self::assertSame(
            0,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM exercise WHERE id = 2'
            )
        );

        self::assertSame(
            2,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM exercise WHERE id IN (1, 3)'
            )
        );

        self::assertSame(
            [],
            $this->connection->fetchAllAssociative(
                'PRAGMA foreign_key_check'
            )
        );
    }

    public function testWrongPasswordPreventsDeletion(): void
    {
        try {
            $this->createService(false)->deleteAccount(
                $this->user,
                'WrongPassword',
                true
            );

            self::fail('Oczekiwano wyjatku.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame(
                'Nieprawidłowe hasło.',
                $exception->getMessage()
            );
        }

        self::assertSame(
            2,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM user'
            )
        );
    }

    public function testMissingConfirmationPreventsDeletion(): void
    {
        try {
            $this->createService()->deleteAccount(
                $this->user,
                'Password123',
                false
            );

            self::fail('Oczekiwano wyjatku.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame(
                'Musisz potwierdzić usunięcie konta.',
                $exception->getMessage()
            );
        }

        self::assertSame(
            2,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM user'
            )
        );
    }

    public function testTransactionRollback(): void
    {
        $this->connection->insert('workout_exercise', [
            'id' => 3,
            'workout_id' => 2,
            'exercise_id' => 2,
        ]);

        try {
            $this->createService()->deleteAccount(
                $this->user,
                'Password123',
                true
            );

            self::fail('Oczekiwano bledu klucza obcego.');
        } catch (ForeignKeyConstraintViolationException) {
            self::assertSame(
                2,
                (int) $this->connection->fetchOne(
                    'SELECT COUNT(*) FROM user'
                )
            );

            self::assertSame(
                2,
                (int) $this->connection->fetchOne(
                    'SELECT COUNT(*) FROM workout'
                )
            );

            self::assertSame(
                2,
                (int) $this->connection->fetchOne(
                    'SELECT COUNT(*) FROM exercise_set'
                )
            );
        }
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }
}
