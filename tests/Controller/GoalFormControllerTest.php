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

class GoalFormControllerTest extends WebTestCase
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

    private function inDays(int $days): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw')))
            ->modify(sprintf('%+d days', $days))
            ->format('Y-m-d');
    }

    private function createGoal(EntityManagerInterface $em, Category $category, float $target, int $days): Goal
    {
        $goal = (new Goal())
            ->setCategory($category)
            ->setTargetValue($target)
            ->setDeadline(new DateTimeImmutable($this->inDays($days)));
        $em->persist($goal);
        $em->flush();

        return $goal;
    }

    private function rows(EntityManagerInterface $em, string $table): int
    {
        return (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $this->resetDatabase($client);

        $client->request('GET', '/dashboard/goals/new');
        self::assertResponseRedirects('/login');

        $client->request('GET', '/dashboard/goals/1/edit');
        self::assertResponseRedirects('/login');
    }

    public function testNewFormOffersOnlyOwnCategoriesAndPreselectsFromQuery(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'form@example.com');
        $other = $this->createUser($em, 'other@example.com');
        $bench = $this->createCategory($em, $user, 'Wyciskanie');
        $this->createCategory($em, $user, 'Przysiad');
        $this->createCategory($em, $other, 'Cudza kategoria');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new?category=' . $bench->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Nowy cel');
        $options = $crawler->filter('#goal-category option')->each(static fn ($node): string => trim($node->text()));
        self::assertSame(['Wybierz kategorię', 'Przysiad', 'Wyciskanie'], $options);
        self::assertSame(
            (string) $bench->getId(),
            $crawler->filter('#goal-category option[selected]')->attr('value')
        );
        self::assertSame($this->inDays(0), $crawler->filter('#goal-deadline')->attr('min'));
        self::assertSelectorExists('#goal-form input[name="_csrf_token"]');
        self::assertStringNotContainsString('Cudza kategoria', (string) $client->getResponse()->getContent());
    }

    public function testWithoutCategoriesFormExplainsWhatToDoFirst(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'nocategories@example.com');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.workout-empty-state', 'Najpierw utwórz kategorię');
        self::assertSame('/dashboard/categories', $crawler->filter('.workout-empty-state a')->attr('href'));
        self::assertCount(0, $crawler->filter('#goal-form'));
    }

    public function testValidSubmissionCreatesGoalAndShowsMessageOnTheList(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'create@example.com');
        $category = $this->createCategory($em, $user, 'Masa ciała');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new');
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/dashboard/goals/new', [
            '_csrf_token' => $token,
            'category' => (string) $category->getId(),
            'target' => '78,5',
            'deadline' => $this->inDays(40),
        ]);

        self::assertResponseRedirects('/dashboard/goals', Response::HTTP_SEE_OTHER);
        $em->clear();
        $goals = $em->getRepository(Goal::class)->findAll();
        self::assertCount(1, $goals);
        self::assertSame(78.5, $goals[0]->getTargetValue());
        self::assertSame($this->inDays(40), $goals[0]->getDeadline()?->format('Y-m-d'));
        self::assertSame($category->getId(), $goals[0]->getCategory()?->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.ui-notice--success', 'Cel został dodany.');
        self::assertSelectorTextContains('.goal-card h3', 'Masa ciała');
    }

    public function testEmptySubmissionShowsEveryErrorNextToItsFieldAndKeepsNothing(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'empty@example.com');
        $this->createCategory($em, $user, 'Kategoria');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new');
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $crawler = $client->request('POST', '/dashboard/goals/new', [
            '_csrf_token' => $token,
            'category' => '',
            'target' => '',
            'deadline' => '',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Wybierz kategorię celu.', trim($crawler->filter('#goal-category-error')->text()));
        self::assertSame('Podaj wartość docelową, np. 100.', trim($crawler->filter('#goal-target-error')->text()));
        self::assertSame('Podaj termin realizacji celu.', trim($crawler->filter('#goal-deadline-error')->text()));
        self::assertSame('true', $crawler->filter('#goal-target')->attr('aria-invalid'));
        self::assertSame(0, $this->rows($em, 'goal'));
    }

    public function testInvalidValuesKeepWhatTheUserTyped(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'keep@example.com');
        $category = $this->createCategory($em, $user, 'Wyciskanie');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new');
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $crawler = $client->request('POST', '/dashboard/goals/new', [
            '_csrf_token' => $token,
            'category' => (string) $category->getId(),
            'target' => 'sto',
            'deadline' => $this->inDays(-2),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(
            'Wartość docelowa musi być liczbą, np. 82,5.',
            trim($crawler->filter('#goal-target-error')->text())
        );
        self::assertStringContainsString(
            'Termin nie może być w przeszłości',
            $crawler->filter('#goal-deadline-error')->text()
        );
        self::assertSame('sto', $crawler->filter('#goal-target')->attr('value'));
        self::assertSame($this->inDays(-2), $crawler->filter('#goal-deadline')->attr('value'));
        self::assertSame(
            (string) $category->getId(),
            $crawler->filter('#goal-category option[selected]')->attr('value')
        );
        self::assertCount(0, $crawler->filter('#goal-category-error'));
    }

    public function testInvalidCsrfTokenCreatesNothing(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'csrf@example.com');
        $category = $this->createCategory($em, $user, 'Kategoria');

        $client->loginUser($user);
        $client->request('POST', '/dashboard/goals/new', [
            '_csrf_token' => 'zły',
            'category' => (string) $category->getId(),
            'target' => '10',
            'deadline' => $this->inDays(5),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.ui-notice', 'Formularz wygasł');
        self::assertSame(0, $this->rows($em, 'goal'));
    }

    public function testForeignCategoryIsRejected(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'mine@example.com');
        $this->createCategory($em, $user, 'Moja');
        $foreign = $this->createCategory($em, $this->createUser($em, 'theirs@example.com'), 'Cudza');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/new');
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $crawler = $client->request('POST', '/dashboard/goals/new', [
            '_csrf_token' => $token,
            'category' => (string) $foreign->getId(),
            'target' => '10',
            'deadline' => $this->inDays(5),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Wybierz kategorię z listy.', trim($crawler->filter('#goal-category-error')->text()));
        self::assertSame(0, $this->rows($em, 'goal'));
    }

    public function testCategoryNamesAreEscapedInTheSelect(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'xss@example.com');
        $this->createCategory($em, $user, '<script>alert(1)</script>');

        $client->loginUser($user);
        $client->request('GET', '/dashboard/goals/new');

        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $content);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $content);
    }

    public function testEditFormIsPrefilledAndShowsCurrentProgress(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'edit@example.com');
        $category = $this->createCategory($em, $user, 'Masa ciała');
        foreach ([['2026-03-04', 84.2], ['2026-11-25', 80.6]] as [$date, $value]) {
            $em->persist(
                (new Observation())->setCategory($category)->setDate(new DateTimeImmutable($date))->setValue($value)
            );
        }
        $em->flush();
        $goal = $this->createGoal($em, $category, 78.5, 60);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals/' . $goal->getId() . '/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Edytuj cel');
        self::assertSame('78,5', $crawler->filter('#goal-target')->attr('value'));
        self::assertSame($this->inDays(60), $crawler->filter('#goal-deadline')->attr('value'));
        self::assertSame(
            (string) $category->getId(),
            $crawler->filter('#goal-category option[selected]')->attr('value')
        );
        self::assertSelectorTextContains('#goal-preview-heading', 'Aktualny postęp');
        self::assertSame('80,6', trim($crawler->filter('.goal-form-preview .goal-current')->text()));
        self::assertCount(0, $crawler->filter('.goal-form-preview a.workout-icon-btn'));
    }

    public function testEditSavesChangesAndReturnsToTheList(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'save@example.com');
        $bench = $this->createCategory($em, $user, 'Wyciskanie');
        $squat = $this->createCategory($em, $user, 'Przysiad');
        $goal = $this->createGoal($em, $bench, 100.0, 30);
        $url = '/dashboard/goals/' . $goal->getId() . '/edit';

        $client->loginUser($user);
        $crawler = $client->request('GET', $url);
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $client->request('POST', $url, [
            '_csrf_token' => $token,
            'category' => (string) $squat->getId(),
            'target' => '140',
            'deadline' => $this->inDays(90),
        ]);

        self::assertResponseRedirects('/dashboard/goals', Response::HTTP_SEE_OTHER);
        $em->clear();
        $reloaded = $em->find(Goal::class, $goal->getId());
        self::assertSame(140.0, $reloaded?->getTargetValue());
        self::assertSame($squat->getId(), $reloaded?->getCategory()?->getId());
        self::assertSame($this->inDays(90), $reloaded?->getDeadline()?->format('Y-m-d'));

        $client->followRedirect();
        self::assertSelectorTextContains('.ui-notice--success', 'Zmiany w celu zostały zapisane.');
    }

    public function testEditWithInvalidDataKeepsGoalUnchanged(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'invalidedit@example.com');
        $category = $this->createCategory($em, $user, 'Kategoria');
        $goal = $this->createGoal($em, $category, 50.0, 30);
        $url = '/dashboard/goals/' . $goal->getId() . '/edit';

        $client->loginUser($user);
        $crawler = $client->request('GET', $url);
        $token = (string) $crawler->filter('#goal-form input[name="_csrf_token"]')->attr('value');

        $crawler = $client->request('POST', $url, [
            '_csrf_token' => $token,
            'category' => (string) $category->getId(),
            'target' => '',
            'deadline' => $this->inDays(30),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Podaj wartość docelową, np. 100.', trim($crawler->filter('#goal-target-error')->text()));
        $em->clear();
        self::assertSame(50.0, $em->find(Goal::class, $goal->getId())?->getTargetValue());
    }

    public function testOtherUserCannotOpenOrChangeForeignGoal(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $owner = $this->createUser($em, 'owner@example.com');
        $intruder = $this->createUser($em, 'intruder@example.com');
        $category = $this->createCategory($em, $owner, 'Prywatna');
        $intruderCategory = $this->createCategory($em, $intruder, 'Intruza');
        $goal = $this->createGoal($em, $category, 100.0, 30);
        $url = '/dashboard/goals/' . $goal->getId() . '/edit';

        $client->loginUser($intruder);
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', $url, [
            '_csrf_token' => 'dowolny',
            'category' => (string) $intruderCategory->getId(),
            'target' => '1',
            'deadline' => $this->inDays(5),
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $em->clear();
        self::assertSame(100.0, $em->find(Goal::class, $goal->getId())?->getTargetValue());
        self::assertSame($category->getId(), $em->find(Goal::class, $goal->getId())?->getCategory()?->getId());
    }

    public function testMissingGoalReturnsNotFoundAndNonNumericIdIsNoRoute(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'missing@example.com');

        $client->loginUser($user);
        $client->request('GET', '/dashboard/goals/99999/edit');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('GET', '/dashboard/goals/abc/edit');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testListOffersNewGoalAndEditLinks(): void
    {
        $client = static::createClient();
        $em = $this->resetDatabase($client);
        $user = $this->createUser($em, 'links@example.com');
        $category = $this->createCategory($em, $user, 'Wyciskanie');
        $goal = $this->createGoal($em, $category, 100.0, 30);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard/goals');

        self::assertSame(
            '/dashboard/goals/new',
            $crawler->filter('.workout-page-header a.workout-btn--primary')->attr('href')
        );
        self::assertSame(
            '/dashboard/goals/' . $goal->getId() . '/edit',
            $crawler->filter('.goal-card a.workout-icon-btn')->attr('href')
        );
    }
}
