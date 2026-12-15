<?php

declare(strict_types=1);

use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Communication\Domain\ValueObjects\ResolvedEmail;
use Contexis\Events\Communication\Infrastructure\EmailHtmlFormatter;
use Contexis\Events\Communication\Infrastructure\EmailLayout;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

function formatTestEmail(string $body, bool $isHtml, string $layout, string $css = ''): string
{
    $options = new class ($layout, $css) implements EmailOptions {
        public function __construct(private string $layout, private string $css)
        {
        }

        public function layout(): string
        {
            return $this->layout;
        }

        public function css(): string
        {
            return $this->css;
        }

        public function replyTo(): ?Email
        {
            return null;
        }
    };

    return (new EmailHtmlFormatter($options))->format(
        new ResolvedEmail(Email::tryFrom('recipient@example.com'), 'Subject', $body, isHtml: $isHtml),
    );
}

it('escapes legacy plain text and preserves line breaks in an HTML document', function (): void {
    expect(formatTestEmail("First & <second>\nThird", false, '{{content}}'))
        ->toContain('<meta charset="UTF-8">', 'First &amp; &lt;second&gt;<br>', 'Third');
});

it('inlines CSS after placing rendered content in the layout', function (): void {
    $html = formatTestEmail(
        '<p><img src="cid:payment-code" alt="Payment">Mail content</p>',
        true,
        '<div><h1>Header</h1>{{content}}<div>Footer</div></div>',
        'h1, p { color: #123456; } @media screen and (max-width: 600px) { p { font-size: 12px; } }',
    );

    expect($html)->toContain('Header', 'Footer', 'cid:payment-code', '@media screen', 'color: #123456');
    expect(substr_count($html, 'color: #123456'))->toBe(2);
    expect(substr_count($html, 'Mail content'))->toBe(1);
});

it('preserves paragraph spacing, empty paragraphs, and line breaks in the sent HTML', function (): void {
    $html = formatTestEmail(
        '<p>First</p><p></p><p>Second<br>Third</p>',
        true,
        '<p class="message">{{content}}</p>',
    );

    $document = EmailLayout::fragment($html);
    $paragraphs = $document->querySelectorAll('div.message > p');
    expect(count($paragraphs))->toBe(3);
    expect($paragraphs->item(0)->getAttribute('style'))->toContain('margin: 0 0 12px');
    expect($paragraphs->item(1)->querySelector('br'))->not->toBeNull();
    expect($paragraphs->item(2)->querySelector('br'))->not->toBeNull();
});

it('honours the configured paragraph spacing', function (): void {
    expect(formatTestEmail('<p>First</p><p>Second</p>', true, '{{content}}', 'p { margin: 0 0 24px; }'))
        ->toContain('margin: 0 0 24px')
        ->not->toContain('margin: 0 0 12px');
});

it('ignores invalid saved layouts and keeps the message body', function (string $layout): void {
    expect(EmailLayout::placeholder(EmailLayout::fragment($layout)))->toBeNull();
    expect(formatTestEmail('Message', false, $layout))->toContain('<body>Message</body>');
})->with([
    '<div>Missing</div>',
    '{{content}}{{content}}',
    '<div title="{{content}}">Attribute</div>',
    '<!-- {{content}} -->',
]);
