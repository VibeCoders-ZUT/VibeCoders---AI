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
    public function build(array $points, ?float $target = null): Chart
    {
        usort($points, static fn (array $left, array $right): int => $left['date'] <=> $right['date']);

        $utc = new DateTimeZone('UTC');
        $seriesData = array_map(static fn (array $point): array => [
            'x' => (int) (new DateTimeImmutable($point['date'], $utc))->format('U') / 86400,
            'y' => $point['value'],
        ], $points);

        $datasets = [[
            'data' => $seriesData,
            'borderColor' => '#141414',
            'backgroundColor' => 'rgba(20, 20, 20, 0.08)',
            'pointBackgroundColor' => '#141414',
            'pointRadius' => 4,
            'pointHoverRadius' => 6,
            'fill' => true,
        ]];

        if ($target !== null && $seriesData !== []) {
            $firstX = $seriesData[0]['x'];
            $lastX = $seriesData[count($seriesData) - 1]['x'];
            $minX = $firstX === $lastX ? $firstX - 1 : $firstX;
            $maxX = $firstX === $lastX ? $lastX + 1 : $lastX;

            $datasets[] = [
                'data' => [
                    ['x' => $minX, 'y' => $target],
                    ['x' => $maxX, 'y' => $target],
                ],
                'borderColor' => '#176639',
                'backgroundColor' => 'transparent',
                'borderWidth' => 2,
                'borderDash' => [6, 6],
                'pointRadius' => 0,
                'pointHoverRadius' => 0,
                'fill' => false,
                'isReferenceLine' => true,
            ];
        }

        $chart = $this->chartBuilder->createChart(Chart::TYPE_LINE);
        $chart->setData(['datasets' => $datasets]);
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
