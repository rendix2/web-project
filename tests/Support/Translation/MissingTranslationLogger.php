<?php declare(strict_types=1);

namespace Tests\Support\Translation;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The translator of the test container reports here every key it did not find (config/codeception/common.neon). A "key" that is
 * a sentence is a text translated twice.
 */
class MissingTranslationLogger extends AbstractLogger
{
    /** @var array<string, true> */
    private array $missing;

    public function __construct()
    {
        $this->missing = [];
    }

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, Stringable|string $message, array $context = []) : void
    {
        $id = $context['id'] ?? null;
        $domain = $context['domain'] ?? null;

        if (is_string($id) && is_string($domain)) {
            $this->missing[$domain . ': ' . $id] = true;
        }
    }

    /**
     * @return list<string>
     */
    public function missing() : array
    {
        return array_keys($this->missing);
    }
}
