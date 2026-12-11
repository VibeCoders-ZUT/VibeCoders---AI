<?php

namespace App\Tests\Service;

use App\Entity\Measurement;
use App\Entity\User;
use App\Repository\MeasurementRepository;
use App\Service\FormValidationException;
use App\Service\MeasurementService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class MeasurementServiceTest extends TestCase
{
    public function testCreateMeasurementParsesCommaAndDotDecimalsAndPersists(): void
    {
        $user = $this->createUserWithId(1);
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::once())->method('flush');

        $service = new MeasurementService(
            $em,
            $this->createStub(MeasurementRepository::class),
            $validator
        );

        $measurement = $service->createMeasurement($user, [
            'date' => '2026-11-27',
            'weight' => '80,4',
            'arm' => '37.5',
            'chest' => '103,5',
            'waist' => '84,5',
            'thigh' => '59',
        ]);

        self::assertSame($user, $measurement->getUser());
        self::assertSame('2026-11-27', $measurement->getDate()?->format('Y-m-d'));
        self::assertSame(80.4, $measurement->getWeight());
        self::assertSame(37.5, $measurement->getArm());
        self::assertSame(103.5, $measurement->getChest());
        self::assertSame(84.5, $measurement->getWaist());
        self::assertSame(59.0, $measurement->getThigh());
    }

    public function testRejectsZeroAndNegativeValuesAndEmptyMeasurement(): void
    {
        $user = $this->createUserWithId(1);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $service = new MeasurementService(
            $em,
            $this->createStub(MeasurementRepository::class),
            $this->createStub(ValidatorInterface::class)
        );

        try {
            $service->createMeasurement($user, [
                'date' => '2026-11-27',
                'weight' => '0',
                'arm' => '-35',
                'chest' => 'abc',
                'waist' => '',
                'thigh' => '',
            ]);
            self::fail('Expected FormValidationException.');
        } catch (FormValidationException $exception) {
            self::assertSame('measurement.error.must_be_positive', $exception->errors['weight'] ?? null);
            self::assertSame('measurement.error.negative', $exception->errors['arm'] ?? null);
            self::assertSame('measurement.error.invalid_number', $exception->errors['chest'] ?? null);
        }

        try {
            $service->createMeasurement($user, [
                'date' => '',
                'weight' => '',
                'arm' => '',
                'chest' => '',
                'waist' => '',
                'thigh' => '',
            ]);
            self::fail('Expected FormValidationException for empty input.');
        } catch (FormValidationException $exception) {
            self::assertSame('measurement.error.date_required', $exception->errors['date'] ?? null);
            self::assertSame('measurement.error.at_least_one_value', $exception->errors['values'] ?? null);
        }
    }

    public function testDetectsUnusualLowWeightHighWeightAndDeltaAbove5Kg(): void
    {
        $user = $this->createUserWithId(1);
        $previous = (new Measurement())
            ->setUser($user)
            ->setDate(new DateTimeImmutable('2026-11-25'))
            ->setWeight(80.6);

        $repo = $this->createStub(MeasurementRepository::class);
        $repo->method('findPreviousWeightMeasurement')->willReturn($previous);

        $service = new MeasurementService(
            $this->createStub(EntityManagerInterface::class),
            $repo,
            $this->createStub(ValidatorInterface::class)
        );

        $date = new DateTimeImmutable('2026-11-27');

        // Graniczne 5,0 kg różnicy i typowa masa -> brak ostrzeżeń
        self::assertSame([], $service->detectWeightWarnings($user, $date, 85.6));

        // Zmiana > 5 kg w górę (+5,8 kg)
        $deltaUp = $service->detectWeightWarnings($user, $date, 86.4);
        self::assertCount(1, $deltaUp);
        self::assertSame('weight_delta_up', $deltaUp[0]['type']);
        self::assertSame('5,8', $deltaUp[0]['params']['%delta%']);
        self::assertSame('80,6', $deltaUp[0]['params']['%previous%']);

        // Masa < 30 kg + duża zmiana w dół
        $tooLow = $service->detectWeightWarnings($user, $date, 25.0);
        self::assertCount(2, $tooLow);
        self::assertSame('weight_low', $tooLow[0]['type']);
        self::assertSame('weight_delta_down', $tooLow[1]['type']);

        // Masa > 250 kg + duża zmiana w górę
        $tooHigh = $service->detectWeightWarnings($user, $date, 260.0);
        self::assertCount(2, $tooHigh);
        self::assertSame('weight_high', $tooHigh[0]['type']);
        self::assertSame('weight_delta_up', $tooHigh[1]['type']);
    }

    public function testBoundaryWeights30And250WithoutDeltaDoNotWarn(): void
    {
        $user = $this->createUserWithId(1);
        $repo = $this->createStub(MeasurementRepository::class);
        $repo->method('findPreviousWeightMeasurement')->willReturn(null);

        $service = new MeasurementService(
            $this->createStub(EntityManagerInterface::class),
            $repo,
            $this->createStub(ValidatorInterface::class)
        );

        $date = new DateTimeImmutable('2026-11-27');
        self::assertSame([], $service->detectWeightWarnings($user, $date, 30.0));
        self::assertSame([], $service->detectWeightWarnings($user, $date, 250.0));
    }

    public function testDeniesEditingOrDeletingAnotherUsersMeasurement(): void
    {
        $owner = $this->createUserWithId(1);
        $other = $this->createUserWithId(2);
        $measurement = (new Measurement())
            ->setUser($owner)
            ->setDate(new DateTimeImmutable('2026-11-25'))
            ->setWeight(80.0);

        $service = new MeasurementService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(MeasurementRepository::class),
            $this->createStub(ValidatorInterface::class)
        );

        try {
            $service->updateMeasurement($measurement, $other, ['date' => '2026-11-25', 'weight' => '81']);
            self::fail('Expected InvalidArgumentException on update.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('measurement.error.access_denied', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('measurement.error.access_denied');
        $service->deleteMeasurement($measurement, $other);
    }

    private function createUserWithId(int $id): User
    {
        $user = (new User())->setEmail("user$id@example.com")->setPassword('hashed');
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
