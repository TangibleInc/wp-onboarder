<?php

use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\Wizard;

/**
 * Wizard shell — the submission logic, without HTTP.
 */
class WizardTest extends WP_UnitTestCase {

  function tearDown(): void {
    remove_all_filters(Plan::FILTER);
    remove_all_filters(Wizard::FACTS_FILTER);
    remove_all_filters(Wizard::EXIT_URL_FILTER);
    delete_option('tangible_onboarder_state__example');
    unset($_POST['answer']);
    parent::tearDown();
  }

  private function steps($steps) {
    add_filter(Plan::FILTER, function ($all) use ($steps) {
      return array_merge($all, $steps);
    });
  }

  private function submit($step, $do) {
    return Wizard::handle_submission('example', [ 'step' => $step, 'do' => $do ]);
  }

  private function plan() {
    return Plan::resolve('example', Wizard::facts('example'));
  }

  function test_continue_runs_handle_before_marking_done() {
    $handled = [];
    $this->steps([[ 'id' => 'engine',
      'handle' => function () use (&$handled) { $handled[] = 'engine'; return true; } ]]);

    $this->assertSame('engine', $this->submit('engine', 'continue'));
    $this->assertSame(['engine'], $handled);
    $this->assertCount(0, $this->plan()['steps']);
  }

  function test_handle_returning_false_keeps_the_step_open() {
    // Validation failure is not completion: nothing recorded, step stays.
    $this->steps([[ 'id' => 'engine', 'handle' => '__return_false' ]]);
    $this->assertNull($this->submit('engine', 'continue'));
    $this->assertCount(1, $this->plan()['steps']);
  }

  function test_only_the_current_step_accepts_a_submission() {
    // A stale tab posting a later (or earlier) step must not run handlers.
    $this->steps([[ 'id' => 'first' ], [ 'id' => 'second' ]]);
    $this->assertNull($this->submit('second', 'continue'));
    $this->assertSame('first', $this->submit('first', 'continue'));
    $this->assertSame('second', $this->submit('second', 'continue'));
  }

  function test_an_answer_button_is_a_continue_carrying_its_answer() {
    // Footer answer buttons post do=answer:<value>; the handler reads it.
    $seen = [];
    $this->steps([[ 'id' => 'ask', 'actions' => [ 'no' => [ 'label' => 'No' ], 'yes' => [ 'label' => 'Yes' ] ],
      'handle' => function () use (&$seen) { $seen[] = $_POST['answer'] ?? null; return true; } ]]);
    $this->assertSame('ask', $this->submit('ask', 'answer:yes'));
    $this->assertSame(['yes'], $seen);
    unset($_POST['answer']);
    // Nothing after the colon is not an answer.
    $this->assertNull($this->submit('ask', 'answer:'));
  }

  function test_skip_respects_skippable_false() {
    $this->steps([[ 'id' => 'consent', 'skippable' => false ]]);
    $this->assertNull($this->submit('consent', 'skip'));
    $this->assertCount(1, $this->plan()['steps']);
  }

  function test_skip_runs_on_skip_and_records_skipped() {
    $skipped = [];
    $this->steps([[ 'id' => 'connect',
      'on_skip' => function ($plugin, $step) use (&$skipped) { $skipped[] = $step['id']; } ]]);
    $this->assertSame('connect', $this->submit('connect', 'skip'));
    $this->assertSame(['connect'], $skipped);
    $this->assertSame('skipped', $this->plan()['rail'][0]['state']);
  }

  function test_anything_but_continue_skip_or_back_is_ignored() {
    $this->steps([[ 'id' => 'engine' ]]);
    $this->assertNull($this->submit('engine', 'delete'));
    $this->assertNull($this->submit('', 'continue'));
    $this->assertNull(Wizard::handle_submission('example', [ 'step' => ['engine'], 'do' => ['continue'] ]));
    $this->assertCount(1, $this->plan()['steps']);
  }

  function test_a_handler_wp_error_keeps_the_step_open_and_stores_the_reason() {
    $this->steps([[ 'id' => 'creds', 'submit_label' => 'Test connection',
      'handle' => function () { return new WP_Error('x', 'That key has no write access.'); } ]]);
    wp_set_current_user(self::factory()->user->create());

    $this->assertNull($this->submit('creds', 'continue'));
    $this->assertSame('That key has no write access.', get_transient(Wizard::error_key('example')));
    // And nothing was marked: the step is still the plan's current.
    $this->assertSame('creds', $this->plan()['current']);
    delete_transient(Wizard::error_key('example'));
  }

