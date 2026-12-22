<?php

use Tangible\Onboarder\Done;
use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\Welcome;
use Tangible\Onboarder\Wizard;

/**
 * The first and last screens the onboarder supplies.
 */
class WelcomeDoneTest extends WP_UnitTestCase {

  function setUp(): void {
    parent::setUp();
    // As Onboarder::register() wires them, once, for every plugin.
    add_filter(Plan::FILTER, [Welcome::class, 'steps'], 5, 3);
    add_filter(Plan::FILTER, [Done::class, 'steps'], 100, 3);
    Onboarder::register(onboarder_test_plugin('greeted', [ 'title' => 'Greeted Plugin' ]), [
      'short_title' => 'Greeted',
      'logo' => 'http://example.test/logo.svg',
      'welcome' => [ 'headline' => 'A cleaner admin,', 'accent' => 'for free.', 'bullets' => [ 'One', '<b>Two</b>' ],
        'stats' => [[ 'value' => '7,000+', 'label' => 'active installs' ]] ],
    ]);
    Onboarder::register(onboarder_test_plugin('plain', [ 'title' => 'Plain Plugin' ]));
  }

  function tearDown(): void {
    foreach ([Plan::FILTER, Welcome::FILTER, Welcome::FORM_ACTION, Welcome::SUBMIT_FILTER, Done::FILTER, Done::AFTER_ACTION, Done::SUBMIT_FILTER] as $hook) remove_all_filters($hook);
    foreach (['greeted', 'plain'] as $slug) delete_option(Plan::state_key($slug, 'plugin'));
    parent::tearDown();
  }

  private function ids($slug) {
    return array_column(Plan::resolve($slug, Wizard::facts($slug))['steps'], 'id');
  }

  private function step($slug, $id) {
    foreach (Plan::resolve($slug, Wizard::facts($slug))['steps'] as $step) if ($step['id'] === $id) return $step;
    $this->fail("no $id step for $slug");
  }

  private function html($slug, $id) {
    $step = $this->step($slug, $id);
    ob_start();
    $step['render'](Onboarder::plugin($slug), Wizard::facts($slug), $step);
    return ob_get_clean();
  }

  function test_registering_wires_both_steps() {
    (new ReflectionProperty(Onboarder::class, 'stepping'))->setValue(null, false);
    remove_all_filters(Plan::FILTER);
    Onboarder::register(onboarder_test_plugin('wired'));
    $this->assertSame(5, has_filter(Plan::FILTER, [Welcome::class, 'steps']));
    $this->assertSame(100, has_filter(Plan::FILTER, [Done::class, 'steps']));
  }

  function test_a_plugin_that_describes_a_welcome_opens_on_it() {
    $this->assertSame(['welcome', 'done'], $this->ids('greeted'));
    $step = $this->step('greeted', 'welcome');
    $this->assertFalse($step['skippable']);
    $this->assertSame('Get started', $step['submit_label']);
  }

  function test_a_plugin_that_describes_none_has_none() {
    $this->assertSame(['done'], $this->ids('plain'));
  }

  function test_the_filter_can_supply_a_welcome_or_take_it_away() {
    add_filter(Welcome::FILTER, fn ($config, $plugin) => 'plain' === $plugin->slug ? [ 'headline' => 'Hello' ] : [], 10, 2);
    $this->assertSame(['welcome', 'done'], $this->ids('plain'));
    $this->assertSame(['done'], $this->ids('greeted'));
  }

  function test_a_plugin_that_never_registered_gets_neither() {
    $this->assertSame([], $this->ids('never-registered'));
  }

  function test_welcome_is_not_asked_again_on_a_site_that_finished_setup() {
    Plan::mark('greeted', 'done', 'done');
    $this->assertSame([], $this->ids('greeted'));
  }

  function test_welcome_shows_what_the_plugin_described() {
    $html = $this->html('greeted', 'welcome');
    $this->assertStringContainsString('<h2>Welcome to Greeted Plugin</h2>', $html);
    $this->assertStringContainsString('A cleaner admin, <em>for free.</em>', $html);
    $this->assertStringContainsString('&lt;b&gt;Two&lt;/b&gt;', $html);
    $this->assertStringContainsString('<dt>7,000+</dt><dd>active installs</dd>', $html);
    // The top bar's logo is the hero's too, unless Welcome names its own.
    $this->assertStringContainsString('class="tgbl-hero__logo" src="http://example.test/logo.svg"', $html);
    // Nothing has a question to ask here, so there is no form card.
    $this->assertStringNotContainsString('tgbl-welcome__form', $html);
  }

  function test_something_else_can_ask_a_question_on_welcome() {
    add_action(Welcome::FORM_ACTION, function ($plugin) { echo '<input name="key" data-for="' . esc_attr($plugin->slug) . '" />'; });
    $html = $this->html('greeted', 'welcome');
    $this->assertStringContainsString('<section class="tgbl-card tgbl-welcome__form">', $html);
    $this->assertStringContainsString('data-for="greeted"', $html);

    // And refuse to let setup go on, the way a step's handle does.
    add_filter(Welcome::SUBMIT_FILTER, fn () => new WP_Error('key', 'That key was refused.'));
    $this->assertNull(Wizard::handle_submission('greeted', [ 'step' => 'welcome', 'do' => 'continue' ]));
    $this->assertSame('That key was refused.', get_transient(Wizard::error_key('greeted')));
    delete_transient(Wizard::error_key('greeted'));
    remove_all_filters(Welcome::SUBMIT_FILTER);
    $this->assertSame('welcome', Wizard::handle_submission('greeted', [ 'step' => 'welcome', 'do' => 'continue' ]));
  }

