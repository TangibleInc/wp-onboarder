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
 * Registering gives the plugin its setup page (Screen). The redirects that
 * lead there and the "setup pending" notice aren't ported yet: what's left of
 * the framework's onboarding module sits in legacy/ and moves here file by file.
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

    /** @var array<string, array{plugin: object, args: array<string, mixed>}> */
    private static array $plugins = [];

    /**
     * Tell the onboarder about a plugin.
     *
     * $plugin is the object that describes the plugin, the same one it hands
     * to every Tangible package it uses. The onboarder reads four public
     * properties from it and requires no particular class:
     *
     *   slug     required: the key everything is recorded under
     *   title    the name people see. Default: the slug
     *   version  the plugin's version. Update traps need it
     *   file     the plugin's main file. The activation redirect and the
     *            Plugins-screen link need it
     *
     * The same object is what the plugin's step callbacks receive.
     *
     * $args is what only the onboarder needs (all optional):
     *
     *   logo      URL of the plugin's own logo, for the top bar
     *   exit_url  where "Exit setup" leads. See Wizard::exit_url()
     *
     * Anything else is kept for the steps that read it: see args().
     * title, version and file may be left out, but must be strings when given.
     * The same plugin registering again replaces what was there; a different
     * plugin (another file) under a slug already taken is refused.
     *
     * @param array<string, mixed> $args
     */
    public static function register(object $plugin, array $args = []): void {
        $slug = $plugin->slug ?? null;
        if (!\is_string($slug) || '' === $slug) {
            throw new \InvalidArgumentException('Onboarder::register() needs a plugin object with a slug');
        }
        foreach (['title', 'version', 'file'] as $property) {
            if (isset($plugin->{$property}) && !\is_string($plugin->{$property})) {
                throw new \InvalidArgumentException(esc_html("Onboarder::register(): \"{$slug}\" has a {$property} that is not a string"));
            }
        }
        // The same plugin may register again (its own object, or a new one
        // for the same file). Two plugins under one slug would share every
        // record kept by slug, so the second is refused.
        $known = self::$plugins[$slug]['plugin'] ?? null;
        if (null !== $known && $known !== $plugin && ($known->file ?? '') !== ($plugin->file ?? '')) {
            throw new \LogicException(esc_html("Onboarder::register(): the slug \"{$slug}\" is already registered by another plugin"));
        }
        $new = !isset(self::$plugins[$slug]);
        self::$plugins[$slug] = ['plugin' => $plugin, 'args' => $args];
        // A disabled onboarder adds nothing to WordPress: no page, no hooks.
        if ($new && !self::is_disabled()) {
            Screen::add($slug);
        }
    }

    /** The object a plugin registered with, or null for a slug that never registered. */
    public static function plugin(string $slug): ?object {
        return self::$plugins[$slug]['plugin'] ?? null;
    }

    /**
     * What a plugin told register() beside the plugin object.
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

    /** The name people see: the plugin's title, else its slug. */
    public static function title(string $slug): string {
        $title = self::property($slug, 'title');

        return '' !== $title ? $title : $slug;
    }

    /** The plugin's version, or '' when it gave none. */
    public static function version(string $slug): string {
        return self::property($slug, 'version');
    }

    /** The plugin as WordPress lists it ("folder/file.php"), or '' when it gave no file. */
    public static function basename(string $slug): string {
        $file = self::property($slug, 'file');

        return '' === $file ? '' : plugin_basename($file);
    }

    private static function property(string $slug, string $name): string {
        $value = self::plugin($slug)->{$name} ?? null;

        return \is_string($value) ? $value : '';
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
