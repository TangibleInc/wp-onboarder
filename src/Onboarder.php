<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The setup wizard's entry point.
 *
 * So far it holds what the other classes share: the off switch and the record
 * of which plugins have been set up. Registration and the wizard itself aren't
 * ported yet: what's left of the framework's onboarding module sits in legacy/
 * and moves here file by file.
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
