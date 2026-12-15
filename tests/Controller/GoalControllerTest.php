<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\Observation;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class GoalControllerTest extends WebTestCase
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
        $em->flush();

        return $user;
    }

    private function createCategory(EntityManagerInterface $em, User $user, string $name): Category
    {
        $category = (new Category())->setUser($user)->setName($name);
        $em->persist($category);
        $em->flush();

        return $category;
    }

    private function observe(EntityManagerInterface $em, Category $category, string $date, float $value): void
    {
        $em->persist(
            (new Observation())->setCategory($category)->setDate(new DateTimeImmutable($date))->setValue($value)
        );
        $em->flush();
    }

    private function createGoal(
        EntityManagerInterface $em,
        Category $category,
        float $target,
        int $daysFromToday,
        bool $achieved = false
    ): Goal {
        $deadline = (new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw')))
            ->modify(sprintf('%+d days', $daysFromToday));
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline($deadline)
            ->setAchieved($achieved);
        $em->persist($goal);
        $em->flush();

        return $goal;
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/goals');

        self::assertResponseRedirects('/login');
    }

    public function testNoGoalsShowsEmptyState(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'empty@example.com');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Cele treningowe');
        self::assertSelectorTextContains('.workout-empty-state', 'Brak celów');
        self::assertCount(0, $crawler->filter('.goal-card'));
    }

    public function testListsActiveAndAchievedGoalsWithProgress(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'list@example.com');
        $bench = $this->createCategory($em, $user, 'Wyciskanie na ławce');
        $squat = $this->createCategory($em, $user, 'Przysiad');
        $this->observe($em, $bench, '2026-03-05', 70.0);
        $this->observe($em, $bench, '2026-11-26', 85.0);
        $this->observe($em, $squat, '2026-03-09', 95.0);
        $this->observe($em, $squat, '2026-11-16', 110.0);
        $this->createGoal($em, $bench, 100.0, 120);
        $this->createGoal($em, $squat, 110.0, 30, true);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#goals-active-heading', 'Aktywne (1)');
        self::assertSelectorTextContains('#goals-achieved-heading', 'Osiągnięte (1)');

        $active = $crawler->filter('section[aria-labelledby="goals-active-heading"] .goal-card');
        self::assertCount(1, $active);
        self::assertStringContainsString('Wyciskanie na ławce', $active->filter('h3')->text());
        self::assertStringContainsString('Cel: 100', $active->text());
        self::assertSame('85', trim($active->filter('.goal-current')->text()));
        self::assertSame('50', $active->filter('[role="progressbar"]')->attr('aria-valuenow'));
        self::assertStringContainsString('Start: 70', $active->filter('.goal-progress-meta')->text());
        self::assertStringContainsString('brakuje 15', $active->filter('.goal-progress-meta')->text());
        self::assertStringContainsString('za 120 dni', $active->filter('.goal-deadline')->text());

        $achieved = $crawler->filter('section[aria-labelledby="goals-achieved-heading"] .goal-card');
        self::assertCount(1, $achieved);
        self::assertStringContainsString('Przysiad', $achieved->filter('h3')->text());
        self::assertStringContainsString('Cel osiągnięty', $achieved->text());
        self::assertSame('100', $achieved->filter('[role="progressbar"]')->attr('aria-valuenow'));
        self::assertCount(1, $crawler->filter('.goal-card--achieved'));
    }

    public function testCategoryWithoutObservationsShowsNoDataInsteadOfProgress(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'nodata@example.com');
        $category = $this->createCategory($em, $user, 'Podciąganie z obciążeniem');
        $this->createGoal($em, $category, 20.0, 60);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('.goal-card');
        self::assertCount(1, $card);
        self::assertStringContainsString('Brak danych dla tej kategorii', $card->text());
        self::assertStringContainsString('Podciąganie z obciążeniem', $card->filter('.goal-no-data')->text());
        self::assertCount(0, $card->filter('[role="progressbar"]'));
        self::assertCount(0, $card->filter('.goal-current'));
        self::assertSame(
            '/dashboard/categories/' . $category->getId() . '/observations',
            $card->filter('.goal-no-data a')->attr('href')
        );
    }

    public function testDeadlineWordingForTodayAndOverdue(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'deadline@example.com');
        $category = $this->createCategory($em, $user, 'Terminy');
        $this->observe($em, $category, '2026-01-01', 10.0);
        $this->createGoal($em, $category, 50.0, 0);
        $this->createGoal($em, $category, 60.0, -1);
        $this->createGoal($em, $category, 70.0, -5);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        $deadlines = $crawler->filter('.goal-deadline')->each(
            static fn ($node): string => preg_replace('/\s+/', ' ', trim($node->text())) ?? ''
        );
        $joined = implode(' | ', $deadlines);
        self::assertStringContainsString('dziś', $joined);
        self::assertStringContainsString('po terminie o 1 dzień', $joined);
        self::assertStringContainsString('po terminie o 5 dni', $joined);
        self::assertCount(2, $crawler->filter('.goal-badge--warning'));
    }

    public function testShowsOnlyOwnGoals(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $owner = $this->createUser($em, 'owner@example.com');
        $other = $this->createUser($em, 'other@example.com');
        $this->createGoal($em, $this->createCategory($em, $owner, 'Moja kategoria'), 10.0, 10);
        $this->createGoal($em, $this->createCategory($em, $other, 'Cudza kategoria'), 10.0, 10);

        $client->loginUser($owner);
        $client->request('GET', '/dashboard/goals');

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Moja kategoria', $content);
        self::assertStringNotContainsString('Cudza kategoria', $content);
    }
}
