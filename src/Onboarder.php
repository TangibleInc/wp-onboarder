<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

use Tangible\Foundation\Plugin;

\defined('ABSPATH') || exit;

/**
 * The setup wizard's entry point.
 *
 * A plugin calls register() once, and adds its steps through Plan's filter.
 * This class also holds what the other classes share: the off switch and the
 * record of which plugins have been set up.
 *
 * Registering gives the plugin its setup page (Screen), the redirects that
 * lead there (Redirects), a "Setup" link on the Plugins screen (PluginRow)
 * and the "setup pending" notice (Notice). What's left of the framework's
 * onboarding module sits in legacy/ and moves here file by file.
 */
final class Onboarder {
    /**
     * Version of what the onboarder stores (options and their shape). A copy
     * that finds a newer number than its own leaves that state alone.
     */
    public const SCHEMA = 1;

    /**
     * Option holding the plugins that have been onboarded on this site:
     * name => time. Shared across plugins, so it outlives any single plugin's
     * uninstall. A cloned site copies it, which is the point: the clone was
     * already set up.
     */
    public const ONBOARDED = 'tangible_onboarder_onboarded';

    /** @var array<string, array{plugin: Plugin, args: array<string, mixed>}> */
    private static array $plugins = [];

    private static bool $stepping = false;

    /**
     * Tell the onboarder about a plugin.
     *
     * $plugin is the plugin's description of itself, the same one it hands to
     * every Tangible package it uses (tangible/wp-foundation). The onboarder
     * records everything under its slug, shows its title, compares its version
     * for update traps, and finds its row on the Plugins screen by its file.
     * The same object is what the plugin's step callbacks receive.
     *
     * $args is what only the onboarder needs (all optional):
     *
     *   logo         URL of the plugin's own logo, for the top bar
     *   exit_url     where "Exit setup" leads. See Wizard::exit_url()
     *   short_title  the name a sentence uses ("Example is ready"). Default: the title
     *   welcome      the Welcome screen. See Welcome. Without it there is none
     *
     * Anything else is kept for the steps that read it: see args().
     * The same plugin registering again replaces what was there; a different
     * plugin (another file) under a slug already taken is refused.
     *
     * @param array<string, mixed> $args
     */
    public static function register(Plugin $plugin, array $args = []): void {
        $slug = $plugin->slug;
        // The same plugin may register again (its own object, or a new one
        // for the same file). Two plugins under one slug would share every
        // record kept by slug, so the second is refused.
        $known = self::$plugins[$slug]['plugin'] ?? null;
        if (null !== $known && $known->file !== $plugin->file) {
            throw new \LogicException(esc_html("Onboarder::register(): the slug \"{$slug}\" is already registered by another plugin"));
        }
        $new = null === $known;
        self::$plugins[$slug] = ['plugin' => $plugin, 'args' => $args];
        // A disabled onboarder adds nothing to WordPress: no page, no hooks.
        if ($new && !self::is_disabled()) {
            if (!self::$stepping) {
                self::$stepping = true;
                add_filter(Plan::FILTER, [Welcome::class, 'steps'], 5, 3);
                add_filter(Plan::FILTER, [Done::class, 'steps'], 100, 3);
            }
            Screen::add($slug);
            Redirects::add($slug);
            PluginRow::add($slug);
            Notice::add($slug);
        }
    }

    /** What a plugin registered with, or null for a slug that never registered. */
    public static function plugin(string $slug): ?Plugin {
        return self::$plugins[$slug]['plugin'] ?? null;
    }

    /**
     * What a plugin told register() beside its description.
     *
     * @return array<string, mixed>
     */
    public static function args(string $slug): array {
        return self::$plugins[$slug]['args'] ?? [];
    }

    /**
     * The slugs registered on this request.
     *
     * @return list<string>
     */
    public static function registered(): array {
        return array_map('strval', array_keys(self::$plugins));
    }

    /** The name people see. A slug that never registered answers with itself. */
    public static function title(string $slug): string {
        return self::plugin($slug)?->title ?? $slug;
    }

    /** The name a sentence uses: the plugin's `short_title`, else its title. */
    public static function short_title(string $slug): string {
        $short = self::args($slug)['short_title'] ?? null;

        return \is_string($short) && '' !== $short ? $short : self::title($slug);
    }

    /** The plugin's version, or '' for a slug that never registered. */
    public static function version(string $slug): string {
        return self::plugin($slug)?->version ?? '';
    }

    /** The plugin as WordPress lists it ("folder/file.php"), or '' for a slug that never registered. */
    public static function basename(string $slug): string {
        return self::plugin($slug)?->basename() ?? '';
    }

    /**
     * The site-wide off switch, for agency provisioning and the like: no
     * redirect, no notice. A site sets it in wp-config.php:
     *
     *   define('TANGIBLE_ONBOARDER_DISABLE', true);
     *
     * The framework's older name for it, TANGIBLE_ONBOARDING_DISABLE, counts
     * too, so a site that already opted out stays opted out.
     */
    public static function is_disabled(): bool {
        foreach (['TANGIBLE_ONBOARDER_DISABLE', 'TANGIBLE_ONBOARDING_DISABLE'] as $constant) {
            if (\defined($constant) && \constant($constant)) {
                return true;
            }
        }

        return false;
    }

    public static function was_onboarded(string $plugin_name): bool {
        $map = get_option(self::ONBOARDED, []);

        return \is_array($map) && !empty($map[$plugin_name]);
    }

    /** Records the first time only: a second call keeps the original time. */
    public static function mark_onboarded(string $plugin_name): void {
        $map = get_option(self::ONBOARDED, []);
        if (!\is_array($map)) {
            $map = [];
        }
        if (!empty($map[$plugin_name])) {
            return;
        }
        $map[$plugin_name] = time();
        update_option(self::ONBOARDED, $map, false);
    }
}