  function test_a_question_for_one_plugin_leaves_no_empty_card_on_anothers_welcome() {
    // The hook is site-wide: one plugin's callback runs on every plugin's Welcome.
    add_action(Welcome::FORM_ACTION, function ($plugin) {
      echo "\n  ";
      if ('greeted' === $plugin->slug) echo '<input name="key" />';
    });
    add_filter(Welcome::FILTER, fn ($config, $plugin) => 'plain' === $plugin->slug ? [ 'headline' => 'Hello' ] : $config, 10, 2);
    $this->assertStringContainsString('tgbl-welcome__form', $this->html('greeted', 'welcome'));
    $this->assertStringNotContainsString('tgbl-welcome__form', $this->html('plain', 'welcome'));
  }

  function test_media_is_an_image_a_link_or_a_bare_video() {
    $this->assertNull(Welcome::normalize_media(null));
    $this->assertNull(Welcome::normalize_media([ 'alt' => 'nothing to show' ]));
    $this->assertSame([ 'image' => '', 'alt' => '', 'href' => 'https://example.test/v', 'label' => '', 'kind' => 'video' ],
      Welcome::normalize_media(null, 'https://example.test/v'));
    $media = Welcome::normalize_media([ 'image' => 'https://example.test/i.png', 'kind' => 'other', 'label' => 7 ]);
    $this->assertSame('post', $media['kind']);
    $this->assertSame('', $media['label']);
    $this->assertSame('Read more', Welcome::media_label($media));
  }

  function test_a_linked_image_alone_is_the_whole_card_and_says_it_opens_a_new_tab() {
    add_filter(Welcome::FILTER, fn () => [ 'media' => [ 'image' => 'https://example.test/i.png', 'href' => 'https://example.test/new', 'label' => 'What’s new in 3.0' ] ]);
    $html = $this->html('plain', 'welcome');
    $this->assertStringContainsString('class="tgbl-hero is-image tgbl-media-link" href="https://example.test/new" target="_blank"', $html);
    $this->assertStringContainsString('What’s new in 3.0 (opens in a new tab)', $html);
  }

  function test_done_closes_every_registered_wizard() {
    $step = $this->step('plain', 'done');
    $this->assertTrue($step['terminal']);
    $this->assertSame('Finish setup', $step['submit_label']);
    $this->assertSame(admin_url(), $step['redirect_to']);
    $this->assertSame(0, Wizard::steps_left('plain'));
    $this->assertStringContainsString('<h2>Plain Plugin is ready</h2>', $this->html('plain', 'done'));
    $this->assertStringContainsString('<h2>Greeted is ready</h2>', $this->html('greeted', 'done'));
  }

  function test_a_plugins_own_done_is_kept() {
    add_filter(Plan::FILTER, function ($steps, $facts, $name) {
      if ('plain' === $name) $steps[] = [ 'id' => 'done', 'terminal' => true, 'submit_label' => 'Mine' ];
      return $steps;
    }, 10, 3);
    $this->assertSame('Mine', $this->step('plain', 'done')['submit_label']);
  }

  function test_a_plugin_shapes_done_through_the_filter() {
    add_filter(Done::FILTER, function ($done, $plugin) {
      $done['summary'] = 'Ready for ' . $plugin->slug;
      $done['primary'] = [ 'label' => 'Open it', 'url' => 'https://example.test/open' ];
      $done['links'][] = [ 'label' => 'How it works', 'url' => 'https://example.test/how', 'kind' => 'Article' ];
      $done['notices'][] = [ 'title' => 'One thing', 'text' => '<i>Careful</i>', 'actions' => [[ 'label' => 'Open settings', 'url' => 'https://example.test/s', 'style' => 'button' ]] ];
      return $done;
    }, 10, 2);
    $step = $this->step('plain', 'done');
    $this->assertSame('Open it', $step['submit_label']);
    $this->assertSame('https://example.test/open', $step['redirect_to']);
    $html = $this->html('plain', 'done');
    $this->assertStringContainsString('Ready for plain', $html);
    $this->assertStringContainsString('href="https://example.test/how" target="_blank"', $html);
    $this->assertStringContainsString('<span class="tgbl-tag">Article</span>', $html);
    $this->assertStringContainsString('class="tgbl-notice__button" href="https://example.test/s"', $html);
    $this->assertStringContainsString('&lt;i&gt;Careful&lt;/i&gt;', $html);
  }

  function test_a_filter_that_answers_nonsense_leaves_done_whole() {
    add_filter(Done::FILTER, '__return_false');
    $step = $this->step('plain', 'done');
    $this->assertSame('Finish setup', $step['submit_label']);
    $this->assertStringContainsString('<h2>Plain Plugin is ready</h2>', $this->html('plain', 'done'));
  }

  function test_something_else_can_ask_a_last_question_on_done() {
    add_action(Done::AFTER_ACTION, function () { echo '<input name="email" />'; });
    add_filter(Done::FILTER, fn ($done) => [ 'submit_in_body' => true ] + $done);
    $this->assertStringContainsString('<input name="email" />', $this->html('plain', 'done'));
    $this->assertTrue($this->step('plain', 'done')['submit_in_body']);

    add_filter(Done::SUBMIT_FILTER, '__return_false');
    $this->assertNull(Wizard::handle_submission('plain', [ 'step' => 'done', 'do' => 'continue' ]));
    remove_all_filters(Done::SUBMIT_FILTER);
    $this->assertSame('done', Wizard::handle_submission('plain', [ 'step' => 'done', 'do' => 'continue' ]));
    $this->assertSame(admin_url(), Wizard::pending_redirect());
  }
}
