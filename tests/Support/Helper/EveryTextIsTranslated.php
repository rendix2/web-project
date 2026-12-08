<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use Codeception\Module;
use Codeception\TestInterface;
use Contributte\Codeception\Module\NetteDIModule;
use PHPUnit\Framework\Assert;
use Tests\Support\Translation\MissingTranslationLogger;

/**
 * Fails every test during which the translator did not find a text: a key without translation, or a translated text that was
 * translated again (2026-12-08: "Heslo", "Nový e-mail" in the Tracy panel).
 */
class EveryTextIsTranslated extends Module
{
    private ?MissingTranslationLogger $logger = null;

    public function _before(TestInterface $test) : void
    {
        $di = $this->getModule(NetteDIModule::class);
        assert($di instanceof NetteDIModule);

        // kept from here: NetteDIModule throws the container of the test away before our _after()
        $logger = $di->grabService(MissingTranslationLogger::class);
        assert($logger instanceof MissingTranslationLogger);

        $this->logger = $logger;
    }

    public function _after(TestInterface $test) : void
    {
        $missing = $this->logger?->missing() ?? [];
        $this->logger = null;

        Assert::assertSame([], $missing, "Texts without translation:\n" . implode("\n", $missing));
    }
}
