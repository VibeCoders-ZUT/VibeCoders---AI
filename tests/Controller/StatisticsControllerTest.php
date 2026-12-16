<?php

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\Measurement;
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
                '2020-12-01',
                [[60.0, 10], [70.0, 8]],
            ],
            [
                $user,
                '2020-12-10',
                [[80.0, 4], [80.0, 6], [60.0, 10]],
            ],
            [
                $otherUser,
                '2020-12-10',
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
            new DateTimeImmutable('2020-12-01'),
            new DateTimeImmutable('2020-12-11')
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
            ['date' => '2020-12-01', 'value' => 70.0],
            ['date' => '2020-12-10', 'value' => 80.0],
        ], $statistics['points']);

        // Sprawdzenie grupowania treningów według tygodni.
        $dataService = $client->getContainer()->get(
            StatisticsDataService::class
        );

        $weekly = $dataService->getWeeklyWorkoutCounts(
            $user,
            new DateTimeImmutable('2020-12-01'),
            new DateTimeImmutable('2020-12-11')
        );

        self::assertSame([
            ['date' => '2020-11-30', 'value' => 1],
            ['date' => '2020-12-07', 'value' => 1],
        ], $weekly);

        $url = '/dashboard/statistics';

        $query = [
            'exercise' => $exercise->getId(),
            'from' => '2020-12-01',
            'to' => '2020-12-11',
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

        $crawler = $client->request('GET', '/dashboard/statistics/report?' . http_build_query([
            'exercise' => $exercise->getId(),
            'from' => '2020-12-01',
            'to' => '2020-12-10',
        ]));

        self::assertResponseIsSuccessful();
        $historyRows = $crawler->filter('table.statistics-table tbody tr');
        self::assertCount(2, $historyRows);
        self::assertStringContainsString('01.12.2020', $historyRows->eq(0)->text());
        self::assertStringContainsString('70', $historyRows->eq(0)->text());
        self::assertStringContainsString('10.12.2020', $historyRows->eq(1)->text());
        self::assertStringContainsString('80', $historyRows->eq(1)->text());
        self::assertSelectorExists('#report-workout-chart-plot');
    }

    public function testDateRangeAppliesToBodyChartsAndReport(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = (new User())->setEmail('measurement-statistics@example.com')->setPassword('hashed');
        $otherUser = (new User())->setEmail('other-measurement@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->persist($otherUser);

        $records = [
            [$user, '2020-12-01', 80.5, 33.5],
            [$user, '2020-12-10', 81.5, null],
            [$user, '2020-12-11', 82.5, 34.0],
            [$otherUser, '2020-12-02', 99.0, 40.0],
        ];
        foreach ($records as [$owner, $date, $weight, $arm]) {
            $em->persist((new Measurement())
                ->setUser($owner)
                ->setDate(new DateTimeImmutable($date))
                ->setWeight($weight)
                ->setArm($arm));
        }

        $em->flush();
        $client->loginUser($user);

        foreach (['/dashboard/statistics', '/dashboard/statistics/report'] as $url) {
            $crawler = $client->request('GET', $url . '?from=2020-12-01&to=2020-12-10');
            self::assertResponseIsSuccessful();
            $rows = $crawler->filter('#statistics-measurement-weight-data tbody tr');
            self::assertCount(2, $rows);
            self::assertSame('2020-12-01', $rows->eq(0)->attr('data-chart-date'));
            self::assertSame('2020-12-10', $rows->eq(1)->attr('data-chart-date'));
            self::assertCount(1, $crawler->filter('#statistics-measurement-arm-data tbody tr'));
            self::assertSelectorNotExists('#statistics-measurement-waist-plot');

            $client->request('GET', $url . '?from=2020-12-10&to=2020-12-01');
            self::assertSelectorTextContains('#statistics-to-error', 'Data początkowa nie może być późniejsza');
            self::assertSelectorExists('#statistics-to[aria-invalid="true"][aria-describedby="statistics-to-error"]');
            self::assertSelectorNotExists('canvas');

            $client->request('GET', $url . '?from=2020-02-31&to=2020-12-10');
            self::assertSelectorTextContains('#statistics-from-error', 'Podano nieprawidłową datę.');
            self::assertSelectorNotExists('canvas');

            $client->request('GET', $url . '?from=2020-11-01&to=2020-11-30');
            self::assertSelectorTextContains('main', 'Brak pomiarów ciała w wybranym okresie.');
            self::assertSelectorNotExists('canvas');
        }
    }

    public function testReportPaginatesChronologicalHistoryAndKeepsFiltersAndChart(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = (new User())->setEmail('report@example.com')->setPassword('hashed');
        $otherUser = (new User())->setEmail('other-report@example.com')->setPassword('hashed');
        $exercise = (new Exercise())->setName('Wyciskanie w raporcie');
        $em->persist($user);
        $em->persist($otherUser);
        $em->persist($exercise);

        for ($day = 1; $day <= 22; $day++) {
            $workout = (new Workout())
                ->setName(sprintf('Trening %02d', $day))
                ->setDate(new DateTimeImmutable(sprintf('2020-12-%02d', $day)))
                ->setUser($user);
            $em->persist($workout);

            if ($day === 1 || $day === 22) {
                $entry = (new WorkoutExercise())->setWorkout($workout)->setExercise($exercise);
                $em->persist($entry);
                $em->persist((new ExerciseSet())
                    ->setWorkoutExercise($entry)->setSetNumber(1)->setWeight(60.0 + $day)->setRepetitions(5));
            }
        }

        $em->persist((new Workout())->setUser($otherUser)
            ->setName('Cudzy trening')->setDate(new DateTimeImmutable('2020-12-05')));
        $em->persist((new Workout())->setUser($user)
            ->setName('Trening spoza okresu')->setDate(new DateTimeImmutable('2020-11-30')));
        $em->flush();
        $client->loginUser($user);

        $filters = ['from' => '2020-12-01', 'to' => '2020-12-31', 'exercise' => $exercise->getId()];
        $crawler = $client->request('GET', '/dashboard/statistics/report?' . http_build_query($filters));
        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('table.statistics-table tbody tr');
        self::assertCount(20, $rows);
        self::assertSame('Trening 01', $rows->first()->filter('a')->text());
        self::assertSame('Trening 20', $rows->last()->filter('a')->text());
        self::assertCount(2, $crawler->filter('#report-workout-chart-data tbody tr'));

        $next = $crawler->filter('a[rel="next"]')->link();
        parse_str((string) parse_url($next->getUri(), PHP_URL_QUERY), $nextQuery);
        self::assertSame(array_map('strval', $filters + ['page' => 2]), $nextQuery);

        $crawler = $client->click($next);
        $rows = $crawler->filter('table.statistics-table tbody tr');
        self::assertCount(2, $rows);
        self::assertSame('Trening 21', $rows->first()->filter('a')->text());
        self::assertSame('Trening 22', $rows->last()->filter('a')->text());
        self::assertSelectorTextContains('.ui-pagination-summary', '21–22 z 22');
        self::assertCount(2, $crawler->filter('#report-workout-chart-data tbody tr'));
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
