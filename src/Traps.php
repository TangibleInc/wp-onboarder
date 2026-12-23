<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * Update traps: open the wizard after an update, when a plugin asks for it.
 *
 * The wizard opens on activation only, and an update never activates
 * anything. A plugin that wants setup shown after a particular update
 * registers a trap, the way it registers steps:
 *
 *   add_filter('tangible_onboarder_traps', function ($traps, $plugin_name) {
 *     if ($plugin_name !== 'example-plugin') return $traps;
 *     $traps[] = [
 *       'id'        => 'first-onboarder',        // required, unique
 *       'to'        => ['at_least', '2.13'],     // or ['exact', V], 'always'
 *       'from'      => ['below', '2.13'],        // or 'unrecorded', 'any'
 *       'onboarded' => 'never_this_plugin',      // or 'any', 'never_any_tangible',
 *                                                //    'already_this_plugin'
 *       'action'    => 'wizard',
 *     ];
 *     return $traps;
 *   }, 10, 2);
 *
 * `to` is the version the site just updated to; `at_least` fires on the
 * first update that lands on V or later. `from` is the version it updated
 * from: 'unrecorded' means a release older than this record (one without
 * the onboarder), and ['below', V] matches that too. A plugin with no traps
 * gets no update behaviour at all.
 *
 * An update is noticed by version, not by WordPress's upgrade hook, so every
 * path counts: auto-updates, WP-CLI, bulk updates, zip uploads. Fresh
 * installs never fire traps; the activation redirect is theirs.
 */
final class Traps {
    /** The filter plugins add their traps through. */
    public const FILTER = 'tangible_onboarder_traps';

    /**
     * Option holding the last version seen per plugin: name => version. The
     * network option of the same name holds the version each plugin was
     * network-activated at.
     */
    public const VERSIONS = 'tangible_onboarder_versions';

    /** Option holding the traps that fired: "name:id@version" => time. */
    public const FIRED = 'tangible_onboarder_traps_fired';

    /** Prefix of the option that asks for a redirect; the plugin's name follows. */
    public const REDIRECT_FLAG_PREFIX = 'tangible_onboarder_trap_redirect__';

    /**
     * Collect and validate one plugin's traps. Malformed rows throw, like steps.
     *
     * @return list<array<string, mixed>>
     */
    public static function traps(string $plugin_name): array {
        $traps = [];
        foreach ((array) apply_filters(self::FILTER, [], $plugin_name) as $trap) {
            if (!\is_array($trap) || empty($trap['id']) || !\is_string($trap['id'])) {
                throw new \InvalidArgumentException('Onboarder trap needs a string id');
            }
            $id = $trap['id'];
            if (isset($traps[$id])) {
                throw new \InvalidArgumentException(esc_html("Onboarder trap id \"{$id}\" registered twice"));
            }
            $trap += ['to' => 'always', 'from' => 'any', 'onboarded' => 'any', 'action' => 'wizard'];

            $to = $trap['to'];
            if ('always' !== $to && !(\is_array($to) && \in_array($to[0] ?? null, ['exact', 'at_least'], true) && !empty($to[1]))) {
                throw new \InvalidArgumentException(esc_html("Onboarder trap \"{$id}\": `to` is 'always', ['exact', V] or ['at_least', V]"));
            }
            $from = $trap['from'];
            if (!\in_array($from, ['any', 'unrecorded'], true) && !(\is_array($from) && 'below' === ($from[0] ?? null) && !empty($from[1]))) {
                throw new \InvalidArgumentException(esc_html("Onboarder trap \"{$id}\": `from` is 'any', 'unrecorded' or ['below', V]"));
            }
            if (!\in_array($trap['onboarded'], ['any', 'never_this_plugin', 'never_any_tangible', 'already_this_plugin'], true)) {
                throw new \InvalidArgumentException(esc_html("Onboarder trap \"{$id}\": unknown `onboarded`"));
            }
            if ('wizard' !== $trap['action']) {
                throw new \InvalidArgumentException(esc_html("Onboarder trap \"{$id}\": the only action is 'wizard'"));
            }
            $traps[$id] = $trap;
        }

        return array_values($traps);
    }

