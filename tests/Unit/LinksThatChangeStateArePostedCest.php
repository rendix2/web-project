<?php declare(strict_types=1);

namespace Tests\Unit;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\Support\UnitTester;

/**
 * A GET changes no state (found 2026-12-22: the activation link, the confirmation of a new e-mail and the sign out did it, so a mail
 * scanner that opens every link, a prefetch or an image on another site activated an account, changed an e-mail or signed a visitor out).
 * The four presenters whose address is a link of a mail or of the navigation (`Activation`, `ConfirmEmail`, `CancelEmailChange`, `Logout`)
 * show a page with a button; the change is done in the `*FormSuccess()` handler of its form, which only a POST of the signal reaches.
 *
 * Read from the source, nothing runs: the actions of the presenter (`startup()`, `action*()`, `render*()`) never call the method that
 * changes the state, the handler of the form does, and the navigation has no link to the sign out, only a form that posts the signal of
 * the form component of the presenter.
 */
class LinksThatChangeStateArePostedCest
{
    /**
     * presenter (the folder below app/UI/Web/User) => [the method that changes the state (a call that must not be in an action),
     * the handler of the form, the components of the form]. The calls are the state changing ones of the facades and services the
     * presenter asks for.
     */
    private const array PRESENTERS = [
        'Activation' => [
            'calls' => ['activate'],
            'handler' => 'activateFormSuccess',
            'component' => 'createComponentActivateForm',
        ],
        'ConfirmEmail' => [
            'calls' => ['confirm'],
            'handler' => 'confirmFormSuccess',
            'component' => 'createComponentConfirmForm',
        ],
        'CancelEmailChange' => [
            'calls' => ['cancel'],
            'handler' => 'cancelFormSuccess',
            'component' => 'createComponentCancelForm',
        ],
        'Logout' => [
            'calls' => ['logout', 'forget'],
            'handler' => 'logoutFormSuccess',
            'component' => 'createComponentLogoutForm',
        ],
    ];

    public function noActionOfThePresenterChangesAnyState(UnitTester $I) : void
    {
        foreach (self::PRESENTERS as $name => $presenter) {
            $methods = $this->methodsOf($I, $name);
            $actions = array_filter(
                $methods,
                function (ClassMethod $method) : bool {
                    $methodName = $method->name->toString();

                    return $methodName === 'startup' || str_starts_with($methodName, 'action') || str_starts_with($methodName, 'render');
                },
            );

            $I->assertNotSame([], $actions, $name . ' has no action: the guard would check nothing.');

            foreach ($actions as $action) {
                $calls = $this->callsIn($action);
                $I->assertSame(
                    [],
                    array_values(array_intersect($calls, $presenter['calls'])),
                    $name . '::' . $action->name->toString() . '() changes a state on a GET: only the handler of the form may.',
                );
            }
        }
    }

    public function theHandlerOfTheFormChangesTheState(UnitTester $I) : void
    {
        foreach (self::PRESENTERS as $name => $presenter) {
            $methods = $this->methodsOf($I, $name);
            $I->assertArrayHasKey($presenter['handler'], $methods, $name . ' has no handler of its form.');

            $calls = $this->callsIn($methods[$presenter['handler']]);

            foreach ($presenter['calls'] as $call) {
                $I->assertContains($call, $calls, $name . '::' . $presenter['handler'] . '() does not call ' . $call . '().');
            }

            // the form of the page: a component with a submit button whose success is the handler
            $I->assertArrayHasKey($presenter['component'], $methods, $name . ' has no component of its form.');
            $componentCalls = $this->callsIn($methods[$presenter['component']]);
            $I->assertContains('addSubmit', $componentCalls, $name . ': the form has no button.');
            $I->assertStringContainsString(
                '$this->' . $presenter['handler'] . '(...)',
                (string) file_get_contents($this->presenterFile($name)),
                $name . ': the form does not call its handler.',
            );
        }
    }

    public function theNavigationSignsOutWithFormInsteadOfLink(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2) . '/app/UI';
        $found = 0;
        $links = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'latte') {
                continue;
            }

            $lines = explode("\n", (string) file_get_contents($file->getPathname()));

            foreach ($lines as $number => $line) {
                if (!str_contains($line, ':Web:User:Logout')) {
                    continue;
                }

                $found++;

                // the only place that names the presenter is the action of a POST form
                if (!str_contains($line, '<form method="post" action="{link :Web:User:Logout:default}"')) {
                    $links[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($number + 1);
                }
            }
        }

        $I->assertSame(1, $found, 'The sign out is named in exactly one place (the form of the navigation).');
        $I->assertSame([], $links, 'A link to the sign out (a GET signs the visitor out): ' . implode(', ', $links));
    }

    public function theFormOfTheNavigationPostsTheSignalOfTheFormOfThePresenter(UnitTester $I) : void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/UI/Web/@layout.latte');
        $I->assertSame(1, preg_match('~<input type="hidden" name="_do" value="([A-Za-z-]+)">~', $layout, $matches));

        // `<component>-submit` of the component createComponent<Component>() of the presenter
        $component = $matches[1] ?? '';
        $I->assertStringEndsWith('-submit', $component);
        $name = substr($component, 0, -strlen('-submit'));
        $methods = $this->methodsOf($I, 'Logout');
        $I->assertArrayHasKey('createComponent' . ucfirst($name), $methods, 'The navigation posts a signal of a form the presenter does not have.');
        $I->assertStringContainsString('name="logout"', $layout, 'The button of the form has no name: Nette would not see the form as submitted.');
    }

    private function presenterFile(string $name) : string
    {
        return dirname(__DIR__, 2) . '/app/UI/Web/User/' . $name . '/' . $name . 'Presenter.php';
    }

    /**
     * @return array<string, ClassMethod> the methods of the presenter by name
     */
    private function methodsOf(UnitTester $I, string $name) : array
    {
        $statements = new ParserFactory()->createForHostVersion()->parse((string) file_get_contents($this->presenterFile($name))) ?? [];
        $class = new NodeFinder()->findFirstInstanceOf($statements, Class_::class);
        $I->assertInstanceOf(Class_::class, $class, $name . ' has no class.');

        $methods = [];

        foreach ($class->getMethods() as $method) {
            $methods[$method->name->toString()] = $method;
        }

        return $methods;
    }

    /**
     * @return list<string> the names of the methods the method calls
     */
    private function callsIn(ClassMethod $method) : array
    {
        $names = [];

        foreach (new NodeFinder()->findInstanceOf($method->stmts ?? [], MethodCall::class) as $call) {
            if ($call->name instanceof Identifier) {
                $names[] = $call->name->toString();
            }
        }

        return $names;
    }
}
