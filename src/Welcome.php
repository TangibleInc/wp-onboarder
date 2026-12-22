<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

use Tangible\Foundation\Plugin;

\defined('ABSPATH') || exit;

/**
 * Welcome: the first screen of a plugin's setup, for a plugin that describes
 * one. A plugin with no `welcome` starts on its first real step.
 *
 * The screen is a media card, the plugin's: what it does, in its own colours.
 * A plugin describes it when it registers, or through the
 * `tangible_onboarder_welcome` filter ($config, $plugin), the same array
 * either way:
 *
 *   Onboarder::register($plugin, [
 *     'short_title' => 'Example',                   // "Example is ready"
 *     'welcome' => [
 *       'heading'  => 'Welcome to Example Plugin',  // the default
 *       'intro'    => 'Restyles courses, lessons…', // under the heading; default:
 *                                                   // the plugin header's Description
 *       'logo'     => $url,                         // on the hero; default: the `logo` arg
 *       'headline' => 'A cleaner LearnDash,',
 *       'accent'   => 'for free.',                  // the headline's coloured end
 *       'bullets'  => [ 'Focus mode, redesigned', … ],
 *       'inset'    => [ 'type' => 'features', 'items' => [ [ 'icon' => 'dashicons-…', 'label' => '…' ], … ] ],
 *                  // or [ 'type' => 'palette', 'rows' => [ [ 'label' => 'Primary', 'colors' => [ '#…', … ] ], … ] ]
 *                  // or a callable that echoes its own markup
 *       'media'    => [                             // an image, linked or captioned
 *         'image' => $url,
 *         'alt'   => '',                            // empty when the label says it all
 *         'href'  => 'https://…/whats-new',         // optional; opens in a new tab
 *         'label' => 'What’s new in 3.0',           // visible; the link's name
 *         'kind'  => 'post',                        // 'post' | 'video' (play badge)
 *       ],
 *       'video'    => $url,                         // the round play button; with no
 *                                                   // media image, same as media
 *                                                   // [href, kind: video]
 *       'stats'    => [ [ 'value' => '7,000+', 'label' => 'active installs' ], … ],
 *       'background' => 'linear-gradient(…)',       // the hero's ground
 *     ],
 *   ]);
 *
 * The hero's right-hand column holds the media image when there is one, else
 * the inset (with the video's play button on its corner). A media image with
 * no headline and no inset is the hero: it fills the card edge to edge, the
 * shape for a designed image with its copy drawn in.
 *
 * Beside the media card sits a form card, when something has a question to
 * ask there (an account, a licence key). This package asks none. Whatever
 * does prints its fields on `tangible_onboarder_welcome_form` ($plugin), or
 * nothing for a plugin it has no question for, and reads them on
 * `tangible_onboarder_welcome_submit` ($ok, $plugin): return false or a
 * WP_Error to keep the step open, as a step's `handle` does.
 *
 * Shown once per plugin per site.
 */
final class Welcome {
    /** The filter that supplies or reshapes a plugin's Welcome. An empty answer means no Welcome. */
    public const FILTER = 'tangible_onboarder_welcome';

    /** The action that prints the form card's contents. */
    public const FORM_ACTION = 'tangible_onboarder_welcome_form';

    /** The filter that reads the form card's fields on "Get started". */
    public const SUBMIT_FILTER = 'tangible_onboarder_welcome_submit';

    /**
     * Add Welcome to a registered plugin's steps, for Plan's filter.
     *
     * @param mixed $steps
     * @param mixed $facts
     *
     * @return mixed
     */
    public static function steps($steps, $facts, string $slug = '') {
        $plugin = Onboarder::plugin($slug);
        if (!\is_array($steps) || null === $plugin || null === self::config($plugin)) {
            return $steps;
        }
        $steps[] = [
            'id' => 'welcome',
            'label' => __('Welcome', 'tangible-onboarder'),
            'weight' => 5,
            'scope' => 'plugin',
            'skippable' => false,
            'submit_label' => __('Get started', 'tangible-onboarder'),
            // Until answered, except on a site that finished this plugin's
            // setup before it had a Welcome: its Done record says so, and
            // asking again would turn a finished setup back into "1 step left".
            'needed' => static function () use ($slug): bool {
                $state = get_option(Plan::state_key($slug, 'plugin'), []);

                return !\is_array($state) || empty($state['done']);
            },
            'skip_note' => _x('set up', 'setup step state', 'tangible-onboarder'),
            'render' => static function () use ($plugin): void {
                self::render($plugin);
            },
            'handle' => static fn () => apply_filters(self::SUBMIT_FILTER, true, $plugin),
        ];

        return $steps;
    }

