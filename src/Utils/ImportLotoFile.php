<?php

namespace App\Utils;

use App\Enum\Country;
use App\Enum\Game;
use App\Repository\DrawRepository;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;

class ImportLotoFile
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly DrawRepository $drawRepository,
        private readonly CsvReader $csvReader,
        private readonly FdjRowMapper $fdjRowMapper,
        private readonly WorldRowMapper $worldRowMapper,
    )
    {
    }

    /**
     * The folder tells the country, anything but a known foreign one being France, and the file name the game.
     *
     * @return array{read: int, inserted: int}
     */
    public function importLotoFile(OutputInterface $output, string $file, bool $prefilter = false): array
    {
        $country = Country::tryFrom(basename(dirname($file))) ?? Country::France;
        $draws = $country === Country::France ? $this->fdjDraws($file) : $this->foreignDraws($file, $country);

        $insert = function (array $rows) use ($prefilter, $country): int {
            if ($prefilter && $country === Country::France) {
                $rows = $this->drawRepository->withoutKnownFrenchDraws($rows);
            }

            return $this->drawRepository->insertMissing($rows);
        };
        $progressBar = new ProgressBar($output);
        $result = ['read' => 0, 'inserted' => 0];
        $batch = [];
        try {
            foreach ($draws as $draw) {
                $batch[] = $draw;
                $result['read']++;
                if (count($batch) === self::BATCH_SIZE) {
                    $result['inserted'] += $insert($batch);
                    $progressBar->advance(count($batch));
                    $batch = [];
                }
            }
            $result['inserted'] += $insert($batch);
        } finally {
            // Even when the file fails halfway, its first draws are stored.
            if ($result['inserted'] > 0) {
                $this->drawRepository->clearStatistics();
            }
        }
        $progressBar->advance(count($batch));
        $progressBar->finish();

        return $result;
    }

    /**
     * The game is the part of the file name before the first "_".
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function fdjDraws(string $file): \Generator
    {
        $name = explode('_', basename($file, '.csv'))[0];
        $game = Game::tryFrom($name)
            ?? throw new \InvalidArgumentException(sprintf('Unknown game "%s" for file "%s"', $name, $file));

        foreach ($this->csvReader->read($file) as $row) {
            yield $this->fdjRowMapper->map($row, $game->value);
        }
    }

    /**
     * The game is the file name without its final year or month. Distinct draws can share their date and time:
     * they follow each other in the file, and are told apart by their rank.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function foreignDraws(string $file, Country $country): \Generator
    {
        $game = preg_replace('/_\d{4}(\d{2})?$/', '', basename($file, '.csv'));

        $period = null;
        $ranks = [];
        foreach ($this->csvReader->read($file) as $row) {
            $draw = $this->worldRowMapper->map($row, $game, $country->value);
            if ($draw['period'] !== $period) {
                $period = $draw['period'];
                $ranks = [];
            }
            $rank = $ranks[$draw['slot']] = ($ranks[$draw['slot']] ?? 0) + 1;
            if ($rank > 1) {
                $draw['slot'] = trim($draw['slot'].' #'.$rank);
            }

            yield $draw;
        }
    }
}
