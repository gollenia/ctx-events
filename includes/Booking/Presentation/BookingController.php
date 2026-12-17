<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Presentation;

use Contexis\Events\Booking\Application\DTOs\BookingListRequest;
use Contexis\Events\Booking\Application\DTOs\ExistingBookingNotice;
use Contexis\Events\Booking\Application\DTOs\CreateBookingRequest;
use Contexis\Events\Booking\Application\DTOs\AddBookingAttendeeRequest;
use Contexis\Events\Booking\Application\DTOs\UpdateBookingAttendeeRequest;
use Contexis\Events\Booking\Application\DTOs\UpdateBookingRequest;
use Contexis\Events\Booking\Application\UseCases\AddBookingAttendee;
use Contexis\Events\Booking\Application\UseCases\CreateBooking;
use Contexis\Events\Booking\Application\UseCases\EditBooking;
use Contexis\Events\Booking\Application\UseCases\ExportEventBookings;
use Contexis\Events\Booking\Application\UseCases\ListBookings;
use Contexis\Events\Booking\Application\UseCases\ResolveBookingPaymentLink;
use Contexis\Events\Booking\Application\UseCases\SendBookingPaymentLink;
use Contexis\Events\Booking\Application\UseCases\UpdateBookingAttendee;
use Contexis\Events\Booking\Application\UseCases\UpdateBooking;
use Contexis\Events\Booking\Presentation\Resources\BookingDetailResource;
use Contexis\Events\Booking\Presentation\Resources\BookingCreatedResource;
use Contexis\Events\Booking\Presentation\Resources\BookingListItemResource;
use Contexis\Events\Booking\Presentation\Resources\BookingTransactionResource;
use Contexis\Events\Booking\Presentation\Resources\EditBookingResource;
use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Shared\Presentation\Contracts\RestController;
use Shuchkin\SimpleXLSXGen;
use Contexis\Events\Shared\Infrastructure\Spreadsheet\SafeSpreadsheetRows;

final class BookingController implements RestController
{
    use BookingControllerHelpers;

    public function __construct(
        private CreateBooking $createBooking,
        private ListBookings $listBookings,
        private EditBooking $editBooking,
        private AddBookingAttendee $addBookingAttendee,
        private UpdateBookingAttendee $updateBookingAttendee,
        private UpdateBooking $updateBooking,
        private ExportEventBookings $exportEventBookings,
        private ResolveBookingPaymentLink $resolveBookingPaymentLink,
        private SendBookingPaymentLink $sendBookingPaymentLink,
        private BookingAccess $bookingAccess,
    ) {
    }

    protected function bookingAccess(): BookingAccess
    {
        return $this->bookingAccess;
    }

