<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The wizard shell: everything a plugin does NOT write.
 *
 * A plugin registers itself (Onboarder::register) and contributes steps (see
 * Plan); the shell owns the rest. This class is the shell's logic: the facts a
 * plan is resolved from, what counts as pending, where Back and Exit lead, and
 * the guarantee that a step's `handle` runs before its answer is recorded.
 * Nothing is saved until you continue.
 *
 * Step contract (in addition to the resolver fields):
 *
 *   render  callable($plugin, $facts, $step) — echoes the step's body.
 *           It runs inside the shell's <form>; fields it prints are the
 *           fields `handle` receives.
 *   handle  callable($plugin, $step) — on Continue, before the step is
 *           marked done. Reads $_POST, saves. Return false to keep the step
 *           open — validation failure is not completion. Return a WP_Error to
 *           keep it open and show the reason.
 *   on_skip callable($plugin, $step) — on Skip, before the step is marked
 *           skipped, when skipping is itself a decision to record.
 *   on_back callable($plugin, $step) — when Back returns to this step, to
 *           clear what it saved.
 *
 * $plugin is the Tangible\Foundation\Plugin the plugin registered with
 * (Onboarder::register), or null for a slug that never registered.
 *
 * Facts arrive through `tangible_onboarder_facts` ($facts, $plugin_name). They
 * start empty: this package knows nothing about licences or accounts. Whatever
 * does (an updater, the Connect package) adds what it knows there.
 */
final class Wizard {
    /** The filter that supplies the facts a plan is resolved from. */
    public const FACTS_FILTER = 'tangible_onboarder_facts';

    /** The filter that decides where leaving setup goes, when the plugin gave no exit_url. */
    public const EXIT_URL_FILTER = 'tangible_onboarder_exit_url';

    /** Prefix of the transient holding a step's error; the plugin's name and the user id follow. */
    public const ERROR_PREFIX = 'tangible_onboarder_error__';

    private static ?string $redirect = null;

    /** The setup page's slug: admin.php?page={this}. */
    public static function setup_slug(string $plugin_name): string {
        return $plugin_name.'-setup';
    }

    public static function setup_url(string $plugin_name): string {
        return admin_url('admin.php?page='.self::setup_slug($plugin_name));
    }

    /** The facts one plugin's plan is resolved from. */
    public static function facts(string $plugin_name): object {
        $facts = apply_filters(self::FACTS_FILTER, (object) [], $plugin_name);

        return \is_object($facts) ? $facts : (object) [];
    }

    /**
     * The plan's steps that ask something — terminal steps (Done) excluded.
     *
     * @param array<string, mixed> $plan
     *
     * @return list<array<string, mixed>>
     */
    public static function pending_questions(array $plan): array {
        return array_values(array_filter($plan['steps'], static fn (array $step): bool => empty($step['terminal'])));
    }

    /** How many steps are still needed, for "Setup (2 steps left)" and the like. */
    public static function steps_left(string $plugin_name): int {
        return \count(self::pending_questions(Plan::resolve($plugin_name, self::facts($plugin_name))));
    }

    /**
     * Where "Back" goes: the most recently answered step before the current one
     * that would actually reopen. A step whose needed() stays false once its
     * record is gone would just be skipped again, so it is not a target unless
     * it declares `on_back` to clear its own state. Account-scoped steps record
     * nothing locally and have nothing to undo.
     *
     * @param object $facts
     * @param array<string, mixed> $plan
     *
     * @return array<string, mixed>|null
     */
    public static function back_target(string $plugin_name, $facts, array $plan): ?array {
        $by_id = [];
        foreach (Plan::steps($plugin_name, $facts) as $step) {
            $by_id[$step['id']] = $step;
        }
        $target = null;
        foreach ($plan['rail'] as $row) {
            if ($row['id'] === $plan['current']) {
                break;
            }
            $step = $by_id[$row['id']] ?? null;
            if (!$step || 'account' === $step['scope']) {
                continue;
            }
            if (!Plan::is_recorded($plugin_name, $step)) {
                continue;
            }
            $reopens = \is_callable($step['on_back'] ?? null)
                || !\is_callable($step['needed']) || \call_user_func($step['needed'], $facts);
            if ($reopens) {
                $target = $step;
            }
        }

        return $target;
    }

