<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure\Tiptap;

use Tiptap\Core\Node;

final class PaymentRetryNode extends Node
{
    /** @var string */
    public static $name = 'paymentRetry';

    /** @return list<array{tag: string}> */
    public function parseHTML(): array
    {
        return [
            ['tag' => 'div[data-type="paymentRetry"]'],
        ];
    }

    /** @return array{content: string} */
    public function renderHTML(mixed $node): array
    {
        $renderer = $this->options['renderPaymentRetry'] ?? null;

        if (!is_callable($renderer)) {
            return ['content' => ''];
        }

        return ['content' => (string) $renderer()];
    }
}
