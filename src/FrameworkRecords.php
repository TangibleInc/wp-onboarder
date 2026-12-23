<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * What `tangible/framework`'s onboarding module recorded on this site, for a
 * plugin that used it before this package.
 *
 * Without it such a plugin's next update would look like a first run: steps
 * already answered would be asked again, a closed notice would come back, and
 * an update trap could open setup for someone who finished it.
 *
 * Each plugin's records are copied once, the first time it is seen here. What
 * this package has recorded itself always wins. The framework's own records
 * are left as they are: another plugin on the site may still use them, and
 * going back to the plugin's older version still works.
 *
 * The two store the same shapes under different names, and use the same ids
 * for the steps they share (`welcome`, `usage`, `done`).
 */
final class FrameworkRecords {
    /** Option holding the plugins whose records were copied: name => time. */
    public const CARRIED = 'tangible_onboarder_carried_over';

    private const STATE_PREFIX = 'tangible_onboarding_state__';
    private const SITE_STATE = 'tangible_onboarding_state__site';
    private const VERSIONS = 'tangible_onboarding_versions';
    private const FIRED = 'tangible_onboarding_traps_fired';
    private const ONBOARDED = 'tangible_onboarding_onboarded';

    /** The network's on multisite, unlike everything else here. */
    private const DISMISSED = 'tangible_admin_notice_dismissed__%s-setup-pending';

    /** Copy one plugin's records, unless that has been done. */
    public static function carry_over(string $slug): void {
        $carried = self::map(self::CARRIED);
        if (isset($carried[$slug])) {
            return;
        }
        // First, so that a record taken away later (Back) can't come back.
        update_option(self::CARRIED, [$slug => time()] + $carried, false);

        // A plugin named "site" would find the shared answers under its name.
        if ('site' !== $slug) {
            self::add_missing(Plan::state_key($slug), self::answers(self::STATE_PREFIX.$slug));
        }
        self::add_missing(Plan::state_key($slug, 'site'), self::answers(self::SITE_STATE));

        self::add_missing(Traps::VERSIONS, array_filter(self::only($slug, self::map(self::VERSIONS)), 'is_string'));
        self::add_missing(Onboarder::ONBOARDED, self::only($slug, self::map(self::ONBOARDED)));
        self::add_missing(Traps::FIRED, array_filter(
            self::map(self::FIRED),
            static fn ($key): bool => str_starts_with((string) $key, $slug.':'),
            \ARRAY_FILTER_USE_KEY
        ));
        if ('true' === get_site_option(\sprintf(self::DISMISSED, $slug))) {
            self::add_missing(Notice::DISMISSED, [$slug => time()]);
        }
    }

    /** Whether the framework's module onboarded any plugin here, on this package or not. */
    public static function has_onboarded_any(): bool {
        return [] !== self::map(self::ONBOARDED);
    }

    /**
     * The answered steps in one of the framework's options.
     *
     * @return array<array-key, mixed>
     */
    private static function answers(string $option): array {
        return array_filter(
            self::map($option),
            static fn ($record): bool => \is_array($record) && \in_array($record['status'] ?? null, ['done', 'skipped'], true)
        );
    }

    /**
     * @param array<array-key, mixed> $records
     */
    private static function add_missing(string $option, array $records): void {
        $ours = self::map($option);
        $all = $ours + $records;
        if ($all !== $ours) {
            update_option($option, $all, false);
        }
    }

    /**
     * @param array<array-key, mixed> $map
     *
     * @return array<array-key, mixed>
     */
    private static function only(string $slug, array $map): array {
        return empty($map[$slug]) ? [] : [$slug => $map[$slug]];
    }

    /** @return array<array-key, mixed> */
    private static function map(string $option): array {
        $map = get_option($option, []);

        return \is_array($map) ? $map : [];
    }
}
