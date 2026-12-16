<?php

namespace App\Tests\Controller;

use App\Entity\Measurement;
use App\Entity\User;
use App\Entity\Workout;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testDashboardShowsOwnSummaryAndDirectFormLinks(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertNotFalse($schema);
        $entityManager->getConnection()->getNativeConnection()->exec($schema);

        $user = (new User())->setEmail('dashboard@example.com')->setPassword('hashed');
        $otherUser = (new User())->setEmail('dashboard-other@example.com')->setPassword('hashed');
        $entityManager->persist($user);
        $entityManager->persist($otherUser);

        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw'));
        $firstDay = $today->modify('first day of this month');
        $previousMonth = $firstDay->modify('-1 day');

        $workoutDates = [
            [$user, $today],
            [$user, $firstDay],
            [$user, $previousMonth],
            [$user, $today->modify('+1 day')],
            [$otherUser, $today],
        ];
        foreach ($workoutDates as [$owner, $date]) {
            $entityManager->persist((new Workout())->setUser($owner)->setName('Trening')->setDate($date));
        }

        $entityManager->persist((new Measurement())->setUser($user)->setDate($previousMonth)->setWeight(78.5));
        $entityManager->persist((new Measurement())->setUser($user)->setDate($today)->setArm(35.0));
        $entityManager->persist((new Measurement())->setUser($otherUser)->setDate($today)->setWeight(96.0));
        $entityManager->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#dashboard-last-workout', $today->format('d.m.Y'));
        self::assertSelectorTextSame('#dashboard-monthly-workouts', '2');
        self::assertSelectorTextSame('#dashboard-last-weight', '78,5 kg');
        self::assertSelectorExists('a[href="/dashboard/workouts/new"]');
        self::assertSelectorExists('a[href="/dashboard/measurements#measurement-form"]');
        self::assertSelectorExists('a[href="/dashboard/statistics"]');
    }

    public function testDashboardShowsEmptyValuesForNewAccount(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertNotFalse($schema);
        $entityManager->getConnection()->getNativeConnection()->exec($schema);

        $user = (new User())->setEmail('dashboard-empty@example.com')->setPassword('hashed');
        $entityManager->persist($user);
        $entityManager->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#dashboard-last-workout', 'Brak treningów');
        self::assertSelectorTextSame('#dashboard-monthly-workouts', '0');
        self::assertSelectorTextSame('#dashboard-last-weight', 'Brak pomiaru');
        self::assertSelectorExists('.dashboard-onboarding');
    }

    public function testLoginShowsSessionExpiredBannerWhenExpiredQueryParamPresent(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login?expired=1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.ui-notice--warning', 'Sesja wygasła');
    }
}
