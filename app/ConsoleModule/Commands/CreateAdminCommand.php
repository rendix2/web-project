<?php declare(strict_types=1);

namespace App\ConsoleModule\Commands;

use App\Model\Facade\AdministratorCreateFacade;
use Nette\Utils\Strings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Create an administrator (asks for the password)',
)]
class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly AdministratorCreateFacade $administrators,
    )
    {
        parent::__construct();
    }

    protected function configure() : void
    {
        $this->addArgument('username', InputArgument::REQUIRED)
            ->addArgument('email', InputArgument::REQUIRED)
            ->addArgument('name', InputArgument::REQUIRED)
            ->addArgument('surname', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $console = new SymfonyStyle($input, $output);
        $username = $this->argument($input, 'username');

        $password = $console->askHidden('Password');
        $again = $console->askHidden('Password again');

        if (!is_string($password) || $password !== $again) {
            $console->error('The passwords differ or are empty.');

            return Command::FAILURE;
        }

        $errors = $this->administrators
            ->create(
                $username,
                $this->argument($input, 'email'),
                $this->argument($input, 'name'),
                $this->argument($input, 'surname'),
                $password,
            );

        if ($errors !== []) {
            $console->error($errors);

            return Command::FAILURE;
        }

        $console->success('The administrator ' . $username . ' was created.');

        return Command::SUCCESS;
    }

    private function argument(InputInterface $input, string $name) : string
    {
        $value = $input->getArgument($name);

        return is_string($value) ? Strings::trim($value) : '';
    }
}
