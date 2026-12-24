<?php declare(strict_types=1);

namespace Tests\Support\Grid;

use App\UI\Grid\SecuredDatagrid;
use Contributte\Translation\Translator;
use Nette\Application\UI\Form as ApplicationForm;
use Nette\Application\UI\Presenter;
use Nette\Forms\Container;
use Nette\Forms\Form;
use stdClass;
use Stringable;

/**
 * A grid no page of this project has: a column with two fields in a container of its own and a rule across them whose error is on the
 * FORM. It records what the quick edit saved and what it said (Integration/GridInlineEditErrorsCest).
 */
class NestedRowPresenter extends Presenter
{
    /** @var list<string> */
    public array $messages;

    public int $saved;

    public function __construct(private readonly Translator $gridTranslator)
    {
        parent::__construct();

        $this->messages = [];
        $this->saved = 0;
    }

    public function flashMessage(stdClass|string|Stringable $message, string $type = 'info') : stdClass
    {
        if ($message instanceof stdClass) {
            assert(is_string($message->message));
            $this->messages[] = $message->message;
        }

        return parent::flashMessage($message, $type);
    }

    /**
     * The signal is processed by now, nothing is rendered.
     */
    public function renderDefault() : void
    {
        $this->terminate();
    }

    protected function createComponentGrid() : SecuredDatagrid
    {
        $grid = new SecuredDatagrid();
        $grid->setTranslator($this->gridTranslator);
        $grid->setRememberState(false);
        $grid->setDataSource(
            [
                [
                    'id' => 1,
                    'name' => 'a row',
                ],
            ],
        );
        $grid->addColumnText('name', 'admin-user-list.name.name');

        $inlineEdit = $grid->addInlineEdit();
        $inlineEdit->onControlAdd[] = function (Container $row) : void {
            $place = $row->addContainer('name');
            $place->addText('town')
                ->setRequired()
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 512);
            $place->addText('street')
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 5);
            // the items of the select are not translated, so its translator is off - and with it the one of its messages
            $place->addSelect('kind', null, ['house' => 'a house'])
                ->setTranslator(null);

            $row->onValidate[] = function (Container $row) : void {
                $form = $row->getForm();
                assert($form instanceof ApplicationForm);
                $values = $row->getUntrustedValues('array');
                assert(is_array($values['name']));

                if ($values['name']['town'] === 'nowhere') {
                    $form->addError('There is no such town.', false);
                }
            };
        };
        $inlineEdit->onSubmit[] = function () : void {
            $this->saved++;
        };

        return $grid;
    }
}
