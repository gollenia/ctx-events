<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Domain\ValueObjects\EmailInlineAttachment;

final class WpEmailLogo
{
    public const CONTENT_ID = 'ctx-events-email-logo@ctx-events.invalid';

    public function load(): ?EmailInlineAttachment
    {
        $id = (int) get_option(WpEmailOptions::LOGO, 0);
        if ($id <= 0 || get_post_type($id) !== 'attachment') {
            return null;
        }

        $mime = get_post_mime_type($id);
        $path = get_attached_file($id);
        if (!in_array($mime, ['image/png', 'image/jpeg'], true) || !is_string($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $content = file_get_contents($path);
        if ($content === false || $content === '') {
            return null;
        }

        return new EmailInlineAttachment(self::CONTENT_ID, basename($path), $mime, $content);
    }
}
