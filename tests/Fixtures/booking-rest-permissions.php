<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Presentation\BookingAccess;
use Contexis\Events\Booking\Presentation\BookingActionController;
use Contexis\Events\Booking\Presentation\BookingController;
use Contexis\Events\Booking\Presentation\BookingNoteController;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Tests\Support\FakeMailBookingFactory;

final class WP_REST_Server { public const string READABLE = 'GET'; }
final class WP_REST_Request
{
    public function __construct(private array $params = []) {}
    public function get_param(string $key): mixed { return $this->params[$key] ?? null; }
}
final class WP_Post
{
    public string $post_type = 'ctx-event';
    public function __construct(public int $post_author) {}
}

$GLOBALS['booking_routes'] = [];
$GLOBALS['booking_capabilities'] = [];
$GLOBALS['booking_user_id'] = 0;
function register_rest_route(string $namespace, string $route, array $args): void {
    $key = $namespace . $route;
    $GLOBALS['booking_routes'][$key] = [...($GLOBALS['booking_routes'][$key] ?? []), ...$args];
}
function current_user_can(string $capability, mixed ...$args): bool { return in_array($capability, $GLOBALS['booking_capabilities'], true); }
function get_current_user_id(): int { return $GLOBALS['booking_user_id']; }
function get_post(int $id): ?WP_Post { return match ($id) { 101 => new WP_Post(12), 202 => new WP_Post(99), default => null }; }
function __return_true(): bool { return true; }

$repository = Mockery::mock(BookingRepository::class);
$repository->shouldReceive('findByReference')->andReturnUsing(static fn (string $reference) => match ($reference) {
    'OWN123' => FakeMailBookingFactory::create(EventId::from(101)),
    'FOREIGN123' => FakeMailBookingFactory::create(EventId::from(202)),
    default => null,
});
$access = new BookingAccess($repository);
foreach ([BookingController::class, BookingActionController::class, BookingNoteController::class] as $class) {
    $reflection = new ReflectionClass($class);
    $controller = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('bookingAccess')->setValue($controller, $access);
    $controller->register();
}

$own = new WP_REST_Request(['uuid' => 'OWN123', 'event_id' => 101]);
$foreign = new WP_REST_Request(['uuid' => 'FOREIGN123', 'event_id' => 202]);
$missing = new WP_REST_Request(['uuid' => 'MISSING', 'event_id' => 999]);
foreach ($GLOBALS['booking_routes'] as $route => $definitions) {
    foreach ($definitions as $definition) {
        $permission = $definition['permission_callback'];
        if ($permission === '__return_true') {
            if ($route !== 'events/v3/bookings' || $definition['methods'] !== 'POST') throw new RuntimeException('Unexpected public booking route.');
            continue;
        }
        $list = $route === 'events/v3/bookings';
        foreach ([[], ['read'], ['edit_posts']] as $capabilities) {
            $GLOBALS['booking_user_id'] = $capabilities === [] ? 0 : 7;
            $GLOBALS['booking_capabilities'] = $capabilities;
            if ($permission($own) !== false) throw new RuntimeException("Unauthorised access to {$route}.");
        }
        $GLOBALS['booking_user_id'] = 12;
        $GLOBALS['booking_capabilities'] = ['read', 'edit_posts', 'edit_published_posts', 'edit_post'];
        if ($permission($own) !== true) throw new RuntimeException("Author denied own booking at {$route}.");
        if (!$list && ($permission($foreign) !== false || $permission($missing) !== false)) throw new RuntimeException("Author accessed another event at {$route}.");
        $GLOBALS['booking_user_id'] = 1;
        $GLOBALS['booking_capabilities'] = ['manage_options'];
        if ($permission($own) !== true || $permission($foreign) !== true) throw new RuntimeException("Admin denied access to {$route}.");
    }
}
$GLOBALS['booking_capabilities'] = ['edit_posts', 'edit_published_posts'];
$GLOBALS['booking_user_id'] = 12;
if ($access->authorRestriction()?->toInt() !== 12) throw new RuntimeException('Author booking list is not scoped.');
$GLOBALS['booking_capabilities'] = ['manage_options'];
if ($access->authorRestriction() !== null) throw new RuntimeException('Admin booking list is unexpectedly scoped.');
