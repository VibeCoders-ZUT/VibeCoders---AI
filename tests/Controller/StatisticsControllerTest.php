<?php

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Service\StatisticsDataService;
use App\Service\WorkoutStatisticsService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StatisticsControllerTest extends WebTestCase
{
    private function resetDatabase(
        KernelBrowser $client
    ): EntityManagerInterface {
        $client->disableReboot();

        $em = $client->getContainer()->get(
            EntityManagerInterface::class
        );

        $connection = $em->getConnection();

        $schema = file_get_contents(
            dirname(__DIR__, 2) . '/database/schema.sql'
        );

        self::assertNotFalse($schema);

        $connection->executeStatement(
            'PRAGMA foreign_keys = ON'
        );

        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $connection->executeStatement($statement);
            }
        }

        return $em;
    }

    public function testWorkoutStatisticsAndComparison(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        // Utworzenie dwóch niezależnych użytkowników.
        $user = (new User())
            ->setEmail('statistics@example.com')
            ->setPassword('hashed');

        $otherUser = (new User())
            ->setEmail('foreign-statistics@example.com')
            ->setPassword('hashed');

        $exercise = (new Exercise())
            ->setName('Wyciskanie testowe')
            ->setMuscleGroup('Klatka piersiowa');

        $em->persist($user);
        $em->persist($otherUser);
        $em->persist($exercise);

        $workouts = [];

        // Utworzenie treningów z różnymi ciężarami.
        foreach (
            [
            [
                $user,
                '2026-12-01',
                [[60.0, 10], [70.0, 8]],
            ],
            [
                $user,
                '2026-12-10',
                [[80.0, 4], [80.0, 6], [60.0, 10]],
            ],
            [
                $otherUser,
                '2026-12-10',
                [[200.0, 10]],
            ],
            ] as [$owner, $date, $sets]
        ) {
            $workout = (new Workout())
                ->setUser($owner)
                ->setName('Trening testowy')
                ->setDate(new DateTimeImmutable($date));

            $workoutExercise = (new WorkoutExercise())
                ->setWorkout($workout)
                ->setExercise($exercise);

            $em->persist($workout);
            $em->persist($workoutExercise);

            foreach ($sets as $index => [$weight, $reps]) {
                $set = (new ExerciseSet())
                    ->setWorkoutExercise($workoutExercise)
                    ->setSetNumber($index + 1)
                    ->setWeight($weight)
                    ->setRepetitions($reps);

                $em->persist($set);
            }

            $workouts[] = $workout;
        }

        $em->flush();

        $client->loginUser($user);

        $service = $client->getContainer()->get(
            WorkoutStatisticsService::class
        );

        $statistics = $service->getStatistics(
            $user,
            $exercise->getId(),
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-11')
        );

        // Sprawdzenie liczby treningów i obciążeń.
        self::assertSame(2, $statistics['workout_count']);
        self::assertSame(2, $statistics['exercise_workout_count']);
        self::assertSame(70.0, $statistics['first_weight']);
        self::assertSame(80.0, $statistics['latest_weight']);
        self::assertSame(80.0, $statistics['best_weight']);
        self::assertSame(10.0, $statistics['total_progress']);
        self::assertSame(10.0, $statistics['last_progress']);

        // Sprawdzenie najlepszej serii i objętości.
        $latest = $statistics['workouts'][0];

        self::assertSame(6, $latest['best_set_repetitions']);
        self::assertSame(3, $latest['set_count']);
        self::assertSame(1400.0, $latest['volume']);
        self::assertSame(20, $latest['repetitions']);

        // Dane wykresu obciążenia.
        self::assertSame([
            ['date' => '2026-12-01', 'value' => 70.0],
            ['date' => '2026-12-10', 'value' => 80.0],
        ], $statistics['points']);

        // Sprawdzenie grupowania treningów według tygodni.
        $dataService = $client->getContainer()->get(
            StatisticsDataService::class
        );

        $weekly = $dataService->getWeeklyWorkoutCounts(
            $user,
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-11')
        );

        self::assertSame([
            ['date' => '2026-11-30', 'value' => 1],
            ['date' => '2026-12-07', 'value' => 1],
        ], $weekly);

        $url = '/dashboard/statistics';

        $query = [
            'exercise' => $exercise->getId(),
            'from' => '2026-12-01',
            'to' => '2026-12-11',
            'compare' => [
                $workouts[0]->getId(),
                $workouts[1]->getId(),
            ],
        ];

        // Poprawne porównanie dwóch własnych treningów.
        $crawler = $client->request(
            'GET',
            $url . '?' . http_build_query($query)
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            3,
            $crawler->filter('.statistics-comparison-card')
        );

        self::assertSelectorTextContains(
            '.statistics-comparison-card--difference',
            '+10'
        );

        self::assertSelectorTextContains(
            '.statistics-table',
            'Najlepsza seria'
        );

        self::assertSelectorTextContains(
            '.statistics-table',
            '6 × 80 kg'
        );

        // Próba porównania z treningiem innego użytkownika.
        $query['compare'] = [
            $workouts[0]->getId(),
            $workouts[2]->getId(),
        ];

        $crawler = $client->request(
            'GET',
            $url . '?' . http_build_query($query)
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorExists(
            '.observation-filter-error'
        );

        self::assertCount(
            0,
            $crawler->filter('.statistics-comparison-card')
        );

        // Brak danych w wybranym zakresie dat.
        $client->request(
            'GET',
            $url . '?' . http_build_query([
                'exercise' => $exercise->getId(),
                'from' => '2020-01-01',
                'to' => '2020-01-31',
            ])
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.time-chart-empty');
    }

    public function testEmptyExerciseCatalog(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())
            ->setEmail('empty-statistics@example.com')
            ->setPassword('hashed');

        $em->persist($user);
        $em->flush();

        $client->loginUser($user);

        $client->request('GET', '/dashboard/statistics');

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Brak ćwiczeń do analizy.'
        );
    }
}
