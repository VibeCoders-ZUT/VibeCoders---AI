<?php

namespace App\Controller;

use App\Service\TimeSeriesChartBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ChartDemoController extends AbstractController
{
    #[Route('/demo/wykres', name: 'app_chart_demo', methods: ['GET'], env: ['dev', 'test'])]
    public function __invoke(TimeSeriesChartBuilder $builder): Response
    {
        $points = [
            ['date' => '2026-11-02', 'value' => 83.1],
            ['date' => '2026-11-05', 'value' => 82.8],
            ['date' => '2026-11-08', 'value' => 83.0],
            ['date' => '2026-11-11', 'value' => 82.5],
            ['date' => '2026-11-14', 'value' => 82.2],
            ['date' => '2026-11-17', 'value' => 82.4],
            ['date' => '2026-11-20', 'value' => 82.0],
            ['date' => '2026-11-23', 'value' => 81.8],
        ];

        return $this->render('chart/demo.html.twig', [
            'points' => $points,
            'chart' => $builder->build($points),
        ]);
    }
}
