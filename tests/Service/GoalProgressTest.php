<?php

namespace App\Tests\Service;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\Observation;
use App\Entity\User;
use App\Service\GoalProgress;
use App\Service\GoalService;
use App\Service\ObservationService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class GoalProgressTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private GoalService $goals;
    private ObservationService $observations;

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

        $this->goals = new GoalService(
            $this->entityManager,
            $this->entityManager->getRepository(Category::class),
            $this->entityManager->getRepository(Goal::class),
            $this->entityManager->getRepository(Observation::class)
        );
        $this->observations = new ObservationService(
            $this->entityManager,
            self::getContainer()->get(ValidatorInterface::class),
            $this->goals
        );
    }

    public function testCategoryWithoutObservationsHasNoData(): void
    {
        $user = $this->createUser('nodata@example.com');
        $goal = $this->createGoal($this->createCategory($user, 'Pusta'), 100.0, 30);

        $progress = $this->progressOf($goal);

        self::assertFalse($progress->hasData);
        self::assertNull($progress->current);
        self::assertNull($progress->start);
        self::assertNull($progress->percent);
        self::assertNull($progress->remaining);
        self::assertNull($progress->direction);
        self::assertSame(100.0, $progress->target);
        self::assertFalse($progress->achieved);
    }

    public function testProgressTowardHigherTarget(): void
    {
        $user = $this->createUser('increase@example.com');
        $category = $this->createCategory($user, 'Wyciskanie');
        $this->observe($category, '2026-03-05', 70.0);
        $this->observe($category, '2026-06-01', 77.5);
        $this->observe($category, '2026-11-26', 85.0);
        $goal = $this->createGoal($category, 100.0, 120);

        $progress = $this->progressOf($goal);

        self::assertTrue($progress->hasData);
        self::assertSame(GoalProgress::INCREASE, $progress->direction);
        self::assertSame(70.0, $progress->start);
        self::assertSame(85.0, $progress->current);
        self::assertSame('2026-11-26', $progress->latestDate);
        self::assertSame(50, $progress->percent);
        self::assertSame(15.0, $progress->remaining);
        self::assertFalse($progress->achieved);
    }

    public function testProgressTowardLowerTarget(): void
    {
        $user = $this->createUser('decrease@example.com');
        $category = $this->createCategory($user, 'Masa ciała');
        $this->observe($category, '2026-03-04', 84.2);
        $this->observe($category, '2026-11-25', 80.6);
        $goal = $this->createGoal($category, 78.0, 90);

        $progress = $this->progressOf($goal);

        self::assertSame(GoalProgress::DECREASE, $progress->direction);
        self::assertSame(58, $progress->percent);
        self::assertSame(2.6, $progress->remaining);
        self::assertFalse($progress->achieved);
    }

    public function testPercentIsRoundedDownAndReachesHundredOnlyWhenAchieved(): void
    {
        $user = $this->createUser('rounding@example.com');
        $category = $this->createCategory($user, 'Prawie');
        $this->observe($category, '2026-01-01', 0.0);
        $this->observe($category, '2026-02-01', 99.9);
        $goal = $this->createGoal($category, 100.0, 30);

        self::assertSame(99, $this->progressOf($goal)->percent);
    }

    public function testMovingAwayFromTargetShowsZeroPercent(): void
    {
        $user = $this->createUser('regress@example.com');
        $category = $this->createCategory($user, 'Cofanie');
        $this->observe($category, '2026-01-01', 70.0);
        $this->observe($category, '2026-02-01', 60.0);
        $goal = $this->createGoal($category, 100.0, 30);

        $progress = $this->progressOf($goal);

        self::assertSame(0, $progress->percent);
        self::assertSame(40.0, $progress->remaining);
    }

    public function testSavingObservationThatReachesTargetMarksGoalAchieved(): void
    {
        $user = $this->createUser('achieve@example.com');
        $category = $this->createCategory($user, 'Wyciskanie');
        $this->observations->createObservation($category, $user, '2026-03-05', '70');
        $goal = $this->goals->createGoal($user, (string) $category->getId(), '100', $this->daysFromToday(60));
        self::assertFalse($goal->isAchieved());

        $this->observations->createObservation($category, $user, '2026-06-01', '90');
        $this->entityManager->refresh($goal);
        self::assertFalse($goal->isAchieved(), 'Obserwacja poniżej celu nie osiąga celu.');

        $this->observations->createObservation($category, $user, '2026-07-01', '100');
        $this->entityManager->refresh($goal);
        self::assertTrue($goal->isAchieved(), 'Obserwacja równa wartości docelowej osiąga cel.');

        $progress = $this->progressOf($goal);
        self::assertTrue($progress->achieved);
        self::assertSame(100, $progress->percent);
        self::assertSame(0.0, $progress->remaining);
    }

    public function testDecreasingGoalIsAchievedWhenValueFallsToTarget(): void
    {
        $user = $this->createUser('lose@example.com');
        $category = $this->createCategory($user, 'Masa ciała');
        $this->observations->createObservation($category, $user, '2026-03-04', '84,2');
        $goal = $this->goals->createGoal($user, (string) $category->getId(), '78', $this->daysFromToday(90));

        $this->observations->createObservation($category, $user, '2026-09-01', '78,5');
        $this->entityManager->refresh($goal);
        self::assertFalse($goal->isAchieved());

        $this->observations->createObservation($category, $user, '2026-10-01', '77,9');
        $this->entityManager->refresh($goal);
        self::assertTrue($goal->isAchieved());
    }

    public function testEditingObservationCanAchieveGoal(): void
    {
        $user = $this->createUser('edit@example.com');
        $category = $this->createCategory($user, 'Podciąganie');
        $first = $this->observations->createObservation($category, $user, '2026-01-01', '5');
        $second = $this->observations->createObservation($category, $user, '2026-02-01', '8');
        $goal = $this->goals->createGoal($user, (string) $category->getId(), '12', $this->daysFromToday(60));
        self::assertFalse($goal->isAchieved());

        $this->observations->updateObservation($second, $user, '2026-02-01', '12');
        $this->entityManager->refresh($goal);

        self::assertTrue($goal->isAchieved());
        self::assertNotNull($first->getId());
    }

    public function testOnlyGoalsWhoseTargetWasReachedAreAchieved(): void
    {
        $user = $this->createUser('several@example.com');
        $category = $this->createCategory($user, 'Przysiad');
        $other = $this->createCategory($user, 'Inna');
        $this->observations->createObservation($category, $user, '2026-01-01', '60');
        $easy = $this->goals->createGoal($user, (string) $category->getId(), '80', $this->daysFromToday(30));
        $hard = $this->goals->createGoal($user, (string) $category->getId(), '120', $this->daysFromToday(30));
        $unrelated = $this->goals->createGoal($user, (string) $other->getId(), '50', $this->daysFromToday(30));

        $this->observations->createObservation($category, $user, '2026-02-01', '85');
        foreach ([$easy, $hard, $unrelated] as $goal) {
            $this->entityManager->refresh($goal);
        }

        self::assertTrue($easy->isAchieved());
        self::assertFalse($hard->isAchieved());
        self::assertFalse($unrelated->isAchieved());
    }

    public function testEvaluateCategoryReportsHowManyGoalsWereNewlyAchieved(): void
    {
        $user = $this->createUser('count@example.com');
        $category = $this->createCategory($user, 'Licznik');
        $empty = $this->createCategory($user, 'Bez danych');
        $this->observe($category, '2026-01-01', 10.0);
        $this->observe($category, '2026-02-01', 50.0);
        $this->createGoal($category, 40.0, 30);
        $this->createGoal($category, 45.0, 30);
        $this->createGoal($category, 90.0, 30);
        $this->createGoal($empty, 1.0, 30);

        self::assertSame(2, $this->goals->evaluateCategory($category));
        self::assertSame(0, $this->goals->evaluateCategory($category), 'Drugie wywołanie nic nie zmienia.');
        self::assertSame(0, $this->goals->evaluateCategory($empty));
    }

    public function testGoalAlreadyMetByExistingObservationsIsAchievedOnCreation(): void
    {
        $user = $this->createUser('already@example.com');
        $category = $this->createCategory($user, 'Rekord');
        $this->observations->createObservation($category, $user, '2026-01-01', '70');
        $this->observations->createObservation($category, $user, '2026-02-01', '105');

        $goal = $this->goals->createGoal($user, (string) $category->getId(), '100', $this->daysFromToday(30));

        self::assertTrue($goal->isAchieved());
    }

    public function testTargetEqualToFirstObservationIsAchievedImmediately(): void
    {
        $user = $this->createUser('equal@example.com');
        $category = $this->createCategory($user, 'Start');
        $this->observations->createObservation($category, $user, '2026-01-01', '80');

        $goal = $this->goals->createGoal($user, (string) $category->getId(), '80', $this->daysFromToday(30));

        self::assertTrue($goal->isAchieved());
        self::assertSame(100, $this->progressOf($goal)->percent);
    }

    public function testBestResultKeepsGoalAchievedEvenIfLatestValueIsLower(): void
    {
        $user = $this->createUser('best@example.com');
        $category = $this->createCategory($user, 'Rekord');
        $this->observe($category, '2026-01-01', 70.0);
        $this->observe($category, '2026-02-01', 105.0);
        $this->observe($category, '2026-03-01', 95.0);
        $goal = $this->createGoal($category, 100.0, 30);
        $this->goals->evaluateCategory($category);
        $this->entityManager->refresh($goal);

        $progress = $this->progressOf($goal);

        self::assertTrue($goal->isAchieved());
        self::assertSame(95.0, $progress->current);
        self::assertSame(100, $progress->percent);
    }

    public function testEditingTargetRecalculatesWhetherGoalIsAchieved(): void
    {
        $user = $this->createUser('retarget@example.com');
        $category = $this->createCategory($user, 'Zmiana celu');
        $this->observations->createObservation($category, $user, '2026-01-01', '70');
        $this->observations->createObservation($category, $user, '2026-02-01', '105');
        $id = (string) $category->getId();

        $goal = $this->goals->createGoal($user, $id, '100', $this->daysFromToday(30));
        self::assertTrue($goal->isAchieved());

        $this->goals->updateGoal($goal, $user, $id, '120', $this->daysFromToday(30));
        self::assertFalse($goal->isAchieved(), 'Podniesienie celu ponad najlepszy wynik cofa osiągnięcie.');

        $this->goals->updateGoal($goal, $user, $id, '90', $this->daysFromToday(30));
        self::assertTrue($goal->isAchieved(), 'Obniżenie celu poniżej najlepszego wyniku go osiąga.');
    }

    public function testDeletingObservationDoesNotRevokeAchievement(): void
    {
        $user = $this->createUser('keepachieved@example.com');
        $category = $this->createCategory($user, 'Zostaje');
        $this->observations->createObservation($category, $user, '2026-01-01', '70');
        $top = $this->observations->createObservation($category, $user, '2026-02-01', '100');
        $goal = $this->goals->createGoal($user, (string) $category->getId(), '100', $this->daysFromToday(30));
        self::assertTrue($goal->isAchieved());

        $this->observations->deleteObservation($top, $user);
        $this->entityManager->refresh($goal);

        self::assertTrue($goal->isAchieved());
    }

    public function testDeadlineCountdownAndOverdueFlag(): void
    {
        $user = $this->createUser('deadline@example.com');
        $category = $this->createCategory($user, 'Terminy');
        $this->observe($category, '2026-01-01', 10.0);
        $future = $this->createGoal($category, 50.0, 10);
        $today = $this->createGoal($category, 50.0, 0);
        $overdue = $this->createGoal($category, 50.0, -3);

        $map = [];
        foreach ($this->goals->buildProgress([$future, $today, $overdue]) as $progress) {
            $map[$progress->goal->getId()] = $progress;
        }

        self::assertSame(10, $map[$future->getId()]->daysLeft);
        self::assertFalse($map[$future->getId()]->overdue);
        self::assertSame(0, $map[$today->getId()]->daysLeft);
        self::assertFalse($map[$today->getId()]->overdue);
        self::assertSame(-3, $map[$overdue->getId()]->daysLeft);
        self::assertTrue($map[$overdue->getId()]->overdue);
    }

    public function testAchievedGoalIsNeverOverdue(): void
    {
        $user = $this->createUser('doneoverdue@example.com');
        $category = $this->createCategory($user, 'Po terminie');
        $this->observe($category, '2026-01-01', 10.0);
        $this->observe($category, '2026-02-01', 60.0);
        $goal = $this->createGoal($category, 50.0, -5, true);

        $progress = $this->progressOf($goal);

        self::assertTrue($progress->achieved);
        self::assertFalse($progress->overdue);
    }

    public function testListSplitsActiveAndAchievedAndIsolatesUsers(): void
    {
        $user = $this->createUser('list@example.com');
        $other = $this->createUser('someone@example.com');
        $category = $this->createCategory($user, 'Lista');
        $foreign = $this->createCategory($other, 'Cudza');
        $this->observe($category, '2026-01-01', 10.0);

        $lateActive = $this->createGoal($category, 50.0, 90);
        $soonActive = $this->createGoal($category, 40.0, 10);
        $doneEarly = $this->createGoal($category, 5.0, 20, true);
        $doneLate = $this->createGoal($category, 6.0, 80, true);
        $this->createGoal($foreign, 1.0, 10);

        $list = $this->goals->listForUser($user);

        self::assertSame(
            [$soonActive->getId(), $lateActive->getId()],
            array_map(static fn (GoalProgress $p): ?int => $p->goal->getId(), $list['active'])
        );
        self::assertSame(
            [$doneLate->getId(), $doneEarly->getId()],
            array_map(static fn (GoalProgress $p): ?int => $p->goal->getId(), $list['achieved'])
        );

        $newcomer = $this->createUser('newcomer@example.com');
        self::assertSame(['active' => [], 'achieved' => []], $this->goals->listForUser($newcomer));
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

    private function observe(Category $category, string $date, float $value): void
    {
        $this->entityManager->persist(
            (new Observation())->setCategory($category)->setDate(new DateTimeImmutable($date))->setValue($value)
        );
        $this->entityManager->flush();
    }

    /**
     * Tworzy cel bezpośrednio w bazie, z dowolnym terminem (także przeszłym) i stanem osiągnięcia.
     */
    private function createGoal(Category $category, float $target, int $daysFromToday, bool $achieved = false): Goal
    {
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline(new DateTimeImmutable($this->daysFromToday($daysFromToday)))
            ->setAchieved($achieved);
        $this->entityManager->persist($goal);
        $this->entityManager->flush();

        return $goal;
    }

    private function progressOf(Goal $goal): GoalProgress
    {
        return $this->goals->buildProgress([$goal])[0];
    }

    private function daysFromToday(int $days): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone(GoalService::TIMEZONE)))
            ->modify(sprintf('%+d days', $days))
            ->format('Y-m-d');
    }
}
