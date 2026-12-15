<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Shared\Infrastructure\Wordpress\WpOptions;
use InvalidArgumentException;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

final class WpEmailOptions extends WpOptions implements EmailOptions
{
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
        ];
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
}
