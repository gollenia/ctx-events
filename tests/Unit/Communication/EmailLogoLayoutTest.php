<?php

declare(strict_types=1);

use Contexis\Events\Communication\Infrastructure\EmailLayout;
use Contexis\Events\Communication\Infrastructure\WpEmailLogo;

it('embeds the logo in the layout without replacing message content', function (): void {
    $html = EmailLayout::compose('<div>{{logo}}{{content}}</div>', '<p>Hello {{logo}}</p>', true);

    expect($html)->toContain('src="cid:' . WpEmailLogo::CONTENT_ID . '"', '<p>Hello {{logo}}</p>')
        ->and(substr_count($html, '<img'))->toBe(1);
});

it('omits the logo placeholder if no usable image is available', function (): void {
    $html = EmailLayout::compose('<div>Before {{logo}} {{content}} after</div>', '<p>Message</p>');

    expect($html)->toContain('Before ', '<p>Message</p>', ' after')
        ->not->toContain('{{logo}}', '<img');
});

it('does not replace logo placeholders in layout attributes', function (): void {
    $layout = '<div title="{{logo:120}}">{{content}}</div>';
    $html = EmailLayout::compose($layout, '<p>Message</p>', true);

    expect(EmailLayout::hasLogoPlaceholder($layout))->toBeFalse();
    expect($html)->toContain('title="{{logo:120}}"', '<p>Message</p>')->not->toContain('<img');
});

it('embeds logos at their individual widths and preserves the aspect ratio', function (): void {
    $layout = '<div>{{logo:120}} · {{logo}} {{content}}</div>';
    $html = EmailLayout::compose($layout, '<p>Message</p>', true);

    expect(EmailLayout::hasLogoPlaceholder('<div>{{logo:120}}{{content}}</div>'))->toBeTrue();
    expect($html)->toContain('width="120"', 'width:120px;max-width:100%;height:auto', 'width="90"', ' · ');
    expect(EmailLayout::compose($layout, '<p>Message</p>'))->not->toContain('{{logo', '<img');
});
