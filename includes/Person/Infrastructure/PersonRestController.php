<?php

declare(strict_types=1);

namespace Contexis\Events\Person\Infrastructure;

/** Keeps the WordPress editor API for persons available to event editors. */
final class PersonRestController extends \WP_REST_Posts_Controller
{
    public function get_items_permissions_check($request)
    {
        if (!current_user_can('edit_posts')) {
            return new \WP_Error(
                'rest_forbidden',
                __('Sorry, you are not allowed to view persons.', 'ctx-events'),
                ['status' => rest_authorization_required_code()],
            );
        }

        return parent::get_items_permissions_check($request);
    }

    public function get_item_permissions_check($request)
    {
        if (!current_user_can('edit_posts')) {
            return new \WP_Error(
                'rest_forbidden',
                __('Sorry, you are not allowed to view persons.', 'ctx-events'),
                ['status' => rest_authorization_required_code()],
            );
        }

        return parent::get_item_permissions_check($request);
    }
}
