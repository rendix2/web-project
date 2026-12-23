<?php declare(strict_types=1);

namespace Tests\Support\Logger;

use Stringable;
use Throwable;
use Tracy\ILogger;

/**
 * A Tracy logger that keeps what it was given (level and message), so a test can say what was logged and at which level.
 */
class CollectingLogger implements ILogger
{
    /** @var list<string> */
    private array $logged;

    public function __construct()
    {
        $this->logged = [];
    }

    public function log(mixed $value, string $level = self::INFO) : void
    {
        $text = '';

        if ($value instanceof Throwable) {
            $text = $value->getMessage();
        } elseif (is_string($value) || $value instanceof Stringable) {
            $text = (string) $value;
        }

        $this->logged[] = $level . ': ' . $text;
    }

    /**
     * @return list<string>
     */
    public function logged() : array
    {
        return $this->logged;
    }
}
