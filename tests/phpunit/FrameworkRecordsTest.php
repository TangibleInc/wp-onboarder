<?php

use Tangible\Onboarder\Activation;
use Tangible\Onboarder\FrameworkRecords;
use Tangible\Onboarder\Notice;
use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\Redirects;
use Tangible\Onboarder\Traps;
use Tangible\Onboarder\Wizard;

/**
 * A plugin that ran its setup on tangible/framework, updated to a version on
 * this package. The options are written as the framework writes them.
 */
class FrameworkRecordsTest extends WP_UnitTestCase {

  private const NAME = 'came-from-framework';

  function setUp(): void {
    parent::setUp();
    Onboarder::register(onboarder_test_plugin(self::NAME, [ 'version' => '3.1.0' ]), [ 'welcome' => [ 'headline' => 'Hello' ] ]);
    onboarder_test_rewire(Notice::class, 'door_open', self::NAME);
    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    if (!has_filter(Plan::FILTER, [ Tangible\Onboarder\Welcome::class, 'steps' ])) {
      add_filter(Plan::FILTER, [ Tangible\Onboarder\Welcome::class, 'steps' ], 5, 3);
    }
    add_filter(Plan::FILTER, function ($steps, $facts, $slug = '') {
      if ($slug === self::NAME) $steps[] = [ 'id' => 'engine', 'render' => '__return_null' ];
      return $steps;
    }, 10, 3);
  }

  /** What a finished setup on 3.0.0 leaves behind. */
  private function finished_on_the_framework(): void {
    $done = [ 'status' => 'done', 'at' => 1700000000 ];
    update_option('tangible_onboarding_state__' . self::NAME, [ 'welcome' => $done, 'engine' => [ 'status' => 'skipped' ] + $done, 'done' => $done ]);
    update_option('tangible_onboarding_versions', [ self::NAME => '3.0.0', 'another' => '1.0' ]);
    update_option('tangible_onboarding_onboarded', [ self::NAME => 1700000000, 'another' => 1700000000 ]);
    update_option('tangible_onboarding_traps_fired', [ self::NAME . ':first@3.0.0' => 1700000000, 'another:first@1.0' => 1700000000 ]);
  }

  private function trap(): void {
    add_filter(Traps::FILTER, function ($traps, $name) {
      if ($name === self::NAME) $traps[] = [ 'id' => 'first', 'to' => [ 'at_least', '3.0' ], 'from' => [ 'below', '3.0' ], 'onboarded' => 'any' ];
      return $traps;
    }, 10, 2);
  }

  function test_without_the_records_a_finished_setup_would_start_over() {
    $this->finished_on_the_framework();
    $this->assertSame(2, Wizard::steps_left(self::NAME));
  }

  function test_a_finished_setup_stays_finished() {
    $this->finished_on_the_framework();
    FrameworkRecords::carry_over(self::NAME);
    $this->assertSame(0, Wizard::steps_left(self::NAME));
    $this->assertNull(Notice::pending(self::NAME));
    $rail = array_column(Plan::resolve(self::NAME, (object) [])['rail'], 'state', 'id');
    $this->assertSame('skipped', $rail['engine']);
  }

  function test_a_half_finished_setup_resumes_where_it_was() {
    update_option('tangible_onboarding_state__' . self::NAME, [ 'welcome' => [ 'status' => 'done', 'at' => 1 ] ]);
    FrameworkRecords::carry_over(self::NAME);
    $this->assertSame('engine', Plan::resolve(self::NAME, (object) [])['current']);
    $this->assertSame(1, Notice::pending(self::NAME)['steps']);
  }

  function test_the_update_is_seen_as_one_from_the_version_the_framework_saw() {
    $this->finished_on_the_framework();
    $this->trap();
    // Core's own callbacks send headers, which a test can't.
    remove_all_actions('admin_init');
    Redirects::add(self::NAME);
    do_action('admin_init');
    $this->assertFalse(get_option(Traps::redirect_flag(self::NAME)), 'setup must not open for an update from 3.0.0');
    $this->assertSame('3.1.0', get_option(Traps::VERSIONS)[self::NAME]);
    $this->assertTrue(Onboarder::was_onboarded(self::NAME));
  }

