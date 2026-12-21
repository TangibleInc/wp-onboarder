<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The setup page: a full-screen takeover of one hidden wp-admin page per
 * plugin, and the door its form posts to.
 *
 * The frame is the Plugin Wizard design:
 *
 *   top bar    the plugin's lockup left, "Exit setup" right, in a white band
 *   stepper    every step named, in its own white band under the top bar
 *   page       a grey ground edge to edge; heading, intro, cards and panels
 *              sit directly on it inside a centred column. A step may declare
 *              'aside' (callable) for the two-column facts-panel layout.
 *   footer     a white band pinned to the bottom of the viewport: Back left,
 *              "Skip this step" and the outcome-named primary right.
 *
 * Layout keys a step may set:
 *
 *   width          'narrow' — the 720 column, for a single card or a list —
 *                  or 'wide' (default) — 1200, for things side by side.
 *   align          'center' centres the heading block (Done).
 *   actions        [ answer => [ 'label' => …, 'style' => 'primary'|'outline' ] ]
 *                  The footer's right side as answer buttons instead of
 *                  Skip/Continue. Each posts do=answer:<answer>, which the
 *                  shell runs as Continue with $_POST['answer'] set. A body
 *                  button may post the same shape.
 *   submit_label   the primary button's text, in place of "Continue".
 *   submit_in_body true when the step prints its own Continue, so the footer
 *                  keeps only Back.
 *
 * Server-rendered on purpose: the markup is the Tangible UI components' own
 * DOM, so a hydration layer can land on it later without a redesign.
 */
final class Screen {
    /** The admin-post action the wizard's form posts to; also its nonce action. */
    public const ACTION = 'tangible_onboarder_step';

    private static bool $door_open = false;

    /** Give one plugin its setup page. Called by Onboarder::register(). */
    public static function add(string $slug): void {
        add_action('admin_menu', static function () use ($slug): void {
            // Parent '' = reachable by URL, absent from menus.
            $hook = add_submenu_page(
                '',
                Onboarder::title($slug),
                '',
                'manage_options',
                Wizard::setup_slug($slug),
                static function () use ($slug): void {
                    self::render($slug);
                }
            );
            if ($hook) {
                add_action('load-'.$hook, static function () use ($slug): void {
                    self::prepare($slug);
                });
            }
        });

        if (!self::$door_open) {
            self::$door_open = true;
            add_action('admin_post_'.self::ACTION, [self::class, 'handle_post']);
        }
    }

    /** Before the setup page's header goes out. */
    public static function prepare(string $slug): void {
        // Hidden pages resolve no page title, and admin-header warns on a null
        // one, which also breaks any header sent later in the request. Supply
        // the title before admin-header runs.
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the only way to title a page that has no menu entry.
        $GLOBALS['title'] = self::page_title($slug);
        // The wizard is a takeover: the CSS hides the admin bar, but WordPress
        // still emits its markup and a remote gravatar request for it. Inside
        // wp-admin the `show_admin_bar` filter is never consulted, so the
        // render action is what has to go.
        remove_action('in_admin_header', 'wp_admin_bar_render', 0);
        // Screen Options is a float at the top of #wpbody-content, and the
        // wizard is a new formatting context, so it narrows beside the float:
        // a grey strip down the right of every step. Not emitting it is the fix.
        add_filter('screen_options_show_screen', '__return_false');
    }

    /** "{Plugin} setup": the page's title, and the plugin logo's text alternative. */
    public static function page_title(string $slug): string {
        /* translators: %s: plugin name */
        return \sprintf(__('%s setup', 'tangible-onboarder'), Onboarder::title($slug));
    }

