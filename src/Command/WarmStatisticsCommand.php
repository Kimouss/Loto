<?php

namespace App\Command;

use App\Manager\ForecastManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:statistics:warm',
    description: 'Compute the worldwide statistics and the forecasts, too slow for a visit',
)]
class WarmStatisticsCommand extends Command
{
    public function __construct(
        private readonly ForecastManager $forecastManager,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->forecastManager->computeAll(static fn (string $message) => $output->writeln($message));

        return Command::SUCCESS;
    }
}
