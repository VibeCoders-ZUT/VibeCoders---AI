<?php

namespace App\Controller;

use App\Service\TimeSeriesChartBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LandingController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(TimeSeriesChartBuilder $builder): Response
    {
        $points = [
            ['date' => '2026-03-05', 'value' => 60],
            ['date' => '2026-03-25', 'value' => 60],
            ['date' => '2026-04-04', 'value' => 64],
            ['date' => '2026-05-04', 'value' => 64],
            ['date' => '2026-06-08', 'value' => 69],
            ['date' => '2026-07-04', 'value' => 69],
            ['date' => '2026-07-14', 'value' => 72],
            ['date' => '2026-08-10', 'value' => 72],
            ['date' => '2026-08-20', 'value' => 76],
            ['date' => '2026-09-10', 'value' => 76],
            ['date' => '2026-09-20', 'value' => 80],
            ['date' => '2026-10-25', 'value' => 80],
            ['date' => '2026-11-05', 'value' => 85],
            ['date' => '2026-11-26', 'value' => 85],
        ];
        $chart = $builder->build($points);
        $data = $chart->getData();
        $data['datasets'][0] = array_replace($data['datasets'][0], [
            'borderColor' => '#f4f4f5',
            'borderWidth' => 2,
            'pointRadius' => 0,
            'fill' => false,
        ]);
        $chart->setData($data);
        $chart->setOptions(array_replace($chart->getOptions(), [
            'events' => [],
            'scales' => [
                'x' => ['type' => 'linear', 'display' => false],
                'y' => ['display' => false, 'suggestedMin' => 58, 'suggestedMax' => 90],
            ],
        ]));

        return $this->render('landing/index.html.twig', [
            'preview_chart' => $chart,
            'preview_from' => $points[0]['date'],
            'preview_to' => $points[array_key_last($points)]['date'],
        ]);
    }
}
