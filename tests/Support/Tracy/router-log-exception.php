<?php declare(strict_types=1);

// The router of a `php -S` server (a web request, not the console): boots the application as an entry point does (APP_TEST_DB=1 and
// NETTE_DEBUG of the caller), but makes NO container, lets Tracy log an exception into REPORT_DIR and answers with the list of the
// names Tracy hides.
// Run by tests/Regression/Mail/SecretOfUrlStaysOutOfTheLogCest.

use App\Bootstrap;
use Nette\Utils\Json;
use Tracy\Debugger;
use Tracy\ILogger;
use Tracy\Logger;

require __DIR__ . '/../../../vendor/autoload.php';

new Bootstrap()->boot('console');

$directory = getenv('REPORT_DIR');
assert(is_string($directory) && $directory !== '');
$logger = Debugger::getLogger();
assert($logger instanceof Logger);
Debugger::$logDirectory = $directory;
$logger->directory = $directory;

Debugger::log(new RuntimeException('Failed before the container.'), ILogger::EXCEPTION);

echo Json::encode(Debugger::getBlueScreen()->keysToHide);
