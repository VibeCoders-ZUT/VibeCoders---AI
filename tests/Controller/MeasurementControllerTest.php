<?php

namespace App\Tests\Controller;

use App\Entity\Measurement;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class MeasurementControllerTest extends WebTestCase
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

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/measurements');

        self::assertResponseRedirects('/login');
    }

    public function testUserCanCreateViewEditAndDeleteMeasurements(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('pomiary@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/measurements');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Pomiary ciała');

        $csrf = (string) $crawler->filter('#measurement-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/measurements', [
            '_csrf_token' => $csrf,
            'date' => '2026-11-25',
            'weight' => '80,6',
            'arm' => '37,4',
            'chest' => '103,6',
            'waist' => '84,6',
            'thigh' => '59,1',
        ]);

        self::assertResponseRedirects('/dashboard/measurements', Response::HTTP_SEE_OTHER);

        $historyCrawler = $client->request('GET', '/dashboard/measurements');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('25.11.2026', $content);
        self::assertStringContainsString('80,6', $content);
        self::assertStringContainsString('37,4', $content);

        $em->clear();
        $measurements = $em->getRepository(Measurement::class)->findAll();
        self::assertCount(1, $measurements);
        $measurementId = $measurements[0]->getId();

        // Edycja pomiaru
        $editCrawler = $client->request('GET', '/dashboard/measurements/' . $measurementId . '/edit');
        self::assertResponseIsSuccessful();
        $editCsrf = (string) $editCrawler->filter('#measurement-edit-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/measurements/' . $measurementId . '/edit', [
            '_csrf_token' => $editCsrf,
            'date' => '2026-11-26',
            'weight' => '81,2',
            'arm' => '37,5',
            'chest' => '104',
            'waist' => '84',
            'thigh' => '59,5',
        ]);

        self::assertResponseRedirects('/dashboard/measurements', Response::HTTP_SEE_OTHER);
        $em->clear();
        $updated = $em->find(Measurement::class, $measurementId);
        self::assertNotNull($updated);
        self::assertSame(81.2, $updated->getWeight());
        self::assertSame('2026-11-26', $updated->getDate()?->format('Y-m-d'));

        // Usunięcie z oknem potwierdzenia
        $deleteCrawler = $client->request('GET', '/dashboard/measurements/' . $measurementId . '/delete');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Usunąć pomiar?', (string) $client->getResponse()->getContent());
        $deleteCsrf = (string) $deleteCrawler->filter('[data-delete-dialog] input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/measurements/' . $measurementId . '/delete', [
            '_csrf_token' => $deleteCsrf,
        ]);

        self::assertResponseRedirects('/dashboard/measurements', Response::HTTP_SEE_OTHER);
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM measurement'));
    }

    public function testRejectsZeroAndNegativeValuesWith422(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('neg-m@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/measurements');
        $csrf = (string) $crawler->filter('#measurement-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/measurements', [
            '_csrf_token' => $csrf,
            'date' => '2026-11-27',
            'weight' => '0',
            'arm' => '-35',
            'chest' => '',
            'waist' => '',
            'thigh' => '',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Wartość musi być większa od zera', $html);
        self::assertStringContainsString('Usuń znak', $html);
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM measurement'));
    }

    public function testUnusualWeightAndLargeDeltaWarnWithoutBlockingSave(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('warn-m@example.com')->setPassword('hashed');
        $previous = (new Measurement())
            ->setUser($user)
            ->setDate(new DateTimeImmutable('2026-11-25'))
            ->setWeight(80.6);

        $em->persist($user);
        $em->persist($previous);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/measurements');
        $csrf = (string) $crawler->filter('#measurement-form input[name="_csrf_token"]')->attr('value');

        // Próba bez potwierdzenia -> ostrzeżenie o zmianie > 5 kg (5,8 kg), bez zapisu
        $client->request('POST', '/dashboard/measurements', [
            '_csrf_token' => $csrf,
            'date' => '2026-11-27',
            'weight' => '86,4',
            'confirm_unusual' => '0',
        ]);

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Nietypowa wartość.', $html);
        self::assertStringContainsString('5,8 kg', $html);
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM measurement'));

        // Zapis z potwierdzeniem (confirm_unusual=1) -> zapisuje bez blokowania (BUŻ-2)
        $client->request('POST', '/dashboard/measurements', [
            '_csrf_token' => $csrf,
            'date' => '2026-11-27',
            'weight' => '86,4',
            'confirm_unusual' => '1',
        ]);

        self::assertResponseRedirects('/dashboard/measurements', Response::HTTP_SEE_OTHER);
        self::assertSame(2, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM measurement'));
    }

    public function testForeignUserCannotEditOrDeleteAnotherUsersMeasurement(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $owner = (new User())->setEmail('owner-m@example.com')->setPassword('hashed');
        $intruder = (new User())->setEmail('intruder-m@example.com')->setPassword('hashed');
        $measurement = (new Measurement())
            ->setUser($owner)
            ->setDate(new DateTimeImmutable('2026-11-25'))
            ->setWeight(80.0);

        $em->persist($owner);
        $em->persist($intruder);
        $em->persist($measurement);
        $em->flush();

        $client->loginUser($intruder);

        $client->request('GET', '/dashboard/measurements/' . $measurement->getId() . '/edit');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/dashboard/measurements/' . $measurement->getId() . '/delete');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
