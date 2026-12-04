<?php

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

final readonly class TimeSeriesChartBuilder
{
    public function __construct(private ChartBuilderInterface $chartBuilder)
    {
    }

    /**
     * @param list<array{date: string, value: int|float}> $points
     */
    public function build(array $points): Chart
    {
        usort($points, static fn (array $left, array $right): int => $left['date'] <=> $right['date']);

        $utc = new DateTimeZone('UTC');
        $chart = $this->chartBuilder->createChart(Chart::TYPE_LINE);
        $chart->setData(['datasets' => [[
            'data' => array_map(static fn (array $point): array => [
                'x' => (int) (new DateTimeImmutable($point['date'], $utc))->format('U') / 86400,
                'y' => $point['value'],
            ], $points),
            'borderColor' => '#141414',
            'backgroundColor' => 'rgba(20, 20, 20, 0.08)',
            'pointBackgroundColor' => '#141414',
            'fill' => true,
        ]]]);
        $chart->setOptions([
            'animation' => false,
            'maintainAspectRatio' => false,
            'scales' => [
                'x' => ['type' => 'linear', 'ticks' => ['precision' => 0, 'maxTicksLimit' => 6]],
            ],
            'plugins' => ['legend' => ['display' => false]],
        ]);

        return $chart;
    }
}
