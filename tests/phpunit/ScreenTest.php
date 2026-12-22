<?php

use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\Screen;
use Tangible\Onboarder\Ui;
use Tangible\Onboarder\Wizard;

/**
 * The setup page's markup, and the pieces steps build theirs from.
 */
class ScreenTest extends WP_UnitTestCase {

  function setUp(): void {
    parent::setUp();
    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    Onboarder::register(onboarder_test_plugin('screentest', [ 'title' => 'Tangible Screen Test Plugin' ]));
  }

  function tearDown(): void {
    remove_all_filters(Plan::FILTER);
    foreach ([Onboarder::ONBOARDED, 'tangible_onboarder_state__screentest'] as $option) delete_option($option);
    delete_transient(Wizard::error_key('screentest'));
    parent::tearDown();
  }

  private function steps($steps) {
    add_filter(Plan::FILTER, function ($all, $facts, $name) use ($steps) {
      return $name === 'screentest' ? array_merge($all, $steps) : $all;
    }, 10, 3);
  }

  private function page($slug = 'screentest') {
    ob_start();
    Screen::render($slug);
    return ob_get_clean();
  }

  private function html($callback) {
    ob_start();
    $callback();
    return ob_get_clean();
  }

  function test_the_page_is_a_form_for_the_current_step() {
    $this->steps([
      [ 'id' => 'first', 'label' => 'first', 'weight' => 1, 'render' => function ($plugin, $facts, $step) {
        echo '<h2>Body of ' . esc_html($step['id']) . ' for ' . esc_html($plugin->slug) . '</h2>';
      } ],
      [ 'id' => 'second', 'weight' => 2 ],
    ]);
    $html = $this->page();

    $this->assertStringContainsString('<h2>Body of first for screentest</h2>', $html);
    $this->assertStringContainsString('name="action" value="tangible_onboarder_step"', $html);
    $this->assertStringContainsString('name="plugin" value="screentest"', $html);
    $this->assertStringContainsString('name="step" value="first"', $html);
    $this->assertStringContainsString('name="_wpnonce"', $html);
    $this->assertStringContainsString('name="do" value="skip"', $html);
    $this->assertStringContainsString('>Continue</button>', $html);
    // Nothing answered yet, so nothing to go back to.
    $this->assertStringNotContainsString('value="back"', $html);
    // The step strip names every step and marks the current one.
    $this->assertMatchesRegularExpression('/data-state="current"\s+aria-current="step">.*?First/s', $html);
    $this->assertStringContainsString('assets/wizard.css?v=', $html);
    $this->assertStringContainsString('assets/wizard.js?v=', $html);
  }

  function test_a_step_without_a_render_shows_its_id() {
    $this->steps([[ 'id' => 'bare' ]]);
    $this->assertStringContainsString('<h2>bare</h2>', $this->page());
  }

  function test_back_appears_once_there_is_a_step_to_go_back_to() {
    $this->steps([[ 'id' => 'first', 'weight' => 1 ], [ 'id' => 'second', 'weight' => 2 ]]);
    Wizard::handle_submission('screentest', [ 'step' => 'first', 'do' => 'continue' ]);
    $html = $this->page();
    $this->assertStringContainsString('name="step" value="second"', $html);
    $this->assertStringContainsString('name="do" value="back"', $html);
    $this->assertStringContainsString(', complete</span>', $html);
  }

  function test_a_skipped_step_says_so_to_assistive_technology() {
    $this->steps([[ 'id' => 'first', 'weight' => 1 ], [ 'id' => 'second', 'weight' => 2 ]]);
    Wizard::handle_submission('screentest', [ 'step' => 'first', 'do' => 'skip' ]);
    $this->assertStringContainsString(', skipped</span>', $this->page());
  }

  function test_an_unskippable_step_has_no_skip_and_a_named_primary() {
    $this->steps([[ 'id' => 'must', 'skippable' => false, 'submit_label' => 'Save & test' ]]);
    $html = $this->page();
    $this->assertStringNotContainsString('value="skip"', $html);
    $this->assertStringContainsString('>Save &amp; test</button>', $html);
  }

