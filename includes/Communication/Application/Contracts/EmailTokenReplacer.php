<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\Contracts;

use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;

interface EmailTokenReplacer
{
    public function replace(string $content, TriggeredEmailContext $context): string;
}
