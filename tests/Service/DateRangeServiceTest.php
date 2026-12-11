<?php

namespace App\Tests\Service;

use App\Service\DateRangeService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DateRangeServiceTest extends TestCase
{
    public function testCorrectDateRange(): void
    {
        $service = new DateRangeService();

        $result = $service->parse(
            '2026-12-01',
            '2026-12-11'
        );

        self::assertSame(
            '2026-12-01',
            $result['from']->format('Y-m-d')
        );

        self::assertSame(
            '2026-12-11',
            $result['to']->format('Y-m-d')
        );
    }

    public function testEmptyDateRange(): void
    {
        $service = new DateRangeService();

        $result = $service->parse('', '');

        self::assertNull($result['from']);
        self::assertNull($result['to']);
    }

    public function testOnlyStartDate(): void
    {
        $service = new DateRangeService();

        $result = $service->parse('2026-12-01', '');

        self::assertSame(
            '2026-12-01',
            $result['from']->format('Y-m-d')
        );

        self::assertNull($result['to']);
    }

    public function testOnlyEndDate(): void
    {
        $service = new DateRangeService();

        $result = $service->parse('', '2026-12-11');

        self::assertNull($result['from']);

        self::assertSame(
            '2026-12-11',
            $result['to']->format('Y-m-d')
        );
    }

    public function testInvalidDate(): void
    {
        $service = new DateRangeService();

        $this->expectException(InvalidArgumentException::class);

        $service->parse('2026-02-31', '');
    }

    public function testReversedDateRange(): void
    {
        $service = new DateRangeService();

        $this->expectException(InvalidArgumentException::class);

        $service->parse('2026-12-11', '2026-12-01');
    }

    public function testSameStartAndEndDate(): void
    {
        $service = new DateRangeService();

        $result = $service->parse(
            '2026-12-11',
            '2026-12-11'
        );

        self::assertEquals(
            $result['from'],
            $result['to']
        );
    }
}
