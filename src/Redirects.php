<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The two ways a person is sent to setup without asking: once after they
 * activate the plugin, and after an update the plugin set a trap for.
 *
 * Both happen on `admin_init`, in this order for each plugin:
 *
 *   1   bring over what the framework's onboarder recorded, the first time
 *   5   was the plugin just activated? is this load an update? fire its traps
 *   10  the activation redirect
 *   11  the trap redirect: activation wins a tie, and the trap waits a load
 *
 * A redirect needs someone who can act on it: an admin, on a page load, in
 * this site's own wp-admin. It never happens for a plugin with nothing left
 * to ask.
 */
final class Redirects {
    private static bool $listening = false;

    /** @var array<string, true> the plugins found just activated on this request */
    private static array $just_activated = [];

    /** Wire one plugin. Called by Onboarder::register(). */
    public static function add(string $slug): void {
        if (!self::$listening) {
            self::$listening = true;
            add_action('activated_plugin', [Activation::class, 'record'], 10, 2);
            add_action('deactivated_plugin', [Activation::class, 'forget'], 10, 2);
            // Keep the snapshot current on every admin load, not only when a wizard asks.
            add_action('admin_init', [Activation::class, 'newly_active'], 0, 0);
        }
        add_action('admin_init', static function () use ($slug): void {
            FrameworkRecords::carry_over($slug);
        }, 1);
        add_action('admin_init', static function () use ($slug): void {
            self::notice_changes($slug);
        }, 5);
        add_action('admin_init', static function () use ($slug): void {
            if (self::after_activation($slug)) {
                self::go($slug);
            }
        }, 10);
        add_action('admin_init', static function () use ($slug): void {
            if (self::after_update($slug)) {
                self::go($slug);
            }
        }, 11);
    }

    /**
     * Find out whether the plugin was just activated, and whether this load
     * is an update; an update fires the plugin's traps.
     *
     * Background requests are left out: the note of an activation is read
     * once, and the page load that follows is the one that can act on it.
     */
    public static function notice_changes(string $slug): void {
        if (wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        $just_activated = Activation::consume(Onboarder::basename($slug));
        if ($just_activated) {
            self::$just_activated[$slug] = true;
        }
        // Activation tells a fresh install from an update. When nothing noted
        // it, being about to redirect for it says the same.
        $fresh = $just_activated || self::after_activation($slug);
        $version = Onboarder::version($slug);
        $update = Traps::detect_update($slug, $version, $fresh);
        if ($update) {
            Traps::fire($slug, $update['from'], $version);
        }
    }

    /**
     * Whether this request goes to setup because the plugin was just activated.
     *
     * At most once per plugin per site, ever: the record of who was onboarded
     * is the onboarder's own, so deleting and reinstalling the plugin counts
     * as returning, not new. Anything needed after that is the notice's job.
     */
    public static function after_activation(string $slug): bool {
        if (!isset(self::$just_activated[$slug]) && !self::landed_from_activation($slug)) {
            return false;
        }
        unset(self::$just_activated[$slug]);
        if (wp_doing_ajax() || !current_user_can('manage_options')) {
            return false;
        }
        // Bulk activation is not an invitation.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks that WordPress's own bulk-activation marker is present; nothing is read from it.
        if (isset($_GET['activate-multi']) || is_network_admin()) {
            return false;
        }
        if (Onboarder::is_disabled() || Onboarder::was_onboarded($slug)) {
            return false;
        }

        return Wizard::steps_left($slug) > 0;
    }

    /**
     * An activation nothing noted. A plugin that registers inside a
     * `plugins_loaded` callback isn't registered yet when it is activated
     * (WordPress includes it after that hook ran), so unless another plugin's
     * registration was listening, nobody took the note. WordPress lands a
     * single activation on plugins.php?activate=true, and the snapshot says
     * which plugin is new.
     */
    private static function landed_from_activation(string $slug): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compares WordPress's own "plugin activated" marker with a fixed value.
        $activated = isset($_GET['activate']) && 'true' === $_GET['activate'];
        if (!$activated || 'plugins.php' !== ($GLOBALS['pagenow'] ?? '') || Onboarder::was_onboarded($slug)) {
            return false;
        }

        return \in_array(Onboarder::basename($slug), Activation::newly_active(), true)
            || (Activation::had_no_snapshot() && Activation::sole_unonboarded() === $slug);
    }

    /** Whether this request goes to setup because an update fired one of the plugin's traps. */
    public static function after_update(string $slug): bool {
        if (!Traps::redirect_due($slug)) {
            return false;
        }
        delete_option(Traps::redirect_flag($slug));

        return Wizard::steps_left($slug) > 0;
    }

    private static function go(string $slug): never {
        Onboarder::mark_onboarded($slug);
        wp_safe_redirect(Wizard::setup_url($slug));
        exit;
    }
}
