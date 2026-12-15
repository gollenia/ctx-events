<?php

declare(strict_types=1);

use Contexis\Events\Communication\Application\Services\ExampleEmailContext;
use Contexis\Events\Communication\Application\UseCases\SendTestEmail;
use Contexis\Events\Communication\Infrastructure\DefaultEmailTemplatePresetProvider;
use Contexis\Events\Communication\Infrastructure\EmailTemplateTokenReplacer;
use Contexis\Events\Communication\Infrastructure\TiptapDocumentRenderer;
use Contexis\Events\Communication\Infrastructure\TiptapEmailBodyRenderer;
use Contexis\Events\Event\Application\Service\IcalEventCalendarExporter;
use Tests\Support\FakeEmailSender;

function testEmailSender(FakeEmailSender $sender): SendTestEmail
{
    $tokens = new EmailTemplateTokenReplacer();
    return new SendTestEmail(new DefaultEmailTemplatePresetProvider(), new ExampleEmailContext(),
        new TiptapEmailBodyRenderer(new TiptapDocumentRenderer(), $tokens), $tokens, $sender,
        new \Contexis\Events\Communication\Application\Services\EventCalendarAttachment(new IcalEventCalendarExporter()), new \Tests\Support\FakeEmailOptions(new \Contexis\Events\Shared\Domain\ValueObjects\Email('general@example.test')));
}

test('sends the current template to the chosen recipient with fictional data and calendar', function (): void {
    $sender = new FakeEmailSender();
    $body = json_encode(['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '{{booking.first_name}} / {{event.name}}']]],
        ['type' => 'registrationData'], ['type' => 'attendeeTable'], ['type' => 'paymentInformation'],
    ]], JSON_THROW_ON_ERROR);
    expect(testEmailSender($sender)->execute('booking_confirmed_manual', 'tester@example.test', '{{booking.reference}}', $body))->toBeTrue();
    $mail = $sender->lastEmail;
    expect($mail->to->toString())->toBe('tester@example.test')
        ->and($mail->replyTo?->toString())->toBe('general@example.test')
        ->and($mail->subject)->toBe('[TEST] TEST-1001')
        ->and($mail->body)->toContain('Max', 'Example event', 'Anna', 'Example ticket', 'Example bank')
        ->and($mail->attachments)->toHaveCount(1)
        ->and($mail->attachments[0]->content)->toContain('Example event');
});

test('rejects invalid addresses and unknown templates without sending', function (): void {
    $sender = new FakeEmailSender();
    $useCase = testEmailSender($sender);
    try {
        $useCase->execute('booking_pending_manual', 'bad address', '', '');
        test()->fail('Expected invalid email to be rejected');
    } catch (InvalidArgumentException) {
        expect($sender->sentEmails)->toBeEmpty();
    }
    expect(fn () => $useCase->execute('unknown', 'tester@example.test', '', ''))->toThrow(InvalidArgumentException::class);
    expect($sender->sentEmails)->toBeEmpty();
});

test('can render and send every preset using the normal body renderer', function (): void {
    $sender = new FakeEmailSender();
    $useCase = testEmailSender($sender);
    foreach ((new DefaultEmailTemplatePresetProvider())->all() as $preset) {
        expect($useCase->execute(
            $preset->key->value,
            'tester@example.test',
            $preset->definition->subject ?? '',
            $preset->definition->body,
        ))->toBeTrue();
    }
    expect($sender->sentEmails)->toHaveCount(count(\Contexis\Events\Communication\Domain\Enums\EmailTemplateKey::cases()));
    foreach ((new DefaultEmailTemplatePresetProvider())->all() as $index => $preset) {
        $expected = $preset->definition->target === \Contexis\Events\Communication\Domain\Enums\EmailTarget::CUSTOMER
            && $preset->definition->trigger->isBookingConfirmation();
        expect($sender->sentEmails[$index]->attachments)->toHaveCount($expected ? 1 : 0);
    }
});
