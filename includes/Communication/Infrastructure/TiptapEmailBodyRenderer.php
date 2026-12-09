<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailBodyRenderer;
use Contexis\Events\Communication\Application\DTOs\RenderedEmailBody;
use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;

final readonly class TiptapEmailBodyRenderer implements EmailBodyRenderer
{
    public function __construct(
        private TiptapDocumentRenderer $documentRenderer,
        private EmailTemplateTokenReplacer $tokenReplacer,
    ) {
    }

    public function render(string $body, TriggeredEmailContext $context, EmailTarget $target = EmailTarget::CUSTOMER): RenderedEmailBody
    {
        if (!$this->documentRenderer->isTiptapDocument($body)) {
            return new RenderedEmailBody(
                content: $this->tokenReplacer->replaceText($body, $context),
                isHtml: false,
            );
        }

        $document = $this->documentRenderer->render($body, $context, $target);

        return new RenderedEmailBody(
            content: $this->tokenReplacer->replaceHtml(
                $document->html,
                $context,
            ),
            isHtml: true,
            inlineAttachments: $document->inlineAttachments,
        );
    }
}
