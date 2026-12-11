<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class ObservationControllerTest extends WebTestCase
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

    public function testUserCanAddEditInlineAndDeleteObservationsWithEmptyState(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('obs@example.com')->setPassword('hashed');
        $category = (new Category())->setUser($user)->setName('Wyciskanie na ławce');
        $em->persist($user);
        $em->persist($category);
        $em->flush();

        $client->loginUser($user);
        $url = '/dashboard/categories/' . $category->getId() . '/observations';

        // Komunikat przy braku danych
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Wyciskanie na ławce');
        self::assertStringContainsString('Brak danych w tej kategorii', (string) $client->getResponse()->getContent());

        // Błąd przy próbie dodania obserwacji bez wymaganych danych (OBS-5)
        $csrf = (string) $crawler->filter('#observation-create-form input[name="_csrf_token"]')->attr('value');
        $client->request('POST', $url, [
            '_csrf_token' => $csrf,
            'date' => '',
            'value' => '',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $errorHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Podaj datę obserwacji.', $errorHtml);
        self::assertStringContainsString('Podaj wartość – pole jest wymagane.', $errorHtml);

        // Dodanie dwóch obserwacji
        $client->request('POST', $url, [
            '_csrf_token' => $csrf,
            'date' => '2026-11-12',
            'value' => '82,5',
        ]);
        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);

        $client->request('POST', $url, [
            '_csrf_token' => $csrf,
            'date' => '2026-11-26',
            'value' => '85',
        ]);
        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);

        $listCrawler = $client->request('GET', $url);
        $listHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('26.11.2026', $listHtml);
        self::assertStringContainsString('82,5', $listHtml);
        self::assertStringContainsString('+2,5', $listHtml);

        $em->clear();
        $observations = $em->getRepository(Observation::class)->findBy([], ['date' => 'DESC']);
        self::assertCount(2, $observations);
        $latestId = $observations[0]->getId();

        // Edycja inline – próba z pustą wartością zwraca 422 i otwarty wiersz z błędem (OBS-3, OBS-5)
        $editCsrf = (string) $listCrawler
            ->filter('#obs-inline-form-' . $latestId . ' input[name="_csrf_token"]')
            ->attr('value');

        $client->request('POST', '/dashboard/observations/' . $latestId . '/edit', [
            '_csrf_token' => $editCsrf,
            'date' => '2026-11-26',
            'value' => '',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(
            'Podaj wartość – pole jest wymagane.',
            (string) $client->getResponse()->getContent()
        );

        // Poprawna edycja inline (OBS-3)
        $client->request('POST', '/dashboard/observations/' . $latestId . '/edit', [
            '_csrf_token' => $editCsrf,
            'date' => '2026-11-27',
            'value' => '87,5',
        ]);
        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);

        $em->clear();
        $updated = $em->find(Observation::class, $latestId);
        self::assertNotNull($updated);
        self::assertSame(87.5, $updated->getValue());
        self::assertSame('2026-11-27', $updated->getDate()?->format('Y-m-d'));

        // Usunięcie obserwacji przez okno potwierdzenia (OBS-4)
        $deleteCrawler = $client->request('GET', '/dashboard/observations/' . $latestId . '/delete');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Usunąć obserwację?', (string) $client->getResponse()->getContent());
        $deleteCsrf = (string) $deleteCrawler
            ->filter('[data-delete-dialog] input[name="_csrf_token"]')
            ->attr('value');

        $client->request('POST', '/dashboard/observations/' . $latestId . '/delete', [
            '_csrf_token' => $deleteCsrf,
        ]);
        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);

        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM observation'));
    }

    public function testForeignUserCannotViewEditOrDeleteAnotherUsersObservations(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $owner = (new User())->setEmail('obs-owner@example.com')->setPassword('hashed');
        $intruder = (new User())->setEmail('obs-intruder@example.com')->setPassword('hashed');
        $category = (new Category())->setUser($owner)->setName('Prywatna');
        $obs = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-11-26'))
            ->setValue(80.0);

        $em->persist($owner);
        $em->persist($intruder);
        $em->persist($category);
        $em->persist($obs);
        $em->flush();

        $client->loginUser($intruder);

        $client->request('GET', '/dashboard/categories/' . $category->getId() . '/observations');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/dashboard/observations/' . $obs->getId() . '/edit', [
            '_csrf_token' => 'any',
            'date' => '2026-11-26',
            'value' => '999',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/dashboard/observations/' . $obs->getId() . '/delete');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
