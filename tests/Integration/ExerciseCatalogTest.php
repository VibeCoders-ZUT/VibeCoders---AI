<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

class ExerciseCatalogTest extends TestCase
{
    public function testSeedContainsAtLeast20DistinctSharedExercisesAndCanBeRerun(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $directory = dirname(__DIR__, 2) . '/database';
        $schema = file_get_contents($directory . '/schema.sql');
        $seed = file_get_contents($directory . '/exercises.sql');
        self::assertNotFalse($schema);
        self::assertNotFalse($seed);

        $connection->getNativeConnection()->exec($schema);
        $added = $connection->executeStatement($seed);
        $names = $connection->fetchFirstColumn('SELECT name FROM exercise WHERE user_id IS NULL');

        self::assertGreaterThanOrEqual(20, $added);
        self::assertCount($added, $names);
        self::assertSame($names, array_values(array_unique($names)));
        self::assertSame(0, $connection->executeStatement($seed));
    }
}
