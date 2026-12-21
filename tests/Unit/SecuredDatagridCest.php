<?php declare(strict_types=1);

namespace Tests\Unit;

use App\UI\Grid\SecuredDatagrid;
use Nette\Application\BadRequestException;
use Nette\Application\UI\Presenter;
use Tests\Support\UnitTester;

/**
 * The signals of the datagrid without a database (an array as the data source): what is refused before a handler runs. The
 * checks against the rows of a Doctrine data source are in Functional/GridSignalIdsCest and Functional/GridRowPermissionsCest.
 */
class SecuredDatagridCest
{
    private SecuredDatagrid $grid;

    /** @var list<mixed> */
    private array $called;

    public function _before() : void
    {
        $this->called = [];
        $this->grid = new SecuredDatagrid();
        // no session of the presenter is needed
        $this->grid->setRememberState(false);

        $presenter = new class extends Presenter {
        };
        $presenter->addComponent($this->grid, 'grid');

        $this->grid->setDataSource([['id' => 1]]);
        $this->grid
            ->addActionCallback(
                'run',
                'Run',
                function (mixed $id) : void {
                    $this->called[] = $id;
                },
            );
        $this->grid->addAction('link', 'Link', 'this');
    }

    public function anUnconditionedActionRuns(UnitTester $I) : void
    {
        $this->grid->handleActionCallback('run', '1');

        $I->assertSame(['1'], $this->called);
    }

    public function anUnknownActionIsNotFound(UnitTester $I) : void
    {
        $keys = ['nothing', null, 1, ['run']];

        foreach ($keys as $key) {
            $I->assertSame(404, $this->codeOf(fn () => $this->grid->handleActionCallback($key, '1')));
        }

        $I->assertSame([], $this->called);
    }

    public function aLinkActionIsNotFound(UnitTester $I) : void
    {
        $I->assertSame(404, $this->codeOf(fn () => $this->grid->handleActionCallback('link', '1')));
    }

    public function anIdThatIsNoScalarIsNotFound(UnitTester $I) : void
    {
        $ids = [null, ['1']];

        foreach ($ids as $id) {
            $I->assertSame(404, $this->codeOf(fn () => $this->grid->handleActionCallback('run', $id)));
        }

        $I->assertSame([], $this->called);
    }

    public function aMissingInlineEditIsNotFound(UnitTester $I) : void
    {
        $I->assertSame(404, $this->codeOf(fn () => $this->grid->handleInlineEdit('1')));
    }

    public function aRowThatCannotBeLoadedForTheConditionIsNotFound(UnitTester $I) : void
    {
        $this->grid->allowRowsAction('run', static fn () : bool => true);

        $I->assertSame(404, $this->codeOf(fn () => $this->grid->handleActionCallback('run', '1')));
        $I->assertSame([], $this->called);
    }

    /**
     * @param callable() : void $signal
     */
    private function codeOf(callable $signal) : int
    {
        try {
            $signal();
        } catch (BadRequestException $exception) {
            return $exception->getHttpCode();
        }

        return 200;
    }
}
