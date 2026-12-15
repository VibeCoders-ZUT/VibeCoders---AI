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
use Symfony\Component\HttpFoundation\Response;

class GoalDeleteControllerTest extends WebTestCase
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

    private function createGoal(EntityManagerInterface $em, Category $category, float $target): Goal
    {
        $deadline = (new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw')))->modify('+30 days');
        $goal = (new Goal())->setCategory($category)->setTargetValue($target)->setDeadline($deadline);
        $em->persist($goal);
        $em->flush();

        return $goal;
    }

    private function rows(EntityManagerInterface $em, string $table): int
    {
        return (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    /**
     * @return array{0: User, 1: Goal, 2: Goal}
     */
    private function seed(EntityManagerInterface $em): array
    {
        $user = $this->createUser($em, 'delete@example.com');
        $category = $this->createCategory($em, $user, 'Wyciskanie na ławce');
        $em->persist(
            (new Observation())->setCategory($category)->setDate(new DateTimeImmutable('2026-05-01'))->setValue(80.0)
        );
        $em->flush();

        return [$user, $this->createGoal($em, $category, 100.0), $this->createGoal($em, $category, 120.0)];
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/goals/1/delete');

        self::assertResponseRedirects('/login');
    }

    public function testDialogDescribesGoalOverTheListWithoutDeletingIt(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $goal] = $this->seed($em);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/' . $goal->getId() . '/delete');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog[data-delete-dialog][open]');
        self::assertSelectorTextContains('#delete-title', 'Usunąć cel?');
        $description = $crawler->filter('#delete-description')->text();
        self::assertStringContainsString('Wyciskanie na ławce', $description);
        self::assertStringContainsString('100', $description);
        self::assertStringContainsString('Kategoria i jej obserwacje zostaną zachowane', $description);
        self::assertStringContainsString('Tej operacji nie można cofnąć.', $description);

        self::assertSelectorExists('.site-page[inert]');
        self::assertCount(2, $crawler->filter('.goal-card'));
        self::assertSame('/dashboard/goals', $crawler->filter('a[data-delete-cancel]')->attr('href'));
        self::assertSame(
            '/dashboard/goals/' . $goal->getId() . '/delete',
            $crawler->filter('dialog form')->attr('action')
        );
        self::assertSame(2, $this->rows($em, 'goal'));
    }

    public function testConfirmingDeletesOnlyThatGoalAndKeepsCategoryWithObservations(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $goal, $other] = $this->seed($em);
        $goalId = $goal->getId();
        $otherId = $other->getId();

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/' . $goalId . '/delete');
        $token = (string) $crawler->filter('dialog form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/goals/' . $goalId . '/delete', ['_csrf_token' => $token]);

        self::assertResponseRedirects('/dashboard/goals', Response::HTTP_SEE_OTHER);
        $em->clear();
        self::assertNull($em->find(Goal::class, $goalId));
        self::assertNotNull($em->find(Goal::class, $otherId));
        self::assertSame(1, $this->rows($em, 'goal'));
        self::assertSame(1, $this->rows($em, 'category'));
        self::assertSame(1, $this->rows($em, 'observation'));

        $client->followRedirect();
        self::assertSelectorTextContains('.ui-notice--success', 'Cel został usunięty.');
        self::assertCount(1, $client->getCrawler()->filter('.goal-card'));
    }

    public function testInvalidOrMissingCsrfTokenDoesNotDelete(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $goal] = $this->seed($em);
        $url = '/dashboard/goals/' . $goal->getId() . '/delete';

        $client->loginUser($user);
        $client->request('POST', $url, ['_csrf_token' => 'zły']);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.ui-notice', 'Formularz wygasł');
        self::assertSelectorExists('dialog[data-delete-dialog]');

        $client->request('POST', $url);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        self::assertSame(2, $this->rows($em, 'goal'));
    }

    public function testOtherUserCannotOpenOrConfirmDeletionOfForeignGoal(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [, $goal] = $this->seed($em);
        $intruder = $this->createUser($em, 'intruder@example.com');
        $url = '/dashboard/goals/' . $goal->getId() . '/delete';

        $client->loginUser($intruder);
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', $url, ['_csrf_token' => 'dowolny']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame(2, $this->rows($em, 'goal'));
    }

    public function testMissingGoalReturnsNotFound(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'missing@example.com');

        $client->loginUser($user);
        $client->request('GET', '/dashboard/goals/99999/delete');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testListAndEditPageOfferDeleteActions(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        [$user, $goal] = $this->seed($em);
        $deleteUrl = '/dashboard/goals/' . $goal->getId() . '/delete';

        $client->loginUser($user);
        $list = $client->request('GET', '/dashboard/goals');
        $hrefs = $list->filter('.goal-card a.workout-icon-btn--danger')->each(
            static fn ($node): ?string => $node->attr('href')
        );
        self::assertContains($deleteUrl, $hrefs);

        $edit = $client->request('GET', '/dashboard/goals/' . $goal->getId() . '/edit');
        self::assertSame($deleteUrl, $edit->filter('.workout-page-header a.workout-btn--danger-outline')->attr('href'));
    }
}
