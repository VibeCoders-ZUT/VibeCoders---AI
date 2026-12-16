<?php

namespace App\Tests\Controller;

use App\Entity\Measurement;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class BodyStatisticsControllerTest extends WebTestCase
{
    public function testBodyStatisticsAndOwnership(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $em = $client->getContainer()->get(
            EntityManagerInterface::class
        );

        $connection = $em->getConnection();

        $schema = file_get_contents(
            dirname(__DIR__, 2) . '/database/schema.sql'
        );

        self::assertNotFalse($schema);

        $connection->executeStatement(
            'PRAGMA foreign_keys = ON'
        );

        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $connection->executeStatement($statement);
            }
        }

        $user = (new User())
            ->setEmail('body-statistics@example.com')
            ->setPassword('hashed');

        $otherUser = (new User())
            ->setEmail('foreign-body@example.com')
            ->setPassword('hashed');

        $em->persist($user);
        $em->persist($otherUser);

        $measurements = [
            [$user, '2026-12-01', 80.0, 36.0, 100.0, 80.0, 58.0],
            [$user, '2026-12-10', 84.0, 38.0, 105.0, 82.0, 60.0],
            [$user, '2026-12-11', 85.0, null, null, null, null],
            [$otherUser, '2026-12-10', 150.0, 55.0, 140.0, 120.0, 90.0],
        ];

        foreach (
            $measurements as [
            $owner,
            $date,
            $weight,
            $arm,
            $chest,
            $waist,
            $thigh
            ]
        ) {
            $measurement = (new Measurement())
                ->setUser($owner)
                ->setDate(new DateTimeImmutable($date))
                ->setWeight($weight)
                ->setArm($arm)
                ->setChest($chest)
                ->setWaist($waist)
                ->setThigh($thigh);

            $em->persist($measurement);
        }

        $em->flush();

        $client->loginUser($user);

        $url = '/dashboard/statistics';

        // Wszystkie pomiary w okresie.
        $crawler = $client->request(
            'GET',
            $url . '?from=2026-12-01&to=2026-12-11'
        );

        self::assertResponseIsSuccessful();

        $weightRows = $crawler->filter(
            '#statistics-measurement-weight-data tbody tr'
        );

        self::assertCount(3, $weightRows);
        self::assertCount(5, $crawler->filter('.body-statistics-chart'));
        $weightSummary = $weightRows->first()
            ->closest('.body-statistics-chart')
            ->filter('.body-statistics-summary strong');
        self::assertSame(
            ['85 kg', '+5 kg', '3'],
            $weightSummary->each(static fn (Crawler $value): string => $value->text())
        );

        self::assertStringContainsString(
            '85',
            $weightRows->eq(2)->text()
        );

        self::assertStringNotContainsString(
            '150',
            $weightRows->text()
        );

        // Brakujace obwody nie sa zastepowane zerami.
        foreach (['arm', 'chest', 'waist', 'thigh'] as $type) {
            self::assertCount(
                2,
                $crawler->filter(
                    '#statistics-measurement-' . $type . '-data tbody tr'
                )
            );
        }

        // Sprawdzenie wybranych wartosci.
        self::assertSelectorTextContains(
            '#statistics-measurement-arm-data tbody tr:last-child',
            '38'
        );

        self::assertSelectorTextContains(
            '#statistics-measurement-chest-data tbody tr:last-child',
            '105'
        );

        self::assertSelectorTextContains(
            '#statistics-measurement-waist-data tbody tr:last-child',
            '82'
        );

        self::assertSelectorTextContains(
            '#statistics-measurement-thigh-data tbody tr:last-child',
            '60'
        );

        // Filtrowanie dokladnie jednego dnia.
        $crawler = $client->request(
            'GET',
            $url . '?from=2026-12-10&to=2026-12-10'
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            1,
            $crawler->filter(
                '#statistics-measurement-weight-data tbody tr'
            )
        );

        self::assertSelectorTextContains(
            '#statistics-measurement-weight-data tbody tr',
            '84'
        );

        // Brak danych w wybranym okresie.
        $client->request(
            'GET',
            $url . '?from=2020-01-01&to=2020-01-31'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains('main', 'Brak pomiarów ciała w wybranym okresie.');
        self::assertSelectorNotExists('.body-statistics-chart');
    }
}
