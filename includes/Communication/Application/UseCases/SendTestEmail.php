<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\UseCases;

use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Communication\Application\Contracts\EmailBodyRenderer;
use Contexis\Events\Communication\Application\Contracts\EmailSender;
use Contexis\Events\Communication\Application\Contracts\EmailOptions;
use Contexis\Events\Communication\Application\Contracts\EmailTemplatePresetProvider;
use Contexis\Events\Communication\Application\Services\ExampleEmailContext;
use Contexis\Events\Communication\Application\Services\EventCalendarAttachment;
use Contexis\Events\Communication\Domain\Enums\EmailTemplateKey;
use Contexis\Events\Communication\Domain\ValueObjects\ResolvedEmail;
use Contexis\Events\Communication\Application\Contracts\EmailTokenReplacer;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

final readonly class SendTestEmail
{
    public function __construct(
        private EmailTemplatePresetProvider $presets,
        private ExampleEmailContext $examples,
        private EmailBodyRenderer $renderer,
        private EmailTokenReplacer $tokens,
        private EmailSender $sender,
        private EventCalendarAttachment $calendarAttachment,
        private EmailOptions $emailOptions,
    ) {}

    public function execute(string $key, string $address, string $subject, string $body): bool
    {
        $templateKey = EmailTemplateKey::tryFrom($key);
        $preset = $templateKey === null ? null : $this->presets->find($templateKey);
        $recipient = Email::tryFrom($address);
        if ($preset === null || $recipient === null) {
            throw new \InvalidArgumentException('Invalid template or email address.');
        }
        $status = $preset->definition->trigger->isBookingConfirmation() ? BookingStatus::APPROVED : BookingStatus::PENDING;
        $context = $this->examples->create($status);
        $rendered = $this->renderer->render($body, $context, $preset->definition->target);
        $attachments = $this->calendarAttachment->forEmail($preset->definition, $context->booking->status, $context->event);
        return $this->sender->send(new ResolvedEmail(
            to: $recipient,
            subject: '[TEST] ' . $this->tokens->replace($subject, $context),
            body: $rendered->content,
            replyTo: $this->emailOptions->replyTo(),
            isHtml: $rendered->isHtml,
            attachments: $attachments,
            inlineAttachments: $rendered->inlineAttachments,
        ));
    }
}
