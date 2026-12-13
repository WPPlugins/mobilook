<?php
namespace Pagup\Mobilook\Controllers;

use Pagup\Mobilook\Core\Option;
use Pagup\Mobilook\Core\Plugin;
use Pagup\Mobilook\Traits\SanitizationTrait;
use Pagup\Mobilook\Traits\PostTypeHelperTrait;
use Pagup\Mobilook\Traits\PluginHelperTrait;
use Pagup\Mobilook\Traits\NotificationHelperTrait;

class SettingsController
{
    use SanitizationTrait, PostTypeHelperTrait, PluginHelperTrait, NotificationHelperTrait;

    private const FORM_FIELDS = [
        'post_types' => 'list',
        'disable_devices' => 'list',
        'viewport' => 'string',
        'disable_debugging' => 'string',
        'remove_settings' => 'string',
    ];

    /**
     * Adds the settings menu page.
     */
    public function add_settings(): void
    {
        add_menu_page(
            __('Mobilook Settings', 'mobilook'),
            __('Mobilook', 'mobilook'),
            'manage_options',
            'mobilook',
            [$this, 'page'],
            'data:image/svg+xml;base64,CjxzdmcgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB4bWxuczp4bGluaz0iaHR0cDovL3d3dy53My5vcmcvMTk5OS94bGluayIgdmlld0JveD0iMCAwIDI0IDI0Ij4KICAgIDxwYXRoIGQ9Ik0xNiAxSDhDNi4zNCAxIDUgMi4zNCA1IDR2MTZjMCAxLjY2IDEuMzQgMyAzIDNoOGMxLjY2IDAgMy0xLjM0IDMtM1Y0YzAtMS42Ni0xLjM0LTMtMy0zem0xIDE3SDdWNGgxMHYxNHptLTMgM2gtNHYtMWg0djF6IiBmaWxsPSJjdXJyZW50Q29sb3IiPjwvcGF0aD4KPC9zdmc+Cg=='
        );
    }

    /**
     * Renders the settings page.
     */
    public function page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'mobilook'));
        }

        if (!current_user_can('unfiltered_html')) {
            wp_die(esc_html__('Sorry, you are not allowed to edit this page. Ask your administrator for assistance.', 'mobilook'));
        }

        if (MOBILOOK_PLUGIN_MODE !== 'production') {
            echo wp_kses($this->devNotification(), [
                'div' => ['class' => true, 'role' => true, 'style' => true],
                'span' => ['class' => true],
                'i' => ['class' => true],
                'svg' => ['style' => true, 'xmlns' => true, 'viewbox' => true],
                'path' => ['d' => true, 'fill' => true],
            ]);
        }

        $post_types = $this->cpts(['attachment']);
        $options = array_intersect_key(Option::all(), self::FORM_FIELDS);

        $options['post_types'] = $this->get_allowed_post_types();
        $options['disable_devices'] = $this->unserialize($options, 'disable_devices');

        wp_localize_script('mobilook__main', 'mobilook_main_data', [
            'post_types' => $post_types,
            'options' => $options,
            'home_url' => home_url(),
            'onboarding' => get_option('mobilook_tour'),
            'assets' => plugins_url('assets', dirname(__FILE__)),
            'pro' => mobilook_fs()->can_use_premium_code() ? '1' : '0',
            'plugins' => $this->installable_plugins(),
            'language' => get_locale(),
            'nonce' => wp_create_nonce('mobilook__nonce'),
            'purchase_url' => mobilook_fs()->get_upgrade_url(),
            'recommendations' => $this->recommendations_list(),
        ]);

        echo '<div id="mobilook__app"></div>';
    }

    /**
     * Handles saving options via AJAX.
     */
    public function save_options(): void
    {
        if (!check_ajax_referer('mobilook__nonce', 'nonce', false)) {
            wp_send_json_error('Invalid nonce', 401);
            return;
        }
        if (!Plugin::current_user_can_manage_options()) {
            return;
        }

        if (!isset($_POST['options']) || !is_array($_POST['options'])) {
            wp_send_json_error(__('Error Saving Options', 'mobilook'), 400);
            return;
        }
        $input = map_deep(wp_unslash($_POST['options']), 'sanitize_text_field');
        // Older forms post the entire option. Keep stored legacy values intact
        // and never restore omitted form fields (an empty list is not sent).
        $legacy = array_diff_key(Option::all(), self::FORM_FIELDS);
        $input = array_diff_key($input, $legacy);
        if (!$this->valid_options_shape($input)) {
            wp_send_json_error(__('Error Saving Options', 'mobilook'), 400);
            return;
        }

        $safe = ["remove_settings", "allow"];
        $options = $this->sanitize_options($input, $safe);

        $result = update_option('mobilook', $options + $legacy);

        if ($result) {
            wp_send_json_success([
                'options' => $options,
                'message' => __('Saved Successfully', 'mobilook'),
            ]);
        } else {
            wp_send_json_error([
                'options' => $options,
                'message' => __('Error Saving Options', 'mobilook')
            ]);
        }
    }

    // The form omits empty lists. Reject malformed lists before serialization.
    private function valid_options_shape(array $options): bool
    {
        foreach ($options as $key => $value) {
            $type = self::FORM_FIELDS[$key] ?? null;
            if ($type === 'list') {
                if (!is_array($value) || array_values($value) !== $value || array_filter($value, 'is_string') !== $value) {
                    return false;
                }
            } elseif ($type !== 'string' || !is_string($value)) {
                return false;
            }
        }
        return !empty($options);
    }

    /**
     * Handles the onboarding process via AJAX.
     */
    public function onboarding(): void
    {
        if (!check_ajax_referer('mobilook__nonce', 'nonce', false)) {
            wp_send_json_error('Invalid nonce', 401);
            return;
        }
        if (!Plugin::current_user_can_manage_options()) {
            return;
        }

        $closed = isset($_POST['closed'])
            ? filter_var(wp_unslash($_POST['closed']), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;
        if ($closed === null) {
            wp_send_json_error(__('Error Saving Tour closed value', 'mobilook'), 400);
            return;
        }
        $result = update_option('mobilook_tour', $closed);

        if ($result) {
            wp_send_json_success([
                'mobilook_tour' => get_option('mobilook_tour'),
                'message' => __('Tour closed value saved successfully', 'mobilook'),
            ]);
        } else {
            wp_send_json_error([
                'mobilook_tour' => get_option('mobilook_tour'),
                'message' => __('Error Saving Tour closed value', 'mobilook')
            ]);
        }
    }
}
