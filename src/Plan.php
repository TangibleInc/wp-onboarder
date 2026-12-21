<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The resolver core.
 *
 * Onboarding here is not a state machine with a stored current-step. It is a
 * plan resolved fresh from facts every time it is asked for:
 *
 *   steps = registry, filtered by needed(facts), minus what is already answered
 *
 * A stored "you are at step 3" goes stale the moment the same question is
 * answered somewhere else — checkout grants consent after install, a licence
 * activates from another tab, the same account finishes a wizard on another
 * site. Deriving the plan from facts makes that staleness impossible, which is
 * the same reason the platform's consent projection is replayed from its event
 * log rather than incremented.
 *
 * ## Contributing steps
 *
 * Plugins add rows through one filter — the same registry shape as the
 * campaign formats and the what's-new manifest:
 *
 *   add_filter('tangible_onboarder_steps', function ($steps, $facts, $plugin_name) {
 *     $steps[] = [
 *       'id'     => 'engine',                      // required, unique
 *       'weight' => 50,                            // display order
 *       'scope'  => 'plugin',                      // where "answered" lives
 *       'needed' => fn($f) => !get_option('…'),    // beyond the recorded state
 *       'after'  => ['choose'],                    // hard ordering edge
 *       'render' => 'my_step_renderer',
 *     ];
 *     return $steps;
 *   }, 10, 3);
 *
 * `weight` is typography; `after` is an invariant. When they disagree — an
 * apply step that must follow the choice it applies — the edge wins, because
 * consent-before-side-effects is not a layout preference.
 *
 * ## Scopes
 *
 * A step's scope names where its "already answered" record lives, which is
 * what decides how often it fires:
 *
 *   account     somewhere else. This package records NOTHING for account
 *               steps — a local copy would go stale the moment the same
 *               account answered on another site. Only `needed($facts)` can
 *               silence them, and $facts is the caller's job to resolve.
 *   site        one shared record per site, across every plugin that uses the
 *               onboarder (an answer given during plugin A's setup must not
 *               be re-asked by plugin B).
 *   plugin      one record per plugin per site. The default.
 *   version:X   one record per plugin per upgrade boundary. The same id at a
 *               new boundary is a new question — 4.0.0's what's-new shows even
 *               though 3.0.0's was dismissed.
 */
final class Plan {
    /** The filter plugins add their steps through. */
    public const FILTER = 'tangible_onboarder_steps';

    /** Plus 'version:*', checked in validate_scope(). */
    public const SCOPES = ['account', 'site', 'plugin'];

    /**
     * Option holding answers shared by every plugin on the site. Deliberately
     * not under PLUGIN_STATE_PREFIX: no plugin's slug can land on this key.
     */
    public const SITE_STATE = 'tangible_onboarder_site_state';

    /** Prefix of the option holding one plugin's answers; the plugin's name follows. */
    public const PLUGIN_STATE_PREFIX = 'tangible_onboarder_state__';

    /**
     * The option a scope's records live in.
     *
     * Site-scoped answers are shared across plugins on purpose — that is the
     * scope's whole meaning. Everything else is per plugin.
     */
    public static function state_key(string $plugin_name, string $scope = 'plugin'): string {
        return 'site' === $scope
            ? self::SITE_STATE
            : self::PLUGIN_STATE_PREFIX.$plugin_name;
    }

    /**
     * @throws \InvalidArgumentException when the scope isn't one the resolver knows
     */
    public static function validate_scope(string $scope): void {
        if (\in_array($scope, self::SCOPES, true)) {
            return;
        }
        if (str_starts_with($scope, 'version:') && \strlen($scope) > 8) {
            return;
        }
        throw new \InvalidArgumentException(esc_html("Onboarding step scope \"$scope\" is not one of: ".implode(', ', self::SCOPES).', version:<boundary>'));
    }

    /**
     * The record key. Version-scoped records are keyed by (id, boundary).
     *
     * @param array{id: string, scope: string} $step
     */
    public static function record_key(array $step): string {
        $scope = $step['scope'];

        return str_starts_with($scope, 'version:')
            ? $step['id'].'@'.substr($scope, 8)
            : $step['id'];
    }

