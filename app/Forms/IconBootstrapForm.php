<?php declare(strict_types=1);

namespace App\Forms;

use App\Forms\Renderer\IconBootstrapRenderer;
use Contributte\FormsBootstrap\BootstrapForm;
use Nette\Forms\Container;
use Nette\Forms\Control;
use Nette\Forms\Controls\TextBase;
use Nette\Forms\Form;

/**
 * BootstrapForm whose controls can show an icon in front of them (a Bootstrap 5 input group), see IconBootstrapRenderer::ICON.
 *
 * The `setMaxLength()` of a text control is only the `maxlength` attribute for the browser; here it is a rule of the server too, so a text
 * longer than the column is a message under the field, not a database error (Regression/Form/LongTextIsRefusedByTheFormCest).
 */
class IconBootstrapForm extends BootstrapForm
{
    private bool $lengthsEnforced;

    public function __construct()
    {
        parent::__construct();

        $this->lengthsEnforced = false;
        $this->setRenderer(new IconBootstrapRenderer());
    }

    /**
     * @param array<Control|Container>|null $controls
     */
    public function validate(?array $controls = null) : void
    {
        $this->enforceMaxLengths();

        parent::validate($controls);
    }

    private function enforceMaxLengths() : void
    {
        if ($this->lengthsEnforced) {
            return;
        }

        $this->lengthsEnforced = true;

        foreach ($this->getControls() as $control) {
            if (!$control instanceof TextBase) {
                continue;
            }

            $maxLength = $control->getControlPrototype()->getAttribute('maxlength');

            if (is_int($maxLength)) {
                $control->addRule(Form::MaxLength, 'forms.error.maxLength', $maxLength);
            }
        }
    }
}
