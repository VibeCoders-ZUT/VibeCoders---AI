<?php

namespace App\Tests\Twig;

use App\Twig\PolishFormatExtension;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PolishFormatExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{0: int|float|string|null, 1: string}>
     */
    public static function numbers(): iterable
    {
        yield 'liczba całkowita bez zer' => [80.0, '80'];
        yield 'przecinek zamiast kropki' => [82.5, '82,5'];
        yield 'zaokrąglenie do dwóch miejsc' => [82.456, '82,46'];
        yield 'spacja co trzy cyfry' => [1802, "1\u{00A0}802"];
        yield 'duża liczba z ułamkiem' => [1234567.25, "1\u{00A0}234\u{00A0}567,25"];
        yield 'zera całkowite zostają' => [100, '100'];
        yield 'zero' => [0, '0'];
        yield 'ujemne zero' => [-0.001, '0'];
        yield 'tekst liczbowy' => ['412.5', '412,5'];
        yield 'null' => [null, ''];
        yield 'pusty tekst' => ['', ''];
    }

    #[DataProvider('numbers')]
    public function testFormatsNumbersWithDecimalCommaAndGrouping(int|float|string|null $value, string $expected): void
    {
        self::assertSame($expected, (new PolishFormatExtension())->formatNumber($value));
    }

    public function testRespectsMaxDecimals(): void
    {
        $extension = new PolishFormatExtension();

        self::assertSame('82,5', $extension->formatNumber(82.5, 1));
        self::assertSame('82,6', $extension->formatNumber(82.55, 1));
        self::assertSame('83', $extension->formatNumber(82.5, 0));
    }

    public function testReturnsPolishWeekdayNames(): void
    {
        $extension = new PolishFormatExtension();

        self::assertSame('czwartek', $extension->formatWeekday(new DateTimeImmutable('2026-11-26')));
        self::assertSame('piątek', $extension->formatWeekday(new DateTimeImmutable('2026-11-27')));
        self::assertSame('poniedziałek', $extension->formatWeekday(new DateTimeImmutable('2026-11-23')));
        self::assertSame('niedziela', $extension->formatWeekday(new DateTimeImmutable('2026-11-29')));
    }

    public function testWeekdayDoesNotShiftAcrossTimezones(): void
    {
        $date = new DateTimeImmutable('2026-11-26 00:00:00', new DateTimeZone('Europe/Warsaw'));

        self::assertSame('czwartek', (new PolishFormatExtension())->formatWeekday($date));
    }

    public function testWeekdayOfMissingDateIsEmpty(): void
    {
        self::assertSame('', (new PolishFormatExtension())->formatWeekday(null));
    }
}
