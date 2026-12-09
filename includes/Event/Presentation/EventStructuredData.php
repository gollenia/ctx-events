<?php

declare(strict_types=1);

namespace Contexis\Events\Event\Presentation;

use Contexis\Events\Event\Application\DTOs\EventIncludeRequest;
use Contexis\Events\Event\Application\UseCases\GetEvent;
use Contexis\Events\Event\Domain\Enums\EventStatus;
use Contexis\Events\Event\Infrastructure\EventPost;
use Contexis\Events\Shared\Application\ValueObjects\UserContext;
use Contexis\Events\Shared\Infrastructure\Contracts\Registrar;

final readonly class EventStructuredData implements Registrar
{
    public function __construct(private GetEvent $getEvent, private EventStructuredDataMapper $mapper)
    {
    }

    public function hook(): void
    {
        add_action('wp_head', [$this, 'render']);
    }

    public function render(): void
    {
        if (!is_singular(EventPost::POST_TYPE) || is_preview() || post_password_required()) {
            return;
        }

        $postId = get_queried_object_id();
        if (get_post_status($postId) !== 'publish' || get_post_field('post_password', $postId) !== '') {
            return;
        }

        $event = $this->getEvent->execute($postId, new EventIncludeRequest(location: true, image: true), new UserContext());
        $url = get_permalink($postId);
        if ($event === null || $event->status !== EventStatus::Published || !is_string($url) || $url === '') {
            return;
        }

        $data = $this->mapper->map($event, $url);
        if ($data === null) {
            return;
        }

        $json = wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($json)) {
            echo '<script type="application/ld+json">' . $json . "</script>\n";
        }
    }
}