    /**
     * The one redirect a step asks for after it completes (Done's primary
     * action). Each submission starts with none.
     */
    public static function pending_redirect(?string $url = null): ?string {
        if (null !== $url) {
            self::$redirect = $url;
        }

        return self::$redirect;
    }

    /**
     * Where leaving setup goes: the plugin's `exit_url`, else whatever the
     * filter answers, else the dashboard.
     */
    public static function exit_url(string $plugin_name): string {
        $url = Onboarder::args($plugin_name)['exit_url'] ?? '';
        if (\is_string($url) && '' !== $url) {
            return $url;
        }
        $url = apply_filters(self::EXIT_URL_FILTER, admin_url(), $plugin_name);

        return \is_string($url) && '' !== $url ? $url : admin_url();
    }

    /** Per user, so two admins setting up in parallel don't see each other's errors. */
    public static function error_key(string $plugin_name): string {
        return self::ERROR_PREFIX.$plugin_name.'__'.get_current_user_id();
    }

    /**
     * Continue, skip or back. Kept apart from the request handler so the
     * decisions are testable without HTTP; the caller checks the nonce and the
     * capability first.
     *
     * Returns the step id that was recorded (for Back, the step reopened), or
     * null when nothing was: validation failure, an unknown or stale step, or
     * a step that refused.
     *
     * @param array<string, mixed> $post the submitted fields: step, do
     */
    public static function handle_submission(string $plugin_name, array $post): ?string {
        self::$redirect = null;
        $step_id = sanitize_text_field(\is_string($post['step'] ?? null) ? $post['step'] : '');
        $do = \is_string($post['do'] ?? null) ? $post['do'] : '';

        // An answer button — "Don't share" / "Share", or a button inside a
        // card — is a Continue that carries its answer in the same field: a
        // submit button has one name and one value, and `do` is the one the
        // shell reads. The handler finds it in $_POST['answer'].
        if (str_starts_with($do, 'answer:')) {
            $answer = sanitize_key(substr($do, 7));
            if ('' === $answer) {
                return null;
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- written, not read; the request handler verified the nonce before calling this.
            $_POST['answer'] = $answer;
            $do = 'continue';
        }
        if ('' === $step_id || !\in_array($do, ['continue', 'skip', 'back'], true)) {
            return null;
        }

        $facts = self::facts($plugin_name);
        $plan = Plan::resolve($plugin_name, $facts);

        // Only the CURRENT step accepts a submission — a stale tab posting an
        // earlier step must not re-run a handler whose answer already exists.
        if ($plan['current'] !== $step_id) {
            return null;
        }

        $step = null;
        foreach ($plan['steps'] as $candidate) {
            if ($candidate['id'] === $step_id) {
                $step = $candidate;
                break;
            }
        }
        if (null === $step) {
            return null;
        }
        $plugin = Onboarder::plugin($plugin_name);

        if ('back' === $do) {
            $target = self::back_target($plugin_name, $facts, $plan);
            if (!$target) {
                return null;
            }
            if (\is_callable($target['on_back'] ?? null)) {
                \call_user_func($target['on_back'], $plugin, $target);
            }
            Plan::unmark($plugin_name, $target['id']);

            return $target['id'];
        }

        if ('skip' === $do) {
            if (!$step['skippable']) {
                return null;
            }
            // A step may declare 'on_skip' when skipping is itself a decision
            // with a consequence. That has to be RECORDED, not implied, or the
            // promise in the skip note quietly stops being true.
            if (\is_callable($step['on_skip'] ?? null)) {
                \call_user_func($step['on_skip'], $plugin, $step);
            }
            Plan::mark($plugin_name, $step_id, 'skipped');

            return $step_id;
        }

        if (\is_callable($step['handle'] ?? null)) {
            $ok = \call_user_func($step['handle'], $plugin, $step);
            // A handler refuses two ways, and the shell treats them differently:
            //   false     — incomplete input; stay open, no message (the form says why)
            //   WP_Error  — a TEST failed; stay open and show the reason. The
            //               shell knows nothing about what was tested, only
            //               that a handler may decline with an explanation.
            if (false === $ok) {
                return null;
            }
            if (is_wp_error($ok)) {
                set_transient(self::error_key($plugin_name), $ok->get_error_message(), 60);

                return null;
            }
        }
        Plan::mark($plugin_name, $step_id, 'done');
        if (!empty($step['redirect_to'])) {
            self::pending_redirect((string) $step['redirect_to']);
        }

        return $step_id;
    }
}