    /** The form's door: capability, nonce, then the submission, then back to the page. */
    public static function handle_post(): never {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to set up plugins on this site.', 'tangible-onboarder'), 403);
        }
        check_admin_referer(self::ACTION);
        $field = static fn (string $key): string => isset($_POST[$key]) && \is_string($_POST[$key])
            ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        $slug = $field('plugin');
        Wizard::handle_submission($slug, ['step' => $field('step'), 'do' => $field('do')]);
        $next = Wizard::pending_redirect();
        if (null === $next || '' === $next) {
            $next = Onboarder::plugin($slug) ? Wizard::setup_url($slug) : admin_url();
        }
        wp_safe_redirect($next);
        exit;
    }

    /**
     * URL of a file in assets/, versioned by its modification time: hosts
     * cache these for years, so a change would otherwise never reach a browser
     * that has seen the page. plugins_url() may answer with the wrong scheme
     * behind SSL proxies, hence set_url_scheme().
     */
    public static function asset_url(string $file): string {
        $root = \dirname(__DIR__);
        $mtime = @filemtime($root.'/assets/'.$file);

        return set_url_scheme(plugins_url('assets/'.$file, $root.'/composer.json'))
            .($mtime ? '?v='.$mtime : '');
    }

    /** The content column for one step: 720 or 1200, heading left or centred. */
    public static function page_classes(array $step): string {
        return 'tgbl-wizard__page'
            .('narrow' === ($step['width'] ?? 'wide') ? ' is-narrow' : '')
            .('center' === ($step['align'] ?? '') ? ' is-center' : '');
    }

    /**
     * The top bar's lockup. A plugin that gave its own logo wears it (a full
     * lockup needs no text beside it). Everything else gets the Tangible logo,
     * mark and wordmark (the mark alone on a phone), with the plugin's name
     * beside it.
     */
    public static function lockup(string $slug): void {
        $logo = Onboarder::args($slug)['logo'] ?? '';
        if (\is_string($logo) && '' !== $logo) {
            // Behind an SSL proxy the URL can be http:// while the page is
            // https, and the logo would be blocked as mixed content.
            ?>
            <img class="tgbl-wizard__logo is-plugin" src="<?php echo esc_url(set_url_scheme($logo)); ?>"
                 alt="<?php echo esc_attr(self::page_title($slug)); ?>" />
            <?php
            return;
        }
        $title = trim(str_ireplace(['tangible ', ' plugin'], ['', ''], Onboarder::title($slug)));
        ?>
        <picture>
          <?php // On a phone the wordmark leaves no room for the plugin's name: the mark alone.?>
          <source media="(max-width: 600px)" srcset="<?php echo esc_url(self::asset_url('tangible-mark.svg')); ?>" />
          <img class="tgbl-wizard__logo" src="<?php echo esc_url(self::asset_url('tangible-logo.svg')); ?>"
               alt="Tangible" />
        </picture>
        <span class="tgbl-wizard__lockup"><span><?php echo esc_html($title); ?></span></span>
        <?php
    }

    /** The whole page, for one plugin. */
    public static function render(string $slug): void {
        // Opening the wizard by hand counts: the activation redirect never
        // fires for a plugin someone already set up this way.
        Onboarder::mark_onboarded($slug);
        $plugin = Onboarder::plugin($slug);
        $facts = Wizard::facts($slug);
        $plan = Plan::resolve($slug, $facts);
        $back = $plan['current'] ? Wizard::back_target($slug, $facts, $plan) : null;
        $step = $plan['steps'][0] ?? null;

        self::print_style('tangible-onboarder-wizard', 'wizard.css');
        ?>
        <div class="tui-interface tgbl-wizard">
          <header class="tgbl-wizard__topbar">
            <?php self::lockup($slug); ?>
            <a class="tui-button is-style-ghost is-theme-primary tgbl-wizard__exit"
               href="<?php echo esc_url(Wizard::exit_url($slug)); ?>"><?php esc_html_e('Exit setup', 'tangible-onboarder'); ?></a>
          </header>
          <div class="tgbl-wizard__stepbar">
            <?php Ui::stepper($plan['rail'], $plan['current']); ?>
          </div>

          <?php if (!$step) { ?>
            <form>
              <main class="tgbl-wizard__well">
                <?php // Centred like Done, which this is on a return visit.?>
                <div class="<?php echo esc_attr(self::page_classes(['width' => 'narrow', 'align' => 'center'])); ?>">
                  <div class="tgbl-wizard__body">
                    <h2><?php esc_html_e('Nothing left to ask.', 'tangible-onboarder'); ?></h2>
                    <p class="step-intro"><?php esc_html_e('Everything is either configured or already on file.', 'tangible-onboarder'); ?></p>
                    <p class="tgbl-all-done__next"><a class="tui-button is-style-outline"
                       href="<?php echo esc_url(Wizard::exit_url($slug)); ?>"><?php esc_html_e('Exit setup', 'tangible-onboarder'); ?></a></p>
                  </div>
                </div>
              </main>
            </form>
          <?php } else { ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
              <?php wp_nonce_field(self::ACTION); ?>
              <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>" />
              <input type="hidden" name="plugin" value="<?php echo esc_attr($slug); ?>" />
              <input type="hidden" name="step" value="<?php echo esc_attr($step['id']); ?>" />
              <?php if (empty($step['actions']) && empty($step['submit_in_body'])) { ?>
                <?php // Enter in a field submits with the form's FIRST button, which
                      // would be Back, or a button inside a card. Make it Continue.?>
                <button type="submit" name="do" value="continue" class="tui-visually-hidden" tabindex="-1" aria-hidden="true"></button>
              <?php } ?>

              <main class="tgbl-wizard__well">
                <div class="<?php echo esc_attr(self::page_classes($step)); ?>">
                  <?php $error = get_transient(Wizard::error_key($slug));
              if ($error) {
                  delete_transient(Wizard::error_key($slug)); ?>
                    <div class="tui-notice is-theme-danger tgbl-keep" role="alert">
                      <div class="tui-notice__inner"><div class="tui-notice__body"><?php echo esc_html($error); ?></div></div>
                    </div>
                  <?php } ?>

                  <div class="tgbl-wizard__body">
                    <?php
                $body = $step['render'] ?? null;
              $aside = $step['aside'] ?? null;
              $render = static function () use ($body, $step, $plugin, $facts): void {
                  if (\is_callable($body)) {
                      $body($plugin, $facts, $step);
                  } else {
                      echo '<h2>'.esc_html($step['id']).'</h2>';
                  }
              };
              if (\is_callable($aside)) { ?>
                      <div class="tgbl-cols">
                        <div class="main"><?php $render(); ?></div>
                        <aside class="tgbl-aside"><?php $aside($plugin, $facts, $step); ?></aside>
                      </div>
                    <?php } else {
                        $render();
                    } ?>
                  </div>
                </div>
              </main>
              <?php
              // The footer only when it holds something: Done with its button
              // in the body, and no Back, would otherwise be an empty band.
              $has_actions = !empty($step['actions']) && \is_array($step['actions']);
              if ($back || $has_actions || $step['skippable'] || empty($step['submit_in_body'])) { ?>
              <footer class="tgbl-wizard__footer">
                <?php if ($back) { ?>
                  <button class="tui-button is-style-outline tgbl-back" type="submit" name="do" value="back" formnovalidate><?php echo esc_html_x('Back', 'button: previous setup step', 'tangible-onboarder'); ?></button>
                <?php } ?>
                <span style="flex:1"></span>
                <?php if ($has_actions) {
                    // Answer buttons: equal standing, nothing preselected —
                    // each one is a complete answer.
                    foreach ($step['actions'] as $answer => $action) {
                        $style = 'primary' === ($action['style'] ?? 'outline') ? 'is-theme-primary' : 'is-style-outline'; ?>
                    <button class="tui-button <?php echo esc_attr($style); ?>" type="submit" name="do"
                            value="answer:<?php echo esc_attr((string) $answer); ?>"><?php echo esc_html($action['label'] ?? (string) $answer); ?></button>
                  <?php }
                    } else { ?>
                  <?php if ($step['skippable']) { ?>
                    <button class="tgbl-skip" type="submit" name="do" value="skip"><?php esc_html_e('Skip this step', 'tangible-onboarder'); ?></button>
                  <?php } ?>
                  <?php if (empty($step['submit_in_body'])) { ?>
                    <button class="tui-button is-theme-primary" type="submit" name="do" value="continue"><?php
                      echo esc_html($step['submit_label'] ?? __('Continue', 'tangible-onboarder')); ?></button>
                  <?php } ?>
                <?php } ?>
              </footer>
              <?php } ?>
            </form>
          <?php } ?>
        </div>
        <?php
        self::print_script('tangible-onboarder-wizard', 'wizard.js');
    }

    /**
     * Print one of the package's stylesheets right here, through the
     * WordPress dependency API rather than a hand-written tag (Plugin Check
     * and wordpress.org review require it). Printing on the spot, not
     * enqueuing, keeps it working on the full-screen setup page, which renders
     * past the point where enqueued styles go out. The version is in the URL.
     */
    private static function print_style(string $handle, string $file): void {
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versioned by modification time, in asset_url().
        wp_register_style($handle, self::asset_url($file), [], null);
        wp_print_styles($handle);
    }

    private static function print_script(string $handle, string $file): void {
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versioned by modification time, in asset_url().
        wp_register_script($handle, self::asset_url($file), [], null, true);
        wp_print_scripts($handle);
    }
}