    /**
     * A plugin's Welcome, every key present, or null when it described none.
     *
     * @return array<string, mixed>|null
     */
    public static function config(Plugin $plugin): ?array {
        $args = Onboarder::args($plugin->slug);
        $given = apply_filters(self::FILTER, \is_array($args['welcome'] ?? null) ? $args['welcome'] : [], $plugin);
        if (!\is_array($given) || [] === $given) {
            return null;
        }
        $config = array_merge([
            /* translators: %s: plugin name */
            'heading' => \sprintf(__('Welcome to %s', 'tangible-onboarder'), $plugin->title),
            'intro' => '',
            'logo' => \is_string($args['logo'] ?? null) ? $args['logo'] : '',
            'headline' => '',
            'accent' => '',
            'bullets' => [],
            'inset' => null,
            'media' => null,
            'video' => '',
            'stats' => [],
            'background' => '',
        ], $given);
        foreach (['heading', 'intro', 'logo', 'headline', 'accent', 'video', 'background'] as $key) {
            $config[$key] = \is_string($config[$key]) ? $config[$key] : '';
        }
        if ('' === $config['intro']) {
            $config['intro'] = self::plugin_description($plugin);
        }
        $config['bullets'] = \is_array($config['bullets']) ? $config['bullets'] : [];
        $config['stats'] = \is_array($config['stats']) ? $config['stats'] : [];
        $config['media'] = self::normalize_media($config['media'], $config['video']);

        return $config;
    }

    /** The Description line of the plugin header, tags stripped, in the plugin's own translation. */
    public static function plugin_description(Plugin $plugin): string {
        // get_plugin_data() is wp-admin's, which is where setup happens.
        if (!is_readable($plugin->file) || !\function_exists('get_plugin_data')) {
            return '';
        }
        $data = get_plugin_data($plugin->file, false, true);

        return trim(wp_strip_all_tags((string) ($data['Description'] ?? '')));
    }

    /**
     * The media slot, normalised: null, or every key present. A bare `video`
     * URL is media with no image: the play button.
     *
     * @param mixed $media
     *
     * @return array{image: string, alt: string, href: string, label: string, kind: string}|null
     */
    public static function normalize_media($media, string $video = ''): ?array {
        if (!\is_array($media) || (empty($media['image']) && empty($media['href']))) {
            if ('' === $video) {
                return null;
            }
            $media = ['href' => $video, 'kind' => 'video'];
        }
        $clean = [];
        foreach (['image', 'alt', 'href', 'label'] as $key) {
            $clean[$key] = \is_string($media[$key] ?? null) ? $media[$key] : '';
        }
        $clean['kind'] = 'video' === ($media['kind'] ?? '') ? 'video' : 'post';

        return $clean;
    }

    public static function render(Plugin $plugin): void {
        $config = self::config($plugin);
        if (null === $config) {
            return;
        }
        // The hook is site-wide, so a callback may be there for another
        // plugin's Welcome only. What it prints decides whether there's a card.
        ob_start();
        do_action(self::FORM_ACTION, $plugin);
        $form = trim((string) ob_get_clean());
        ?>
        <h2><?php echo esc_html($config['heading']); ?></h2>
        <?php if ('' !== $config['intro']) { ?>
          <p class="step-intro"><?php echo esc_html($config['intro']); ?></p>
        <?php } ?>
        <div class="tgbl-welcome">
          <?php self::media_card($plugin, $config); ?>
          <?php if ('' !== $form) { ?>
            <section class="tgbl-card tgbl-welcome__form">
              <?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- what the action's callbacks printed, escaped by them.?>
            </section>
          <?php } ?>
        </div>
        <?php
    }

