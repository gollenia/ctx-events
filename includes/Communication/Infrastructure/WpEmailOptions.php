<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Shared\Infrastructure\Wordpress\WpOptions;
use InvalidArgumentException;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

final class WpEmailOptions extends WpOptions implements EmailOptions
{
    private const LAYOUT = 'ctx_events_email_layout';
    private const CSS = 'ctx_events_email_css';
    public const LOGO = 'ctx_events_email_logo';
    public const REPLY_TO = 'ctx_events_email_reply_to';

    public function fields(): array
    {
        return [
            self::REPLY_TO => [
                'type' => 'email',
                'domain' => 'emails',
                'order' => 1,
                'default' => '',
                'label' => __('Reply address', 'ctx-events'),
                'placeholder' => __('e.g. contact@example.com', 'ctx-events'),
                'description' => __('Replies go to this email address. Leave empty to use the sender address. An event may use its responsible person instead.', 'ctx-events'),
                'normalize' => self::normalizeReplyTo(...),
            ],
            self::LAYOUT => [
                'type' => 'text',
                'editor' => 'html',
                'domain' => 'emails',
                'order' => 10,
                'default' => EmailLayout::PLACEHOLDER,
                'label' => __('Email layout', 'ctx-events'),
                'description' => __('Enter HTML with {{content}} where the email message should appear. Use {{logo}} to insert the selected email logo.', 'ctx-events')
                    . ' ' . __('Use {{logo:120}} to set the logo width to 120 pixels.', 'ctx-events'),
                'normalize' => self::normalizeLayout(...),
            ],
            self::CSS => [
                'type' => 'text',
                'editor' => 'css',
                'domain' => 'emails',
                'order' => 20,
                'default' => '',
                'label' => __('Custom email CSS', 'ctx-events'),
                'description' => __('CSS rules for all Events emails. Enter CSS without style tags.', 'ctx-events'),
                'normalize' => self::normalizeCss(...),
            ],
            self::LOGO => [
                'type' => 'media',
                'domain' => 'emails',
                'order' => 5,
                'default' => 0,
                'label' => __('Email logo', 'ctx-events'),
                'description' => __('Select a PNG or JPEG image. Add {{logo}} to the email layout to embed it in outgoing emails.', 'ctx-events'),
                'normalize' => self::normalizeLogo(...),
            ],
        ];
    }

    private static function normalizeLogo(mixed $value): int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return 0;
        }

        if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int) $value <= 0) {
            throw new InvalidArgumentException(__('Select a PNG or JPEG image from the media library.', 'ctx-events'));
        }

        $id = (int) $value;
        if (get_post_type($id) !== 'attachment' || !in_array(get_post_mime_type($id), ['image/png', 'image/jpeg'], true)) {
            throw new InvalidArgumentException(__('Select a PNG or JPEG image from the media library.', 'ctx-events'));
        }

        return $id;
    }

    public function layout(): string
    {
        try {
            return self::normalizeLayout(get_option(self::LAYOUT, ''));
        } catch (InvalidArgumentException) {
            return EmailLayout::PLACEHOLDER;
        }
    }

    public function replyTo(): ?Email
    {
        $value = get_option(self::REPLY_TO, '');
        return is_string($value) ? Email::tryFrom($value) : null;
    }

    private static function normalizeReplyTo(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(__('Enter a valid reply email address or leave the field empty.', 'ctx-events'));
        }
        $value = trim($value);
        if ($value !== '' && Email::tryFrom($value) === null) {
            throw new InvalidArgumentException(__('Enter a valid reply email address or leave the field empty.', 'ctx-events'));
        }
        return $value;
    }

    public function css(): string
    {
        try {
            return self::normalizeCss(get_option(self::CSS, ''));
        } catch (InvalidArgumentException) {
            return '';
        }
    }

    private static function normalizeLayout(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(__('The email layout must be HTML text.', 'ctx-events'));
        }

        if (trim($value) === '') {
            return EmailLayout::PLACEHOLDER;
        }

        $html = wp_kses_post($value);
        if (EmailLayout::placeholder(EmailLayout::fragment($html)) === null) {
            throw new InvalidArgumentException(__('Put {{content}} exactly once in the email layout as text, outside attributes and comments.', 'ctx-events'));
        }

        return $html;
    }

    private static function normalizeCss(mixed $value): string
    {
        if (!is_string($value) || preg_match('~</?style\b~i', $value) === 1) {
            throw new InvalidArgumentException(__('Enter email CSS as text without style tags.', 'ctx-events'));
        }

        return $value;
    }
}