  function test_the_error_is_kept_per_user() {
    wp_set_current_user(self::factory()->user->create());
    $mine = Wizard::error_key('example');
    wp_set_current_user(self::factory()->user->create());
    $this->assertNotSame($mine, Wizard::error_key('example'));
    $this->assertStringStartsWith('tangible_onboarder_error__example__', $mine);
  }

  function test_back_reopens_the_step_before() {
    $this->steps([[ 'id' => 'first', 'weight' => 1 ], [ 'id' => 'second', 'weight' => 2 ]]);
    $this->assertSame('first', $this->submit('first', 'continue'));
    $this->assertSame('second', $this->plan()['current']);

    $this->assertSame('first', $this->submit('second', 'back'));
    $this->assertSame('first', $this->plan()['current']);
  }

  function test_back_from_the_first_step_goes_nowhere() {
    $this->steps([[ 'id' => 'first' ]]);
    $this->assertNull($this->submit('first', 'back'));
  }

  function test_back_skips_a_step_that_would_not_reopen_unless_it_clears_itself() {
    // 'licence' stops being needed once its own setting exists, so removing
    // its record alone would not bring it back.
    $this->steps([
      [ 'id' => 'licence', 'weight' => 1, 'needed' => fn () => !get_option('example_licence') ],
      [ 'id' => 'second', 'weight' => 2 ],
    ]);
    $this->assertSame('licence', $this->submit('licence', 'continue'));
    update_option('example_licence', 'key');
    $this->assertNull($this->submit('second', 'back'));

    remove_all_filters(Plan::FILTER);
    $this->steps([
      [ 'id' => 'licence', 'weight' => 1, 'needed' => fn () => !get_option('example_licence'),
        'on_back' => function () { delete_option('example_licence'); } ],
      [ 'id' => 'second', 'weight' => 2 ],
    ]);
    $this->assertSame('licence', $this->submit('second', 'back'));
    $this->assertFalse(get_option('example_licence'));
    $this->assertSame('licence', $this->plan()['current']);
  }

  function test_a_step_can_ask_for_a_redirect_once_it_completes() {
    $this->steps([
      [ 'id' => 'first', 'weight' => 1 ],
      [ 'id' => 'done', 'weight' => 2, 'redirect_to' => 'https://example.test/open' ],
    ]);
    $this->submit('first', 'continue');
    $this->assertNull(Wizard::pending_redirect());
    $this->assertSame('done', $this->submit('done', 'continue'));
    $this->assertSame('https://example.test/open', Wizard::pending_redirect());
    // The next submission starts with none.
    $this->submit('done', 'continue');
    $this->assertNull(Wizard::pending_redirect());
  }

  function test_callbacks_receive_the_object_the_plugin_registered_with() {
    $plugin = (object) [ 'slug' => 'example', 'title' => 'Example' ];
    Onboarder::register($plugin);
    $got = null;
    $this->steps([[ 'id' => 'engine', 'handle' => function ($p) use (&$got) { $got = $p; return true; } ]]);
    $this->submit('engine', 'continue');
    $this->assertSame($plugin, $got);
  }

  function test_facts_start_empty_and_the_filter_supplies_them() {
    $this->assertEquals((object) [], Wizard::facts('example'));

    add_filter(Wizard::FACTS_FILTER, function ($facts, $name) {
      $facts->seen = $name;
      return $facts;
    }, 10, 2);
    $this->assertSame('example', Wizard::facts('example')->seen);

    // A filter that returns nonsense doesn't break the plan.
    add_filter(Wizard::FACTS_FILTER, '__return_false', 20);
    $this->assertEquals((object) [], Wizard::facts('example'));
  }

  function test_steps_left_counts_questions_and_not_terminal_steps() {
    $this->steps([[ 'id' => 'first', 'weight' => 1 ], [ 'id' => 'done', 'weight' => 2, 'terminal' => true ]]);
    $this->assertSame(1, Wizard::steps_left('example'));
    $this->submit('first', 'continue');
    $this->assertSame(['done'], array_column($this->plan()['steps'], 'id'));
    $this->assertSame([], Wizard::pending_questions($this->plan()));
    $this->assertSame(0, Wizard::steps_left('example'));
  }

  function test_exit_leads_to_the_plugins_url_then_the_filter_then_the_dashboard() {
    $plugin = (object) [ 'slug' => 'example' ];
    $this->assertSame(admin_url(), Wizard::exit_url('never-registered'));
    Onboarder::register($plugin);
    $this->assertSame(admin_url(), Wizard::exit_url('example'));

    add_filter(Wizard::EXIT_URL_FILTER, fn () => 'https://example.test/hub');
    $this->assertSame('https://example.test/hub', Wizard::exit_url('example'));

    Onboarder::register($plugin, [ 'exit_url' => 'https://example.test/settings' ]);
    $this->assertSame('https://example.test/settings', Wizard::exit_url('example'));
  }

