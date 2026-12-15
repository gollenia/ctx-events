<?php

declare(strict_types=1);

namespace Tests\Support;

use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

final readonly class FakeEmailOptions implements EmailOptions
{
    public function __construct(private ?Email $replyAddress = null) {}
    public function layout(): string { return '{{content}}'; }
    public function css(): string { return ''; }
    public function replyTo(): ?Email { return $this->replyAddress; }
}
