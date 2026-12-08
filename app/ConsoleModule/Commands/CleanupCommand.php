<?php declare(strict_types=1);

namespace App\ConsoleModule\Commands;

use App\Model\Facade\CleanupFacade;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:cleanup',
    description: 'Delete expired records (bin/scheduler.sh runs it once a day)',
)]
class CleanupCommand extends Command
{
    public function __construct(
        private readonly CleanupFacade $cleanupFacade,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        foreach ($this->cleanupFacade->cleanUp() as $what => $count) {
            $output->writeln($what . ': ' . $count);
        }

        return Command::SUCCESS;
    }
}
