<?php

namespace App\Tests\Service;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\Observation;
use App\Entity\User;
use App\Service\FormValidationException;
use App\Service\GoalService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GoalServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private GoalService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $connection = $this->entityManager->getConnection();
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertNotFalse($schema);

        $connection->executeStatement('PRAGMA foreign_keys = ON');
        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $connection->executeStatement($statement);
            }
        }

        $this->service = new GoalService(
            $this->entityManager,
            $this->entityManager->getRepository(Category::class),
            $this->entityManager->getRepository(Goal::class),
            $this->entityManager->getRepository(Observation::class)
        );
    }

    public function testCreatesGoalForOwnCategoryWithTargetAndDeadline(): void
    {
        $user = $this->createUser('create@example.com');
        $category = $this->createCategory($user, 'Wyciskanie na ławce');

        $goal = $this->service->createGoal($user, (string) $category->getId(), '100', $this->daysFromToday(30));

        self::assertNotNull($goal->getId());
        self::assertSame($category->getId(), $goal->getCategory()?->getId());
        self::assertSame(100.0, $goal->getTargetValue());
        self::assertSame($this->daysFromToday(30), $goal->getDeadline()?->format('Y-m-d'));
        self::assertFalse($goal->isAchieved());
        self::assertSame(1, $this->rows('goal'));
    }

    /**
     * @return iterable<string, array{0: string, 1: float}>
     */
    public static function targets(): iterable
    {
        yield 'przecinek dziesiętny' => ['82,5', 82.5];
        yield 'kropka dziesiętna' => ['82.5', 82.5];
        yield 'spacje tysięcy' => ['1 250', 1250.0];
        yield 'zaokrąglenie do dwóch miejsc' => ['82,456', 82.46];
        yield 'wartość ujemna' => ['-5', -5.0];
        yield 'zero' => ['0', 0.0];
        yield 'otaczające spacje' => ['  40  ', 40.0];
    }

    #[DataProvider('targets')]
    public function testParsesPolishNumberFormats(string $input, float $expected): void
    {
        $user = $this->createUser('number@example.com');
        $category = $this->createCategory($user, 'Masa ciała');

        $goal = $this->service->createGoal($user, (string) $category->getId(), $input, $this->daysFromToday(10));

        self::assertSame($expected, $goal->getTargetValue());
    }

    public function testAcceptsBothDateFormatsAndToday(): void
    {
        $user = $this->createUser('dates@example.com');
        $category = $this->createCategory($user, 'Obwód ramienia');
        $id = (string) $category->getId();

        $iso = $this->service->createGoal($user, $id, '40', $this->daysFromToday(5));
        $polish = $this->service->createGoal($user, $id, '40', $this->daysFromToday(5, 'd.m.Y'));
        $today = $this->service->createGoal($user, $id, '40', $this->service->todayDateString());

        self::assertSame($iso->getDeadline()?->format('Y-m-d'), $polish->getDeadline()?->format('Y-m-d'));
        self::assertSame($this->service->todayDateString(), $today->getDeadline()?->format('Y-m-d'));
    }

    public function testReportsEveryMissingFieldAtOnce(): void
    {
        $user = $this->createUser('missing@example.com');

        $errors = $this->errorsOf(fn () => $this->service->createGoal($user, '', '', ''));

        self::assertSame([
            'category' => 'goal.error.category_required',
            'target' => 'goal.error.target_required',
            'deadline' => 'goal.error.deadline_required',
        ], $errors);
        self::assertSame(0, $this->rows('goal'));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function invalidTargets(): iterable
    {
        yield 'tekst' => ['abc'];
        yield 'dwa przecinki' => ['1,2,3'];
        yield 'zapis naukowy' => ['1e5'];
        yield 'plus z przodu' => ['+5'];
        yield 'za duża wartość' => ['1000000000'];
        yield 'nieskończoność z długiej liczby' => [str_repeat('9', 400)];
    }

    #[DataProvider('invalidTargets')]
    public function testRejectsInvalidTargetValue(string $input): void
    {
        $user = $this->createUser('badtarget@example.com');
        $category = $this->createCategory($user, 'Kategoria');

        $errors = $this->errorsOf(
            fn () => $this->service->createGoal($user, (string) $category->getId(), $input, $this->daysFromToday(5))
        );

        self::assertSame(['target' => 'goal.error.target_invalid'], $errors);
    }

    public function testRejectsInvalidAndPastDeadlines(): void
    {
        $user = $this->createUser('deadline@example.com');
        $category = $this->createCategory($user, 'Kategoria');
        $id = (string) $category->getId();

        self::assertSame(
            ['deadline' => 'goal.error.deadline_invalid'],
            $this->errorsOf(fn () => $this->service->createGoal($user, $id, '10', '31.02.2030'))
        );
        self::assertSame(
            ['deadline' => 'goal.error.deadline_invalid'],
            $this->errorsOf(fn () => $this->service->createGoal($user, $id, '10', 'jutro'))
        );
        self::assertSame(
            ['deadline' => 'goal.error.deadline_past'],
            $this->errorsOf(fn () => $this->service->createGoal($user, $id, '10', $this->daysFromToday(-1)))
        );
        self::assertSame(0, $this->rows('goal'));
    }

    public function testForeignOrUnknownCategoryIsRejectedWithoutRevealingItExists(): void
    {
        $owner = $this->createUser('owner@example.com');
        $intruder = $this->createUser('intruder@example.com');
        $foreign = $this->createCategory($owner, 'Prywatna');
        $deadline = $this->daysFromToday(20);

        foreach ([(string) $foreign->getId(), '99999', 'abc', '1 OR 1=1', '-1'] as $input) {
            self::assertSame(
                ['category' => 'goal.error.category_invalid'],
                $this->errorsOf(fn () => $this->service->createGoal($intruder, $input, '10', $deadline)),
                'Kategoria: ' . $input
            );
        }

        self::assertSame(0, $this->rows('goal'));
    }

    public function testUpdateChangesCategoryTargetAndDeadline(): void
    {
        $user = $this->createUser('update@example.com');
        $bench = $this->createCategory($user, 'Wyciskanie');
        $squat = $this->createCategory($user, 'Przysiad');
        $goal = $this->service->createGoal($user, (string) $bench->getId(), '100', $this->daysFromToday(30));

        $this->service->updateGoal($goal, $user, (string) $squat->getId(), '120,5', $this->daysFromToday(60));
        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(Goal::class, $goal->getId());
        self::assertNotNull($reloaded);
        self::assertSame($squat->getId(), $reloaded->getCategory()?->getId());
        self::assertSame(120.5, $reloaded->getTargetValue());
        self::assertSame($this->daysFromToday(60), $reloaded->getDeadline()?->format('Y-m-d'));
        self::assertSame(1, $this->rows('goal'));
    }

    public function testUpdateRejectsInvalidDataAndKeepsGoalUnchanged(): void
    {
        $user = $this->createUser('keep@example.com');
        $category = $this->createCategory($user, 'Kategoria');
        $goal = $this->service->createGoal($user, (string) $category->getId(), '50', $this->daysFromToday(30));

        $errors = $this->errorsOf(fn () => $this->service->updateGoal($goal, $user, '', 'x', '01.01.2000'));

        self::assertSame([
            'category' => 'goal.error.category_required',
            'target' => 'goal.error.target_invalid',
            'deadline' => 'goal.error.deadline_past',
        ], $errors);
        $this->entityManager->clear();
        $reloaded = $this->entityManager->find(Goal::class, $goal->getId());
        self::assertSame(50.0, $reloaded?->getTargetValue());
    }

    public function testUserCannotMoveGoalToForeignCategoryOrTouchForeignGoal(): void
    {
        $owner = $this->createUser('own@example.com');
        $intruder = $this->createUser('intr@example.com');
        $ownCategory = $this->createCategory($owner, 'Moja');
        $intruderCategory = $this->createCategory($intruder, 'Intruza');
        $goal = $this->service->createGoal($owner, (string) $ownCategory->getId(), '10', $this->daysFromToday(10));

        // Edycja cudzego celu.
        try {
            $this->service->updateGoal(
                $goal,
                $intruder,
                (string) $intruderCategory->getId(),
                '999',
                $this->daysFromToday(10)
            );
            self::fail('Oczekiwano odmowy dostępu.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('goal.error.access_denied', $exception->getMessage());
        }

        // Przeniesienie własnego celu do cudzej kategorii.
        self::assertSame(
            ['category' => 'goal.error.category_invalid'],
            $this->errorsOf(fn () => $this->service->updateGoal(
                $goal,
                $owner,
                (string) $intruderCategory->getId(),
                '10',
                $this->daysFromToday(10)
            ))
        );

        $this->entityManager->clear();
        $reloaded = $this->entityManager->find(Goal::class, $goal->getId());
        self::assertSame($ownCategory->getId(), $reloaded?->getCategory()?->getId());
        self::assertSame(10.0, $reloaded?->getTargetValue());
    }

    public function testDeleteRemovesOnlyTheGoalAndKeepsCategoryWithObservations(): void
    {
        $user = $this->createUser('delete@example.com');
        $category = $this->createCategory($user, 'Wyciskanie');
        $this->entityManager->persist(
            (new Observation())->setCategory($category)->setDate(new DateTimeImmutable('2026-05-01'))->setValue(80.0)
        );
        $this->entityManager->flush();
        $goal = $this->service->createGoal($user, (string) $category->getId(), '100', $this->daysFromToday(30));
        $other = $this->service->createGoal($user, (string) $category->getId(), '110', $this->daysFromToday(40));

        $this->service->deleteGoal($goal, $user);

        self::assertSame(1, $this->rows('goal'));
        self::assertSame($other->getId(), (int) $this->entityManager->getConnection()->fetchOne('SELECT id FROM goal'));
        self::assertSame(1, $this->rows('category'));
        self::assertSame(1, $this->rows('observation'));
    }

    public function testDeleteOfForeignGoalIsDenied(): void
    {
        $owner = $this->createUser('keepowner@example.com');
        $intruder = $this->createUser('deleter@example.com');
        $category = $this->createCategory($owner, 'Cudza');
        $goal = $this->service->createGoal($owner, (string) $category->getId(), '10', $this->daysFromToday(10));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('goal.error.access_denied');

        try {
            $this->service->deleteGoal($goal, $intruder);
        } finally {
            self::assertSame(1, $this->rows('goal'));
        }
    }

    public function testDeletingCategoryRemovesItsGoals(): void
    {
        $user = $this->createUser('cascade@example.com');
        $category = $this->createCategory($user, 'Do usunięcia');
        $this->service->createGoal($user, (string) $category->getId(), '10', $this->daysFromToday(10));

        $this->entityManager->remove($category);
        $this->entityManager->flush();

        self::assertSame(0, $this->rows('goal'));
    }

    private function createUser(string $email): User
    {
        $user = (new User())->setEmail($email)->setPassword('hashed');
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createCategory(User $user, string $name): Category
    {
        $category = (new Category())->setUser($user)->setName($name);
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    private function daysFromToday(int $days, string $format = 'Y-m-d'): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone(GoalService::TIMEZONE)))
            ->modify(sprintf('%+d days', $days))
            ->format($format);
    }

    private function rows(string $table): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    /**
     * @return array<string, string>
     */
    private function errorsOf(callable $action): array
    {
        try {
            $action();
        } catch (FormValidationException $exception) {
            return $exception->errors;
        }

        self::fail('Oczekiwano FormValidationException.');
    }
}
