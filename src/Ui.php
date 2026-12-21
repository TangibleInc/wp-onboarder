<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The pieces a step's `render` composes its body from.
 *
 * The markup is the same DOM the Tangible UI components emit, classes and
 * all, over native inputs the browser owns: the form submits, keyboard-focuses
 * and works with JavaScript off.
 */
final class Ui {
    /** The design's check, at 1em: bullets, the connected box, option cards. */
    public static function check_svg(string $size = '1em'): string {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="'.esc_attr($size)
            .'" height="'.esc_attr($size).'" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10.687 16.567 18.14 3.99l1.72 1.02-8.547 14.423-7.382-5.111 1.138-1.644z" clip-rule="evenodd"/></svg>';
    }

    /**
     * The wizard's step strip: a small dot and a label per step, the current
     * one a filled pill. No numerals, no checkmark, no progress bar.
     *
     * Skipped steps render as done (the design has no third state) and keep a
     * visually-hidden ", skipped" for assistive technology.
     *
     * @param list<array{id: string, label: string, state: string}> $rail
     */
    public static function stepper(array $rail, ?string $current_id): void {
        ?>
        <nav aria-label="<?php esc_attr_e('Setup progress', 'tangible-onboarder'); ?>" class="tgbl-steps">
          <ol class="tgbl-steps__list">
            <?php foreach ($rail as $row) {
                $state = $row['state'];
                $suffix = 'done' === $state ? _x('complete', 'setup step state', 'tangible-onboarder')
                    : ('skipped' === $state ? _x('skipped', 'setup step state', 'tangible-onboarder') : ''); ?>
              <li class="tgbl-steps__step" data-state="<?php echo esc_attr($state); ?>"
                  <?php if ($row['id'] === $current_id) {
                      echo 'aria-current="step"';
                  } ?>>
                <span class="tgbl-steps__dot" aria-hidden="true"></span>
                <span class="tgbl-steps__label"><?php echo esc_html(ucfirst($row['label'])); ?></span>
                <?php if ($suffix) { ?><span class="tui-visually-hidden">, <?php echo esc_html($suffix); ?></span><?php } ?>
              </li>
            <?php } ?>
          </ol>
        </nav>
        <?php
    }

    /**
     * A selectable option card, over a native radio or checkbox. Steps compose
     * these for a choice; the group wrapper is option_group().
     *
     * $args: name, value, title, checked, type (radio|checkbox), description,
     *        badge, meta, variant (card|row|plain), bullets (string[]),
     *        content (callable — extra markup rendered inside the body, under
     *        the description; the design nests a field under a chosen option)
     *
     * `plain` is the design's "Basic Option": a radio, a title and a one-line
     * description with no box around it, used inside a white card that
     * carries the section title.
     *
     * @param array<string, mixed> $args
     */
    public static function option_card(array $args): void {
        $a = wp_parse_args($args, [
            'type' => 'radio', 'variant' => 'card', 'checked' => false,
            'description' => '', 'badge' => '', 'meta' => '', 'bullets' => [],
            'content' => null,
        ]);
        // The control's shape follows the input type, not the card variant: a
        // tick in a square says "pick as many as you like", a dot in a circle
        // says "pick one".
        $classes = 'tui-option-card'
            .('radio' === $a['type'] ? ' is-radio' : ' is-checkbox')
            .('row' === $a['variant'] ? ' is-row' : '')
            .('plain' === $a['variant'] ? ' is-plain' : '')
            .($a['checked'] ? ' is-selected' : '');
        ?>
        <label class="<?php echo esc_attr($classes); ?>" data-tgbl-option>
          <input class="tui-option-card__input tui-visually-hidden"
                 type="<?php echo esc_attr($a['type']); ?>"
                 name="<?php echo esc_attr($a['name']); ?>"
                 value="<?php echo esc_attr($a['value']); ?>"
                 <?php checked($a['checked']); ?> />
          <span class="tui-option-card__control" aria-hidden="true"><?php
          if ('radio' !== $a['type']) { ?><span class="tui-icon"><?php
              // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup from check_svg().
              echo self::check_svg(); ?></span><?php } ?></span>
          <span class="tui-option-card__body">
            <span class="tui-option-card__heading">
              <span class="tui-option-card__title"><?php echo esc_html($a['title']); ?></span>
              <?php if ($a['badge']) { ?><span class="tui-option-card__badge"><?php echo esc_html($a['badge']); ?></span><?php } ?>
            </span>
            <?php if ($a['description']) { ?>
              <span class="tui-option-card__description"><?php echo esc_html($a['description']); ?></span>
            <?php } ?>
            <?php if (\is_callable($a['content'])) { ?>
              <span class="tui-option-card__content"><?php \call_user_func($a['content'], $a); ?></span>
            <?php } ?>
            <?php if ('card' === $a['variant'] && $a['bullets']) { ?>
              <span class="tui-option-card__bullets">
                <?php foreach ($a['bullets'] as $bullet) { ?>
                  <span class="tui-option-card__bullet"><span class="tui-icon"><?php
                      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup from check_svg().
                      echo self::check_svg(); ?></span><?php echo esc_html($bullet); ?></span>
                <?php } ?>
              </span>
            <?php } ?>
          </span>
          <?php if ($a['meta']) { ?><span class="tui-option-card__meta"><?php echo esc_html($a['meta']); ?></span><?php } ?>
        </label>
        <?php
    }

