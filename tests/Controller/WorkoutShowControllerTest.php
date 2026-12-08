<?php

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class WorkoutShowControllerTest extends WebTestCase
{
    private function resetDatabase(KernelBrowser $client): EntityManagerInterface
    {
        $client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertNotFalse($schema);

        $connection->executeStatement('PRAGMA foreign_keys = ON');
        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $connection->executeStatement($statement);
            }
        }

        return $em;
    }

    private function createUser(EntityManagerInterface $em, string $email): User
    {
        $user = (new User())->setEmail($email)->setPassword('hashed');
        $em->persist($user);

        return $user;
    }

    private function createWorkout(EntityManagerInterface $em, User $user, string $name, string $date): Workout
    {
        $workout = (new Workout())->setUser($user)->setName($name)->setDate(new DateTimeImmutable($date));
        $em->persist($workout);

        return $workout;
    }

    /**
     * @param list<array{0: int, 1: float}> $sets
     */
    private function addExercise(Workout $workout, Exercise $exercise, array $sets): void
    {
        $entry = (new WorkoutExercise())->setExercise($exercise);
        $workout->addWorkoutExercise($entry);

        foreach ($sets as $index => [$repetitions, $weight]) {
            $entry->addExerciseSet(
                (new ExerciseSet())->setSetNumber($index + 1)->setRepetitions($repetitions)->setWeight($weight)
            );
        }
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/workouts/1');

        self::assertResponseRedirects('/login');
    }

    public function testShowsWorkoutDetailsWithExercisesSetsAndTotals(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'details@example.com');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $squat = (new Exercise())->setName('Przysiad')->setMuscleGroup('Nogi');
        $em->persist($bench);
        $em->persist($squat);

        $workout = $this->createWorkout($em, $user, 'Push – klatka i barki', '2026-11-26');
        $this->addExercise($workout, $bench, [[8, 80.0], [6, 82.5]]);
        $this->addExercise($workout, $squat, [[5, 100.0]]);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $workout->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Push – klatka i barki');
        self::assertSelectorTextContains('.workout-eyebrow', 'czwartek, 26.11.2026');
        self::assertSelectorExists('a[href="/dashboard/workouts"]');
        self::assertSelectorExists('a[href="/dashboard/workouts/' . $workout->getId() . '/edit"]');

        $metrics = $crawler->filter('.workout-metric dd');
        self::assertSame('26.11.2026', trim($metrics->eq(0)->text()));
        self::assertSame('2', trim($metrics->eq(1)->text()));
        self::assertSame('3', trim($metrics->eq(2)->text()));
        // 8 × 80 + 6 × 82,5 + 5 × 100 = 1635
        self::assertStringContainsString("1\u{00A0}635", $metrics->eq(3)->text());

        $cards = $crawler->filter('.workout-detail-grid section');
        self::assertCount(2, $cards);
        self::assertStringContainsString('Wyciskanie sztangi', $cards->eq(0)->filter('h2')->text());
        self::assertStringContainsString('Klatka piersiowa', $cards->eq(0)->text());

        $rows = $cards->eq(0)->filter('tbody tr');
        self::assertCount(2, $rows);
        self::assertSame('Seria 1', trim($rows->eq(0)->filter('th')->text()));
        self::assertSame('8', trim($rows->eq(0)->filter('td')->eq(0)->text()));
        self::assertSame('80', trim($rows->eq(0)->filter('td')->eq(1)->text()));
        self::assertSame('640', trim($rows->eq(0)->filter('td')->eq(2)->text()));
        self::assertSame('82,5', trim($rows->eq(1)->filter('td')->eq(1)->text()));
        self::assertSame('495', trim($rows->eq(1)->filter('td')->eq(2)->text()));
        $firstFoot = $cards->eq(0)->filter('.workout-detail-card-foot')->text();
        $secondFoot = $cards->eq(1)->filter('.workout-detail-card-foot')->text();
        self::assertStringContainsString('2 serie', $firstFoot);
        self::assertStringContainsString("Razem: 1\u{00A0}135 kg", $firstFoot);
        self::assertStringContainsString('1 seria', $secondFoot);
    }

    public function testSetCountUsesCorrectPolishPlural(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'plural@example.com');
        $exercise = (new Exercise())->setName('Brzuszki')->setMuscleGroup('Brzuch');
        $em->persist($exercise);

        $forms = [
            1 => '1 seria', 2 => '2 serie', 4 => '4 serie', 5 => '5 serii', 12 => '12 serii',
            14 => '14 serii', 22 => '22 serie', 25 => '25 serii',
        ];
        $ids = [];
        foreach ($forms as $count => $expected) {
            $workout = $this->createWorkout($em, $user, 'Trening ' . $count, '2026-10-01');
            $this->addExercise($workout, $exercise, array_fill(0, $count, [10, 20.0]));
            $ids[$count] = $workout;
        }
        $em->flush();
        $client->loginUser($user);

        foreach ($forms as $count => $expected) {
            $client->request('GET', '/dashboard/workouts/' . $ids[$count]->getId());
            self::assertStringContainsString(
                $expected,
                $client->getCrawler()->filter('.workout-detail-card-foot')->text(),
                'Odmiana dla liczby serii: ' . $count
            );
        }
    }

    public function testWorkoutWithoutExercisesShowsMessage(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'noexercises@example.com');
        $workout = $this->createWorkout($em, $user, 'Pusty trening', '2026-09-01');
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $workout->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.workout-empty-state', 'Ten trening nie ma zapisanych ćwiczeń.');
        self::assertCount(0, $crawler->filter('.workout-detail-grid'));
        self::assertSame('0', trim($crawler->filter('.workout-metric dd')->eq(1)->text()));
    }

    public function testOtherUserReceivesForbiddenForForeignWorkout(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $owner = $this->createUser($em, 'owner@example.com');
        $intruder = $this->createUser($em, 'intruder@example.com');
        $workout = $this->createWorkout($em, $owner, 'Prywatny trening', '2026-08-01');
        $em->flush();

        $client->loginUser($intruder);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $workout->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertCount(0, $crawler->filter('.workout-metrics'));
        self::assertCount(0, $crawler->filter('.workout-detail-grid'));
    }

    public function testMissingWorkoutReturnsNotFound(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'missing@example.com');
        $em->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard/workouts/99999');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testNonNumericIdIsNotARoute(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'nonnumeric@example.com');
        $em->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard/workouts/abc');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
