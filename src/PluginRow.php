<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The "Setup" link on the plugin's row of the Plugins screen.
 *
 * Always there, whether or not anything is pending: dismissing the notice
 * must not strand the wizard.
 */
final class PluginRow {
    /** Wire one plugin. Called by Onboarder::register(). */
    public static function add(string $slug): void {
        add_filter('plugin_action_links_'.Onboarder::basename($slug), static fn ($links) => self::links($links, $slug));
    }

    /**
     * The row's links, with "Setup" first.
     *
     * @param mixed $links what WordPress and other plugins have so far
     *
     * @return mixed
     */
    public static function links($links, string $slug) {
        if (!\is_array($links) || !current_user_can('manage_options')) {
            return $links;
        }
        $left = Wizard::steps_left($slug);
        $label = $left
            /* translators: %s: number of setup steps left */
            ? \sprintf(_n('Setup (%s step left)', 'Setup (%s steps left)', $left, 'tangible-onboarder'), number_format_i18n($left))
            : __('Setup', 'tangible-onboarder');
        array_unshift($links, '<a href="'.esc_url(Wizard::setup_url($slug)).'">'.esc_html($label).'</a>');

        return $links;
    }
}
