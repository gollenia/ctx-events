<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Person\Infrastructure\PersonPost;
use Contexis\Events\Person\Infrastructure\PersonRestController;
use Contexis\Events\Person\Presentation\PersonController;

final class WP_Error { public function __construct(public string $code, public string $message, public array $data) {} }
class WP_REST_Posts_Controller {
    public function get_items_permissions_check($request) { return true; }
    public function get_item_permissions_check($request) { return true; }
}
final class WP_REST_Server { public const string READABLE = 'GET'; }
final class WP_REST_Request {
    public function __construct(private int $id) {}
    public function get_param(string $key): mixed { return $key === 'id' ? $this->id : null; }
}
final class WP_Post {
    public function __construct(public int $ID, public string $post_type) {}
}
$GLOBALS['person_caps'] = [];
$GLOBALS['person_route'] = [];
function current_user_can(string $capability, mixed ...$args): bool { return in_array($capability, $GLOBALS['person_caps'], true); }
function get_post(int $id): ?WP_Post { return match ($id) { 10 => new WP_Post(10, PersonPost::POST_TYPE), 20 => new WP_Post(20, 'post'), default => null }; }
function __(string $text, string $domain = ''): string { return $text; }
function rest_authorization_required_code(): int { return 401; }
function register_rest_route(string $namespace, string $route, array $args): void { $GLOBALS['person_route'] = $args; }

$custom = (new ReflectionClass(PersonController::class))->newInstanceWithoutConstructor();
$custom->register();
$permission = $GLOBALS['person_route']['permission_callback'];
$core = (new ReflectionClass(PersonRestController::class))->newInstanceWithoutConstructor();
$request = new WP_REST_Request(10);
if ($permission($request) !== false || !($core->get_items_permissions_check($request) instanceof WP_Error) || !($core->get_item_permissions_check($request) instanceof WP_Error)) {
    throw new RuntimeException('An anonymous request can read the person endpoints.');
}
$GLOBALS['person_caps'] = ['edit_posts', 'edit_post'];
if ($permission($request) !== true || $core->get_items_permissions_check($request) !== true || $core->get_item_permissions_check($request) !== true) {
    throw new RuntimeException('An authorised editor cannot use the person endpoints.');
}
if ($permission(new WP_REST_Request(20)) !== false || $permission(new WP_REST_Request(30)) !== false) {
    throw new RuntimeException('A non-person post or missing person was accepted.');
}
