<?php declare(strict_types=1);

namespace App\Forms;

use App\Forms\Renderer\IconBootstrapRenderer;
use Contributte\FormsBootstrap\BootstrapForm;

/**
 * BootstrapForm whose controls can show an icon in front of them (a Bootstrap 5 input group), see IconBootstrapRenderer::ICON.
 *
 * The length of a text is limited by the rule of Nette, `->addRule(Form::MaxLength, 'forms.error.maxLength', 512)`: it sets the `maxlength`
 * attribute for the browser AND checks the length on the server, so a text longer than the column is a message under the field, not a
 * database error (Regression/Form/LongTextIsRefusedByTheFormCest). `setMaxLength()` alone is only the attribute (nette/forms 3.3).
 */
class IconBootstrapForm extends BootstrapForm
{
    public function __construct()
    {
        parent::__construct();

        $this->setRenderer(new IconBootstrapRenderer());
    }
}
