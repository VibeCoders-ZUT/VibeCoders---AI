<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Goal;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class GoalNavigationTest extends WebTestCase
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

    /**
     * @return array{0: User, 1: Category, 2: Goal}
     */
    private function seed(EntityManagerInterface $em): array
    {
        $user = (new User())->setEmail('nav@example.com')->setPassword('hashed');
        $em->persist($user);
        $category = (new Category())->setUser($user)->setName('Wyciskanie');
        $em->persist($category);
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue(100.0)
            ->setDeadline(new DateTimeImmutable('today +30 days', new DateTimeZone('Europe/Warsaw')));
        $em->persist($goal);
        $em->flush();

        return [$user, $category, $goal];
    }

    public function testGoalsTabIsActiveOnTheListAndKeepsMeasurementsMenuHighlighted(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user] = $this->seed($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        self::assertResponseIsSuccessful();
        $current = $crawler->filter('.measure-subnav-tab[aria-current="page"]');
        self::assertCount(1, $current);
        self::assertSame('Cele treningowe', trim($current->text()));
        self::assertSame('/dashboard/goals', $current->attr('href'));
        $menu = $crawler->filter('.site-nav-item[aria-current="page"]')->first();
        self::assertStringContainsString('Pomiary', $menu->text());
    }

    public function testEveryGoalScreenHighlightsMeasurementsInTheMenu(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, , $goal] = $this->seed($em);
        $client->loginUser($user);

        $id = $goal->getId();
        foreach (['/dashboard/goals/new', "/dashboard/goals/$id/edit", "/dashboard/goals/$id/delete"] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString(
                'Pomiary',
                $crawler->filter('.site-nav-item[aria-current="page"]')->first()->text(),
                $url
            );
        }
    }

    public function testMeasurementsSectionLinksToGoals(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user] = $this->seed($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/categories');

        self::assertResponseIsSuccessful();
        $tab = $crawler->filter('.measure-subnav a[href="/dashboard/goals"]');
        self::assertCount(1, $tab);
        self::assertCount(0, $crawler->filter('.measure-subnav a[href="/dashboard/goals"][aria-current="page"]'));
    }

    public function testDashboardLinksToGoals(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user] = $this->seed($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard');

        self::assertResponseIsSuccessful();
        $link = $crawler->filter('.site-dashboard-actions a[href="/dashboard/goals"]');
        self::assertSame('Cele treningowe', trim($link->text()));
    }

    public function testCategoryPageOffersSettingAGoalWithThatCategoryPreselected(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $category] = $this->seed($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/categories/' . $category->getId() . '/observations');

        self::assertResponseIsSuccessful();
        $link = $crawler->filter('.category-header-actions a[href^="/dashboard/goals/new"]');
        self::assertCount(1, $link);
        self::assertSame('Ustaw cel', trim($link->text()));

        $form = $client->request('GET', (string) $link->attr('href'));
        $selected = $form->filter('#goal-category option[selected]')->attr('value');
        self::assertSame((string) $category->getId(), $selected);
    }
}
