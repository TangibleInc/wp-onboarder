<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

use Tangible\Foundation\Plugin;

\defined('ABSPATH') || exit;

/**
 * Done: the last screen of every wizard. A plugin that registers its own
 * `done` step keeps it.
 *
 * A plugin shapes it through `tangible_onboarder_done` ($done, $plugin):
 *
 *   add_filter('tangible_onboarder_done', function ($done, $plugin) {
 *     if ('my-plugin' !== $plugin->slug) return $done;
 *     $done['summary'] = 'Ready. No merges run yet.';
 *     $done['primary'] = [ 'label' => 'Open Merge User Accounts', 'url' => admin_url('tools.php?page=…') ];
 *     $done['links'][] = [ 'label' => 'How merges work', 'url' => 'https://…', 'kind' => 'Article' ];
 *     // A warning right under the heading:
 *     $done['heading'] = 'My Plugin is installed';
 *     $done['notices'][] = [ 'title' => '…', 'text' => '…', 'actions' => [
 *       [ 'label' => 'Open settings', 'url' => …, 'style' => 'button' ],
 *       [ 'label' => 'Read why', 'url' => …, 'style' => 'link' ],
 *     ] ];
 *     return $done;
 *   }, 10, 2);
 *
 * `primary` is the button and where it lands. Links open in a new tab, so
 * setup is still there to finish.
 *
 * Something with a last question to ask (release notes, say) prints it on
 * `tangible_onboarder_done_after` ($plugin), after the step's own content,
 * and reads it on `tangible_onboarder_done_submit` ($ok, $plugin): return
 * false or a WP_Error to keep the step open. Setting
 * $done['submit_in_body'] says it prints the finishing button itself.
 */
final class Done {
    /** The filter that reshapes a plugin's Done. */
    public const FILTER = 'tangible_onboarder_done';

    /** The action that prints after Done's own content. */
    public const AFTER_ACTION = 'tangible_onboarder_done_after';

    /** The filter that reads what was printed there, on the finishing button. */
    public const SUBMIT_FILTER = 'tangible_onboarder_done_submit';

    /**
     * Add Done to a registered plugin's steps, for Plan's filter. Runs late,
     * so a plugin's own `done` is already there to be kept.
     *
     * @param mixed $steps
     * @param mixed $facts
     *
     * @return mixed
     */
    public static function steps($steps, $facts, string $slug = '') {
        $plugin = Onboarder::plugin($slug);
        if (!\is_array($steps) || null === $plugin) {
            return $steps;
        }
        foreach ($steps as $step) {
            if ('done' === ($step['id'] ?? null)) {
                return $steps;
            }
        }
        $done = self::config($plugin);
        $steps[] = [
            'id' => 'done',
            'label' => __('Done', 'tangible-onboarder'),
            'weight' => 1000,
            // Terminal: never a reason on its own to redirect, notify, or
            // count as "steps left". It only closes a wizard that asked something.
            'terminal' => true,
            'scope' => 'plugin',
            'skippable' => false,
            'width' => 'narrow',
            'align' => 'center',
            'submit_in_body' => $done['submit_in_body'],
            'submit_label' => $done['primary']['label'],
            'redirect_to' => $done['primary']['url'],
            'render' => static function () use ($plugin, $done): void {
                self::render($plugin, $done);
            },
            'handle' => static fn () => apply_filters(self::SUBMIT_FILTER, true, $plugin),
        ];

        return $steps;
    }

