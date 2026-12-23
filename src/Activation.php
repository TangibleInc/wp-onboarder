<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * Knowing which plugin was just activated.
 *
 * The wizard opens once, right after its plugin is activated by a person on
 * the Plugins screen. Two records answer "was it this plugin, just now?": a
 * note taken when WordPress fires `activated_plugin`, and a snapshot of the
 * active plugins for the times no copy of the onboarder was loaded to take
 * that note.
 */
final class Activation {
    /**
     * Option holding the plugins just activated: basename => time.
     *
     * The onboarder is loaded during the activation request (the plugin
     * requires it at file scope), so the listener is in place when WordPress
     * fires the action.
     */
    public const ACTIVATED = 'tangible_onboarder_activated';

    /** Option holding the active plugins as of the last admin load. */
    public const SNAPSHOT = 'tangible_onboarder_active_snapshot';

    /** How long a noted activation still counts as "just now", in seconds: an hour. */
    public const WINDOW = 3600;

    /** @var array{newly: list<string>, missing: bool}|null */
    private static ?array $diff = null;

    /**
     * REST activation has no admin on the other end: `/wp/v2/plugins` is
     * what the block editor's plugin installer, the mobile app and remote
     * management tools use. Nobody is on the Plugins screen, so a note would
     * send the next wp-admin load (perhaps someone else's, much later) to setup.
     */
    public static function is_rest_request(): bool {
        return \function_exists('wp_is_serving_rest_request')
            ? wp_is_serving_rest_request()
            : (\defined('REST_REQUEST') && \REST_REQUEST);
    }

    /**
     * Note an activation, for `activated_plugin`. WP-CLI, REST and network
     * activation have no admin on the other end, and a note left behind would
     * redirect whoever loads wp-admin next; a disabled onboarder notes nothing.
     *
     * Noted or not, the version activated is recorded, so that the next admin
     * load doesn't take a fresh install for an update.
     *
     * @param bool|null $rest whether this is a REST request; null to detect it
     */
    public static function record(string $basename, bool $network_wide = false, ?bool $rest = null): void {
        if (Onboarder::is_disabled()) {
            return;
        }
        self::record_version($basename, $network_wide);
        if ($network_wide || (\defined('WP_CLI') && \WP_CLI) || ($rest ?? self::is_rest_request())) {
            return;
        }
        $pending = get_option(self::ACTIVATED, []);
        if (!\is_array($pending)) {
            $pending = [];
        }
        $pending[$basename] = time();
        update_option(self::ACTIVATED, $pending, false);
    }

    /**
     * Record the version a plugin was activated at, unless one is recorded
     * already: an older one is how Traps sees an update. A network activation
     * is recorded once, for the network; Traps falls back to it on each site.
     *
     * A plugin that registers inside `plugins_loaded` isn't registered yet when
     * it is activated, so its version isn't known here. Activated over REST or
     * WP-CLI, it still looks like an update on the next admin load.
     */
    private static function record_version(string $basename, bool $network_wide): void {
        foreach (Onboarder::registered() as $slug) {
            if (Onboarder::basename($slug) !== $basename) {
                continue;
            }
            // Updated while inactive: the version it last ran as may be the framework's record.
            FrameworkRecords::carry_over($slug);
            $versions = $network_wide ? get_site_option(Traps::VERSIONS, []) : get_option(Traps::VERSIONS, []);
            if (!\is_array($versions)) {
                $versions = [];
            }
            if (isset($versions[$slug])) {
                continue;
            }
            $versions[$slug] = Onboarder::version($slug);
            if ($network_wide) {
                update_site_option(Traps::VERSIONS, $versions);
            } else {
                update_option(Traps::VERSIONS, $versions, false);
            }
        }
    }

    /** True once for a just-activated plugin (within the hour); clears the note. */
    public static function consume(string $basename): bool {
        $pending = get_option(self::ACTIVATED, []);
        if (!\is_array($pending) || empty($pending[$basename])) {
            return false;
        }
        $at = (int) $pending[$basename];
        unset($pending[$basename]);
        update_option(self::ACTIVATED, $pending, false);

        return $at > time() - self::WINDOW;
    }

    /**
     * Plugins that became active since the last admin load, by basename.
     *
     * The fallback for an activation nothing noted must know WHICH plugin was
     * just activated: "any wizard not yet onboarded" once sent one plugin's
     * activation to another's setup. A snapshot of active_plugins, diffed once
     * per request, answers that whichever copy handled the activation request.
     * The first run only takes the snapshot (otherwise everything looks new).
     *
     * @return list<string>
     */
    public static function newly_active(): array {
        return self::snapshot_diff()['newly'];
    }

    /** True when this request found no snapshot to diff against. */
    public static function had_no_snapshot(): bool {
        return self::snapshot_diff()['missing'];
    }

    /**
     * Take a plugin out of the snapshot at once, for `deactivated_plugin`.
     *
     * Otherwise a plugin turned off while no copy of the onboarder loads stays
     * in the snapshot, and turning it back on never looks new. The deactivation
     * request always has a copy loaded: the plugin being turned off is still
     * active and brings it.
     */
    public static function forget(string $basename, bool $network_wide = false): void {
        if ($network_wide) {
            return;
        }
        $snapshot = get_option(self::SNAPSHOT, null);
        if (!\is_array($snapshot)) {
            return;
        }
        $kept = array_values(array_diff($snapshot, [$basename]));
        if ($kept !== $snapshot) {
            update_option(self::SNAPSHOT, $kept, false);
        }
    }

    /**
     * The one wizard a first-run landing can mean. With no snapshot there is no
     * diff, so the only safe guess is elimination: exactly one registered wizard
     * never onboarded here. Two or more is ambiguous, so nothing redirects and
     * the notice points the way instead.
     */
    public static function sole_unonboarded(): ?string {
        $never = array_values(array_filter(
            Onboarder::registered(),
            static fn (string $name): bool => !Onboarder::was_onboarded($name)
        ));

        return 1 === \count($never) ? $never[0] : null;
    }

    /**
     * Compare active_plugins with the snapshot, once per request, then bring
     * the snapshot up to date.
     *
     * @return array{newly: list<string>, missing: bool}
     */
    private static function snapshot_diff(): array {
        if (null !== self::$diff) {
            return self::$diff;
        }
        $active = array_values((array) get_option('active_plugins', []));
        $snapshot = get_option(self::SNAPSHOT, null);
        self::$diff = [
            'newly' => \is_array($snapshot) ? array_values(array_diff($active, $snapshot)) : [],
            'missing' => !\is_array($snapshot),
        ];
        if ($snapshot !== $active) {
            update_option(self::SNAPSHOT, $active, false);
        }

        return self::$diff;
    }
}
