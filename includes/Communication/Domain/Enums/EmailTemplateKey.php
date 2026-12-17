<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Domain\Enums;

enum EmailTemplateKey: string
{
    case BOOKING_PENDING_MANUAL = 'booking_pending_manual';
    case BOOKING_CREATED_ONLINE = 'booking_created_online';
    case BOOKING_PAYMENT_LINK = 'booking_payment_link';
    case BOOKING_CONFIRMED_MANUAL = 'booking_confirmed_manual';
    case BOOKING_CONFIRMED_ONLINE = 'booking_confirmed_online';
    case BOOKING_OFFLINE_EXPIRING = 'booking_offline_expiring';
    case BOOKING_OFFLINE_EXPIRED = 'booking_offline_expired';
    case BOOKING_PAYMENT_FAILED = 'booking_payment_failed';
    case BOOKING_DENIED = 'booking_denied';
    case BOOKING_CANCELLED = 'booking_cancelled';
    case TICKET_CANCELLED = 'ticket_cancelled';
    case TICKET_ADDED = 'ticket_added';
    case ADMIN_BOOKING_PENDING_MANUAL = 'admin_booking_pending_manual';
    case ADMIN_BOOKING_CONFIRMED_MANUAL = 'admin_booking_confirmed_manual';
    case ADMIN_BOOKING_CREATED_ONLINE = 'admin_booking_created_online';
    case ADMIN_BOOKING_CONFIRMED_ONLINE = 'admin_booking_confirmed_online';
    case ADMIN_BOOKING_PAYMENT_FAILED = 'admin_booking_payment_failed';
    case ADMIN_BOOKING_DENIED = 'admin_booking_denied';
    case ADMIN_BOOKING_CANCELLED = 'admin_booking_cancelled';
    case RESPONSIBLE_BOOKING_CREATED = 'responsible_booking_created';
}
