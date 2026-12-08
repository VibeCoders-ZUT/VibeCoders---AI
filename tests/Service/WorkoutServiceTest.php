<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Entity\Workout;
use App\Service\WorkoutService;
use App\Service\WorkoutValidationException;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WorkoutServiceTest extends TestCase
{
    public function testCreateWorkoutAssociatesUserAndPersistsNameAndDate(): void
    {
        $user = $this->createUserWithId(1);
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::once())->method('flush');

        $service = new WorkoutService($em, $validator);

        $workout = $service->createWorkout($user, '  Push – klatka i barki  ', '2026-11-27');

        self::assertSame($user, $workout->getUser());
        self::assertSame('Push – klatka i barki', $workout->getName());
        self::assertSame('2026-11-27', $workout->getDate()?->format('Y-m-d'));
    }

    public function testUpdateWorkoutChangesNameAndDateForOwner(): void
    {
        $user = $this->createUserWithId(1);
        $workout = (new Workout())
            ->setUser($user)
            ->setName('Push')
            ->setDate(new DateTimeImmutable('2026-11-20'));

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $service = new WorkoutService($em, $validator);

        $updated = $service->updateWorkout($workout, $user, 'Pull – plecy i biceps', '26.11.2026');

        self::assertSame('Pull – plecy i biceps', $updated->getName());
        self::assertSame('2026-11-26', $updated->getDate()?->format('Y-m-d'));
    }

    public function testRejectsMissingNameAndMissingDate(): void
    {
        $user = $this->createUserWithId(1);
        $validator = $this->createStub(ValidatorInterface::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $service = new WorkoutService($em, $validator);

        try {
            $service->createWorkout($user, '   ', '');
            self::fail('Expected WorkoutValidationException.');
        } catch (WorkoutValidationException $exception) {
            self::assertSame('workout.error.name_required', $exception->fieldErrors['name'] ?? null);
            self::assertSame('workout.error.date_required', $exception->fieldErrors['date'] ?? null);
            self::assertCount(2, $exception->summaryItems);
        }
    }

    public function testRejectsInvalidDateAndTooLongName(): void
    {
        $user = $this->createUserWithId(1);
        $validator = $this->createStub(ValidatorInterface::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $service = new WorkoutService($em, $validator);

        try {
            $service->createWorkout($user, str_repeat('a', 256), '2026-02-31');
            self::fail('Expected WorkoutValidationException.');
        } catch (WorkoutValidationException $exception) {
            self::assertSame('workout.error.name_too_long', $exception->fieldErrors['name'] ?? null);
            self::assertSame('workout.error.date_invalid', $exception->fieldErrors['date'] ?? null);
        }
    }

    public function testUpdateWorkoutDeniesNonOwner(): void
    {
        $owner = $this->createUserWithId(1);
        $other = $this->createUserWithId(2);
        $workout = (new Workout())->setUser($owner)->setName('Push');

        $service = new WorkoutService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(ValidatorInterface::class)
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('workout.error.access_denied');

        $service->updateWorkout($workout, $other, 'Hacked', '2026-11-26');
    }

    private function createUserWithId(int $id): User
    {
        $user = (new User())->setEmail("user$id@example.com")->setPassword('hashed');
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
