<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\Support\UnitTester;

/**
 * From alfred (EveryPresenterActionHasASmokeTestCest): every action and every signal of every presenter is opened by the smoke test
 * of the pages (`Functional/WebPagesSmokeCest::PAGES`, which asks every page as a visitor, a user and an administrator).
 *
 * A new page, an `actionX()` / `renderX()` or a `handleX()` signal without a line there goes unnoticed when it answers 500 or lets
 * a visitor in. What counts: `actionDefault()` / `renderDefault()` or a `default.latte` of `UI/Web/User/Login` -> `/web.user.login/`;
 * `actionAddX()` -> `/web.x.y/add-x`; `handleSignOut()` -> `/web.user.devices/?do=signOut`. The home page is the address `/`.
 *
 * EXEMPT is a list that only shrinks: each entry says why the smoke test cannot open the action, an entry of an action that is gone
 * fails.
 *
 * @package Tests\Unit
 */
class EveryPresenterActionHasASmokeTestCest
{
    private const string SmokeTest = '/tests/Functional/WebPagesSmokeCest.php';

    /**
     * "route/action" => why
     */
    private const array EXEMPT = [
        'error.error4xx/default' => 'shown for every unknown address and refusal: WebPagesSmokeCest asks for /there-is-no-such-page/',
        'error.error5xx/default' => 'shown by the application for an exception, there is no address that opens it (Error5xxPresenterCest)',
    ];

    public function everyActionAndSignalOfEveryPresenterIsOpenedBySmoke(UnitTester $I) : void
    {
        $smoke = FileSystem::read(dirname(__DIR__, 2) . self::SmokeTest);
        $actions = $this->actions();
        $missing = [];

        foreach ($actions as $key => $pattern) {
            if (!isset(self::EXEMPT[$key]) && preg_match($pattern, $smoke) !== 1) {
                $missing[] = $key;
            }
        }

        $I->assertGreaterThan(15, count($actions), 'Too few actions found: the paths of the presenters changed.');
        $I->assertSame([], $missing, 'The page smoke test opens none of: ' . implode(', ', $missing));
    }

    public function theExemptionsAreStillNeeded(UnitTester $I) : void
    {
        $actions = $this->actions();

        foreach (array_keys(self::EXEMPT) as $key) {
            $I->assertArrayHasKey($key, $actions, $key . ' is exempt but no such action exists any more: delete the entry.');
        }
    }

    /**
     * @return array<string, non-empty-string> "route/action" (or "route/?do=signal") => the pattern of the text that opens it
     */
    private function actions() : array
    {
        $actions = [];

        foreach (Finder::findFiles('*Presenter.php')->from(dirname(__DIR__, 2) . '/app/UI') as $file) {
            $route = $this->route($file->getPath());
            $source = FileSystem::read($file->getPathname());
            $names = [];

            if (preg_match_all('~function (?:action|render)([A-Z]\w*)\s*\(~', $source, $matches) > 0) {
                $names = $matches[1];
            }

            // a presenter with a template `default.latte` (or nothing else) is opened on its default action
            if ($names === [] || is_file($file->getPath() . '/default.latte')) {
                $names[] = 'Default';
            }

            foreach (array_unique($names) as $name) {
                $actions[$route . '/' . $this->kebab($name)] = $this->actionPattern($route, $this->kebab($name));
            }

            if (preg_match_all('~function handle([A-Z]\w*)\s*\(~', $source, $signals) > 0) {
                foreach ($signals[1] as $signal) {
                    $actions[$route . '/?do=' . lcfirst($signal)] = '~/' . preg_quote($route, '~') . '/[^\'"\s]*do=' . preg_quote(
                        lcfirst($signal),
                        '~'
                    ) . '\b~';
                }
            }
        }

        return $actions;
    }

    /**
     * @return non-empty-string
     */
    private function actionPattern(string $route, string $action) : string
    {
        if ($route === 'web.home' && $action === 'default') {
            // the home page is the address `/`
            return '~\'/(?:\?[^\']*)?\' =>~';
        }

        $quoted = preg_quote($route, '~');

        return $action === 'default'
            ? '~/' . $quoted . '[/\'"?]~'
            : '~/' . $quoted . '/' . preg_quote($action, '~') . '[/\'"?]~';
    }

    /**
     * UI/Web/User/ForgetPassword/Change -> web.user.forget-password.change
     */
    private function route(string $directory) : string
    {
        $relative = substr($directory, strlen(dirname(__DIR__, 2) . '/app/UI/'));

        return implode('.', array_map($this->kebab(...), explode('/', $relative)));
    }

    private function kebab(string $name) : string
    {
        return strtolower(preg_replace('~(?<!^)[A-Z]~', '-$0', $name));
    }
}
