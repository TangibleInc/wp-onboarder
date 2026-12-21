<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The setup wizard's entry point.
 *
 * A plugin calls register() once, and adds its steps through Plan's filter.
 * This class also holds what the other classes share: the off switch and the
 * record of which plugins have been set up.
 *
 * Registering doesn't hook anything into WordPress yet: the setup page and the
 * redirects aren't ported. What's left of the framework's onboarding module
 * sits in legacy/ and moves here file by file.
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

    /** @var array<string, Plugin> */
    private static array $plugins = [];

    /**
     * Tell the onboarder about a plugin. Returns what was recorded, which is
     * also what the plugin's step callbacks receive.
     *
     * $args (all optional):
     *   title     the name people see. Default: $name.
     *   file      the plugin's main file (__FILE__ there). The activation
     *             redirect and the Plugins-screen link need it.
     *   version   the plugin's version. Update traps need it.
     *   logo      URL of the plugin's own logo, for the top bar.
     *   exit_url  where "Exit setup" leads. See Wizard::exit_url().
     *
     * Anything else is kept in Plugin::$args for the steps that read it.
     * Registering a name again replaces what was there.
     *
     * @param string $name the plugin's slug
     * @param array<string, mixed> $args
     */
    public static function register(string $name, array $args = []): Plugin {
        if ('' === $name) {
            throw new \InvalidArgumentException('Onboarder::register() needs the plugin\'s slug');
        }
        $text = static fn (string $key): string => \is_scalar($args[$key] ?? null) ? (string) $args[$key] : '';

        return self::$plugins[$name] = new Plugin(
            $name,
            '' !== $text('title') ? $text('title') : $name,
            $text('file'),
            $text('version'),
            $text('logo'),
            $args,
        );
    }

    /** One registered plugin, or null for a name that never registered. */
    public static function plugin(string $name): ?Plugin {
        return self::$plugins[$name] ?? null;
    }

    /**
     * Every plugin registered on this request, by name.
     *
     * @return array<string, Plugin>
     */
    public static function registered(): array {
        return self::$plugins;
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
