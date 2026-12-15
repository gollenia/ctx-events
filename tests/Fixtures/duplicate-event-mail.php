<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Event\Infrastructure\EventDuplicatePost;
use Contexis\Events\Event\Infrastructure\EventMeta;
use Contexis\Events\Event\Infrastructure\EventPost;

final class WP_Post
{
    public string $post_type = EventPost::POST_TYPE;
    public string $post_title = 'Event';
    public string $post_content = '';
    public string $post_excerpt = '';
    public int $post_author = 1;
    public int $post_parent = 0;
    public int $menu_order = 0;
    public string $comment_status = 'closed';
    public string $ping_status = 'closed';
    public string $post_password = '';
    public string $to_ping = '';
    public string $pinged = '';

    public function __construct(public int $ID) {}
}

$templates = [
    ['key' => 'booking_confirmed', 'subject' => 'Welcome "friend"', 'body' => '{"type":"doc","content":[{"text":"A \\"quoted\\" path C:\\\\events"}]}', 'enabled' => false, 'attachIcal' => true],
    ['key' => 'admin_booking_cancelled', 'subject' => "Participant's booking", 'body' => 'Admin message'],
];
$GLOBALS['posts'] = [1 => new WP_Post(1)];
$GLOBALS['metadata'] = [1 => [EventMeta::EVENT_START => '2026-12-10T09:00', EventMeta::BOOKING_MAILS => $templates]];

function get_post(int $id): ?WP_Post { return $GLOBALS['posts'][$id] ?? null; }
function __(string $text, string $domain): string { return $text; }
function get_current_user_id(): int { return 1; }
function wp_slash(mixed $value): mixed { return is_array($value) ? array_map('wp_slash', $value) : (is_string($value) ? addslashes($value) : $value); }
function wp_unslash(mixed $value): mixed { return is_array($value) ? array_map('wp_unslash', $value) : (is_string($value) ? stripslashes($value) : $value); }
function wp_insert_post(array $post, bool $error): int { $id = count($GLOBALS['posts']) + 1; $GLOBALS['posts'][$id] = new WP_Post($id); return $id; }
function is_wp_error(mixed $value): bool { return false; }
function get_object_taxonomies(string $postType, string $output): array { return []; }
function get_post_meta(int $postId, string $key = '', bool $single = false): mixed {
    if ($key !== '') return $GLOBALS['metadata'][$postId][$key] ?? '';
    return array_map(static fn (mixed $value): array => [is_array($value) ? serialize($value) : $value], $GLOBALS['metadata'][$postId] ?? []);
}
function maybe_unserialize(mixed $value): mixed { return is_string($value) && str_starts_with($value, 'a:') ? unserialize($value) : $value; }
function delete_post_meta(int $postId, string $key): bool { unset($GLOBALS['metadata'][$postId][wp_unslash($key)]); return true; }
function add_post_meta(int $postId, string $key, mixed $value): bool { $GLOBALS['metadata'][$postId][wp_unslash($key)] = wp_unslash($value); return true; }
function update_post_meta(int $postId, string $key, mixed $value): bool { $GLOBALS['metadata'][$postId][$key] = wp_unslash($value); return true; }
function wp_timezone(): DateTimeZone { return new DateTimeZone('Europe/Vienna'); }

$duplicate = new EventDuplicatePost();
$first = $duplicate->duplicateAt(1, new DateTimeImmutable('2027-01-15'));
$second = $duplicate->duplicateAt(1, new DateTimeImmutable('2027-01-22'));
if ($first === null || $second === null || get_post_meta($first, EventMeta::BOOKING_MAILS, true) !== $templates || get_post_meta($second, EventMeta::BOOKING_MAILS, true) !== $templates) {
    throw new RuntimeException('Duplicated email templates differ from the original.');
}
$GLOBALS['metadata'][$first][EventMeta::BOOKING_MAILS][0]['subject'] = 'Changed copy';
if (get_post_meta(1, EventMeta::BOOKING_MAILS, true) !== $templates || get_post_meta($second, EventMeta::BOOKING_MAILS, true) !== $templates) {
    throw new RuntimeException('Changing one event affected another event.');
}
