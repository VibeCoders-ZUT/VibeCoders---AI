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

class WorkoutHistoryControllerTest extends WebTestCase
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

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/workouts');

        self::assertResponseRedirects('/login');
    }

    public function testEmptyHistoryShowsMessageInsteadOfEmptyTable(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'empty@example.com');
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Historia treningów');
        self::assertSelectorTextContains('.workout-empty-state', 'Brak treningów');
        self::assertCount(0, $crawler->filter('.workout-history-table'));
        self::assertSelectorExists('a[href="/dashboard/workouts/new"]');
    }

    public function testListsWorkoutsNewestFirstWithDatesAndTotals(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'list@example.com');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $squat = (new Exercise())->setName('Przysiad')->setMuscleGroup('Nogi');
        $em->persist($bench);
        $em->persist($squat);

        $older = $this->createWorkout($em, $user, 'Nogi i pośladki', '2026-11-23');
        $newer = $this->createWorkout($em, $user, 'Push – klatka i barki', '2026-11-26');

        $benchEntry = (new WorkoutExercise())->setExercise($bench);
        $newer->addWorkoutExercise($benchEntry);
        $benchEntry->addExerciseSet((new ExerciseSet())->setSetNumber(1)->setRepetitions(8)->setWeight(80.0));
        $benchEntry->addExerciseSet((new ExerciseSet())->setSetNumber(2)->setRepetitions(6)->setWeight(82.5));
        $squatEntry = (new WorkoutExercise())->setExercise($squat);
        $newer->addWorkoutExercise($squatEntry);
        $squatEntry->addExerciseSet((new ExerciseSet())->setSetNumber(1)->setRepetitions(5)->setWeight(100.0));
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts');

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('.workout-history-table tbody tr');
        self::assertCount(2, $rows);

        $first = $rows->eq(0);
        self::assertStringContainsString('Push – klatka i barki', $first->filter('th')->text());
        self::assertStringContainsString('czwartek', $first->filter('th')->text());
        self::assertSame('26.11.2026', trim($first->filter('td')->eq(0)->text()));
        self::assertSame('2', trim($first->filter('td')->eq(1)->text()));
        self::assertSame('3', trim($first->filter('td')->eq(2)->text()));
        // 8 × 80 + 6 × 82,5 + 5 × 100 = 1635, zapis ze spacją tysięcy
        self::assertSame("1\u{00A0}635", trim($first->filter('td')->eq(3)->text()));
        $showUrl = '/dashboard/workouts/' . $newer->getId();
        self::assertSame($showUrl, $first->filter('th a')->attr('href'));
        self::assertSame($showUrl, $first->filter('td.workout-history-actions a')->eq(0)->attr('href'));
        self::assertSame($showUrl . '/edit', $first->filter('td.workout-history-actions a')->eq(1)->attr('href'));

        $second = $rows->eq(1);
        self::assertStringContainsString('Nogi i pośladki', $second->filter('th')->text());
        self::assertSame('23.11.2026', trim($second->filter('td')->eq(0)->text()));
        self::assertSame('0', trim($second->filter('td')->eq(3)->text()));
        self::assertNotNull($older->getId());
    }

    public function testShowsOnlyOwnWorkouts(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $owner = $this->createUser($em, 'owner@example.com');
        $other = $this->createUser($em, 'other@example.com');
        $this->createWorkout($em, $owner, 'Mój trening', '2026-11-20');
        $this->createWorkout($em, $other, 'Cudzy trening', '2026-11-21');
        $em->flush();

        $client->loginUser($owner);
        $client->request('GET', '/dashboard/workouts');

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Mój trening', $content);
        self::assertStringNotContainsString('Cudzy trening', $content);
    }

    public function testPaginatesByTwentyWithNavigationBetweenPages(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'pages@example.com');
        for ($i = 1; $i <= 45; $i++) {
            $this->createWorkout($em, $user, 'Trening ' . $i, '2026-01-01 +' . $i . ' days');
        }
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/dashboard/workouts');
        $rows = $crawler->filter('.workout-history-table tbody tr');
        self::assertCount(20, $rows);
        self::assertStringContainsString('Trening 45', $rows->eq(0)->text());
        self::assertSelectorTextContains('.ui-pagination-summary', 'Pokazano 1–20 z 45');
        self::assertSelectorTextContains('.ui-pagination-link.is-current', '1');
        self::assertSelectorExists('a.ui-pagination-link[href="/dashboard/workouts?page=2"]');
        self::assertSelectorExists('a.ui-pagination-link[href="/dashboard/workouts?page=3"]');
        self::assertSelectorNotExists('a[rel="prev"]');

        $crawler = $client->request('GET', '/dashboard/workouts?page=2');
        self::assertCount(20, $crawler->filter('.workout-history-table tbody tr'));
        self::assertSelectorTextContains('.ui-pagination-summary', 'Pokazano 21–40 z 45');
        self::assertSelectorExists('a[rel="prev"]');
        self::assertSelectorExists('a[rel="next"]');

        $crawler = $client->request('GET', '/dashboard/workouts?page=3');
        self::assertCount(5, $crawler->filter('.workout-history-table tbody tr'));
        self::assertSelectorTextContains('.ui-pagination-summary', 'Pokazano 41–45 z 45');
        self::assertSelectorNotExists('a[rel="next"]');
    }

    public function testInvalidPageNumbersFallBackToExistingPages(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'clamp@example.com');
        for ($i = 1; $i <= 21; $i++) {
            $this->createWorkout($em, $user, 'Trening ' . $i, '2026-02-01 +' . $i . ' days');
        }
        $em->flush();
        $client->loginUser($user);

        foreach (['abc', '0', '-3', '2.5'] as $value) {
            $crawler = $client->request('GET', '/dashboard/workouts?page=' . $value);
            self::assertResponseIsSuccessful();
            self::assertCount(20, $crawler->filter('.workout-history-table tbody tr'));
        }

        $crawler = $client->request('GET', '/dashboard/workouts?page[]=2');
        self::assertResponseIsSuccessful();
        self::assertCount(20, $crawler->filter('.workout-history-table tbody tr'));

        $crawler = $client->request('GET', '/dashboard/workouts?page=999');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.workout-history-table tbody tr'));
        self::assertSelectorTextContains('.ui-pagination-summary', 'Pokazano 21–21 z 21');
    }

    public function testLongHistoryCollapsesDistantPagesIntoEllipsis(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'long@example.com');
        for ($i = 1; $i <= 200; $i++) {
            $this->createWorkout($em, $user, 'Trening ' . $i, '2025-01-01 +' . $i . ' days');
        }
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/dashboard/workouts?page=5');

        self::assertCount(2, $crawler->filter('.ui-pagination-gap'));
        self::assertSelectorExists('a.ui-pagination-link[href="/dashboard/workouts?page=1"]');
        self::assertSelectorExists('a.ui-pagination-link[href="/dashboard/workouts?page=4"]');
        self::assertSelectorExists('a.ui-pagination-link[href="/dashboard/workouts?page=10"]');
        self::assertSelectorNotExists('a.ui-pagination-link[href="/dashboard/workouts?page=7"]');
    }

    public function testFiltersHistoryByNameAndDateRange(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'filter-history@example.com');
        $this->createWorkout($em, $user, 'Push A', '2026-11-10');
        $this->createWorkout($em, $user, 'Pull A', '2026-12-05');
        $this->createWorkout($em, $user, 'Push B', '2026-12-12');
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/dashboard/workouts?q=push');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.workout-history-table tbody tr'));

        $crawler = $client->request('GET', '/dashboard/workouts?from=2026-12-01&to=2026-12-31');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.workout-history-table tbody tr'));

        $crawler = $client->request('GET', '/dashboard/workouts?q=push&from=2026-12-01&to=2026-12-31');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.workout-history-table tbody tr'));
        self::assertStringContainsString('Push B', $crawler->filter('.workout-history-table tbody tr')->text());
    }
}
