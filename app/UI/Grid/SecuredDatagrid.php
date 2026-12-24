<?php declare(strict_types=1);

namespace App\UI\Grid;

use App\Model\Enum\FlashType;
use App\Model\Enum\GridRowVerdict;
use App\Model\Rule\GridRowAccessRule;
use App\Model\Rule\RowIdRule;
use Contributte\Datagrid\Column\ActionCallback;
use Contributte\Datagrid\Datagrid;
use Contributte\Datagrid\DataSource\DoctrineDataSource;
use Contributte\Datagrid\InlineEdit\InlineEdit;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form as NetteForm;
use Nette\Http\IResponse;
use stdClass;

/**
 * A datagrid whose row conditions (`allowRowsAction()`, `allowRowsInlineEdit()`) are enforced on the server. Every grid of the
 * project is one (`new SecuredDatagrid()`, never the plain Datagrid: tests/Unit/GridsAreSecuredCest).
 *
 * The datagrid asks those conditions only when it DRAWS a row (to hide the link or the button). The signals that do the work -
 * `handleActionCallback()`, `handleInlineEdit()` and the submit of the inline edit - never ask them again, so anybody could send
 * the request by hand (an admin deleting himself, which the grid hides). Here the very same condition is asked for the row of the
 * request first; a row the grid shows but the condition does not allow is a 403 and no handler runs.
 *
 * The id of the request is checked against the type of the primary key first: a malformed one (`abc`, `1.5`, empty, beyond
 * the integer range, an invalid uuid) can be no row, it is a 404 - it never reaches Doctrine / PostgreSQL
 * (`invalid input syntax for type bigint`, ValueNotConvertible), which answered 500.
 *
 * Then the row has to be one of the grid's OWN rows: the query of the data source may restrict the rows, but a signal names any
 * id of the table. An id the grid would not show is a 404 - the same answer as for an id of no row, so a foreign row cannot be
 * told from a missing one (a 403 would say "it exists").
 *
 * Taken over from alfred (Chatbot\App\WebModule\Grids\SecuredDatagrid); web-project is the template of alfred and family-tree.
 */
class SecuredDatagrid extends Datagrid
{
    /**
     * The filter of the address (`grid-filter[username]=x`) holds a value per filter. Every filter of the grids is a text or a select,
     * so an ARRAY as a value (`grid-filter[username][]=x`) is forged: the data source splits the text by spaces and failed with a
     * TypeError (a 500, Regression/Grid/ArrayFilterValueIsIgnoredCest). Such a value is dropped, the grid shows the other rows.
     *
     * @param array<string, mixed> $params
     */
    public function loadState(array $params) : void
    {
        $filter = $params['filter'] ?? null;

        if (is_array($filter)) {
            $params['filter'] = array_filter($filter, static fn (mixed $value) : bool => !is_array($value));
        }

        parent::loadState($params);
    }

    /**
     * A Doctrine query gets the data source whose every sort ends with the primary key (Regression/Grid/RowsWithEqualValuesKeepTheirOrderCest).
     */
    public function setDataSource(mixed $source) : static
    {
        // the datagrid refuses setPrimaryKey() once a data source is set, so the key is known here
        $dataSource = $source instanceof QueryBuilder ? new TieBreakingDoctrineDataSource($source, $this->getPrimaryKey()) : $source;

        parent::setDataSource($dataSource);

        return $this;
    }

    /**
     * The datagrid drops an inline edit / add that is not valid without a word: the row only closes. The user is told why.
     */
    public function filterSucceeded(NetteForm $form) : void
    {
        $containers = ['inline_edit', 'inline_add'];

        foreach ($containers as $name) {
            $row = $form->getComponent($name, false);
            $submit = $row instanceof Container ? $row->getComponent('submit', false) : null;

            // only the save button of a row: a cancel or a filter has nothing to say
            if ($row instanceof Container && $submit instanceof SubmitButton && $submit->isSubmittedBy()) {
                $this->refuseRowWithFormErrors($form, $submit);
                $this->flashRefusedRow($row);
            }
        }

        parent::filterSucceeded($form);
    }

    public function addInlineEdit(?string $primaryWhereColumn = null) : InlineEdit
    {
        $inlineEdit = parent::addInlineEdit($primaryWhereColumn);

        // the first handler of the submit: it runs before the ones the grids add
        $inlineEdit->onSubmit[] = function (mixed $id) : void {
            $this->assertRowAllowed('inline_edit', null, $id);
        };

        return $inlineEdit;
    }

    public function handleInlineEdit(mixed $id) : void
    {
        // a grid without the inline edit has no such signal
        if ($this->inlineEdit === null) {
            $this->getPresenter()->error('Not Found', IResponse::S404_NotFound);
        }

        $this->assertRowAllowed('inline_edit', null, $id);

        parent::handleInlineEdit($id);
    }

    public function handleActionCallback(mixed $__key, mixed $__id) : void
    {
        // an unknown action, or one that is no callback (a link like "edit"), made the datagrid throw DatagridException (a 500)
        if (!is_string($__key) || !isset($this->actions[$__key]) || !$this->actions[$__key] instanceof ActionCallback) {
            $this->getPresenter()->error('Not Found', IResponse::S404_NotFound);
        }

        $this->assertRowAllowed('action', $__key, $__id);

        parent::handleActionCallback($__key, $__id);
    }