    /**
     * Group wrapper for option cards.
     *
     * @param callable $render_cards echoes the cards
     * @param string|int $layout 'stack' (one per row), 'grid' (auto-fit), or a column
     *                           count: short choices read as a row of siblings
     * @param bool $single true for pick-one (a radiogroup), false for pick-many
     */
    public static function option_group(string $aria_label, callable $render_cards, $layout = 'stack', bool $single = true): void {
        $class = 'tui-option-card-group';
        if ('stack' === $layout) {
            $class .= ' is-stack';
        } elseif (\is_int($layout) || ctype_digit((string) $layout)) {
            $class .= ' is-cols-'.(int) $layout;
        }
        ?>
        <div role="<?php echo esc_attr($single ? 'radiogroup' : 'group'); ?>"
             aria-label="<?php echo esc_attr($aria_label); ?>"
             class="<?php echo esc_attr($class); ?>">
          <?php $render_cards(); ?>
        </div>
        <?php
    }

    /**
     * A toggle row: "include this, or don't".
     *
     * A switch on the right of a titled row. A box with a tick reads as "add
     * this to a list"; a switch reads as "this is on", which is the truthful
     * shape for a thing that either happens or does not. The control
     * underneath is a native checkbox wearing a track and a thumb.
     *
     * $args: name, value, title, checked, description, meta, note,
     *        tone ('detected' tints the row), count (summed into an element
     *        marked data-tgbl-estimate)
     *
     * @param array<string, mixed> $args
     */
    public static function toggle_row(array $args): void {
        $a = wp_parse_args($args, [
            'checked' => false, 'description' => '', 'meta' => '', 'note' => '',
            'tone' => '', 'count' => null, 'value' => '1',
        ]);
        // Title, description, meta and control are siblings rather than
        // nested, so each variant can place them with grid areas.
        $classes = 'tgbl-toggle-row'
            .($a['tone'] ? ' is-tone-'.$a['tone'] : '')
            .($a['description'] ? ' has-desc' : '')
            .($a['checked'] ? ' is-on' : '');
        ?>
        <label class="<?php echo esc_attr($classes); ?>">
          <span class="tgbl-toggle-row__title"><?php echo esc_html($a['title']);
        if ($a['note']) { ?> <em class="tgbl-toggle-row__note"><?php
            echo esc_html($a['note']); ?></em><?php } ?></span>
          <?php if ($a['description']) { ?>
            <span class="tgbl-toggle-row__desc"><?php echo esc_html($a['description']); ?></span>
          <?php } ?>
          <?php if ($a['meta']) { ?>
            <span class="tgbl-toggle-row__meta"><?php echo esc_html($a['meta']); ?></span>
          <?php } ?>
          <input class="tgbl-toggle" type="checkbox"
                 name="<?php echo esc_attr($a['name']); ?>"
                 value="<?php echo esc_attr($a['value']); ?>"
                 <?php if (null !== $a['count']) { ?>data-count="<?php echo (int) $a['count']; ?>"<?php } ?>
                 <?php checked($a['checked']); ?> />
        </label>
        <?php
    }

    /**
     * Wrapper for toggle rows.
     *
     * @param callable $render_rows echoes the rows
     * @param int $cols 1 (full-width rows) or 2 (the tinted pair)
     */
    public static function toggle_group(string $aria_label, callable $render_rows, int $cols = 1): void {
        ?>
        <div role="group" aria-label="<?php echo esc_attr($aria_label); ?>"
             class="tgbl-toggle-group<?php echo 2 === $cols ? ' is-cols-2' : ''; ?>">
          <?php $render_rows(); ?>
        </div>
        <?php
    }
}