    /**
     * Collect and validate the registry for one plugin.
     *
     * Validation throws rather than skips: a malformed step silently dropped
     * would read as "already answered" on the rail, and a wizard that quietly
     * loses a consent step is the worst version of broken.
     *
     * @param mixed $facts whatever the caller resolved; handed to the filter and to each step's needed()
     *
     * @throws \InvalidArgumentException on a step with no id, a repeated id, or an unknown scope
     *
     * @return list<array<string, mixed>>
     */
    public static function steps(string $plugin_name, $facts): array {
        $raw = apply_filters(self::FILTER, [], $facts, $plugin_name);

        $steps = [];
        $seen = [];
        $seq = 0;
        foreach ((array) $raw as $step) {
            if (empty($step['id']) || !\is_string($step['id'])) {
                throw new \InvalidArgumentException('Onboarding step needs a string id');
            }
            if (isset($seen[$step['id']])) {
                throw new \InvalidArgumentException(esc_html("Onboarding step id \"{$step['id']}\" registered twice"));
            }
            $seen[$step['id']] = true;

            $step += [
                'label' => null,   // display name; id, de-dashed, when absent
                'weight' => 50,
                'scope' => 'plugin',
                'needed' => null,
                'after' => [],
                'skippable' => true,
                'render' => null,
                'skip_note' => null,
                'hidden_when_skipped' => false,
            ];
            self::validate_scope($step['scope']);
            $step['_seq'] = $seq++;          // registration order, the tiebreak
            $steps[] = $step;
        }

        return $steps;
    }

    /**
     * Order all steps: weight, then registration order, with `after` edges as
     * hard constraints. Kahn's algorithm picking the lightest available node, so
     * the sort is stable and a cycle leaves nodes stranded — which throws.
     *
     * Edges are honoured for ordering whether or not the dependency will run: a
     * dependent of a skipped step keeps its position, it is not stranded.
     *
     * @param list<array<string, mixed>> $steps
     *
     * @throws \LogicException on a dependency cycle
     *
     * @return list<array<string, mixed>>
     */
    public static function order(array $steps): array {
        $by_id = [];
        foreach ($steps as $s) {
            $by_id[$s['id']] = $s;
        }

        $blocked_by = [];   // id => count of unmet deps
        $unblocks = [];     // id => ids it unblocks
        foreach ($steps as $s) {
            $blocked_by[$s['id']] = 0;
            foreach ((array) $s['after'] as $dep) {
                if (!isset($by_id[$dep])) {
                    continue;   // edge to an unregistered id is inert
                }
                ++$blocked_by[$s['id']];
                $unblocks[$dep][] = $s['id'];
            }
        }

        $ordered = [];
        $available = array_filter($steps, static function ($s) use ($blocked_by) {
            return 0 === $blocked_by[$s['id']];
        });

        while (!empty($available)) {
            usort($available, static function ($a, $b) {
                return $a['weight'] === $b['weight']
                    ? $a['_seq'] <=> $b['_seq']
                    : $a['weight'] <=> $b['weight'];
            });
            $next = array_shift($available);
            $ordered[] = $next;
            foreach ($unblocks[$next['id']] ?? [] as $id) {
                if (0 === --$blocked_by[$id]) {
                    $available[] = $by_id[$id];
                }
            }
        }

        if (\count($ordered) !== \count($steps)) {
            $stranded = array_diff(array_keys($by_id), array_column($ordered, 'id'));
            throw new \LogicException(esc_html('Onboarding steps have a dependency cycle: '.implode(', ', $stranded)));
        }

        return $ordered;
    }

