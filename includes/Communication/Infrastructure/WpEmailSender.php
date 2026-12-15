<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailSender;
use Contexis\Events\Communication\Domain\ValueObjects\EmailAttachment;
use Contexis\Events\Communication\Domain\ValueObjects\EmailInlineAttachment;
use Contexis\Events\Communication\Domain\ValueObjects\ResolvedEmail;

final class WpEmailSender implements EmailSender
{
    public function send(ResolvedEmail $email): bool
    {
        $inlineAttachments = $this->createTemporaryInlineAttachments($email->inlineAttachments);
        $headers = ['Content-Type: ' . ($email->isHtml ? 'text/html' : 'text/plain') . '; charset=UTF-8'];

        if ($email->replyTo !== null) {
            $headers[] = 'Reply-To: ' . $email->replyTo->toString();
        }

        $attachments = $this->createTemporaryAttachments($email->attachments);
        $embeds = array_column($inlineAttachments, 'path', 'contentId');
        $metadataByPath = array_column($inlineAttachments, null, 'path');
        $setEmbedMetadata = static function (array $args) use ($metadataByPath): array {
            $attachment = $metadataByPath[$args['path']] ?? null;
            if ($attachment !== null) {
                $args['name'] = $attachment['filename'];
                $args['type'] = $attachment['mimeType'];
            }

            return $args;
        };

        if ($embeds !== []) {
            add_filter('wp_mail_embed_args', $setEmbedMetadata);
        }

        try {
            return wp_mail(
                $email->to->toString(),
                $email->subject,
                $email->body,
                $headers,
                $attachments,
                $embeds,
            );
        } finally {
            if ($embeds !== []) {
                remove_filter('wp_mail_embed_args', $setEmbedMetadata);
            }

            foreach (array_merge($attachments, array_column($inlineAttachments, 'path')) as $attachment) {
                if (is_file($attachment)) {
                    @unlink($attachment);
                }
            }
        }
    }

    /**
     * @param list<EmailAttachment> $attachments
     * @return list<string>
     */
    private function createTemporaryAttachments(array $attachments): array
    {
        $files = [];

        foreach ($attachments as $attachment) {
            $path = $this->createTemporaryFile($attachment->filename, $attachment->content);
            if ($path !== null) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * @param list<EmailInlineAttachment> $attachments
     * @return list<array{path: string, contentId: string, filename: string, mimeType: string}>
     */
    private function createTemporaryInlineAttachments(array $attachments): array
    {
        $files = [];

        foreach ($attachments as $attachment) {
            $path = $this->createTemporaryFile($attachment->filename, $attachment->content);
            if ($path === null) {
                continue;
            }

            $files[] = [
                'path' => $path,
                'contentId' => $attachment->contentId,
                'filename' => $attachment->filename,
                'mimeType' => $attachment->mimeType,
            ];
        }

        return $files;
    }

    private function createTemporaryFile(string $filename, string $content): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'ctx-events-mail-');
        if ($path === false) {
            return null;
        }

        @unlink($path);
        $sanitizedFilename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'attachment.bin';
        $targetPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('ctx-events-mail-', true) . '-' . $sanitizedFilename;

        if (file_put_contents($targetPath, $content) === false) {
            @unlink($targetPath);
            return null;
        }

        return $targetPath;
    }
}