    /**
     * Compare the plugin's version with the last one seen, then record it.
     *
     * Returns null when this load is not an update (same version, a downgrade,
     * or a fresh install), otherwise ['from' => previous version, or null when
     * the previous release predates the record].
     *
     * @return array{from: ?string}|null
     */
    public static function detect_update(string $plugin_name, string $version, bool $just_activated): ?array {
        $versions = get_option(self::VERSIONS, []);
        if (!\is_array($versions)) {
            $versions = [];
        }
        // A site with no record of its own goes by the network activation's.
        $network = get_site_option(self::VERSIONS, []);
        $seen = $versions[$plugin_name] ?? (\is_array($network) ? $network[$plugin_name] ?? null : null);
        $seen = null === $seen ? null : (string) $seen;

        if (($versions[$plugin_name] ?? null) !== $version) {
            $versions[$plugin_name] = $version;
            update_option(self::VERSIONS, $versions, false);
        }

        if (null === $seen) {
            return $just_activated ? null : ['from' => null];
        }

        return version_compare($version, $seen, '>') ? ['from' => $seen] : null;
    }

    /**
     * Whether one trap applies to an update from $from (null: unrecorded) to $to.
     *
     * @param array<string, mixed> $trap
     */
    public static function matches(array $trap, string $plugin_name, ?string $from, string $to): bool {
        $want = $trap['to'];
        if (\is_array($want)) {
            $version = (string) $want[1];
            if ('exact' === $want[0] && version_compare($to, $version, '!=')) {
                return false;
            }
            if ('at_least' === $want[0]) {
                if (version_compare($to, $version, '<')) {
                    return false;
                }
                // The first update onto V or later, not every update after it.
                if (null !== $from && version_compare($from, $version, '>=')) {
                    return false;
                }
            }
        }

        $was = $trap['from'];
        if ('unrecorded' === $was && null !== $from) {
            return false;
        }
        if (\is_array($was) && null !== $from && version_compare($from, (string) $was[1], '>=')) {
            return false;
        }

        switch ($trap['onboarded']) {
            case 'never_this_plugin':
                return !Onboarder::was_onboarded($plugin_name);
            case 'already_this_plugin':
                return Onboarder::was_onboarded($plugin_name);
            case 'never_any_tangible':
                $map = get_option(Onboarder::ONBOARDED, []);

                return (empty($map) || !\is_array($map)) && !FrameworkRecords::has_onboarded_any();
        }

        return true;
    }

    /** The option that asks for a redirect to one plugin's wizard. */
    public static function redirect_flag(string $plugin_name): string {
        return self::REDIRECT_FLAG_PREFIX.$plugin_name;
    }

    /**
     * Fire the traps an update matches: record each (once per site and version)
     * and raise the plugin's trap-redirect flag. Returns the ids that fired.
     *
     * @return list<string>
     */
    public static function fire(string $plugin_name, ?string $from, string $to): array {
        $fired = get_option(self::FIRED, []);
        if (!\is_array($fired)) {
            $fired = [];
        }
        $ids = [];
        foreach (self::traps($plugin_name) as $trap) {
            $key = $plugin_name.':'.$trap['id'].'@'.$to;
            if (isset($fired[$key]) || !self::matches($trap, $plugin_name, $from, $to)) {
                continue;
            }
            $fired[$key] = time();
            $ids[] = $trap['id'];
        }
        if ($ids) {
            update_option(self::FIRED, $fired, false);
            update_option(self::redirect_flag($plugin_name), 1, false);
        }

        return $ids;
    }

    /**
     * Whether this request may perform a trap redirect for the plugin. A request
     * that can't (AJAX, cron, a non-admin, a bulk activation, network admin)
     * leaves the flag for the next one that can.
     */
    public static function redirect_due(string $plugin_name): bool {
        if (!get_option(self::redirect_flag($plugin_name))) {
            return false;
        }
        if (Onboarder::is_disabled()) {
            delete_option(self::redirect_flag($plugin_name));

            return false;
        }
        if (wp_doing_ajax() || wp_doing_cron() || (\defined('WP_CLI') && \WP_CLI)) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks that WordPress's own bulk-activation marker is present; nothing is read from it.
        if (!current_user_can('manage_options') || isset($_GET['activate-multi']) || is_network_admin()) {
            return false;
        }

        return true;
    }
}
