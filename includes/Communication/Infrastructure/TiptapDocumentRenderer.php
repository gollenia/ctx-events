<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Communication\Application\DTOs\TiptapRenderedDocument;
use Contexis\Events\Communication\Application\UseCases\ResolveEmailPaymentInformation;
use Contexis\Events\Booking\Presentation\BookingPaymentLink;
use Contexis\Events\Communication\Infrastructure\Tiptap\AttendeeTableNode;
use Contexis\Events\Communication\Infrastructure\Tiptap\ColorBoxNode;
use Contexis\Events\Communication\Infrastructure\Tiptap\MailTokenNode;
use Contexis\Events\Communication\Infrastructure\Tiptap\PaymentInformationNode;
use Contexis\Events\Communication\Infrastructure\Tiptap\RegistrationDataNode;
use Contexis\Events\Communication\Infrastructure\Tiptap\TextColorMark;
use Contexis\Events\Communication\Infrastructure\Tiptap\UnderlineMark;
use Contexis\Events\Communication\Domain\ValueObjects\EmailInlineAttachment;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;
use Contexis\Events\Form\Domain\FormRepository;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Tiptap\Editor;
use Tiptap\Extensions\StarterKit;
use Tiptap\Marks\Link;
use Tiptap\Nodes\Table;
use Tiptap\Nodes\TableCell;
use Tiptap\Nodes\TableHeader;
use Tiptap\Nodes\TableRow;

