<?php
declare(strict_types=1);

namespace Contexis\Events\Person\Infrastructure;

use Contexis\Events\Event\Infrastructure\EventPost;
use Contexis\Events\Platform\Wordpress\Admin\AdminMenu;
use Contexis\Events\Shared\Infrastructure\Abstracts\PostType;
use Contexis\Events\Shared\Infrastructure\Contracts\HasHooks;
use Contexis\Events\Shared\Infrastructure\Contracts\HasMetaData;
use Contexis\Events\Shared\Infrastructure\Contracts\HasTaxonomies;

class PersonPost extends PostType implements HasMetaData, HasTaxonomies, HasHooks
{
    public const POST_TYPE = 'ctx-event-person';
    public const CATEGORY = 'ctx-event-person-category';

    public function registerPostType(): void
    {
        $args = apply_filters(self::POST_TYPE, [
            'public' => false,
            'hierarchical' => false,
            'show_in_rest' => true,
			'rest_controller_class' => PersonRestController::class,
            'show_in_admin_bar' => true,
            'show_ui' => true,
			'show_in_menu' => AdminMenu::MENU_SLUG,
            'show_in_nav_menus' => true,
            'can_export' => true,
            'publicly_queryable' => false,
            'rewrite' => ['slug' => 'event-contact', 'with_front' => false],
            'query_var' => false,
            'has_archive' => false,
            'template_lock' => 'all',
            'template' => [
                ['ctx-events/person-editor', []],
            ],
            'supports' => ['thumbnail', 'editor', 'excerpt', 'custom-fields', 'revisions'],
            'label' => __('Persons', 'ctx-events'),
            'description' => __('Person for an event.', 'ctx-events'),
            'labels' => [
                'name' => __('Persons', 'ctx-events'),
                'singular_name' => __('Person', 'ctx-events'),
                'menu_name' => __('Persons', 'ctx-events'),
                'add_new' => __('Add Person', 'ctx-events'),
                'add_new_item' => __('Add New Person', 'ctx-events'),
                'edit' => __('Edit', 'ctx-events'),
                'edit_item' => __('Edit Person', 'ctx-events'),
                'new_item' => __('New Person', 'ctx-events'),
                'view' => __('View', 'ctx-events'),
                'view_item' => __('View Person', 'ctx-events'),
                'search_items' => __('Search Person', 'ctx-events'),
                'not_found' => __('No Person Found', 'ctx-events'),
                'not_found_in_trash' => __('No Person Found in Trash', 'ctx-events'),
                'parent' => __('Parent Person', 'ctx-events'),
            ],
        ]);

        register_post_type(self::POST_TYPE, $args);
    }

    public function registerMeta(): void
    {
        PersonMeta::registerAll(self::POST_TYPE);
    }

    public function registerHooks(): void
    {
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', [$this, 'filterColumns']);
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', [$this, 'renderColumn'], 10, 2);
        add_filter('post_row_actions', [$this, 'filterRowActions'], 10, 2);
        add_filter('rest_pre_insert_' . self::POST_TYPE, [$this, 'setTitleFromName'], 10, 2);
    }

    public function setTitleFromName(\stdClass $preparedPost, \WP_REST_Request $request): \stdClass
    {
        $meta = $request->get_param('meta');
        $meta = is_array($meta) ? $meta : [];
        $postId = (int) $request->get_param('id');
        $parts = [];

        foreach ([PersonMeta::PREFIX, PersonMeta::FIRST_NAME, PersonMeta::LAST_NAME, PersonMeta::SUFFIX] as $key) {
            $value = $meta[$key] ?? ($postId > 0 ? get_post_meta($postId, $key, true) : '');
            $value = trim((string) $value);

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        if ($parts !== []) {
            $preparedPost->post_title = implode(' ', $parts);
        }

        return $preparedPost;
    }

    public function registerTaxonomies(): void
    {

        register_taxonomy(self::CATEGORY, [self::POST_TYPE], [
            'hierarchical' => true,
            'public' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => ['slug' => EventPost::POST_TYPE . '/person-categories', 'hierarchical' => true,'with_front' => false],
            'show_in_nav_menus' => true,
            'label' => __('Person Categories', 'ctx-events'),
            'singular_label' => __('Person Category', 'ctx-events'),
            'labels' => [
                'name' => __('Person Categories', 'ctx-events'),
                'singular_name' => __('Person Category', 'ctx-events'),
                'search_items' => __('Search Person Categories', 'ctx-events'),
                'popular_items' => __('Popular Person Categories', 'ctx-events'),
                'all_items' => __('All Person Categories', 'ctx-events'),
                'parent_items' => __('Parent Person Categories', 'ctx-events'),
                'parent_item_colon' => __('Parent Person Category:', 'ctx-events'),
                'edit_item' => __('Edit Person Category', 'ctx-events'),
                'update_item' => __('Update Person Category', 'ctx-events'),
                'add_new_item' => __('Add New Person Category', 'ctx-events'),
                'new_item_name' => __('New Person Category Name', 'ctx-events'),
                'separate_items_with_commas' => __('Separate person categories with commas', 'ctx-events'),
                'add_or_remove_items' => __('Add or remove persons', 'ctx-events'),
                'choose_from_the_most_used' => __('Choose from most used person categories', 'ctx-events'),
            ]
        ]);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function filterColumns(array $columns): array
    {
        $date = $columns['date'] ?? __('Date', 'ctx-events');

        return [
            'cb' => $columns['cb'] ?? '<input type="checkbox" />',
            'photo' => __('Photo', 'ctx-events'),
            'title' => $columns['title'] ?? __('Title', 'ctx-events'),
            'email' => __('Email', 'ctx-events'),
            'phone' => __('Phone', 'ctx-events'),
            'organization' => __('Organization', 'ctx-events'),
            self::CATEGORY => $columns[self::CATEGORY] ?? __('Categories', 'ctx-events'),
            'date' => $date,
        ];
    }

    public function renderColumn(string $column, int $postId): void
    {
        switch ($column) {
            case 'photo':
                $thumbnail = get_the_post_thumbnail(
                    $postId,
                    [48, 48],
                    [
                        'style' => 'width:48px;height:48px;object-fit:cover;border-radius:4px;',
                    ]
                );

                echo $thumbnail ?: '&#8212;';
                break;

            case 'email':
                $email = (string) get_post_meta($postId, PersonMeta::EMAIL, true);

                if ($email === '') {
                    echo '—';
                    break;
                }

                printf(
                    '<a href="%1$s">%2$s</a>',
                    esc_url('mailto:' . $email),
                    esc_html($email),
                );
                break;

            case 'phone':
                echo esc_html((string) get_post_meta($postId, PersonMeta::PHONE, true) ?: '—');
                break;

            case 'organization':
                echo esc_html((string) get_post_meta($postId, PersonMeta::ORGANIZATION, true) ?: '—');
                break;
        }
    }

    /**
     * @param array<string, string> $actions
     * @param \WP_Post $post
     * @return array<string, string>
     */
    public function filterRowActions(array $actions, \WP_Post $post): array
    {
        if ($post->post_type !== self::POST_TYPE) {
            return $actions;
        }

        unset($actions['inline hide-if-no-js']);

        return $actions;
    }
}
