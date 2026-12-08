<?php declare(strict_types=1);

namespace App\UI\Error\Error4xx;

use Nette\Application\Attributes\Requires;
use Nette\Application\BadRequestException;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * Handles 4xx HTTP error responses.
 */
#[Requires(methods: '*', forward: true)]
final class Error4xxPresenter extends Presenter
{
    public function renderDefault(BadRequestException $exception) : void
    {
        // one template for every code, the texts are chosen by the code
        $template = $this->getTemplate();

        if ($template instanceof DefaultTemplate) {
            $template->setFile(__DIR__ . '/4xx.latte');
        }

        $template->httpCode = $exception->getCode();
    }
}