  function test_answer_buttons_replace_skip_and_continue() {
    $this->steps([[ 'id' => 'ask', 'actions' => [
      'no' => [ 'label' => 'No thanks' ], 'yes' => [ 'label' => 'Yes', 'style' => 'primary' ],
    ] ]]);
    $html = $this->page();
    $this->assertMatchesRegularExpression('/class="tui-button is-style-outline"[^>]+value="answer:no">No thanks</', $html);
    $this->assertMatchesRegularExpression('/class="tui-button is-theme-primary"[^>]+value="answer:yes">Yes</', $html);
    $this->assertStringNotContainsString('value="skip"', $html);
    $this->assertStringNotContainsString('value="continue"', $html);
  }

  function test_a_step_that_prints_its_own_button_keeps_the_footer_clear() {
    $this->steps([[ 'id' => 'done', 'skippable' => false, 'submit_in_body' => true ]]);
    $html = $this->page();
    $this->assertStringNotContainsString('tgbl-wizard__footer', $html);
    $this->assertStringNotContainsString('value="continue"', $html);
  }

  function test_the_layout_keys_set_the_column() {
    $this->assertSame('tgbl-wizard__page', Screen::page_classes([]));
    $this->assertSame('tgbl-wizard__page is-narrow is-center', Screen::page_classes([ 'width' => 'narrow', 'align' => 'center' ]));
  }

  function test_an_aside_makes_two_columns() {
    $this->steps([[ 'id' => 'facts', 'aside' => function () { echo 'Seen beside'; } ]]);
    $this->assertMatchesRegularExpression('/<aside class="tgbl-aside">Seen beside<\/aside>/', $this->page());
  }

  function test_a_handlers_reason_is_shown_once() {
    $this->steps([[ 'id' => 'creds', 'handle' => fn () => new WP_Error('x', 'No <b>write</b> access.') ]]);
    Wizard::handle_submission('screentest', [ 'step' => 'creds', 'do' => 'continue' ]);
    $html = $this->page();
    $this->assertStringContainsString('role="alert"', $html);
    $this->assertStringContainsString('No &lt;b&gt;write&lt;/b&gt; access.', $html);
    $this->assertStringNotContainsString('role="alert"', $this->page());
  }

  function test_with_nothing_left_the_page_says_so_and_offers_the_way_out() {
    $html = $this->page();
    $this->assertStringContainsString('Nothing left to ask.', $html);
    $this->assertStringNotContainsString('name="_wpnonce"', $html);
    $this->assertSame(2, substr_count($html, 'href="' . esc_url(admin_url()) . '"'));
  }

  function test_opening_the_page_counts_as_onboarded() {
    $this->assertFalse(Onboarder::was_onboarded('screentest'));
    $this->page();
    $this->assertTrue(Onboarder::was_onboarded('screentest'));
  }

  function test_the_default_lockup_is_the_tangible_logo_and_the_plugins_name() {
    $html = $this->html(fn () => Screen::lockup('screentest'));
    $this->assertStringContainsString('assets/tangible-logo.svg', $html);
    // The logo carries the word "Tangible", so it is the image's text
    // alternative and is not repeated beside it; nor is "Plugin".
    $this->assertStringContainsString('alt="Tangible"', $html);
    // On a phone, the mark alone.
    $this->assertMatchesRegularExpression('/<source media="\(max-width: 600px\)" srcset="[^"]*assets\/tangible-mark\.svg/', $html);
    $this->assertStringContainsString('<span class="tgbl-wizard__lockup"><span>Screen Test</span></span>', $html);
  }

  function test_a_plugin_with_its_own_logo_wears_it_with_a_text_alternative() {
    Onboarder::register(onboarder_test_plugin('logotest', [ 'title' => 'Logo Test' ]), [ 'logo' => 'http://example.test/logo.svg' ]);
    $html = $this->html(fn () => Screen::lockup('logotest'));
    $this->assertStringContainsString('class="tgbl-wizard__logo is-plugin"', $html);
    $this->assertStringContainsString('alt="Logo Test setup"', $html);
    $this->assertStringNotContainsString('tangible-logo.svg', $html);
  }

