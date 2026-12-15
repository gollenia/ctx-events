<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Communication\Domain\ValueObjects\ResolvedEmail;
use Contexis\Events\Communication\Domain\ValueObjects\EmailInlineAttachment;
use Pelago\Emogrifier\CssInliner;

final readonly class EmailHtmlFormatter
{
    public function __construct(private EmailOptions $options)
    {
    }

    public function format(ResolvedEmail $email, ?EmailInlineAttachment $logo = null): string
    {
        $content = $email->isHtml
            ? $email->body
            : nl2br(htmlspecialchars($email->body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        $body = EmailLayout::compose($this->options->layout(), $content, $logo !== null);
        $html = '<!doctype html><html><head><meta charset="UTF-8"></head>' . $body . '</html>';
        $css = $this->options->css();
        if ($email->isHtml) {
            $css = 'p { margin: 0 0 12px; }' . "\n" . $css;
        }

        if (trim($css) === '') {
            return $html;
        }

        try {
            return CssInliner::fromHtml($html)->inlineCss($css)->render();
        } catch (\Throwable) {
            return $html;
        }
    }

    public function usesLogo(): bool
    {
        return EmailLayout::hasLogoPlaceholder($this->options->layout());
    }
}
