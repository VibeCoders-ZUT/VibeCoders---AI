<?php

namespace App\Tests\Service;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use App\Service\FormValidationException;
use App\Service\GoalService;
use App\Service\ObservationService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ObservationServiceTest extends TestCase
{
    public function testCreateAndUpdateObservationParsesPolishCommaAndDate(): void
    {
        $user = $this->createUserWithId(1);
        $category = (new Category())->setUser($user)->setName('Wyciskanie');

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::exactly(2))->method('flush');

        $service = new ObservationService($em, $validator, $this->createStub(GoalService::class));

        $obs = $service->createObservation($category, $user, '2026-11-26', '82,5');
        self::assertSame('2026-11-26', $obs->getDate()?->format('Y-m-d'));
        self::assertSame(82.5, $obs->getValue());

        $service->updateObservation($obs, $user, '27.11.2026', '85.25');
        self::assertSame('2026-11-27', $obs->getDate()?->format('Y-m-d'));
        self::assertSame(85.25, $obs->getValue());
    }

    public function testRejectsMissingRequiredDateOrValueAndInvalidNumber(): void
    {
        $user = $this->createUserWithId(1);
        $category = (new Category())->setUser($user)->setName('Wyciskanie');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $service = new ObservationService(
            $em,
            $this->createStub(ValidatorInterface::class),
            $this->createStub(GoalService::class)
        );

        try {
            $service->createObservation($category, $user, '', '');
            self::fail('Expected FormValidationException.');
        } catch (FormValidationException $exception) {
            self::assertSame('observation.error.date_required', $exception->errors['date'] ?? null);
            self::assertSame('observation.error.value_required', $exception->errors['value'] ?? null);
        }

        try {
            $service->createObservation($category, $user, '2026-11-26', 'nie-liczba');
            self::fail('Expected FormValidationException.');
        } catch (FormValidationException $exception) {
            self::assertSame('observation.error.value_invalid', $exception->errors['value'] ?? null);
        }
    }

    public function testBuildsRowsWithChronologicalDeltas(): void
    {
        $service = new ObservationService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(ValidatorInterface::class),
            $this->createStub(GoalService::class)
        );

        $o3 = (new Observation())->setDate(new DateTimeImmutable('2026-11-26'))->setValue(85.0);
        $o2 = (new Observation())->setDate(new DateTimeImmutable('2026-11-12'))->setValue(82.5);
        $o1 = (new Observation())->setDate(new DateTimeImmutable('2026-11-01'))->setValue(82.5);

        $rows = $service->buildRowsWithDeltas([$o3, $o2, $o1]);

        self::assertSame(2.5, $rows[0]['delta']);
        self::assertSame(0.0, $rows[1]['delta']);
        self::assertNull($rows[2]['delta']);
    }

    public function testDeniesOperationsOnForeignCategoryOrObservation(): void
    {
        $owner = $this->createUserWithId(1);
        $other = $this->createUserWithId(2);
        $category = (new Category())->setUser($owner)->setName('Prywatna');
        $obs = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-11-26'))
            ->setValue(80.0);

        $service = new ObservationService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(ValidatorInterface::class),
            $this->createStub(GoalService::class)
        );

        try {
            $service->createObservation($category, $other, '2026-11-26', '80');
            self::fail('Expected access denied.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('observation.error.access_denied', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('observation.error.access_denied');
        $service->updateObservation($obs, $other, '2026-11-26', '90');
    }

    private function createUserWithId(int $id): User
    {
        $user = (new User())->setEmail("obs-user-$id@example.com")->setPassword('hashed');
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
