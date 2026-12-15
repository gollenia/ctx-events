<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Presentation;

trait BookingControllerHelpers
{
    abstract protected function bookingAccess(): BookingAccess;

    public function checkBookingListPermission(): bool
    {
        return $this->bookingAccess()->canList();
    }

    public function checkBookingPermission(\WP_REST_Request $request): bool
    {
        return $this->bookingAccess()->canManageReference((string) $request->get_param('uuid'));
    }

    public function checkBookingEventPermission(\WP_REST_Request $request): bool
    {
        return $this->bookingAccess()->canManageEvent((int) $request->get_param('event_id'));
    }

    public function isValidBookingUuid(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9-]{6,64}$/', $value) === 1;
    }

    private function getBaseArgs(): array
    {
        return [
            'uuid' => [
                'required'          => true,
                'type'              => 'string',
                'description'       => 'unique booking identifier',
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => [$this, 'isValidBookingUuid'],
            ],
        ];
    }
}
