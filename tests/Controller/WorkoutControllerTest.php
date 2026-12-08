<?php

namespace App\Tests\Controller;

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
}
