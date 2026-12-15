<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Communication\Domain\ValueObjects\EmailAttachment;
use Contexis\Events\Communication\Domain\ValueObjects\EmailInlineAttachment;
use Contexis\Events\Communication\Domain\ValueObjects\ResolvedEmail;
use Contexis\Events\Communication\Infrastructure\WpEmailSender;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

function add_filter(string $hook, callable $callback): void { $GLOBALS['filters'][$hook] = $callback; }
function remove_filter(string $hook, callable $callback): void { unset($GLOBALS['filters'][$hook]); }
function wp_mail(string $to, string $subject, string $body, array $headers, array $attachments, array $embeds): bool
{
    $GLOBALS['sent'][] = compact('to', 'subject', 'body', 'headers', 'attachments', 'embeds');
    if ($attachments !== []) {
        if (file_get_contents($attachments[0]) !== 'calendar data' || file_get_contents($embeds['qr-code']) !== 'image data') {
            throw new RuntimeException('Calendar or inline attachment lost during send.');
        }
        $args = ($GLOBALS['filters']['wp_mail_embed_args'])(['path' => $embeds['qr-code']]);
        if ($args['name'] !== 'qr.png' || $args['type'] !== 'image/png') {
            throw new RuntimeException('Inline attachment metadata lost during send.');
        }
    }
    return true;
}

$sender = new WpEmailSender();
$sender->send(new ResolvedEmail(new Email('user@example.test'), 'Test', '<p>Hello</p>', new Email('reply@example.test'), true,
    [new EmailAttachment('event.ics', 'text/calendar', 'calendar data')],
    [new EmailInlineAttachment('qr-code', 'qr.png', 'image/png', 'image data')],
));
$html = $GLOBALS['sent'][0];
if ($html['body'] !== '<p>Hello</p>' || !in_array('Content-Type: text/html; charset=UTF-8', $html['headers'], true)
    || !in_array('Reply-To: reply@example.test', $html['headers'], true)) {
    throw new RuntimeException('HTML content or headers changed before WordPress receives the message.');
}
if (file_exists($html['attachments'][0]) || file_exists($html['embeds']['qr-code']) || isset($GLOBALS['filters']['wp_mail_embed_args'])) {
    throw new RuntimeException('Temporary attachments or filter were not cleaned up.');
}
$sender->send(new ResolvedEmail(new Email('user@example.test'), 'Text', "Hello\nWorld"));
$plain = $GLOBALS['sent'][1];
if ($plain['body'] !== "Hello\nWorld" || !in_array('Content-Type: text/plain; charset=UTF-8', $plain['headers'], true)) {
    throw new RuntimeException('Plain-text message was not preserved.');
}
