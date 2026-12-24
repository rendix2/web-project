<?php declare(strict_types=1);

// `make infection`: gives every <testcase> of the junit.xml of the coverage run the time of its WHOLE test class.
//
// Infection allows a mutant `5 s + 5 x (time of the tests that cover the mutated line)`, and it reads the time of a test class from
// the FIRST <testcase> of that class only (JUnitTestFileDataProvider: `//testcase[@class="..."][1]`). The Codeception adapter runs
// whole test FILES per mutant, so the first test (0.01 s) is no estimate of the file (8 s): a mutant that no test notices ran out of
// time and was reported as "timed out" (what looked like 187 of 593 mutants) instead of "escaped".
//
// The second fix is in the coverage XML next to it (coverage-xml/): Codeception names a test `Class:method`, Infection looks for
// `Class::method` when it adds the times of the covering tests (TestTotalTimeCalculator skips a name without `::`), so the time
// of every mutant was 0 and the limit always 5 s. The names get the second colon.
//
// Usage: php bin/infection-junit.php temp/infection/coverage/junit.xml

if (!isset($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php bin/infection-junit.php <junit.xml>\n");
    exit(1);
}

// A report that cannot be read must stop `make infection`: DOMDocument only warns and save() would leave an EMPTY document behind.
libxml_use_internal_errors(true);
$document = new DOMDocument();

if (!$document->load($argv[1])) {
    $error = libxml_get_last_error();
    $where = $error === false ? 'unknown error' : 'line ' . $error->line . ': ' . trim($error->message);
    fwrite(STDERR, 'The report ' . $argv[1] . ' is not valid XML (' . $where . ').' . "\n");
    fwrite(STDERR, "Look for a data provider whose example puts raw bytes into the name of the test.\n");
    exit(1);
}

$cases = (new DOMXPath($document))->query('//testcase');

if ($cases === false || $cases->length === 0) {
    fwrite(STDERR, 'No testcase in the report ' . $argv[1] . '.' . "\n");
    exit(1);
}

$totals = [];

foreach ($cases as $case) {
    if ($case instanceof DOMElement) {
        $class = $case->getAttribute('class');
        $totals[$class] = ($totals[$class] ?? 0.0) + (float) $case->getAttribute('time');
    }
}

foreach ($cases as $case) {
    if ($case instanceof DOMElement) {
        $case->setAttribute('time', (string) $totals[$case->getAttribute('class')]);
    }
}

$document->save($argv[1]);

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname($argv[1]) . '/coverage-xml', FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if ($file instanceof SplFileInfo && $file->getExtension() === 'xml') {
        $xml = (string) file_get_contents($file->getPathname());
        $fixed = (string) preg_replace('~(<covered by="[^":]+):([^:"])~', '$1::$2', $xml);

        if ($fixed !== $xml) {
            file_put_contents($file->getPathname(), $fixed);
        }
    }
}
