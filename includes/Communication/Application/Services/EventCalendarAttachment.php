<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\Services;

use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Communication\Domain\EmailDefinition;
use Contexis\Events\Communication\Domain\ValueObjects\EmailAttachment;
use Contexis\Events\Event\Application\Contracts\EventCalendarExporter;
use Contexis\Events\Event\Domain\Event;

final readonly class EventCalendarAttachment
{
    public function __construct(private EventCalendarExporter $calendar) {}

    /** @return list<EmailAttachment> */
    public function forEmail(EmailDefinition $definition, BookingStatus $status, Event $event): array
    {
        if (!$definition->includesEventCalendar($status)) {
            return [];
        }
        $file = $this->calendar->export($event);
        return [new EmailAttachment($file->filename, $file->mimeType, $file->content)];
    }
}
