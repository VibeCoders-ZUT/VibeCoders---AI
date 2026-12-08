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

class WorkoutDeleteControllerTest extends WebTestCase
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

    private function rowsIn(EntityManagerInterface $em, string $table): int
    {
        return (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    /**
     * Trening z dwoma ćwiczeniami i trzema seriami oraz drugi, który ma pozostać po usunięciu.
     *
     * @return array{0: User, 1: Workout, 2: Workout}
     */
    private function seedWorkouts(EntityManagerInterface $em): array
    {
        $user = $this->createUser($em, 'delete@example.com');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $squat = (new Exercise())->setName('Przysiad')->setMuscleGroup('Nogi');
        $em->persist($bench);
        $em->persist($squat);

        $target = $this->createWorkout($em, $user, 'Push – klatka i barki', '2026-11-26');
        $this->addExercise($target, $bench, [[8, 80.0], [6, 82.5]]);
        $this->addExercise($target, $squat, [[5, 100.0]]);

        $other = $this->createWorkout($em, $user, 'Nogi i pośladki', '2026-11-23');
        $this->addExercise($other, $squat, [[10, 60.0]]);
        $em->flush();

        return [$user, $target, $other];
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/workouts/1/delete');

        self::assertResponseRedirects('/login');
    }

    public function testDialogOverDetailsPageDescribesWhatWillBeDeletedWithoutDeletingIt(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $target] = $this->seedWorkouts($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $target->getId() . '/delete');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog[data-delete-dialog][open]');
        self::assertSelectorTextContains('#delete-title', 'Usunąć trening?');
        $description = $crawler->filter('#delete-description')->text();
        self::assertStringContainsString('Push – klatka i barki', $description);
        self::assertStringContainsString('26.11.2026', $description);
        self::assertStringContainsString('ćwiczenia: 2', $description);
        self::assertStringContainsString('serie: 3', $description);
        self::assertStringContainsString('Tej operacji nie można cofnąć.', $description);

        // W tle zostaje podgląd treningu, zablokowany dla klawiatury i myszy.
        self::assertSelectorExists('.site-page[inert]');
        self::assertSelectorTextContains('h1', 'Push – klatka i barki');
        self::assertSame(
            '/dashboard/workouts/' . $target->getId(),
            $crawler->filter('a[data-delete-cancel]')->attr('href')
        );
        self::assertSame(
            '/dashboard/workouts/' . $target->getId() . '/delete',
            $crawler->filter('dialog form')->attr('action')
        );

        // Samo otwarcie okna nic nie usuwa.
        self::assertSame(2, $this->rowsIn($em, 'workout'));
        self::assertSame(3, $this->rowsIn($em, 'workout_exercise'));
        self::assertSame(4, $this->rowsIn($em, 'exercise_set'));
    }

    public function testDialogOverHistoryKeepsPageAndShowsListInBackground(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'history@example.com');
        for ($i = 1; $i <= 25; $i++) {
            $this->createWorkout($em, $user, 'Trening ' . $i, '2026-01-01 +' . $i . ' days');
        }
        $em->flush();
        $target = $em->getRepository(Workout::class)->findOneBy(['name' => 'Trening 2']);
        self::assertNotNull($target);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $target->getId() . '/delete?from=history&page=2');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog[data-delete-dialog]');
        self::assertSelectorExists('.site-page[inert]');
        self::assertCount(5, $crawler->filter('.workout-history-table tbody tr'));
        self::assertSame('/dashboard/workouts?page=2', $crawler->filter('a[data-delete-cancel]')->attr('href'));
        self::assertSame(
            '/dashboard/workouts/' . $target->getId() . '/delete?from=history&page=2',
            $crawler->filter('dialog form')->attr('action')
        );
    }

    public function testConfirmingDeletesWorkoutWithExercisesAndSetsAndReturnsToHistory(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $target, $other] = $this->seedWorkouts($em);
        $targetId = $target->getId();
        $otherId = $other->getId();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/' . $targetId . '/delete');
        $token = (string) $crawler->filter('dialog form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/workouts/' . $targetId . '/delete', ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertResponseRedirects('/dashboard/workouts');

        $em->clear();
        self::assertNull($em->find(Workout::class, $targetId));
        self::assertNotNull($em->find(Workout::class, $otherId));
        self::assertSame(1, $this->rowsIn($em, 'workout'));
        self::assertSame(1, $this->rowsIn($em, 'workout_exercise'));
        self::assertSame(1, $this->rowsIn($em, 'exercise_set'));
        self::assertSame([], $em->getConnection()->fetchAllAssociative('PRAGMA foreign_key_check'));

        $history = $client->followRedirect();
        self::assertSelectorTextContains('.ui-notice--success', 'Trening został usunięty.');
        $rows = $history->filter('.workout-history-table tbody tr');
        self::assertCount(1, $rows);
        self::assertStringContainsString('Nogi i pośladki', $rows->text());
        self::assertStringNotContainsString('Push – klatka i barki', (string) $client->getResponse()->getContent());
    }

    public function testConfirmingFromHistoryReturnsToTheSameHistoryPage(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'samepage@example.com');
        for ($i = 1; $i <= 25; $i++) {
            $this->createWorkout($em, $user, 'Trening ' . $i, '2026-01-01 +' . $i . ' days');
        }
        $em->flush();
        $target = $em->getRepository(Workout::class)->findOneBy(['name' => 'Trening 3']);
        self::assertNotNull($target);

        $client->loginUser($user);
        $url = '/dashboard/workouts/' . $target->getId() . '/delete?from=history&page=2';
        $crawler = $client->request('GET', $url);
        $token = (string) $crawler->filter('dialog form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', $url, ['_csrf_token' => $token]);

        self::assertResponseRedirects('/dashboard/workouts?page=2', Response::HTTP_SEE_OTHER);
        self::assertSame(24, $this->rowsIn($em, 'workout'));
    }

    public function testInvalidCsrfTokenDoesNotDeleteAndShowsError(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $target] = $this->seedWorkouts($em);

        $client->loginUser($user);
        $client->request('POST', '/dashboard/workouts/' . $target->getId() . '/delete', ['_csrf_token' => 'zły']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.ui-notice', 'Formularz wygasł');
        self::assertSelectorExists('dialog[data-delete-dialog]');
        self::assertSame(2, $this->rowsIn($em, 'workout'));
        self::assertSame(4, $this->rowsIn($em, 'exercise_set'));
    }

    public function testMissingTokenDoesNotDelete(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $target] = $this->seedWorkouts($em);

        $client->loginUser($user);
        $client->request('POST', '/dashboard/workouts/' . $target->getId() . '/delete');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(2, $this->rowsIn($em, 'workout'));
    }

    public function testOtherUserCannotOpenOrConfirmDeletionOfForeignWorkout(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [, $target] = $this->seedWorkouts($em);
        $intruder = $this->createUser($em, 'intruder@example.com');
        $em->flush();

        $client->loginUser($intruder);
        $client->request('GET', '/dashboard/workouts/' . $target->getId() . '/delete');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/dashboard/workouts/' . $target->getId() . '/delete', ['_csrf_token' => 'dowolny']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame(2, $this->rowsIn($em, 'workout'));
        self::assertSame(4, $this->rowsIn($em, 'exercise_set'));
    }

    public function testMissingWorkoutReturnsNotFound(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'missing@example.com');
        $em->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard/workouts/99999/delete');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testHistoryAndDetailsOfferDeleteActions(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $target] = $this->seedWorkouts($em);
        $id = $target->getId();

        $client->loginUser($user);
        $history = $client->request('GET', '/dashboard/workouts');
        self::assertSame(
            '/dashboard/workouts/' . $id . '/delete?from=history&page=1',
            $history->filter('td.workout-history-actions a.workout-icon-btn--danger')->eq(0)->attr('href')
        );

        $details = $client->request('GET', '/dashboard/workouts/' . $id);
        self::assertSame(
            '/dashboard/workouts/' . $id . '/delete',
            $details->filter('a.workout-btn--danger-outline')->attr('href')
        );
    }
}