final class TiptapDocumentRenderer
{
    public function __construct(
        private readonly ?ResolveEmailPaymentInformation $paymentInformation = null,
        private readonly ?FormRepository $formRepository = null,
    ) {
    }
    public function isTiptapDocument(string $body): bool
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return is_array($decoded) && ($decoded['type'] ?? null) === 'doc';
    }

    public function render(string $body, TriggeredEmailContext $context, EmailTarget $target = EmailTarget::CUSTOMER): TiptapRenderedDocument
    {
        $inlineAttachments = [];
        $html = (new Editor([
            'extensions' => [
                new StarterKit([
                    'blockquote' => false,
                    'codeBlock' => false,
                    'horizontalRule' => false,
                    'strike' => false,
                ]),
                new UnderlineMark(),
                new Link(),
                new TextColorMark(),
                new MailTokenNode([
                    'resolveToken' => function (string $token) use ($context): string {
                        return (new EmailTemplateTokenReplacer())->replaceHtml($token, $context);
                    },
                ]),
                new RegistrationDataNode([
                    'renderRegistrationData' => fn (): string => $this->renderRegistrationData($context),
                ]),
                new AttendeeTableNode([
                    'renderAttendeeTable' => fn (): string => $this->renderAttendeeTable($context),
                ]),
                new PaymentInformationNode([
                    'renderPaymentInformation' => function () use ($context, $target, &$inlineAttachments): string {
                        return $this->renderPaymentInformation($context, $target, $inlineAttachments);
                    },
                ]),
                new ColorBoxNode(),
                new Table([
                    'HTMLAttributes' => ['style' => 'border-collapse:collapse;width:100%;margin:12px 0;'],
                ]),
                new TableRow(),
                new TableHeader([
                    'HTMLAttributes' => ['style' => 'text-align:left;padding:6px 10px;border:1px solid #dcdcde;'],
                ]),
                new TableCell([
                    'HTMLAttributes' => ['style' => 'padding:6px 10px;border:1px solid #dcdcde;'],
                ]),
            ],
        ]))
            ->setContent($body)
            ->getHTML();

        return new TiptapRenderedDocument($html, $inlineAttachments);
    }

    private function renderRegistrationData(TriggeredEmailContext $context): string
    {
        $rows = [];
        $labels = $this->registrationFieldLabels($context);

        foreach ($context->booking->registration->all() as $key => $value) {
            if (!is_scalar($value) || $value === '') {
                continue;
            }

            $rows[] = sprintf(
                '<tr><th style="text-align:left;white-space:nowrap;padding:6px 10px;border:1px solid #dcdcde;">%s</th><td style="padding:6px 10px;border:1px solid #dcdcde;">%s</td></tr>',
                htmlspecialchars($labels[$key] ?? $this->humanizeKey((string) $key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        if ($rows === []) {
            return '';
        }

        return '<table style="border-collapse:collapse;margin:12px 0;"><tbody>' . implode('', $rows) . '</tbody></table>';
    }

    private function renderAttendeeTable(TriggeredEmailContext $context): string
    {
        $rows = [];
        $ticketNames = [];

        foreach ($context->event->tickets ?? [] as $ticket) {
            $ticketNames[$ticket->id->toString()] = $ticket->name;
        }

        foreach ($context->attendees as $attendee) {
            $name = trim(implode(' ', array_filter([
                $attendee->name?->firstName,
                $attendee->name?->lastName,
            ])));

            $rows[] = sprintf(
                '<tr><td style="padding:6px 10px;border:1px solid #dcdcde;">%s</td><td style="padding:6px 10px;border:1px solid #dcdcde;">%s</td><td style="padding:6px 10px;border:1px solid #dcdcde;">%s</td></tr>',
                htmlspecialchars($name !== '' ? $name : '-', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($ticketNames[$attendee->ticketId->toString()] ?? $attendee->ticketId->toString(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($attendee->birthDate === null ? '-' : $this->formatBirthDate($attendee->birthDate), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        if ($rows === []) {
            return '';
        }

        return sprintf(
            '<table style="border-collapse:collapse;margin:12px 0;"><thead><tr><th style="text-align:left;padding:6px 10px;border:1px solid #dcdcde;">%s</th><th style="text-align:left;padding:6px 10px;border:1px solid #dcdcde;">%s</th><th style="text-align:left;padding:6px 10px;border:1px solid #dcdcde;">%s</th></tr></thead><tbody>%s</tbody></table>',
            htmlspecialchars($this->translate('Name'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->translate('Ticket'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars(function_exists('__') ? __('Date of birth', 'ctx-events') : 'Date of birth', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            implode('', $rows),
        );
    }

    private function formatBirthDate(\DateTimeImmutable $birthDate): string
    {
        if (!function_exists('wp_date') || !function_exists('get_option')) {
            return $birthDate->format('Y-m-d');
        }

        return wp_date((string) get_option('date_format'), $birthDate->getTimestamp(), $birthDate->getTimezone());
    }

    /** @param list<EmailInlineAttachment> $inlineAttachments */
    private function renderPaymentInformation(TriggeredEmailContext $context, EmailTarget $target, array &$inlineAttachments): string
    {
        if ($this->paymentInformation === null && $context->examplePayment === null) {
            return '';
        }

        $payment = $context->examplePayment;
        if ($payment === null) {
            $payment = $this->paymentInformation->execute($context->booking, $target);
        }
        if ($payment === null) {
            return '';
        }

        $transaction = $payment->transaction;
        $rows = [
            $this->paymentRow($this->translate('Payment method'), $payment->gatewayTitle),
            $this->paymentRow($this->translate('Amount'), $this->formatPrice($transaction->amount)),
        ];

        if ($transaction->expiresAt !== null) {
            $rows[] = $this->paymentRow($this->translate('Expires at'), $transaction->expiresAt->format('d.m.Y'));
        }

        if ($transaction->isOffline() && $transaction->bankData !== null) {
            $bankData = $transaction->bankData;
            $rows[] = $this->paymentRow($this->translate('Account Holder'), $bankData->accountHolder);
            $rows[] = $this->paymentRow($this->translate('Bank'), $bankData->bankName);
            $rows[] = $this->paymentRow($this->translate('IBAN'), $bankData->iban);
            $rows[] = $this->paymentRow($this->translate('BIC'), $bankData->bic);
            $rows[] = $this->paymentRow($this->translate('Reference'), $context->booking->reference->toString());
        }

        $content = '<table style="border-collapse:collapse;width:100%;margin:12px 0;"><tbody>' . implode('', $rows) . '</tbody></table>';

        if ($target !== EmailTarget::ADMIN && $transaction->checkoutUrl !== null) {
            $content .= sprintf(
                '<p style="margin:16px 0;"><a href="%s" style="display:inline-block;padding:10px 16px;background:#2271b1;color:#ffffff;text-decoration:none;border-radius:3px;">%s</a></p>',
                // Never mail Mollie's short-lived checkout URL. This stable
                // booking URL checks the previous transaction when clicked and
                // creates a replacement payment only when it is no longer usable.
                htmlspecialchars(
                    BookingPaymentLink::forReference($context->booking->reference->toString()),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ),
                htmlspecialchars($this->translate('Complete your payment'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        if ($payment->qrCodePng !== null) {
            $contentId = 'ctx-payment-qr-' . md5($context->booking->reference->toString()) . '@ctx-events';
            $alreadyAttached = array_any(
                $inlineAttachments,
                static fn (EmailInlineAttachment $attachment): bool => $attachment->contentId === $contentId,
            );

            if (!$alreadyAttached) {
                $inlineAttachments[] = new EmailInlineAttachment(
                    contentId: $contentId,
                    filename: 'payment-qr.png',
                    mimeType: 'image/png',
                    content: $payment->qrCodePng,
                );
            }
            $content .= sprintf(
                '<p style="margin:16px 0;"><img src="cid:%s" width="180" height="180" alt="%s" style="display:block;width:180px;height:180px;" /></p>',
                htmlspecialchars($contentId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($this->translate('QR code for bank transfer payment'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        return $content;
    }

    private function paymentRow(string $label, string $value): string
    {
        return sprintf(
            '<tr><th style="text-align:left;padding:6px 10px;border:1px solid #dcdcde;">%s</th><td style="padding:6px 10px;border:1px solid #dcdcde;">%s</td></tr>',
            htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        );
    }

    private function formatPrice(Price $price): string
    {
        return number_format($price->toFloat(), 2, '.', '') . ' ' . $price->currency->toString();
    }

    private function humanizeKey(string $key): string
    {
        return ucfirst(str_replace('_', ' ', $key));
    }

    /** @return array<string, string> */
    private function registrationFieldLabels(TriggeredEmailContext $context): array
    {
        $formId = $context->event->forms?->bookingForm;
        if ($this->formRepository === null || $formId === null) {
            return [];
        }

        $form = $this->formRepository->find($formId);
        if ($form === null) {
            return [];
        }

        $labels = [];
        foreach ($form->fields as $field) {
            $labels[$field->name] = $field->label;
        }

        return $labels;
    }

    private function translate(string $text): string
    {
        return function_exists('__') ? \__($text, 'ctx-events') : $text;
    }
}