    /**
     * The datagrid passes the id and the column of the submitted inline edit straight from the request (inline_edit[_id],
     * inline_edit[_primary_where_column]) into DQL: a forged column was a 500, and so was a forged id of a row that is NOT saved
     * (invalid or cancelled, so no `onSubmit` checks it) - a word for a number, or no id at all (a TypeError, hence `mixed`). Only the
     * configured column and an id that fits it are used (Regression/Grid/MalformedIdOfAnInvalidQuickEditIsNotFoundCest).
     */
    public function redrawItem(mixed $id, mixed $primaryWhereColumn = null) : void
    {
        if ((!is_string($id) && !is_int($id)) || !$this->isValidRowId((string) $id)) {
            $this->getPresenter()->error('Not Found', IResponse::S404_NotFound);
        }

        parent::redrawItem($id, $this->inlineEdit?->getPrimaryWhereColumn());
    }

    /**
     * The datagrid asks only the fields of the row for errors: with an error on the FORM (`$form->addError()` of a validation across
     * fields) it SAVED the row and nobody saw the error. Handed to the save button of the row, the row is refused and the error shown.
     */
    private function refuseRowWithFormErrors(NetteForm $form, SubmitButton $submit) : void
    {
        foreach ($form->getOwnErrors() as $error) {
            $submit->addError($error, false);
        }
    }

    /**
     * One flash with every error of the submitted row, each after the header of its column (the fields of a row have no labels). A column
     * may hold several fields in a container of its own (`inline_edit[town][name]`): the header is the one of the top level key.
     */
    private function flashRefusedRow(Container $row) : void
    {
        $messages = [];

        foreach ($row->getComponents() as $field => $component) {
            $column = $this->columns[$field] ?? null;
            $header = $column === null ? null : $column->getName();
            $errors = [];

            // a container answers with the errors of all its fields, however deep
            if ($component instanceof BaseControl || $component instanceof Container) {
                $errors = $component->getErrors();
            }

            foreach ($errors as $error) {
                $text = (string) $error;

                if (is_string($header)) {
                    $text = $this->getTranslator()->translate($header) . ': ' . $text;
                }

                $messages[] = $text;
            }
        }

        if ($messages === []) {
            return;
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Danger;
        $flash->message = implode(' ', $messages);

        $this->getPresenter()->flashMessage($flash);
        $this->getPresenter()->redrawControl('flashes');
    }

    private function assertRowAllowed(string $name, ?string $key, mixed $id) : void
    {
        $text = is_scalar($id) ? (string) $id : '';
        $condition = $this->getRowCondition($name, $key);

        $verdict = new GridRowAccessRule()->verdict(
            is_scalar($id) && $this->isValidRowId($text),
            fn () : bool => $this->isRowInDataSource($text),
            is_callable($condition) ? $condition : null,
            fn () : ?object => $this->findRow($text),
        );

        if ($verdict === GridRowVerdict::NotFound) {
            $this->getPresenter()->error('Not Found', IResponse::S404_NotFound);
        }

        if ($verdict === GridRowVerdict::Forbidden) {
            $this->getPresenter()->error('Forbidden', IResponse::S403_Forbidden);
        }
    }

    /**
     * Whether the id of the request fits the type of the primary key of the grid's entity (only a Doctrine data source is checked).
     */
    private function isValidRowId(string $id) : bool
    {
        $entity = $this->findEntity();

        if ($entity === null) {
            return true;
        }

        [$entityManager, $entityClass] = $entity;
        $type = $entityManager->getClassMetadata($entityClass)->getTypeOfField($this->getPrimaryKey());

        return new RowIdRule()->isValid($type, $id);
    }

    /**
     * Whether the grid's own query (with all its restrictions) has the row: the datagrid's own COUNT over a copy of its data source
     * narrowed to the row (nothing is hydrated, no DQL is written here). Only a Doctrine data source is checked.
     */
    private function isRowInDataSource(string $id) : bool
    {
        $source = $this->getDataSource();

        if (!$source instanceof DoctrineDataSource) {
            return true;
        }

        $copy = new DoctrineDataSource(clone $source->getDataSource(), $this->getPrimaryKey());
        $copy->filterOne([$this->getPrimaryKey() => $id]);

        return $copy->getCount() > 0;
    }

    private function findRow(string $id) : ?object
    {
        $entity = $this->findEntity();

        if ($entity === null) {
            return null;
        }

        [$entityManager, $entityClass] = $entity;

        // NOT the grid's own query: it may join and filter associations, and the entities it hydrates would stay in the identity
        // map with partial collections for the handler that runs next. The plain entity is what the handlers load themselves.
        return $entityManager->getRepository($entityClass)->findOneBy([$this->getPrimaryKey() => $id]);
    }

    /**
     * The entity manager and the root entity of the grid's Doctrine data source.
     *
     * @return array{0: EntityManagerInterface, 1: class-string}|null
     */
    private function findEntity() : ?array
    {
        $source = $this->getDataSource();

        if (!$source instanceof DoctrineDataSource) {
            return null;
        }

        $queryBuilder = $source->getDataSource();
        $entityClass = $queryBuilder->getRootEntities()[0] ?? null;

        if ($entityClass === null) {
            return null;
        }

        return [$queryBuilder->getEntityManager(), $entityClass];
    }
}