    /** @param array<string, mixed> $config */
    private static function media_card(Plugin $plugin, array $config): void {
        $rich = '' !== $config['headline'];
        $media = $config['media'];
        $image = $media && '' !== $media['image'];
        if ($image && !$rich && !$config['inset']) {
            echo '<section class="tgbl-media">';
            self::media_hero($media);
            self::stats($config['stats']);
            echo '</section>';

            return;
        }
        // A bare link (no image, no inset) is only the play button: it rides
        // in the inset slot but needs no second column.
        $aside = $image || $config['inset'];
        $classes = 'tgbl-hero'.($rich ? '' : ' is-plain').($aside ? ' has-aside' : '');
        ?>
        <section class="tgbl-media">
          <div class="<?php echo esc_attr($classes); ?>"<?php if ('' !== $config['background']) { ?> style="background:<?php echo esc_attr($config['background']); ?>"<?php } ?>>
            <div class="tgbl-hero__copy">
              <?php if ('' !== $config['logo']) { ?>
                <img class="tgbl-hero__logo" src="<?php echo esc_url(set_url_scheme($config['logo'])); ?>" alt="" />
              <?php } ?>
              <?php if ($rich) { ?>
                <p class="tgbl-hero__headline"><?php echo esc_html($config['headline']);
                  if ('' !== $config['accent']) {
                      echo ' <em>'.esc_html($config['accent']).'</em>';
                  } ?></p>
                <?php if ($config['bullets']) { ?>
                  <ul class="tgbl-hero__bullets">
                    <?php foreach ($config['bullets'] as $bullet) { ?>
                      <li><span class="tgbl-hero__tick"><?php echo Ui::check_svg('12px'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.?></span><?php echo esc_html((string) $bullet); ?></li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              <?php } else { ?>
                <p class="tgbl-hero__headline"><?php echo esc_html($plugin->title); ?></p>
              <?php } ?>
            </div>
            <?php if ($image) {
                self::media_image($media);
            } elseif ($config['inset'] || $media) { ?>
              <div class="tgbl-hero__inset">
                <?php self::inset($config['inset']); ?>
                <?php if ($media) { ?>
                  <a class="tgbl-play" href="<?php echo esc_url($media['href']); ?>" target="_blank" rel="noopener"
                     aria-label="<?php echo esc_attr(self::new_tab_label($media)); ?>"><?php echo self::play_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.?></a>
                <?php } ?>
              </div>
            <?php } ?>
          </div>
          <?php self::stats($config['stats']); ?>
        </section>
        <?php
    }

    /** @param array<mixed> $stats */
    private static function stats(array $stats): void {
        if (!$stats) {
            return;
        }
        echo '<dl class="tgbl-stats">';
        foreach ($stats as $stat) {
            echo '<div class="tgbl-stats__item"><dt>'.esc_html((string) ($stat['value'] ?? '')).'</dt><dd>'.esc_html((string) ($stat['label'] ?? '')).'</dd></div>';
        }
        echo '</dl>';
    }

    /**
     * The media image as the whole hero. Linked, the image is the link: its
     * name is the label, announced as opening a new tab, with a badge in the
     * corner that says what clicking does (play, or an arrow for a post).
     * Unlinked, the image's alt is all there is to say.
     *
     * @param array{image: string, alt: string, href: string, label: string, kind: string} $media
     */
    private static function media_hero(array $media): void {
        $src = set_url_scheme($media['image']);
        if ('' === $media['href']) { ?>
          <div class="tgbl-hero is-image">
            <img src="<?php echo esc_url($src); ?>" alt="<?php echo esc_attr($media['alt']); ?>" />
          </div>
          <?php return;
        } ?>
        <a class="tgbl-hero is-image tgbl-media-link" href="<?php echo esc_url($media['href']); ?>" target="_blank" rel="noopener">
          <img src="<?php echo esc_url($src); ?>" alt="<?php echo esc_attr($media['alt']); ?>" />
          <span class="tgbl-hero__badge" aria-hidden="true"><?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
            echo 'video' === $media['kind'] ? self::play_svg()
                : '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="M7 17 17 7M9 7h8v8"/></svg>'; ?></span>
          <span class="screen-reader-text"><?php echo esc_html(self::new_tab_label($media)); ?></span>
        </a>
        <?php
    }

    /**
     * The media's visible label: the plugin's, else one that names the kind.
     *
     * @param array{image: string, alt: string, href: string, label: string, kind: string} $media
     */
    public static function media_label(array $media): string {
        if ('' !== $media['label']) {
            return $media['label'];
        }

        return 'video' === $media['kind']
            ? __('Watch the video', 'tangible-onboarder')
            : __('Read more', 'tangible-onboarder');
    }

    /** @param array{image: string, alt: string, href: string, label: string, kind: string} $media */
    private static function new_tab_label(array $media): string {
        /* translators: %s: link text, e.g. "Watch the video" */
        return \sprintf(__('%s (opens in a new tab)', 'tangible-onboarder'), self::media_label($media));
    }

    private static function play_svg(): string {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true" focusable="false"><path d="M8 5v14l11-7z"/></svg>';
    }

    /**
     * The media image beside the copy. Linked, the image and its visible
     * label are one link and the label is its name; the new tab is announced,
     * since leaving the wizard's tab would lose the step. Unlinked, it is a
     * captioned figure.
     *
     * @param array{image: string, alt: string, href: string, label: string, kind: string} $media
     */
    private static function media_image(array $media): void {
        $src = set_url_scheme($media['image']);
        $video = 'video' === $media['kind'];
        if ('' !== $media['href']) { ?>
          <a class="tgbl-hero__figure tgbl-media-link<?php echo $video ? ' is-video' : ''; ?>"
             href="<?php echo esc_url($media['href']); ?>" target="_blank" rel="noopener">
            <span class="tgbl-media-link__frame">
              <img src="<?php echo esc_url($src); ?>" alt="<?php echo esc_attr($media['alt']); ?>" />
              <?php if ($video) { ?><span class="tgbl-media-link__play"><?php echo self::play_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.?></span><?php } ?>
            </span>
            <span class="tgbl-media-link__label"><?php echo esc_html(self::media_label($media)); ?><span
              class="tgbl-media-link__ext" aria-hidden="true">↗</span><span
              class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'tangible-onboarder'); ?></span></span>
          </a>
        <?php } else { ?>
          <figure class="tgbl-hero__figure">
            <span class="tgbl-media-link__frame">
              <img src="<?php echo esc_url($src); ?>" alt="<?php echo esc_attr($media['alt']); ?>" />
            </span>
            <?php if ('' !== $media['label']) { ?>
              <figcaption class="tgbl-media-link__label"><?php echo esc_html($media['label']); ?></figcaption>
            <?php } ?>
          </figure>
        <?php }
        }

    /**
     * The white card inside the hero: a feature grid, a palette, or the plugin's own.
     *
     * @param mixed $inset
     */
    private static function inset($inset): void {
        if (\is_callable($inset)) {
            $inset();

            return;
        }
        if (!\is_array($inset)) {
            return;
        }
        if ('features' === ($inset['type'] ?? '')) {
            echo '<ul class="tgbl-inset-features">';
            foreach ((array) ($inset['items'] ?? []) as $item) {
                echo '<li><span class="dashicons '.esc_attr((string) ($item['icon'] ?? 'dashicons-yes')).'" aria-hidden="true"></span>'.esc_html((string) ($item['label'] ?? '')).'</li>';
            }
            echo '</ul>';
        } elseif ('palette' === ($inset['type'] ?? '')) {
            echo '<div class="tgbl-inset-palette">';
            foreach ((array) ($inset['rows'] ?? []) as $row) {
                echo '<div class="tgbl-inset-palette__row"><span class="tgbl-inset-palette__label">'.esc_html((string) ($row['label'] ?? '')).'</span>';
                foreach ((array) ($row['colors'] ?? []) as $color) {
                    echo '<span class="tgbl-inset-palette__swatch" style="background:'.esc_attr(sanitize_hex_color((string) $color) ?: '#ccc').'"></span>';
                }
                echo '</div>';
            }
            echo '</div>';
        }
    }
}