    public function register(): void
    {
        $baseArgs = $this->getBaseArgs();

        register_rest_route('events/v3', '/bookings', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listBookings'],
                'permission_callback' => [$this, 'checkBookingListPermission'],
                'args'                => [
                    'event_id' => ['type' => 'integer', 'required' => false],
                    'status'   => ['type' => 'array', 'required' => false, 'items' => ['type' => 'integer']],
                    'search'   => ['type' => 'string', 'required' => false],
                    'gateway'  => ['type' => 'string', 'required' => false],
                    'page'     => ['type' => 'integer', 'required' => false, 'default' => 1],
                    'per_page' => ['type' => 'integer', 'required' => false, 'default' => 25],
                    'order_by' => [
                        'type'     => 'string',
                        'required' => false,
                        'default'  => 'date',
                        'enum'     => ['date', 'status', 'event_id'],
                    ],
                    'order'    => [
                        'type'     => 'string',
                        'required' => false,
                        'default'  => 'desc',
                        'enum'     => ['asc', 'desc'],
                    ],
                ],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createBooking'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'token'        => ['required' => true, 'type' => 'string'],
                    'event_id'     => ['required' => true, 'type' => 'integer'],
                    'registration' => ['required' => true, 'type' => 'object'],
                    'attendees'    => ['required' => true, 'type' => 'array'],
                    'gateway'      => ['required' => true, 'type' => 'string'],
					'consent'      => ['required' => true, 'type' => 'boolean'],
                    'coupon_code'     => ['required' => false, 'type' => 'string'],
                    'donation_amount' => ['required' => false, 'type' => 'integer'],
                ],
            ],
        ]);

        register_rest_route('events/v3', '/bookings/export', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'downloadEventBookingsExport'],
                'permission_callback' => [$this, 'checkBookingEventPermission'],
                'args'                => [
                    'event_id' => ['type' => 'integer', 'required' => true],
                    'include_attendees' => ['type' => 'boolean', 'required' => false, 'default' => false],
                    'status' => ['type' => 'array', 'required' => false, 'items' => ['type' => 'integer']],
                ],
            ],
        ]);

        register_rest_route('events/v3', '/bookings/(?P<uuid>[A-Za-z0-9-]{6,64})', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'editBooking'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => $baseArgs,
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'updateBooking'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => array_merge($baseArgs, [
                    'registration'  => ['required' => true, 'type' => 'object'],
                    'attendees'     => ['required' => true, 'type' => 'array'],
                    'gateway'       => ['required' => false, 'type' => 'string'],
                    'donation_cents' => ['required' => false, 'type' => 'integer', 'default' => 0],
                ]),
            ],
        ]);

        register_rest_route('events/v3', '/bookings/(?P<uuid>[A-Za-z0-9-]{6,64})/attendees', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'addAttendee'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => array_merge($baseArgs, [
                    'attendee' => ['required' => true, 'type' => 'object'],
                ]),
            ],
        ]);

        register_rest_route('events/v3', '/bookings/(?P<uuid>[A-Za-z0-9-]{6,64})/attendees/(?P<attendee_id>\d+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'updateAttendee'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => array_merge($baseArgs, [
                    'attendee_id' => ['required' => true, 'type' => 'integer'],
                    'attendee' => ['required' => true, 'type' => 'object'],
                ]),
            ],
        ]);

        register_rest_route('events/v3', '/bookings/(?P<uuid>[A-Za-z0-9-]{6,64})/payment-link', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'resolvePaymentLink'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => $baseArgs,
            ],
        ]);

        register_rest_route('events/v3', '/bookings/(?P<uuid>[A-Za-z0-9-]{6,64})/payment-link/send', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'sendPaymentLink'],
                'permission_callback' => [$this, 'checkBookingPermission'],
                'args'                => $baseArgs,
            ],
        ]);

    }

    public function listBookings(\WP_REST_Request $request): \WP_REST_Response
    {
        $eventIdParam = $request->get_param('event_id');
        $statusParam  = $request->get_param('status');

        $query = new BookingListRequest(
            eventId: $eventIdParam !== null ? EventId::from((int) $eventIdParam) : null,
            status: is_array($statusParam) ? array_map('intval', $statusParam) : null,
            search: $request->get_param('search'),
            gateway: $request->get_param('gateway'),
            page: (int) $request->get_param('page'),
            perPage: (int) $request->get_param('per_page'),
            orderBy: (string) $request->get_param('order_by'),
            order: (string) $request->get_param('order'),
            authorId: $this->bookingAccess->authorRestriction(),
        );

        $result = $this->listBookings->execute($query);

        $items = array_map(
            static fn ($item) => BookingListItemResource::fromDTO($item),
            $result->toArray()
        );

        $response = new \WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $result->pagination()->totalItems);
        $response->header('X-WP-TotalPages', (string) $result->pagination()->totalPages());

        if ($result->hasStatusCounts()) {
            $response->header('X-WP-StatusCounts', (string) json_encode($result->statusCounts()?->toArray()));
        }

        return $response;
    }

    public function editBooking(\WP_REST_Request $request): \WP_REST_Response
    {
        $userContext = \Contexis\Events\Shared\Infrastructure\Wordpress\UserContextFactory::createFromCurrentUser();
        $detail = $this->editBooking->execute((string) $request->get_param('uuid'), $userContext);

        return new \WP_REST_Response(EditBookingResource::fromDTO($detail), 200);
    }

    public function createBooking(\WP_REST_Request $request): \WP_REST_Response
    {
        $params = $request->get_params();

        $bookingRequest = new CreateBookingRequest(
            eventId: EventId::from((int) $params['event_id']),
            registration: (array) ($params['registration'] ?? []),
            attendees: (array) ($params['attendees'] ?? []),
            gateway: (string) ($params['gateway'] ?? ''),
			consent: (bool) ($params['consent'] ?? false),
            couponCode: isset($params['coupon_code']) ? (string) $params['coupon_code'] : null,
            donationAmount: isset($params['donation_amount']) ? (int) $params['donation_amount'] : 0,
            token: (string) ($params['token'] ?? ''),
        );

        try {
            $response = $this->createBooking->execute($bookingRequest);
            if ($response instanceof ExistingBookingNotice) {
                return new \WP_REST_Response(['notice' => $response->value], 200);
            }

            return new \WP_REST_Response(
                BookingCreatedResource::from(
                    $response->reference->toString(),
                    $response->transaction,
                    $response->emailResult,
                ),
                201
            );
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function updateBooking(\WP_REST_Request $request): \WP_REST_Response
    {
        $updateRequest = new UpdateBookingRequest(
            uuid: (string) $request->get_param('uuid'),
            registration: (array) $request->get_param('registration'),
            attendees: (array) $request->get_param('attendees'),
            donationCents: (int) $request->get_param('donation_cents'),
            gateway: $request->get_param('gateway') !== null
                ? (string) $request->get_param('gateway')
                : null,
        );

        try {
            $this->updateBooking->execute($updateRequest);
            return new \WP_REST_Response(null, 204);
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function addAttendee(\WP_REST_Request $request): \WP_REST_Response
    {
        try {
            $this->addBookingAttendee->execute(new AddBookingAttendeeRequest(
                reference: (string) $request->get_param('uuid'),
                attendee: (array) $request->get_param('attendee'),
            ));

            return new \WP_REST_Response(null, 204);
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function updateAttendee(\WP_REST_Request $request): \WP_REST_Response
    {
        try {
            $this->updateBookingAttendee->execute(new UpdateBookingAttendeeRequest(
                reference: (string) $request->get_param('uuid'),
                attendeeId: (int) $request->get_param('attendee_id'),
                attendee: (array) $request->get_param('attendee'),
            ));

            return new \WP_REST_Response(null, 204);
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function resolvePaymentLink(\WP_REST_Request $request): \WP_REST_Response
    {
        try {
            $transaction = $this->resolveBookingPaymentLink->execute((string) $request->get_param('uuid'));

            return new \WP_REST_Response(
                BookingTransactionResource::fromTransaction(
                    $transaction,
                    (string) $request->get_param('uuid'),
                ),
                200,
            );
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function sendPaymentLink(\WP_REST_Request $request): \WP_REST_Response
    {
        try {
            $response = $this->sendBookingPaymentLink->execute((string) $request->get_param('uuid'));

            return new \WP_REST_Response([
                'transaction' => BookingTransactionResource::fromTransaction(
                    $response->transaction,
                    (string) $request->get_param('uuid'),
                ),
                'warnings' => BookingEmailWarnings::messages($response->emailResult),
            ], 200);
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 422);
        }
    }

    public function downloadEventBookingsExport(\WP_REST_Request $request): \WP_REST_Response
    {
        $eventId = EventId::from((int) $request->get_param('event_id'));

        if ($eventId === null) {
            return new \WP_REST_Response(['message' => 'Invalid event ID.'], 400);
        }

        try {
			$statuses = array_values(array_filter(
				array_map(
					static fn (mixed $status): ?BookingStatus => BookingStatus::tryFrom((int) $status),
					(array) $request->get_param('status'),
				),
			));

			if ($statuses === []) {
				$statuses = [BookingStatus::APPROVED];
			}

            $export = $this->exportEventBookings->execute(
                $eventId,
                (bool) $request->get_param('include_attendees'),
				$statuses,
            );
        } catch (\DomainException $exception) {
            return new \WP_REST_Response(['message' => $exception->getMessage()], 404);
        }

        $sheets = $export->sheets;
        $firstSheet = array_shift($sheets);

        if ($firstSheet === null) {
            return new \WP_REST_Response(['message' => 'Export contains no sheets.'], 500);
        }

        $xlsx = SimpleXLSXGen::fromArray(SafeSpreadsheetRows::forXlsx($firstSheet->rows), $firstSheet->name);
        $this->applyExportSheetOptions($xlsx, $firstSheet->rows);

        foreach ($sheets as $sheet) {
            $xlsx->addSheet(SafeSpreadsheetRows::forXlsx($sheet->rows), $sheet->name);
            $this->applyExportSheetOptions($xlsx, $sheet->rows);
        }

        $xlsx->downloadAs(sanitize_file_name($export->fileName . '.xlsx'));
        exit;
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function applyExportSheetOptions(SimpleXLSXGen $xlsx, array $rows): void
    {
        if ($rows === [] || !isset($rows[0]) || count($rows[0]) === 0) {
            return;
        }

        $lastColumn = $this->spreadsheetColumnName(count($rows[0]));
        $lastRow = max(1, count($rows));

        $xlsx
            ->autoFilter(sprintf('A1:%s%d', $lastColumn, $lastRow))
            ->freezePanes('A2');
    }

    private function spreadsheetColumnName(int $columnNumber): string
    {
        $name = '';

        while ($columnNumber > 0) {
            $columnNumber--;
            $name = chr(65 + ($columnNumber % 26)) . $name;
            $columnNumber = intdiv($columnNumber, 26);
        }

        return $name;
    }
}
