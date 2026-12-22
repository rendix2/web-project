<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use Codeception\Module;
use Codeception\Module\WebDriver;
use Codeception\Util\Locator;
use Facebook\WebDriver\Exception\WebDriverException;
use Facebook\WebDriver\WebDriverBy;

/**
 * The steps of a person in the browser of the E2E suite (the WebDriver module): signing in and out through the pages of the application.
 * Listed after WebDriver in the suite yml.
 */
class BrowserSteps extends Module
{
    /** seconds a page of the application may take to answer a click */
    private const int WAIT = 10;

    /**
     * The login form is filled and sent, nothing is expected of the answer.
     */
    public function sendLoginForm(string $username, string $password, bool $stayLoggedIn = false) : void
    {
        $browser = $this->browser();
        $browser->amOnPage('/web.user.login/');
        $browser->fillField('username', $username);
        $browser->fillField('password', $password);

        if ($stayLoggedIn) {
            $browser->checkOption('stayLoggedIn');
        }

        $browser->click(Locator::find('button', ['name' => 'login']));
    }

    /**
     * Signs in and waits for the message of a successful login.
     */
    public function signInInBrowser(string $username, string $password, bool $stayLoggedIn = false) : void
    {
        $this->sendLoginForm($username, $password, $stayLoggedIn);
        $this->waitForMessage('Úspěšně přihlášen');
    }

    public function signOutInBrowser() : void
    {
        // the page of the sign out (the administration has no button of its own) and its button: signing out is a POST, never a link
        $browser = $this->browser();
        $browser->amOnPage('/web.user.logout/');
        $browser->waitForElement(Locator::find('form', ['id' => 'frm-logoutForm']), 10);
        $browser->click(Locator::find('button', ['name' => 'logout']));
        $this->waitForMessage('Odhlášení bylo úspěšné');
    }

    /**
     * Waits (at most WAIT seconds, no sleep of a fixed length) until the page shows the text. `waitForText()` of the module reads the element
     * it found a moment ago: when the browser replaces the document in between (a redirect after a click) the driver answers "Node with given
     * id does not belong to the document" and the test failed by chance. Such an answer only means "not yet": the page is read again.
     */
    public function waitForMessage(string $text) : void
    {
        $driver = $this->browser()->webDriver;
        assert($driver !== null);

        $found = false;
        $deadline = microtime(true) + self::WAIT;

        while ($found === false && microtime(true) < $deadline) {
            try {
                $found = str_contains($driver->findElement(WebDriverBy::tagName('body'))->getText(), $text);
            } catch (WebDriverException) {
                // the document is being replaced: read it again
                $found = false;
            }

            if ($found === false) {
                usleep(100000);
            }
        }

        $this->assertTrue($found, 'The page does not show "' . $text . '" within ' . self::WAIT . ' seconds.');
    }

    /**
     * Waits (at most WAIT seconds) until the condition is true, e.g. until a click that sends a form through AJAX reached the database. The
     * page cannot tell it: a message of the previous answer is still on it.
     *
     * @param callable(): bool $condition
     */
    public function waitUntil(callable $condition, string $what) : void
    {
        $done = false;
        $deadline = microtime(true) + self::WAIT;

        while ($done === false && microtime(true) < $deadline) {
            try {
                $done = $condition();
            } catch (WebDriverException) {
                // an ajax answer replaced the elements the condition read ("stale element"): not yet, read them again
                $done = false;
            }

            if ($done === false) {
                usleep(100000);
            }
        }

        $this->assertTrue($done, 'Not true within ' . self::WAIT . ' seconds: ' . $what);
    }

    private function browser() : WebDriver
    {
        $browser = $this->getModule('WebDriver');
        assert($browser instanceof WebDriver);

        return $browser;
    }
}
