<?php

namespace App\Controller;

use App\Entity\Forecast;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ForecastController
{
    #[Route('/grilles.csv', name: 'forecasts_csv', methods: ['GET'])]
    public function downloadAll(EntityManagerInterface $manager): Response
    {
        return $this->csv($manager->getRepository(Forecast::class)->findBy([], ['game' => 'ASC']), 'grilles.csv');
    }

    #[Route('/grilles/{game}.csv', name: 'forecast_csv', methods: ['GET'])]
    public function download(#[MapEntity(id: 'game')] Forecast $forecast): Response
    {
        return $this->csv([$forecast], $forecast->getGame().'-'.$forecast->getResult()['last'].'.csv');
    }

    /** @param list<Forecast> $forecasts */
    private function csv(array $forecasts, string $filename): Response
    {
        $lines = ['jeu;dernier_tirage;grille;numeros;bonus'];
        foreach ($forecasts as $forecast) {
            $result = $forecast->getResult();
            foreach ($result['grids'] as $index => $grid) {
                $lines[] = implode(';', [
                    $forecast->getGame(), $result['last'], $index + 1,
                    implode(' ', $grid['numbers']), implode(' ', $grid['bonus']),
                ]);
            }
        }

        return new Response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename),
        ]);
    }
}
