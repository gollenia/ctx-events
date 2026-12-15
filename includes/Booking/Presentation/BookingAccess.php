<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Presentation;

use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Event\Infrastructure\EventPost;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;

final readonly class BookingAccess
{
    public function __construct(private BookingRepository $bookings) {}

    public function canList(): bool
    {
        return current_user_can('manage_options') || (current_user_can('edit_posts') && current_user_can('edit_published_posts'));
    }

    public function authorRestriction(): ?AuthorId
    {
        return current_user_can('manage_options') ? null : new AuthorId(get_current_user_id());
    }

    public function canManageReference(string $reference): bool
    {
        if (!$this->canList()) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        $booking = $this->bookings->findByReference($reference);
        return $booking !== null && $this->canManageEvent($booking->eventId->toInt());
    }

    public function canManageEvent(?int $eventId): bool
    {
        if (!$this->canList() || $eventId === null || $eventId < 1) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        $event = get_post($eventId);
        return $event instanceof \WP_Post
            && $event->post_type === EventPost::POST_TYPE
            && (int) $event->post_author === get_current_user_id()
            && current_user_can('edit_post', $eventId);
    }
}