  function test_the_setup_page_is_named_after_the_plugin() {
    $this->assertSame('example-setup', Wizard::setup_slug('example'));
    $this->assertSame(admin_url('admin.php?page=example-setup'), Wizard::setup_url('example'));
  }

  function test_registering_reads_the_plugin_object_and_keeps_the_args() {
    $plugin = (object) [
      'slug' => 'readtest', 'title' => 'Read Test', 'version' => '2.13',
      'file' => WP_PLUGIN_DIR . '/readtest/readtest.php',
    ];
    Onboarder::register($plugin, [ 'logo' => 'https://example.test/logo.svg', 'welcome' => [ 'headline' => 'Hi' ] ]);

    $this->assertSame($plugin, Onboarder::plugin('readtest'));
    $this->assertContains('readtest', Onboarder::registered());
    $this->assertSame('Read Test', Onboarder::title('readtest'));
    $this->assertSame('2.13', Onboarder::version('readtest'));
    $this->assertSame('readtest/readtest.php', Onboarder::basename('readtest'));
    $this->assertSame([ 'headline' => 'Hi' ], Onboarder::args('readtest')['welcome']);
  }

  function test_any_object_with_a_slug_registers() {
    // A typed, read-only object, as a shared Plugin class would be.
    $typed = new class('typed', 'Typed', '1.0.0') {
      function __construct(public readonly string $slug, public readonly string $title, public readonly string $version) {}
    };
    Onboarder::register($typed);
    $this->assertSame('Typed', Onboarder::title('typed'));
    // Nothing but a slug: the title falls back to it, the rest is empty.
    Onboarder::register((object) [ 'slug' => 'bare' ]);
    $this->assertSame('bare', Onboarder::title('bare'));
    $this->assertSame('', Onboarder::version('bare'));
    $this->assertSame('', Onboarder::basename('bare'));
  }

  function test_a_slug_that_never_registered_has_nothing() {
    $this->assertNull(Onboarder::plugin('never-registered'));
    $this->assertSame([], Onboarder::args('never-registered'));
    $this->assertSame('never-registered', Onboarder::title('never-registered'));
  }

  function test_an_optional_property_that_is_not_a_string_is_refused() {
    foreach ([ [ 'version' => 2.13 ], [ 'title' => ['Example'] ], [ 'file' => false ] ] as $wrong) {
      try {
        Onboarder::register((object) ([ 'slug' => 'wrongtype' ] + $wrong));
        $this->fail(key($wrong) . ' was accepted');
      } catch (InvalidArgumentException $e) {
        $this->assertStringContainsString(key($wrong), $e->getMessage());
      }
    }
    $this->assertNull(Onboarder::plugin('wrongtype'));
    // Left out, or null, is still allowed.
    Onboarder::register((object) [ 'slug' => 'wrongtype', 'version' => null ]);
    $this->assertSame('', Onboarder::version('wrongtype'));
  }

  function test_the_same_plugin_may_register_again() {
    $plugin = (object) [ 'slug' => 'twice', 'file' => WP_PLUGIN_DIR . '/twice/twice.php' ];
    Onboarder::register($plugin, [ 'logo' => 'a' ]);
    Onboarder::register($plugin, [ 'logo' => 'b' ]);
    $this->assertSame('b', Onboarder::args('twice')['logo']);
    // A new object for the same file is the same plugin.
    Onboarder::register((object) [ 'slug' => 'twice', 'file' => WP_PLUGIN_DIR . '/twice/twice.php' ], [ 'logo' => 'c' ]);
    $this->assertSame('c', Onboarder::args('twice')['logo']);
  }

  function test_another_plugin_under_a_slug_already_taken_is_refused() {
    $first = (object) [ 'slug' => 'taken', 'file' => WP_PLUGIN_DIR . '/taken/taken.php' ];
    Onboarder::register($first);
    try {
      Onboarder::register((object) [ 'slug' => 'taken', 'file' => WP_PLUGIN_DIR . '/other/other.php' ]);
      $this->fail('the second plugin was accepted');
    } catch (LogicException $e) {
      $this->assertStringContainsString('taken', $e->getMessage());
    }
    // The first registration stands.
    $this->assertSame($first, Onboarder::plugin('taken'));
  }

  function test_an_object_without_a_slug_is_refused() {
    $this->expectException(InvalidArgumentException::class);
    Onboarder::register((object) [ 'title' => 'No slug' ]);
  }
}
