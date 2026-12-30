<?php

namespace App\Controller;

use App\Enum\Country;
use App\Enum\Game;
use App\Manager\DrawManager;
use App\Manager\ForecastManager;
use App\Manager\GameCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(Request $request, DrawManager $drawManager, GameCatalog $catalog, ForecastManager $forecastManager): Response
    {
        [$country, $game] = $catalog->select($request->query->getString('country'), $request->query->getString('game'))
            ?? throw $this->createNotFoundException('Unknown country or game');
        $games = $country ? $catalog->games($country) : [];
        $game ??= array_key_first($games);

        $reference = $request->query->getString('reference', Game::Loto->value);
        $references = $forecastManager->references();
        if (!isset($references[$reference])) {
            throw $this->createNotFoundException('Unknown reference');
        }

        return $this->render('dashboard/index.html.twig', [
            'country' => $country,
            'countries' => Country::cases(),
            'game' => $game,
            'games' => $games,
            'average' => $drawManager->getAverageAll($country, $game, $country ? PHP_INT_MAX : $references[$reference]['range']),
            'reference' => $reference,
            'references' => $references,
            'general' => $country ? null : $forecastManager->general(new \DateTimeImmutable('today')),
            'forecasts' => in_array($country, [null, Country::France], true) ? $forecastManager->forecasts(new \DateTimeImmutable('today')) : [],
        ]);
    }
}
