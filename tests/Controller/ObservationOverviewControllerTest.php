<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\Goal;
use App\Entity\Measurement;
use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ObservationOverviewControllerTest extends WebTestCase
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

    public function testVisualizationSourcesAndOwnership(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        // Utworzenie dwóch niezależnych użytkowników.
        $user = (new User())
            ->setEmail('overview@example.com')
            ->setPassword('hashed');

        $otherUser = (new User())
            ->setEmail('other@example.com')
            ->setPassword('hashed');

        $em->persist($user);
        $em->persist($otherUser);

        // Pomiary należące do zalogowanego użytkownika.
        foreach (
            [
            '2026-12-01' => 80.0,
            '2026-12-10' => 84.0,
            ] as $date => $weight
        ) {
            $measurement = (new Measurement())
                ->setUser($user)
                ->setDate(new DateTimeImmutable($date))
                ->setWeight($weight)
                ->setArm(38.0)
                ->setChest(105.0)
                ->setWaist(82.0)
                ->setThigh(60.0);

            $em->persist($measurement);
        }

        // Prywatny pomiar drugiego użytkownika.
        $foreignMeasurement = (new Measurement())
            ->setUser($otherUser)
            ->setDate(new DateTimeImmutable('2026-12-10'))
            ->setWeight(150.0);

        $em->persist($foreignMeasurement);

        // Ćwiczenie dostępne w katalogu.
        $exercise = (new Exercise())
            ->setName('Wyciskanie testowe')
            ->setMuscleGroup('Klatka piersiowa');

        $em->persist($exercise);

        // Treningi obu użytkowników.
        foreach (
            [
            [$user, '2026-12-01', [60.0, 70.0]],
            [$user, '2026-12-10', [75.0, 80.0]],
            [$otherUser, '2026-12-10', [200.0]],
            ] as [$owner, $date, $weights]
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

            foreach ($weights as $index => $weight) {
                $set = (new ExerciseSet())
                    ->setWorkoutExercise($workoutExercise)
                    ->setSetNumber($index + 1)
                    ->setRepetitions(8)
                    ->setWeight($weight);

                $em->persist($set);
            }
        }

        // Kategoria i obserwacja użytkownika.
        $category = (new Category())
            ->setUser($user)
            ->setName('Postęp treningowy');

        $observation = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-12-10'))
            ->setValue(80.0);

        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue(100.0)
            ->setDeadline(new DateTimeImmutable('2027-03-01'));

        $em->persist($category);
        $em->persist($observation);
        $em->persist($goal);

        // Prywatna kategoria i cel drugiego użytkownika.
        $foreignCategory = (new Category())
            ->setUser($otherUser)
            ->setName('Prywatna kategoria');

        $foreignGoal = (new Goal())
            ->setCategory($foreignCategory)
            ->setTargetValue(250.0)
            ->setDeadline(new DateTimeImmutable('2027-03-01'));

        $em->persist($foreignCategory);
        $em->persist($foreignGoal);

        $em->flush();

        $client->loginUser($user);

        $url = '/dashboard/observations';

        // Sprawdzenie wszystkich rodzajów pomiarów.
        foreach (
            [
            'weight',
            'arm',
            'chest',
            'waist',
            'thigh',
            ] as $measurementType
        ) {
            $crawler = $client->request(
                'GET',
                $url . '?source=measurement&measurement='
                . $measurementType
            );

            self::assertResponseIsSuccessful();

            self::assertCount(
                2,
                $crawler->filter(
                    '#overview-chart-1-data tbody tr'
                )
            );
        }

        // Pomiar z dokładnie jednego dnia.
        $crawler = $client->request(
            'GET',
            $url . '?source=measurement&measurement=weight'
            . '&from=2026-12-10&to=2026-12-10'
        );

        self::assertResponseIsSuccessful();

        $rows = $crawler->filter(
            '#overview-chart-1-data tbody tr'
        );

        self::assertCount(1, $rows);
        self::assertStringContainsString('84', $rows->text());
        self::assertStringNotContainsString('150', $rows->text());

        // Maksymalne obciążenie w poszczególnych dniach.
        $crawler = $client->request(
            'GET',
            $url . '?source=exercise&exercise='
            . $exercise->getId()
        );

        self::assertResponseIsSuccessful();

        $rows = $crawler->filter(
            '#overview-chart-1-data tbody tr'
        );

        self::assertCount(2, $rows);
        self::assertStringContainsString('70', $rows->eq(0)->text());
        self::assertStringContainsString('80', $rows->eq(1)->text());
        self::assertStringNotContainsString('200', $rows->text());

        // Filtrowanie według partii mięśniowej.
        $crawler = $client->request(
            'GET',
            $url . '?' . http_build_query([
                'source' => 'muscle_group',
                'muscle_group' => 'Klatka piersiowa',
            ])
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            2,
            $crawler->filter(
                '#overview-chart-1-data tbody tr'
            )
        );

        // Filtrowanie według kategorii.
        $crawler = $client->request(
            'GET',
            $url . '?source=category&category='
            . $category->getId()
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            1,
            $crawler->filter(
                '#overview-chart-1-data tbody tr'
            )
        );

        // Filtrowanie według celu.
        $crawler = $client->request(
            'GET',
            $url . '?source=goal&goal=' . $goal->getId()
        );

        self::assertResponseIsSuccessful();

        self::assertStringContainsString(
            'Wartość docelowa:',
            $crawler->text()
        );

        self::assertCount(
            1,
            $crawler->filter(
                '#overview-chart-1-data tbody tr'
            )
        );

        // Próba dostępu do kategorii innego użytkownika.
        $client->request(
            'GET',
            $url . '?source=category&category='
            . $foreignCategory->getId()
        );

        self::assertSelectorExists(
            '.observation-filter-error'
        );

        // Próba dostępu do celu innego użytkownika.
        $client->request(
            'GET',
            $url . '?source=goal&goal='
            . $foreignGoal->getId()
        );

        self::assertSelectorExists(
            '.observation-filter-error'
        );

        // Nieprawidłowy rodzaj pomiaru.
        $client->request(
            'GET',
            $url . '?source=measurement&measurement=invalid'
        );

        self::assertSelectorExists(
            '.observation-filter-error'
        );

        // Brak danych w wybranym okresie.
        $crawler = $client->request(
            'GET',
            $url . '?source=measurement&measurement=weight'
            . '&from=2020-01-01&to=2020-01-31'
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            0,
            $crawler->filter(
                '#overview-chart-1-data tbody tr'
            )
        );

        self::assertSelectorExists('.time-chart-empty');
    }

    public function testContextualFiltersAutoSelectAndGoalTargetLine(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())
            ->setEmail('ux@example.com')
            ->setPassword('hashed');
        $emptyUser = (new User())
            ->setEmail('empty-ux@example.com')
            ->setPassword('hashed');

        $em->persist($user);
        $em->persist($emptyUser);

        $category = (new Category())
            ->setUser($user)
            ->setName('Wyciskanie maks.');
        $obs1 = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-12-01'))
            ->setValue(90.0);
        $obs2 = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-12-10'))
            ->setValue(95.0);
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue(100.0)
            ->setDeadline(new DateTimeImmutable('2027-03-01'));

        $em->persist($category);
        $em->persist($obs1);
        $em->persist($obs2);
        $em->persist($goal);
        $em->flush();

        $client->loginUser($user);

        // Domyślny widok pomiarów pokazuje tylko selektor rodzaju pomiaru.
        $client->request('GET', '/dashboard/observations');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select#measurement');
        self::assertSelectorNotExists('select#goal');
        self::assertSelectorNotExists('select#category');
        self::assertSelectorNotExists('select#exercise');
        self::assertSelectorNotExists('select#muscle-group');

        // Przełączenie na kategorię bez podawania ID automatycznie wybiera pierwszą kategorię.
        $crawler = $client->request('GET', '/dashboard/observations?source=category');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.observation-filter-error');
        self::assertSelectorExists('select#category');
        self::assertSelectorNotExists('select#measurement');
        self::assertCount(2, $crawler->filter('#overview-chart-1-data tbody tr'));

        // Przełączenie na cele bez podawania ID automatycznie wybiera pierwszy cel i rysuje linię celu.
        $crawler = $client->request('GET', '/dashboard/observations?source=goal');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.observation-filter-error');
        self::assertSelectorExists('select#goal');
        self::assertSelectorNotExists('select#measurement');
        self::assertSelectorExists('.overview-goal-banner');
        self::assertSelectorExists('.overview-metrics');
        self::assertSelectorExists('.overview-chart-legend');
        self::assertStringContainsString('Wartość docelowa:', $crawler->text());
        self::assertStringContainsString(
            'isReferenceLine',
            (string) $crawler->filter('#overview-chart-1-plot')->attr('data-symfony--ux-chartjs--chart-view-value')
        );

        // Użytkownik bez celów widzi czytelny stan pusty zamiast komunikatu błędu.
        $client->loginUser($emptyUser);
        $client->request('GET', '/dashboard/observations?source=goal');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.observation-filter-error');
        self::assertSelectorExists('.workout-empty-state');
    }
}
