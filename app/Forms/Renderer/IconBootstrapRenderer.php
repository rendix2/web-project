<?php declare(strict_types=1);

namespace App\Forms\Renderer;

use Contributte\FormsBootstrap\BootstrapRenderer;
use Contributte\FormsBootstrap\Enums\RendererConfig as Cnf;
use Contributte\FormsBootstrap\Enums\RendererOptions;
use Contributte\FormsBootstrap\Inputs\IValidationInput;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\UploadControl;
use Nette\Utils\Html;

/**
 * A control with the `icon` option (`$control->setOption(IconBootstrapRenderer::ICON, 'fas fa-user')`) shows the icon:
 * - an input (text, number, date, password, text area, select, file) is rendered as a Bootstrap 5 input group, the icon addon in front of it,
 * - a button (submit or plain) is rendered as `<button>` with the icon in front of the caption.
 *
 * The whole row of a control with the `honeypot` option is hidden (a trap for robots, a person never sees it).
 */
class IconBootstrapRenderer extends BootstrapRenderer
{
    public const string ICON = 'icon';

    public const string HONEYPOT = 'honeypot';

    public function renderPair(BaseControl $control) : string
    {
        $pair = parent::renderPair($control);

        if ($control->getOption(self::HONEYPOT) !== true) {
            return $pair;
        }

        return (string) Html::el(
            'div',
            [
                'class' => 'd-none',
                'aria-hidden' => 'true',
            ],
        )->addHtml($pair);
    }

    public function renderControl(BaseControl $control) : string
    {
        $icon = $control->getOption(self::ICON);

        if ($control instanceof Button && is_string($icon)) {
            return $this->renderIconButton($control, $icon);
        }

        $controlHtml = parent::renderControl($control);

        if (!is_string($icon)) {
            return $controlHtml;
        }

        // forms-bootstrap wraps a file input in a <div> with an extra label (the Bootstrap 4 "custom file"): inside the input group
        // that div neither stretches nor matches the height of the addon; Bootstrap 5 styles a plain <input type="file" class="form-control">
        if ($control instanceof UploadControl) {
            $element = $control->getControl();

            // the state of the validation (`is-invalid`) is put on the input by forms-bootstrap, so it is asked for here too
            if ($element instanceof Html && $control instanceof IValidationInput && ($this->form->showValidation || $control->hasErrors())) {
                $element = $control->showValidation($element);
            }

            $input = $this->fileInput($element);

            if ($input !== null) {
                $controlHtml = (string) $this->configElem(Cnf::INPUT, $input->addClass('form-control'));
            }
        }

        // Bootstrap 5: the addon is a direct child of .input-group (Bootstrap 4 wrapped it in an extra element)
        $addon = Html::el('span', ['class' => 'input-group-text'])
            ->addHtml(
                Html::el(
                    'i',
                    [
                        'class' => $icon . ' fa-fw',
                        'aria-hidden' => 'true',
                    ],
                ),
            );

        return (string) Html::el('div', ['class' => 'input-group'])
            ->addHtml($addon)
            ->addHtml($controlHtml);
    }

    protected function renderFeedback(?BaseControl $control = null) : ?Html
    {
        $feedback = parent::renderFeedback($control);

        // `.is-invalid ~ .invalid-feedback` needs the message to be a sibling of the control, inside the input group it is not
        if ($feedback !== null && $control !== null && is_string($control->getOption(self::ICON))) {
            $feedback->addClass('d-block');
        }

        return $feedback;
    }

    private function renderIconButton(Button $control, string $icon) : string
    {
        $element = $control->getControl();
        $control->setOption(RendererOptions::_RENDERED, true);

        $iconHtml = Html::el(
            'i',
            [
                'class' => $icon . ' fa-fw',
                'aria-hidden' => 'true',
            ],
        );

        if ($element->getName() === 'button') {
            $element->insert(0, $iconHtml);
            $element->insert(1, ' ');
        } else {
            // <input type="submit" value="caption"> cannot hold an icon: the same attributes on a <button>
            $caption = $element->getAttribute('value');
            $button = Html::el('button')->addAttributes($element->attrs);
            $button->setAttribute('value', null);
            $button->addHtml($iconHtml)->addText(' ' . (is_string($caption) ? $caption : ''));
            $element = $button;
        }

        return (string) $this->configElem(Cnf::INPUT, $element);
    }

    /**
     * The <input type="file"> itself, also out of the wrapper <div> of forms-bootstrap.
     */
    private function fileInput(mixed $element) : ?Html
    {
        if (!$element instanceof Html) {
            return null;
        }

        if ($element->getName() === 'input') {
            return $element;
        }

        foreach ($element->getChildren() as $child) {
            $input = $this->fileInput($child);

            if ($input !== null) {
                return $input;
            }
        }

        return null;
    }
}
