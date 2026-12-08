<?php declare(strict_types=1);

// Run once by `composer create-project` (composer.json, post-create-project-cmd). The template does not commit its lock files,
// a project made from it has to: production then installs the versions that were tested.

$root = $argv[1] ?? dirname(__DIR__);
$file = $root . '/.gitignore';
$content = file_get_contents($file);

if ($content === false) {
    fwrite(STDERR, $file . ' cannot be read, remove composer.lock and package-lock.json from it by hand.' . PHP_EOL);

    exit(1);
}

$content = (string) preg_replace('~^(# lock files are never committed.*|composer\.lock|package-lock\.json)\R~m', '', $content);
file_put_contents($file, $content);

echo 'composer.lock and package-lock.json are not ignored any more: commit them in the new project.' . PHP_EOL;