    /**
     * A plugin's Done, every key present.
     *
     * @return array{heading: string, summary: string, notices: array<mixed>, links_label: string, links: array<mixed>, primary: array{label: string, url: string}, submit_in_body: bool}
     */
    public static function config(Plugin $plugin): array {
        $defaults = [
            /* translators: %s: plugin name */
            'heading' => \sprintf(__('%s is ready', 'tangible-onboarder'), Onboarder::short_title($plugin->slug)),
            'summary' => '',
            'notices' => [],
            'links_label' => __('What people usually do next', 'tangible-onboarder'),
            'links' => [],
            'primary' => [
                'label' => __('Finish setup', 'tangible-onboarder'),
                'url' => Wizard::exit_url($plugin->slug),
            ],
            'submit_in_body' => false,
        ];
        $done = apply_filters(self::FILTER, $defaults, $plugin);
        $done = \is_array($done) ? $done : [];
        $string = static fn ($value, string $default): string => \is_string($value) && '' !== $value ? $value : $default;
        $primary = \is_array($done['primary'] ?? null) ? $done['primary'] : [];

        return [
            'heading' => $string($done['heading'] ?? null, $defaults['heading']),
            'summary' => $string($done['summary'] ?? null, ''),
            'notices' => \is_array($done['notices'] ?? null) ? $done['notices'] : [],
            'links_label' => $string($done['links_label'] ?? null, $defaults['links_label']),
            'links' => \is_array($done['links'] ?? null) ? $done['links'] : [],
            'primary' => [
                'label' => $string($primary['label'] ?? null, $defaults['primary']['label']),
                'url' => $string($primary['url'] ?? null, $defaults['primary']['url']),
            ],
            'submit_in_body' => !empty($done['submit_in_body']),
        ];
    }

    /** @param array<string, mixed> $done as config() answers */
    public static function render(Plugin $plugin, array $done): void {
        ?>
        <h2><?php echo esc_html($done['heading']); ?></h2>
        <?php if ('' !== $done['summary']) { ?>
          <p class="step-intro"><?php echo esc_html($done['summary']); ?></p>
        <?php } ?>

        <?php foreach ($done['notices'] as $notice) {
            if (\is_array($notice)) {
                self::notice($notice);
            }
        } ?>

        <?php if ($done['links']) { ?>
          <section class="tgbl-next">
            <p class="tgbl-next__label"><?php echo esc_html($done['links_label']); ?></p>
            <ul class="tgbl-card tgbl-links">
              <?php foreach ($done['links'] as $link) { ?>
                <li class="tgbl-links__row">
                  <a href="<?php echo esc_url((string) ($link['url'] ?? '#')); ?>" target="_blank" rel="noopener"><?php
                    echo esc_html((string) ($link['label'] ?? '')); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'tangible-onboarder'); ?></span></a>
                  <?php if (!empty($link['kind'])) { ?><span class="tgbl-tag"><?php echo esc_html((string) $link['kind']); ?></span><?php } ?>
                </li>
              <?php } ?>
            </ul>
          </section>
        <?php } ?>
        <?php
        do_action(self::AFTER_ACTION, $plugin);
    }

    /**
     * A warning under the Done heading: full column width, never inside a card.
     *
     * @param array<string, mixed> $notice title, text, tone, actions ([label, url, style button|link])
     */
    private static function notice(array $notice): void {
        ?>
        <div class="tgbl-notice is-<?php echo esc_attr((string) ($notice['tone'] ?? 'warning')); ?>" role="note">
          <span class="tgbl-notice__icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M12 2 1 21h22L12 2zm0 4.2L19.5 19h-15L12 6.2zM11 10v5h2v-5h-2zm0 6v2h2v-2h-2z"/></svg></span>
          <div class="tgbl-notice__body">
            <?php if (!empty($notice['title'])) { ?><p class="tgbl-notice__title"><?php echo esc_html((string) $notice['title']); ?></p><?php } ?>
            <?php if (!empty($notice['text'])) { ?><p class="tgbl-notice__text"><?php echo esc_html((string) $notice['text']); ?></p><?php } ?>
            <?php if (!empty($notice['actions']) && \is_array($notice['actions'])) { ?>
              <p class="tgbl-notice__actions">
                <?php foreach ($notice['actions'] as $action) {
                    $class = 'button' === ($action['style'] ?? 'link') ? 'tgbl-notice__button' : 'tgbl-notice__link'; ?>
                  <a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url((string) ($action['url'] ?? '#')); ?>" target="_blank" rel="noopener"><?php
                    echo esc_html((string) ($action['label'] ?? '')); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'tangible-onboarder'); ?></span></a>
                <?php } ?>
              </p>
            <?php } ?>
          </div>
        </div>
        <?php
    }
}
