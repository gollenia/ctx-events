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
    $html = EmailLayout::compose('<div title="{{logo}}">{{content}}</div>', '<p>Message</p>', true);

    expect($html)->toContain('title="{{logo}}"', '<p>Message</p>')->not->toContain('<img');
});
