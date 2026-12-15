<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function __(string $message, string $domain = ''): string { return $message; }
function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['reply_option'] ?? $default; }

$options = new \Contexis\Events\Communication\Infrastructure\WpEmailOptions();
$fields = $options->fields();
$normalize = $fields[\Contexis\Events\Communication\Infrastructure\WpEmailOptions::REPLY_TO]['normalize'];
if ($normalize('  mail@example.test  ') !== 'mail@example.test' || $normalize('') !== '') {
    throw new RuntimeException('Valid reply address was not normalized.');
}
foreach (['Name <mail@example.test>', "mail@example.test\nBcc: other@example.test", 'bad address'] as $value) {
    try {
        $normalize($value);
        throw new RuntimeException('Invalid reply address was accepted.');
    } catch (InvalidArgumentException) {
    }
}
$GLOBALS['reply_option'] = 'mail@example.test';
if ($options->replyTo()?->toString() !== 'mail@example.test') {
    throw new RuntimeException('Saved reply address was not read.');
}
