<?php

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class WorkoutControllerTest extends WebTestCase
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

    public function testAnonymousUserCannotAccessWorkoutForm(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/workouts/new');

        self::assertResponseRedirects('/login');
    }

    public function testLoggedInUserCanCreateAndEditWorkout(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('trainer@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Dodaj trening');

        $csrfToken = (string) $crawler->filter('#workout-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => 'Push – klatka i barki',
            'date' => '2026-11-26',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $em->clear();

        $workouts = $em->getRepository(Workout::class)->findAll();
        self::assertCount(1, $workouts);
        self::assertSame('Push – klatka i barki', $workouts[0]->getName());
        self::assertSame('2026-11-26', $workouts[0]->getDate()?->format('Y-m-d'));
        self::assertSame($user->getId(), $workouts[0]->getUser()?->getId());

        $editUrl = '/dashboard/workouts/' . $workouts[0]->getId() . '/edit';
        $editCrawler = $client->request('GET', $editUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Edytuj trening');

        $editCsrf = (string) $editCrawler->filter('#workout-form input[name="_csrf_token"]')->attr('value');
        $client->request('POST', $editUrl, [
            '_csrf_token' => $editCsrf,
            'name' => 'Push – korekta',
            'date' => '2026-11-27',
        ]);

        self::assertResponseRedirects($editUrl, Response::HTTP_SEE_OTHER);
        $em->clear();

        $reloaded = $em->find(Workout::class, $workouts[0]->getId());
        self::assertNotNull($reloaded);
        self::assertSame('Push – korekta', $reloaded->getName());
        self::assertSame('2026-11-27', $reloaded->getDate()?->format('Y-m-d'));
    }

    public function testMissingRequiredDataReturns422WithValidationMessages(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('val@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/new');
        $csrfToken = (string) $crawler->filter('#workout-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => '',
            'date' => '',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Podaj nazwę treningu', $content);
        self::assertStringContainsString('Podaj datę treningu', $content);
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM workout'));
    }

    public function testOtherUserReceivesForbiddenWhenEditingForeignWorkout(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $owner = (new User())->setEmail('owner@example.com')->setPassword('hashed');
        $intruder = (new User())->setEmail('intruder@example.com')->setPassword('hashed');
        $workout = (new Workout())
            ->setUser($owner)
            ->setName('Prywatny trening')
            ->setDate(new DateTimeImmutable('2026-11-26'));

        $em->persist($owner);
        $em->persist($intruder);
        $em->persist($workout);
        $em->flush();

        $client->loginUser($intruder);
        $client->request('GET', '/dashboard/workouts/' . $workout->getId() . '/edit');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testCreateAndEditWorkoutWithExercisesSetsAndNegativeValidation(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('sets@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $em->persist($user);
        $em->persist($bench);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/new');
        $csrfToken = (string) $crawler->filter('#workout-form input[name="_csrf_token"]')->attr('value');

        // Próba zapisu ujemnych wartości -> 422 i nic nie trafia do bazy
        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => 'Push',
            'date' => '2026-11-26',
            'exercises' => [
                [
                    'exercise_id' => $bench->getId(),
                    'sets' => [
                        ['repetitions' => '-4', 'weight' => '-82,5'],
                    ],
                ],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Liczba powtórzeń nie może być ujemna', $content);
        self::assertStringContainsString('Obciążenie nie może być ujemne', $content);
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM workout'));

        // Poprawny zapis w jednej transakcji
        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => 'Push – klatka',
            'date' => '2026-11-26',
            'exercises' => [
                [
                    'exercise_id' => $bench->getId(),
                    'sets' => [
                        ['repetitions' => '8', 'weight' => '80'],
                        ['repetitions' => '6', 'weight' => '82,5'],
                    ],
                ],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $em->clear();

        $workouts = $em->getRepository(Workout::class)->findAll();
        self::assertCount(1, $workouts);
        self::assertCount(1, $workouts[0]->getWorkoutExercises());
        self::assertSame(2, $workouts[0]->getTotalSetsCount());

        // Szybkie dodanie własnego ćwiczenia z modala
        $editCrawler = $client->request('GET', '/dashboard/workouts/' . $workouts[0]->getId() . '/edit');
        $quickCsrf = (string) $editCrawler->filter('[data-quick-create-csrf]')->attr('data-quick-create-csrf');

        $client->request('POST', '/dashboard/workouts/exercises/quick-create', [
            '_csrf_token' => $quickCsrf,
            'name' => 'Rozpiętki na maszynie',
            'muscle_group' => 'Klatka piersiowa',
        ], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $created = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('Rozpiętki na maszynie', $created['name']);
    }

    public function testUnusualValuesPromptConfirmationWithoutBlockingSave(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('heavy@example.com')->setPassword('hashed');
        $bench = (new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa');
        $em->persist($user);
        $em->persist($bench);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/workouts/new');
        self::assertStringContainsString('unsaved-changes', (string) $client->getResponse()->getContent());
        self::assertSame(1, $crawler->filter('[data-unsaved-changes-target="modal"]')->count());

        $csrfToken = (string) $crawler->filter('#workout-form input[name="_csrf_token"]')->attr('value');

        // 1. Wysłanie nietypowych wartości (>300 kg, >50 powt.) bez potwierdzenia -> ostrzeżenie, bez zapisu
        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => 'Rekordy',
            'date' => '2026-11-26',
            'confirm_unusual' => '0',
            'exercises' => [
                [
                    'exercise_id' => $bench->getId(),
                    'sets' => [
                        ['repetitions' => '60', 'weight' => '320'],
                    ],
                ],
            ],
        ]);

        self::assertResponseIsSuccessful();
        $warningContent = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Nietypowa wartość.', $warningContent);
        self::assertStringContainsString('320 kg', $warningContent);
        self::assertStringContainsString('Ponad 50 powtórzeń', $warningContent);
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM workout'));

        // 2. Wysłanie z potwierdzeniem (confirm_unusual=1) -> zapis bez blokowania (BUŻ-2)
        $client->request('POST', '/dashboard/workouts/new', [
            '_csrf_token' => $csrfToken,
            'name' => 'Rekordy',
            'date' => '2026-11-26',
            'confirm_unusual' => '1',
            'exercises' => [
                [
                    'exercise_id' => $bench->getId(),
                    'sets' => [
                        ['repetitions' => '60', 'weight' => '320'],
                    ],
                ],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $em->clear();

        $workouts = $em->getRepository(Workout::class)->findAll();
        self::assertCount(1, $workouts);
        $set = $workouts[0]->getWorkoutExercises()->first()->getExerciseSets()->first();
        self::assertSame(60, $set->getRepetitions());
        self::assertSame(320.0, $set->getWeight());
    }
}
