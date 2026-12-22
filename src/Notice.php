<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The "setup pending" notice: the way back in for someone who left setup
 * before the end.
 *
 * It shows to admins on every wp-admin page but the plugin's own setup page,
 * while the plugin still has something to ask. It is worked out again on each
 * load, so finishing setup removes it without a dismissal being recorded.
 * Closing it is remembered for the site, not per person: setup is the site's.
 *
 * Others can change it through `tangible_onboarder_notice`
 * ($notice, $plugin_name, $facts), where $notice is:
 *
 *   steps   how many steps are left
 *   sticky  true to take the close button away and ignore an earlier
 *           dismissal, for something worth insisting on. Default false
 *   text    what is left to do, in place of "setup has N steps left."
 *           Plain text, already translated. Default null
 *
 * Returning anything but an array hides the notice.
 */
final class Notice {
    /** The filter that reshapes or hides a plugin's notice. */
    public const FILTER = 'tangible_onboarder_notice';

    /** Option holding the notices closed on this site: name => time. */
    public const DISMISSED = 'tangible_onboarder_notice_dismissed';

    /** The admin-ajax action that records a dismissal; the plugin's name is added for its nonce. */
    public const ACTION = 'tangible_onboarder_dismiss_notice';

    private static bool $door_open = false;

    /** Wire one plugin. Called by Onboarder::register(). */
    public static function add(string $slug): void {
        add_action('admin_notices', static function () use ($slug): void {
            self::render($slug);
        });
        if (!self::$door_open) {
            self::$door_open = true;
            add_action('wp_ajax_'.self::ACTION, [self::class, 'handle_dismiss']);
        }
    }

    /**
     * What the notice says for one plugin on this request, or null when
     * there is none to show.
     *
     * @return array{steps: int, sticky: bool, text: ?string}|null
     */
    public static function pending(string $slug): ?array {
        if (!current_user_can('manage_options') || Onboarder::is_disabled() || null === Onboarder::plugin($slug)) {
            return null;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compares the page being shown with a fixed value.
        if (isset($_GET['page']) && Wizard::setup_slug($slug) === $_GET['page']) {
            return null;
        }
        $facts = Wizard::facts($slug);
        $steps = \count(Wizard::pending_questions(Plan::resolve($slug, $facts)));
        if (0 === $steps) {
            return null;
        }
        $notice = apply_filters(self::FILTER, ['steps' => $steps, 'sticky' => false, 'text' => null], $slug, $facts);
        if (!\is_array($notice)) {
            return null;
        }
        $sticky = !empty($notice['sticky']);
        if (!$sticky && self::is_dismissed($slug)) {
            return null;
        }
        $text = $notice['text'] ?? null;

        return [
            'steps' => $steps,
            'sticky' => $sticky,
            'text' => \is_string($text) && '' !== $text ? $text : null,
        ];
    }

    public static function is_dismissed(string $slug): bool {
        $map = get_option(self::DISMISSED, []);

        return \is_array($map) && !empty($map[$slug]);
    }

    public static function dismiss(string $slug): void {
        $map = get_option(self::DISMISSED, []);
        if (!\is_array($map)) {
            $map = [];
        }
        if (!empty($map[$slug])) {
            return;
        }
        $map[$slug] = time();
        update_option(self::DISMISSED, $map, false);
    }

    /** The nonce action for closing one plugin's notice. */
    public static function nonce_action(string $slug): string {
        return self::ACTION.'__'.$slug;
    }

    public static function render(string $slug): void {
        $notice = self::pending($slug);
        if (null === $notice) {
            return;
        }
        $steps = $notice['steps'];
        $what = $notice['text']
            /* translators: %s: number of setup steps left */
            ?? \sprintf(_n('setup has %s step left.', 'setup has %s steps left.', $steps, 'tangible-onboarder'), number_format_i18n($steps));
        /* translators: 1: plugin name, 2: what is left to do, a sentence */
        $line = \sprintf(esc_html__('%1$s: %2$s', 'tangible-onboarder'), '<strong>'.esc_html(Onboarder::title($slug)).'</strong>', esc_html($what));
        if ($notice['sticky']) {
            echo '<div class="notice notice-warning">';
        } else {
            wp_enqueue_script('tangible-onboarder-notice', Screen::asset_url('notice.js'), [], null, true); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versioned by modification time, in asset_url().
            echo '<div class="notice notice-info is-dismissible" data-tangible-onboarder-notice="'.esc_attr($slug).'"'
                .' data-url="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce(self::nonce_action($slug))).'">';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both parts of $line are escaped where it is built.
        echo '<p>'.$line.' <a href="'.esc_url(Wizard::setup_url($slug)).'">'.esc_html__('Continue setup', 'tangible-onboarder').'</a></p></div>';
    }

    /** The close button's door: nonce, capability, then the record. */
    public static function handle_dismiss(): never {
        $slug = isset($_POST['plugin']) && \is_string($_POST['plugin']) ? sanitize_key(wp_unslash($_POST['plugin'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked on the next line; its action needs this value.
        check_ajax_referer(self::nonce_action($slug));
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        if (null === Onboarder::plugin($slug)) {
            wp_send_json_error(null, 400);
        }
        self::dismiss($slug);
        wp_send_json_success();
    }
}
