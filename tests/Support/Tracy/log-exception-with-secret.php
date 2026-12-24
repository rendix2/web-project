<?php declare(strict_types=1);

// Boots the application as an entry point does (NETTE_DEBUG of the caller decides the mode, APP_TEST_DB=1 of the caller the database,
// though none is asked), lets a call with a secret argument fail and has Tracy write its report into REPORT_DIR. Prints the secret.
// Run by tests/Regression/Mail/TokenOfFailedMailStaysOutOfTheLogCest: the mode of Tracy is set once per process.

use App\Bootstrap;
use Nette\Utils\Random;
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

$send = function (string $body) : void {
    throw new RuntimeException('The mail server is down.', strlen($body));
};
// made at run time and never written in this file: the report shows the source around every call
$secret = Random::generate(64, '0-9a-f');

try {
    $send('https://example.com/reset?forgetKey=' . $secret);
} catch (RuntimeException $exception) {
    Debugger::log($exception, ILogger::EXCEPTION);
}

echo $secret;
