<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\Contracts;

use Contexis\Events\Communication\Application\DTOs\RenderedEmailBody;
use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;

interface EmailBodyRenderer
{
    public function render(string $body, TriggeredEmailContext $context, EmailTarget $target = EmailTarget::CUSTOMER): RenderedEmailBody;
}
