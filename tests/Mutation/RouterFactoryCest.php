<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\RouterFactory;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Tests\Support\MutationTester;

/**
 * The three routes of the application: a uuid, a numeric id and the plain `<presenter>/<action>`, in both directions.
 *
 * Target: app/Core/RouterFactory.php
 * Missed because: the default presenter `Web:Home` of the two id routes did nothing at all (dead configuration, removed); nobody pinned
 * what the routes DO match and build
 * Found: 2026-12-18 by `make infection`
 */
class RouterFactoryCest
{
    private const string UUID = '123e4567-e89b-12d3-a456-426614174000';

    public function aUuidIsMatchedAndBuilt(MutationTester $I) : void
    {
        $router = $this->router();

        $I->assertSame(
            [
                'presenter' => 'Admin:User:Edit',
                'action' => 'default',
                'uuid' => self::UUID,
            ],
            $this->match($router, '/admin.user.edit/default/' . self::UUID),
        );
        $I->assertSame(
            'http://localhost/admin.user.edit/default/' . self::UUID,
            $router->constructUrl(
                [
                    'presenter' => 'Admin:User:Edit',
                    'action' => 'default',
                    'uuid' => self::UUID,
                ],
                new UrlScript('http://localhost/', '/'),
            ),
        );
        // not a uuid: not this route (the id route wants digits, the plain route has no third part)
        $I->assertNull($this->match($router, '/admin.user.edit/default/not-a-uuid'));
        // the action is part of the address, `edit` as any other
        $I->assertSame(
            'http://localhost/admin.user.edit/edit/' . self::UUID,
            $router->constructUrl(
                [
                    'presenter' => 'Admin:User:Edit',
                    'action' => 'edit',
                    'uuid' => self::UUID,
                ],
                new UrlScript('http://localhost/', '/'),
            ),
        );
    }

    public function aNumericIdIsMatchedAndBuilt(MutationTester $I) : void
    {
        $router = $this->router();

        $I->assertSame(
            [
                'presenter' => 'Admin:Role:Edit',
                'action' => 'default',
                'id' => '42',
            ],
            $this->match($router, '/admin.role.edit/default/42'),
        );
        $I->assertSame(
            'http://localhost/admin.role.edit/default/42',
            $router->constructUrl(
                [
                    'presenter' => 'Admin:Role:Edit',
                    'action' => 'default',
                    'id' => '42',
                ],
                new UrlScript('http://localhost/', '/'),
            ),
        );
        $I->assertNull($this->match($router, '/admin.role.edit/default/4x2'));
    }

    public function thePlainRouteNeedsPresenterAndAction(MutationTester $I) : void
    {
        $router = $this->router();

        $I->assertSame(
            [
                'presenter' => 'Web:User:Login',
                'action' => 'default',
            ],
            $this->match($router, '/web.user.login/default'),
        );
        // the action `default` is the default of the route and stays out of the address, any other action is written
        $I->assertSame(
            'http://localhost/web.user.login/',
            $router->constructUrl(
                [
                    'presenter' => 'Web:User:Login',
                    'action' => 'default',
                ],
                new UrlScript('http://localhost/', '/'),
            ),
        );
        $I->assertSame(
            'http://localhost/web.user.login/other',
            $router->constructUrl(
                [
                    'presenter' => 'Web:User:Login',
                    'action' => 'other',
                ],
                new UrlScript('http://localhost/', '/'),
            ),
        );
        // a bare uuid or an unknown shape is nobody's address
        $I->assertNull($this->match($router, '/' . self::UUID));
    }

    public function anUnknownLocaleInTheAddressIsNobodysPage(MutationTester $I) : void
    {
        $router = $this->router();
        $paths = ['/admin.user.edit/default/' . self::UUID, '/admin.role.edit/default/42', '/web.user.login/default'];

        foreach ($paths as $path) {
            $I->assertNotNull($this->match($router, $path . '?locale=en'), $path);
            $I->assertNull($this->match($router, $path . '?locale=csx'), $path . ' took a locale that is not in the list.');
        }
    }

    private function router() : Router
    {
        return new RouterFactory(new Request(new UrlScript('http://localhost/', '/')))->create();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function match(Router $router, string $path) : ?array
    {
        $matched = $router->match(new Request(new UrlScript('http://localhost' . $path, '/')));

        if ($matched === null) {
            return null;
        }

        return array_intersect_key($matched, array_flip(['presenter', 'action', 'uuid', 'id']));
    }
}
