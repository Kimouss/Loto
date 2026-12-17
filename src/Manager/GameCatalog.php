<?php

namespace App\Manager;

use App\Enum\Country;
use App\Enum\Game;
use App\Repository\DrawRepository;

/**
 * Lists the games: a fixed list for France, those having draws for the other countries.
 */
class GameCatalog
{
    /** @var array<string, array<string, string>> */
    private array $games = [];

    public function __construct(
        private readonly DrawRepository $drawRepository,
    )
    {
    }

    /**
     * @return array<string, string> label of each game
     */
    public function games(Country $country): array
    {
        return $this->games[$country->value] ??= $this->loadGames($country);
    }

    /**
     * @return array<string, string>
     */
    private function loadGames(Country $country): array
    {
        $games = [];
        if ($country === Country::France) {
            foreach (Game::cases() as $game) {
                $games[$game->value] = $game->label();
            }
        } else {
            foreach ($this->drawRepository->findGames($country) as $game) {
                $games[$game] = ucfirst(str_replace('_', ' ', $game));
            }
        }

        return $games;
    }

    /**
     * A game without a country is a French one.
     *
     * @return array{?Country, ?string}|null null when the country or the game does not exist
     */
    public function select(string $countryName, string $game): ?array
    {
        if ($countryName === '' && $game === '') {
            return [null, null];
        }

        $country = $countryName === '' ? Country::France : Country::tryFrom($countryName);
        if (!$country || ($game !== '' && !isset($this->games($country)[$game]))) {
            return null;
        }

        return [$country, $game === '' ? null : $game];
    }
}
