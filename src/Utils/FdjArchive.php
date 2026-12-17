<?php

namespace App\Utils;

use App\Enum\Game;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Discover the newest series from the FDJ catalogue, never guess monthly ZIP names. */
final class FdjArchive
{
    private const API = 'https://www.sto.api.fdj.fr/anonymous/service-draw-info/v3/documentations/';
    private const MAX_BYTES = 100_000_000;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly CsvReader $reader,
        private readonly FdjRowMapper $mapper,
    ) {
    }

    /** @param list<Game> $games */
    public function latest(array $games): array
    {
        $pages = [];
        foreach ($games as $game) {
            $slug = match ($game) {
                Game::SuperLoto, Game::GrandLoto, Game::LotoNoel => 'loto',
                Game::EuroMillions => 'euromillions-my-million',
                default => $game->value,
            };
            $pages[$slug][$game->value] = $game;
        }

        $archives = [];
        foreach ($pages as $slug => $wanted) {
            $html = $this->client->request('GET', "https://www.fdj.fr/jeux-de-tirage/$slug/historique", [
                'timeout' => 25, 'max_duration' => 60,
            ])->getContent();
            $document = new \DOMDocument();
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($document->getElementsByTagName('a') as $link) {
                $name = preg_replace('/\.zip$/i', '', $link->getAttribute('download'));
                if ($name === 'lotonoel2017') {
                    $name = 'lotonoel_201703';
                }
                if (!preg_match('/^([a-z]+)_(\d{6})$/D', $name, $match) || !isset($wanted[$match[1]])) {
                    continue;
                }
                $url = $link->getAttribute('href');
                $key = $match[1];
                if (str_starts_with($url, self::API) && preg_match('/^[a-zA-Z0-9-]+$/D', substr($url, strlen(self::API)))
                    && $name > ($archives[$key]['name'] ?? '')) {
                    $archives[$key] = ['name' => $name, 'url' => $url];
                }
            }
            if ($missing = array_diff_key($wanted, $archives)) {
                throw new \RuntimeException('Archive FDJ introuvable pour '.implode(', ', array_keys($missing)));
            }
        }

        return $archives;
    }

    /** Write only the CSV, to a caller-controlled temporary path. */
    public function download(string $url, string $path, Game $game): void
    {
        $file = tempnam(dirname($path), 'zip-');
        try {
            $response = $this->client->request('GET', $url, [
                'timeout' => 45, 'max_duration' => 180, 'max_redirects' => 0, 'buffer' => false,
                'on_progress' => static function (int $bytes): void {
                    if ($bytes > self::MAX_BYTES) {
                        throw new \RuntimeException('Archive FDJ trop volumineuse');
                    }
                },
            ]);
            $handle = fopen($file, 'wb');
            try {
                foreach ($this->client->stream($response) as $chunk) {
                    $content = $chunk->getContent();
                    if (fwrite($handle, $content) !== strlen($content)) {
                        throw new \RuntimeException('Écriture du ZIP incomplète');
                    }
                }
            } finally {
                fclose($handle);
            }
            $zip = new \ZipArchive();
            if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
                throw new \RuntimeException('ZIP FDJ illisible');
            }
            try {
                $entries = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->statIndex($i);
                    if (preg_match('/^[^\/\\\\]+\.csv$/iD', $entry['name'])) {
                        $entries[] = $entry;
                    }
                }
                if (count($entries) !== 1 || $entries[0]['size'] > self::MAX_BYTES) {
                    throw new \RuntimeException('Le ZIP doit contenir un seul CSV exploitable');
                }
                $entry = $entries[0];
                $csv = $zip->getFromName($entry['name'], self::MAX_BYTES);
                if ($csv === false || strlen($csv) !== $entry['size'] || crc32($csv) !== $entry['crc']
                    || file_put_contents($path, $csv) !== $entry['size']) {
                    throw new \RuntimeException('CSV FDJ incomplet');
                }
            } finally {
                $zip->close();
            }
            $this->validate($path, $game);
        } finally {
            unlink($file);
        }
    }

    private function validate(string $path, Game $game): void
    {
        [$size, $range] = match ($game) {
            Game::Keno => [16, 56], Game::Amigo => [7, 28], Game::Crescendo => [10, 25],
            Game::EuroDreams => [6, 40], Game::EuroMillions => [5, 50],
            default => [5, 49],
        };
        $count = 0;
        foreach ($this->reader->read($path) as $row) {
            $draw = $this->mapper->map($row, $game->value);
            $balls = $draw['balls'];
            $valid = match ($game) {
                Game::EuroMillions => count(array_unique($draw['extras']['etoiles'] ?? [])) === 2
                    && min($draw['extras']['etoiles']) >= 1 && max($draw['extras']['etoiles']) <= 12,
                Game::EuroDreams => in_array((int) ($draw['extras']['numero_dream'] ?? 0), range(1, 5), true),
                Game::Amigo, Game::Crescendo => $draw['slot'] !== '',
                Game::Keno => true,
                default => $draw['lucky_ball'] >= 1 && $draw['lucky_ball'] <= 10,
            };
            if (!$valid || count($balls) !== $size || count(array_unique($balls)) !== $size || min($balls) < 1 || max($balls) > $range) {
                throw new \UnexpectedValueException('Tirage incompatible avec les règles de '.$game->label().' le '.$draw['period']);
            }
            $count++;
        }
        if (!$count) {
            throw new \UnexpectedValueException('CSV FDJ vide');
        }
    }
}
