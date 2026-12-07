<?php
declare(strict_types=1);

namespace Contexis\Events\Event\Infrastructure;

use Contexis\Events\Event\Application\Contracts\EventOptions;
use Contexis\Events\Event\Infrastructure\EventMeta;
use Contexis\Events\Platform\Wordpress\PluginInfo;
use Contexis\Events\Shared\Infrastructure\Abstracts\PostType;
use Contexis\Events\Shared\Infrastructure\Contracts\HasHooks;
use Contexis\Events\Shared\Infrastructure\Contracts\HasMetaData;
use Contexis\Events\Shared\Infrastructure\Contracts\HasPatterns;
use Contexis\Events\Shared\Infrastructure\Contracts\HasTaxonomies;

class EventPost extends PostType implements HasTaxonomies, HasMetaData, HasPatterns, HasHooks
{
    public const POST_TYPE = "ctx-event";
    public const CATEGORIES = 'ctx-event-categories';
    private const REWRITE_RULES_VERSION = '2';
    private const REWRITE_RULES_OPTION = 'ctx_events_event_rewrite_rules_version';
    
	public function __construct(
		private readonly EventHooks $hooks,
		private readonly EventOptions $options,
		private readonly EventEditorTemplateProvider $editorTemplateProvider,
	)
	{
		
	}

    public function getSlug(string $suffix = ''): string
    {
        return $this->options->getEventsSlug() . $suffix;
    }

    public function registerTaxonomies(): void
    {
        EventTaxonomy::register($this->getSlug());
    }

    public function registerPostType(): void
    {
        $labels = [
            'name' => __('Events', 'ctx-events'),
            'singular_name' => __('Event', 'ctx-events'),
            'menu_name' => __('Events', 'ctx-events'),
            'add_new_item' => __('Add New Event', 'ctx-events'),
            'edit' => __('Edit', 'ctx-events'),
            'edit_item' => __('Edit Event', 'ctx-events'),
            'view' => __('View', 'ctx-events'),
            'view_item' => __('View Event', 'ctx-events'),
            'search_items' => __('Search Events', 'ctx-events'),
            'not_found' => __('No Events Found', 'ctx-events'),
            'not_found_in_trash' => __('No Events Found in Trash', 'ctx-events'),
            'parent' => __('Parent Event', 'ctx-events'),
        ];

        $event_post_type = [
            'public' => true,
            'hierarchical' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_rest' => true,
            'show_in_nav_menus' => true,
			'show_in_admin_bar' => true,
            'can_export' => true,
            'exclude_from_search' => false,
            'publicly_queryable' => true,
            'rewrite' => ['slug' => $this->getSlug(), 'with_front' => false],
            'has_archive' => false,
            'supports' => ['title','editor','excerpt','thumbnail','author','custom-fields'],
			'template' => $this->editorTemplateProvider->get(),
            'label' => __('Events', 'ctx-events'),
            'description' => __('Display events on your blog.', 'ctx-events'),
            'labels' => $labels,
            'menu_icon' => 'dashicons-calendar-alt'
        ];
        register_post_type(self::POST_TYPE, $event_post_type);
		
		register_post_status('cancelled', [
			'label'                     => _x('Cancelled', 'post status', 'ctx-events'),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of cancelled events. */
			'label_count'               => _n_noop('Cancelled <span class="count">(%s)</span>', 'Cancelled <span class="count">(%s)</span>', 'ctx-events'),
		]);
		
    }

    public function registerMeta(): void
    {
        EventMeta::registerAll(self::POST_TYPE);
    }

    public function registerPatterns(): void
    {
        EventPatterns::register();
    }

	public function registerHooks(): void
	{
		$this->hooks->register();

		add_action('init', [$this, 'maybeFlushRewriteRules'], 99);
		add_action(
			'update_option_' . WpEventOptions::EVENT_SLUG,
			[$this, 'flushRewriteRulesAfterSlugUpdate'],
			10,
			2,
		);
		
	}

	public function maybeFlushRewriteRules(): void
	{
		if (get_option(self::REWRITE_RULES_OPTION) === self::REWRITE_RULES_VERSION) {
			return;
		}

		flush_rewrite_rules(false);
		update_option(self::REWRITE_RULES_OPTION, self::REWRITE_RULES_VERSION);
	}

	public function flushRewriteRulesAfterSlugUpdate(mixed $oldValue, mixed $newValue): void
	{
		if ($oldValue === $newValue) {
			return;
		}

		$this->registerPostType();
		$this->registerTaxonomies();
		flush_rewrite_rules(false);
		update_option(self::REWRITE_RULES_OPTION, self::REWRITE_RULES_VERSION);
	}

}
