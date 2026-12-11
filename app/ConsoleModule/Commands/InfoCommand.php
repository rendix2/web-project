<?php declare(strict_types=1);

namespace App\ConsoleModule\Commands;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `bin/console app:info`: the PHP and the database the application runs on (instead of a public info.php). The values are those
 * of the console: the OPcache statistics of Apache are another process and cannot be read from here. Environment variables are
 * never printed, they hold secrets.
 *
 * @package App\ConsoleModule\Commands
 */
#[AsCommand(name: 'app:info', description: 'PHP, extensions, limits and database version')]
class InfoCommand extends Command
{
    private const array Settings = [
        'memory_limit',
        'max_execution_time',
        'post_max_size',
        'upload_max_filesize',
        'max_file_uploads',
        'date.timezone',
        'display_errors',
        'expose_php',
        'opcache.enable',
        'opcache.enable_cli',
        'opcache.jit',
        'opcache.jit_buffer_size',
        'opcache.memory_consumption',
        'opcache.validate_timestamps',
    ];

    public function __construct(
        private readonly Connection $connection,
    )
    {
        parent::__construct();
    }

    protected function configure() : void
    {
        $this->addOption('phpinfo', null, InputOption::VALUE_NONE, 'Add phpinfo() without the environment and the request variables');
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $table = new Table($output);
        $table->setHeaders(['What', 'Value']);
        $table->addRow(['PHP', PHP_VERSION . ' (' . PHP_SAPI . ')']);
        $table->addRow(['system', php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('m')]);
        $table->addRow(['php.ini', (string) php_ini_loaded_file()]);
        $table->addRow(['production image', is_file('/.docker-production-build') ? 'yes' : 'no']);
        $table->addRow(['database', $this->databaseVersion()]);

        foreach (self::Settings as $setting) {
            $value = ini_get($setting);
            $table->addRow([$setting, $value === false ? '(unknown)' : $value]);
        }

        $table->render();

        $extensions = get_loaded_extensions();
        natcasesort($extensions);
        $output->writeln('Extensions: ' . implode(', ', $extensions));

        if ($input->getOption('phpinfo') === true) {
            ob_start();
            phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
            $output->write(ob_get_clean(), false, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    private function databaseVersion() : string
    {
        try {
            return $this->connection->getServerVersion();
        } catch (DbalException) {
            return 'not reachable';
        }
    }
}
