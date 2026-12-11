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

class CategoryControllerTest extends WebTestCase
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

        $client->request('GET', '/dashboard/categories');

        self::assertResponseRedirects('/login');
    }

    public function testUserCanCreateListRenameAndDeleteCategoryWithObservations(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('cat@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/categories');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Kategorie i obserwacje');
        self::assertStringContainsString('Brak własnych kategorii', (string) $client->getResponse()->getContent());

        // Tworzenie kategorii
        $csrf = (string) $crawler->filter('#category-create-form input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/dashboard/categories', [
            '_csrf_token' => $csrf,
            'name' => 'Czas planku',
        ]);
        self::assertResponseRedirects('/dashboard/categories', Response::HTTP_SEE_OTHER);

        $em->clear();
        $categories = $em->getRepository(Category::class)->findAll();
        self::assertCount(1, $categories);
        $category = $categories[0];

        // Dodaj obserwację do kategorii, aby przetestować kaskadowe usunięcie (KAT-4)
        $obs = (new Observation())
            ->setCategory($category)
            ->setDate(new DateTimeImmutable('2026-11-23'))
            ->setValue(95.0);
        $em->persist($obs);
        $em->flush();

        // Edycja nazwy kategorii
        $listCrawler = $client->request('GET', '/dashboard/categories');
        self::assertStringContainsString('Czas planku', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('1 obserwacja', (string) $client->getResponse()->getContent());

        $renameCsrf = (string) $listCrawler
            ->filter('[data-inline-form] input[name="_csrf_token"]')
            ->attr('value');

        $client->request('POST', '/dashboard/categories/' . $category->getId() . '/rename', [
            '_csrf_token' => $renameCsrf,
            'name' => 'Plank – czas utrzymania',
        ]);
        self::assertResponseRedirects('/dashboard/categories', Response::HTTP_SEE_OTHER);

        $em->clear();
        self::assertSame(
            'Plank – czas utrzymania',
            $em->find(Category::class, $category->getId())?->getName()
        );

        // Usunięcie kategorii wraz z obserwacjami przez dialog potwierdzenia
        $deleteCrawler = $client->request('GET', '/dashboard/categories/' . $category->getId() . '/delete');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Usunąć kategorię?', (string) $client->getResponse()->getContent());
        $deleteCsrf = (string) $deleteCrawler
            ->filter('[data-delete-dialog] input[name="_csrf_token"]')
            ->attr('value');

        $client->request('POST', '/dashboard/categories/' . $category->getId() . '/delete', [
            '_csrf_token' => $deleteCsrf,
        ]);
        self::assertResponseRedirects('/dashboard/categories', Response::HTTP_SEE_OTHER);

        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM category'));
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM observation'));
    }

    public function testEmptyAndDuplicateCategoryNamesReturn422(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('cat-val@example.com')->setPassword('hashed');
        $existing = (new Category())->setUser($user)->setName('Masa ciała');
        $em->persist($user);
        $em->persist($existing);
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/categories');
        $csrf = (string) $crawler->filter('#category-create-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/categories', [
            '_csrf_token' => $csrf,
            'name' => '   ',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Podaj nazwę kategorii.', (string) $client->getResponse()->getContent());

        $client->request('POST', '/dashboard/categories', [
            '_csrf_token' => $csrf,
            'name' => 'masa ciała',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(
            'Kategoria o takiej nazwie już istnieje.',
            (string) $client->getResponse()->getContent()
        );
    }

    public function testForeignUserCannotRenameOrDeleteAnotherUsersCategory(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $owner = (new User())->setEmail('cat-owner@example.com')->setPassword('hashed');
        $intruder = (new User())->setEmail('cat-intruder@example.com')->setPassword('hashed');
        $category = (new Category())->setUser($owner)->setName('Prywatna kategoria');

        $em->persist($owner);
        $em->persist($intruder);
        $em->persist($category);
        $em->flush();

        $client->loginUser($intruder);

        $client->request('POST', '/dashboard/categories/' . $category->getId() . '/rename', [
            '_csrf_token' => 'any',
            'name' => 'Hacked',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/dashboard/categories/' . $category->getId() . '/delete');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