    /**
     * Resolve the plan for one plugin.
     *
     * Returns:
     *   steps    the steps to actually run, in order
     *   rail     EVERY registered step with a display state — done | skipped |
     *            current | pending. Skipped steps stay on the rail on purpose:
     *            "not asked · on file" is a promise about what we did not do, and
     *            a step that silently vanishes cannot make it.
     *   current  the first runnable step's id, or null when the wizard is over.
     *
     * @param mixed $facts
     *
     * @return array{steps: list<array<string, mixed>>, rail: list<array<string, mixed>>, current: ?string}
     */
    public static function resolve(string $plugin_name, $facts): array {
        $steps = self::order(self::steps($plugin_name, $facts));

        $site_state = (array) get_option(self::state_key($plugin_name, 'site'), []);
        $plugin_state = (array) get_option(self::state_key($plugin_name, 'plugin'), []);

        $plan = [];
        $rail = [];
        $in_plan = [];
        foreach ($steps as $step) {
            $record = null;
            if ('account' !== $step['scope']) {
                $state = 'site' === $step['scope'] ? $site_state : $plugin_state;
                $record = $state[self::record_key($step)] ?? null;
            }

            $label = $step['label'] ?? str_replace('-', ' ', $step['id']);
            if ($record) {
                $rail[] = [
                    'id' => $step['id'],
                    'label' => $label,
                    'state' => 'skipped' === $record['status'] ? 'skipped' : 'done',
                ];
                continue;
            }

            // A step behind a dependency that has not RUN yet is not decidable:
            // its needed() would be judging facts its dependency exists to create
            // ("Connected was skipped — no index yet", said before the credentials
            // step ever ran). Defer: it rails pending and re-resolves after the
            // dependency completes — the plan is recomputed every load anyway.
            $blocked = false;
            foreach ((array) $step['after'] as $dep) {
                if (isset($in_plan[$dep])) {
                    $blocked = true;
                    break;
                }
            }

            if (!$blocked && \is_callable($step['needed']) && !\call_user_func($step['needed'], $facts)) {
                // A step that only exists for some sites may leave the rail
                // entirely when it does not apply, so the stepper names the steps
                // THIS setup has, not every step registered. Once answered here
                // it is recorded, and records always rail as done above.
                if (empty($step['hidden_when_skipped'])) {
                    $rail[] = [
                        'id' => $step['id'],
                        'label' => $label,
                        'state' => 'skipped',
                        'note' => $step['skip_note'],
                    ];
                }
                continue;
            }
            $plan[] = $step;
            $in_plan[$step['id']] = true;
            $rail[] = ['id' => $step['id'], 'label' => $label, 'state' => 'pending'];
        }

        $current = $plan[0]['id'] ?? null;
        foreach ($rail as &$r) {
            if ($r['id'] === $current) {
                $r['state'] = 'current';
            }
        }
        unset($r);

        return ['steps' => $plan, 'rail' => $rail, 'current' => $current];
    }

    /**
     * Record an answer. $status: 'done' | 'skipped'.
     *
     * Account-scoped steps record nothing here — their truth lives elsewhere
     * and the caller (the step's own handler) is responsible for having written
     * it there. Recording a local shadow would only create a second source that
     * disagrees later.
     *
     * @throws \InvalidArgumentException on a status other than done or skipped
     */
    public static function mark(string $plugin_name, string $step_id, string $status): void {
        if (!\in_array($status, ['done', 'skipped'], true)) {
            throw new \InvalidArgumentException(esc_html("Onboarding mark status \"$status\" is not done|skipped"));
        }

        // The step's scope decides where (and whether) the record lands.
        $found = self::find($plugin_name, $step_id) ?? ['id' => $step_id, 'scope' => 'plugin'];
        if ('account' === $found['scope']) {
            return;
        }

        $key = self::state_key($plugin_name, $found['scope']);
        $state = (array) get_option($key, []);
        $state[self::record_key($found)] = [
            'status' => $status,
            'at' => time(),
        ];
        update_option($key, $state, false);
    }

    /**
     * Whether a step has a local record (done or skipped).
     *
     * @param array{id: string, scope: string} $step
     */
    public static function is_recorded(string $plugin_name, array $step): bool {
        if ('account' === $step['scope']) {
            return false;
        }
        $state = (array) get_option(self::state_key($plugin_name, $step['scope']), []);

        return isset($state[self::record_key($step)]);
    }

    /** Remove a step's local record, so the plan offers it again (Back). */
    public static function unmark(string $plugin_name, string $step_id): void {
        $found = self::find($plugin_name, $step_id);
        if (null === $found || 'account' === $found['scope']) {
            return;
        }
        $key = self::state_key($plugin_name, $found['scope']);
        $state = (array) get_option($key, []);
        unset($state[self::record_key($found)]);
        update_option($key, $state, false);
    }

    /**
     * A registered step by id, or null. Resolved without facts: only its id and scope are wanted.
     *
     * @return array<string, mixed>|null
     */
    private static function find(string $plugin_name, string $step_id): ?array {
        foreach (self::steps($plugin_name, (object) []) as $step) {
            if ($step['id'] === $step_id) {
                return $step;
            }
        }

        return null;
    }
}
