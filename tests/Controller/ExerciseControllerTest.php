<?php

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ExerciseControllerTest extends WebTestCase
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

    public function testCatalogRendersFiltersAndCreatesCustomExercise(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);

        $user = (new User())->setEmail('catalog@example.com')->setPassword('hashed');
        $em->persist($user);
        $em->persist((new Exercise())->setName('Wyciskanie sztangi')->setMuscleGroup('Klatka piersiowa'));
        $em->persist((new Exercise())->setName('Ćwiczenie z polskim znakiem')->setMuscleGroup('Plecy'));
        $em->flush();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/exercises');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Wybierz ćwiczenie');
        self::assertCount(2, $crawler->filter('.exercise-row'));

        // Filtrowanie według nazwy.
        $crawler = $client->request('GET', '/dashboard/exercises?q=Wyciskanie');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.exercise-row'));

        // Dodanie własnego ćwiczenia przez formularz z CSRF.
        $crawler = $client->request('GET', '/dashboard/exercises');
        $form = $crawler->selectButton('Dodaj własne ćwiczenie')->form([
            'name' => 'Spacer farmera',
            'muscle_group' => 'Brzuch',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Spacer farmera', (string) $client->getResponse()->getContent());
    }
}
