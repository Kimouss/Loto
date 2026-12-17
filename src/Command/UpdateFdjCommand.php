<?php

namespace App\Command;

use App\Enum\Game;
use App\Manager\ForecastManager;
use App\Utils\FdjArchive;
use App\Utils\ImportLotoFile;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'app:fdj:update', description: 'Télécharge les derniers CSV FDJ, ajoute les tirages absents et actualise les grilles')]
final class UpdateFdjCommand extends Command
{
    public function __construct(
        private readonly FdjArchive $archive,
        private readonly ImportLotoFile $importer,
        private readonly Connection $connection,
        private readonly ForecastManager $forecasts,
        #[Autowire('%kernel.project_dir%/archive/fdj_latest')]
        private readonly string $directory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('game', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Jeu à actualiser, par exemple loto ou euromillions')
            ->addOption('download-only', null, InputOption::VALUE_NONE, 'Télécharger et vérifier les fichiers sans modifier la base');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $games = [];
        foreach ($input->getOption('game') as $name) {
            if (!$game = Game::tryFrom($name)) {
                $io->error('Jeu inconnu. Choisir parmi '.implode(', ', array_column(Game::cases(), 'value')));

                return Command::INVALID;
            }
            $games[$name] = $game;
        }
        $files = new Filesystem();
        $files->mkdir($this->directory);
        $lock = fopen($this->directory.'/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $io->error('Une mise à jour est déjà en cours.');

            return Command::FAILURE;
        }
        $work = $this->directory.'/.tmp-'.bin2hex(random_bytes(6));
        $pending = $this->directory.'/.recompute';
        try {
            $files->mkdir($work);
            $sources = $this->archive->latest(array_values($games) ?: Game::cases());
            $paths = [];
            foreach ($sources as $game => $source) {
                $io->writeln('Téléchargement de '.$source['name']);
                $path = $work.'/'.$source['name'].'.csv';
                $this->archive->download($source['url'], $path, Game::from($game));
                $paths[] = $path;
            }

            $downloadOnly = $input->getOption('download-only');
            if (!$downloadOnly) {
                $this->connection->transactional(function () use ($paths, $io, $pending, $files): void {
                    foreach ($paths as $path) {
                        $result = $this->importer->importLotoFile(new NullOutput(), $path, prefilter: true);
                        $io->writeln(sprintf('%s · %d lus, %d ajoutés', basename($path), $result['read'], $result['inserted']));
                        if ($result['inserted']) {
                            $files->touch($pending);
                        }
                    }
                });
            }
            foreach ($paths as $path) {
                $files->rename($path, $this->directory.'/'.basename($path), true);
            }
            if (!$downloadOnly && is_file($pending)) {
                $io->section('Recalcul des grilles');
                $this->forecasts->computeAll(static fn (string $message) => $io->writeln($message));
                $files->remove($pending);
            }
            $io->success(sprintf('%d fichiers vérifiés dans archive/fdj_latest%s', count($paths), $downloadOnly ? ' · base inchangée' : ''));

            return Command::SUCCESS;
        } finally {
            $files->remove($work);
            fclose($lock);
        }
    }
}