  function test_an_update_from_before_any_onboarder_still_opens_setup() {
    $this->trap();
    FrameworkRecords::carry_over(self::NAME);
    Redirects::notice_changes(self::NAME);
    $this->assertNotFalse(get_option(Traps::redirect_flag(self::NAME)));
  }

  function test_a_plugin_updated_while_inactive_is_carried_over_when_activated() {
    $this->finished_on_the_framework();
    Activation::record(Onboarder::basename(self::NAME), false, false);
    $this->assertSame('3.0.0', get_option(Traps::VERSIONS)[self::NAME]);
  }

  function test_a_closed_notice_stays_closed() {
    update_site_option('tangible_admin_notice_dismissed__' . self::NAME . '-setup-pending', 'true');
    $this->assertNotNull(Notice::pending(self::NAME));
    FrameworkRecords::carry_over(self::NAME);
    $this->assertNull(Notice::pending(self::NAME));
  }

  function test_a_notice_the_framework_reopened_is_not_closed() {
    update_site_option('tangible_admin_notice_dismissed__' . self::NAME . '-setup-pending', 'false');
    FrameworkRecords::carry_over(self::NAME);
    $this->assertNotNull(Notice::pending(self::NAME));
  }

  function test_only_this_plugins_records_are_taken_and_the_originals_stay() {
    $this->finished_on_the_framework();
    $before = get_option('tangible_onboarding_versions');
    FrameworkRecords::carry_over(self::NAME);
    foreach ([ Traps::VERSIONS, Onboarder::ONBOARDED ] as $option) {
      $this->assertArrayNotHasKey('another', get_option($option));
    }
    $this->assertSame([ self::NAME . ':first@3.0.0' ], array_keys(get_option(Traps::FIRED)));
    $this->assertSame($before, get_option('tangible_onboarding_versions'));
    $this->assertCount(3, get_option('tangible_onboarding_state__' . self::NAME));
  }

  function test_what_this_package_recorded_wins() {
    $this->finished_on_the_framework();
    update_option(Plan::state_key(self::NAME), [ 'engine' => [ 'status' => 'done', 'at' => 5 ] ]);
    update_option(Traps::VERSIONS, [ self::NAME => '3.1.0' ]);
    FrameworkRecords::carry_over(self::NAME);
    $this->assertSame([ 'status' => 'done', 'at' => 5 ], get_option(Plan::state_key(self::NAME))['engine']);
    $this->assertSame('3.1.0', get_option(Traps::VERSIONS)[self::NAME]);
  }

  function test_it_happens_once_so_going_back_a_step_works() {
    $this->finished_on_the_framework();
    FrameworkRecords::carry_over(self::NAME);
    Plan::unmark(self::NAME, 'engine');
    FrameworkRecords::carry_over(self::NAME);
    $this->assertSame('engine', Plan::resolve(self::NAME, (object) [])['current']);
  }

  function test_damaged_records_are_ignored() {
    update_option('tangible_onboarding_state__' . self::NAME, [ 'welcome' => 'yes', 'engine' => [ 'status' => 'odd' ] ]);
    update_option('tangible_onboarding_versions', 'broken');
    update_option('tangible_onboarding_onboarded', [ self::NAME => 0 ]);
    FrameworkRecords::carry_over(self::NAME);
    $this->assertSame(2, Wizard::steps_left(self::NAME));
    $this->assertFalse(Onboarder::was_onboarded(self::NAME));
  }

  function test_a_plugin_onboarded_by_the_framework_counts_as_one_of_ours() {
    $trap = [ 'to' => 'always', 'from' => 'any', 'onboarded' => 'never_any_tangible' ];
    $this->assertTrue(Traps::matches($trap, self::NAME, null, '3.1.0'));
    update_option('tangible_onboarding_onboarded', [ 'another' => 1700000000 ]);
    $this->assertFalse(Traps::matches($trap, self::NAME, null, '3.1.0'));
  }
}