  function test_registering_adds_the_hidden_page_and_one_door() {
    // The test suite restores hooks between tests, so hooks added when an
    // earlier test registered are gone: start as a fresh request would.
    (new ReflectionProperty(Screen::class, 'door_open'))->setValue(null, false);
    Onboarder::register(onboarder_test_plugin('pagetest'));
    Onboarder::register(onboarder_test_plugin('pagetest-two'));

    $this->assertSame(10, has_action('admin_post_' . Screen::ACTION, [ Screen::class, 'handle_post' ]));
    $this->assertCount(1, $GLOBALS['wp_filter']['admin_post_' . Screen::ACTION]->callbacks[10]);
    do_action('admin_menu');
    foreach ([ 'pagetest-setup', 'pagetest-two-setup' ] as $page) {
      $this->assertTrue(has_action(get_plugin_page_hookname($page, '')), $page);
    }
  }

  function test_the_door_refuses_someone_who_cannot_manage_the_site() {
    wp_set_current_user(self::factory()->user->create([ 'role' => 'subscriber' ]));
    $this->expectException(WPDieException::class);
    Screen::handle_post();
  }

  function test_the_door_refuses_a_request_without_the_nonce() {
    $this->expectException(WPDieException::class);
    Screen::handle_post();
  }

  function test_an_option_card_follows_its_input_type_and_variant() {
    $html = $this->html(fn () => Ui::option_card([
      'name' => 'engine', 'value' => 'a', 'title' => 'Engine <A>', 'checked' => true,
      'description' => 'Fast', 'badge' => 'New', 'meta' => '12', 'bullets' => ['One'],
    ]));
    $this->assertStringContainsString('class="tui-option-card is-radio is-selected"', $html);
    $this->assertStringContainsString('type="radio"', $html);
    $this->assertStringContainsString("checked='checked'", $html);
    $this->assertStringContainsString('Engine &lt;A&gt;', $html);
    $this->assertStringContainsString('tui-option-card__bullet', $html);

    $row = $this->html(fn () => Ui::option_card([
      'name' => 'types[]', 'value' => 'b', 'title' => 'B', 'type' => 'checkbox', 'variant' => 'row', 'bullets' => ['Hidden'],
      'content' => function () { echo '<input name="nested" />'; },
    ]));
    $this->assertStringContainsString('class="tui-option-card is-checkbox is-row"', $row);
    $this->assertStringContainsString('<input name="nested" />', $row);
    // Bullets belong to the card variant only.
    $this->assertStringNotContainsString('Hidden', $row);
  }

  function test_an_option_group_says_whether_one_or_many_may_be_picked() {
    $one = $this->html(fn () => Ui::option_group('Engine', function () { echo 'cards'; }, 3));
    $this->assertStringContainsString('role="radiogroup"', $one);
    $this->assertStringContainsString('aria-label="Engine"', $one);
    $this->assertStringContainsString('class="tui-option-card-group is-cols-3"', $one);
    $many = $this->html(fn () => Ui::option_group('Types', function () {}, 'stack', false));
    $this->assertStringContainsString('role="group"', $many);
    $this->assertStringContainsString('is-stack', $many);
  }

  function test_a_toggle_row_is_a_native_checkbox_with_its_count() {
    $html = $this->html(fn () => Ui::toggle_row([
      'name' => 'types[post]', 'title' => 'Posts', 'description' => 'All of them', 'meta' => '120',
      'count' => 120, 'checked' => true, 'tone' => 'detected', 'note' => 'found',
    ]));
    $this->assertStringContainsString('class="tgbl-toggle-row is-tone-detected has-desc is-on"', $html);
    $this->assertMatchesRegularExpression('/<input class="tgbl-toggle" type="checkbox"\s+name="types\[post\]"\s+value="1"\s+data-count="120"/', $html);
    $group = $this->html(fn () => Ui::toggle_group('Types', function () {}, 2));
    $this->assertStringContainsString('class="tgbl-toggle-group is-cols-2"', $group);
  }
}
