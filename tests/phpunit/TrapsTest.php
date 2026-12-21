<?php

use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Traps;

/**
 * Update traps: detecting an update, matching traps, firing once.
 */
class TrapsTest extends WP_UnitTestCase {

  function tearDown(): void {
    remove_all_filters(Traps::FILTER);
    foreach ([
      Traps::VERSIONS,
      Traps::FIRED,
      Onboarder::ONBOARDED,
      Traps::redirect_flag('example'),
    ] as $option) delete_option($option);
    parent::tearDown();
  }

  private function trap($trap) {
    add_filter(Traps::FILTER, function ($traps, $name) use ($trap) {
      if ($name === 'example') $traps[] = $trap + [ 'id' => 'first' ];
      return $traps;
    }, 10, 2);
  }

  private function update($from, $to) {
    return Traps::fire('example', $from, $to);
  }

  function test_a_fresh_install_is_not_an_update() {
    $this->assertNull(Traps::detect_update('example', '2.13', true));
    // And it is recorded: the next load at the same version is no update either.
    $this->assertNull(Traps::detect_update('example', '2.13', false));
  }

  function test_no_record_without_an_activation_is_an_update_from_unrecorded() {
    $this->assertSame([ 'from' => null ], Traps::detect_update('example', '2.13', false));
  }

  function test_a_higher_version_is_an_update_from_the_recorded_one() {
    Traps::detect_update('example', '2.13', true);
    $this->assertSame([ 'from' => '2.13' ], Traps::detect_update('example', '2.14', false));
    $this->assertNull(Traps::detect_update('example', '2.14', false));
  }

  function test_a_downgrade_is_not_an_update() {
    Traps::detect_update('example', '2.14', true);
    $this->assertNull(Traps::detect_update('example', '2.13', false));
  }

  function test_exact_fires_only_on_that_version() {
    $this->trap([ 'to' => ['exact', '2.13'] ]);
    $this->assertSame([], $this->update('2.12', '2.14'));
    $this->assertSame(['first'], $this->update('2.12', '2.13'));
  }

  function test_at_least_fires_on_the_first_update_onto_or_past_the_version() {
    $this->trap([ 'to' => ['at_least', '2.13'] ]);
    $this->assertSame([], $this->update('2.11', '2.12'));
    $this->assertSame(['first'], $this->update('2.12', '2.14'));
    // Already past it: a later update is not "the first onto 2.13".
    $this->assertSame([], $this->update('2.14', '2.15'));
  }

  function test_at_least_counts_an_unrecorded_history_as_below() {
    $this->trap([ 'to' => ['at_least', '2.13'] ]);
    $this->assertSame(['first'], $this->update(null, '2.13'));
  }

  function test_always_fires_on_every_new_version_once() {
    $this->trap([ 'to' => 'always' ]);
    $this->assertSame(['first'], $this->update('1.0', '1.1'));
    $this->assertSame([], $this->update('1.0', '1.1'));
    $this->assertSame(['first'], $this->update('1.1', '1.2'));
  }

  function test_from_below_matches_lower_and_unrecorded() {
    $this->trap([ 'from' => ['below', '2.13'] ]);
    $this->assertSame([], $this->update('2.13', '2.14'));
    $this->assertSame(['first'], $this->update('2.12', '2.14'));
    $this->assertSame(['first'], $this->update(null, '2.15'));
  }

  function test_from_unrecorded_matches_only_unrecorded() {
    $this->trap([ 'from' => 'unrecorded' ]);
    $this->assertSame([], $this->update('2.12', '2.13'));
    $this->assertSame(['first'], $this->update(null, '2.13'));
  }

  function test_onboarded_conditions() {
    $this->trap([ 'id' => 'never-here', 'onboarded' => 'never_this_plugin' ]);
    $this->trap([ 'id' => 'never-any', 'onboarded' => 'never_any_tangible' ]);
    $this->trap([ 'id' => 'already', 'onboarded' => 'already_this_plugin' ]);

    $this->assertSame(['never-here', 'never-any'], $this->update('1.0', '1.1'));

    Onboarder::mark_onboarded('another-plugin');
    $this->assertSame(['never-here'], $this->update('1.1', '1.2'));

    Onboarder::mark_onboarded('example');
    $this->assertSame(['already'], $this->update('1.2', '1.3'));
  }

  function test_firing_raises_the_trap_redirect_flag() {
    $this->trap([ 'to' => 'always' ]);
    $this->assertFalse((bool) get_option(Traps::redirect_flag('example')));
    $this->update('1.0', '1.1');
    $this->assertTrue((bool) get_option(Traps::redirect_flag('example')));
  }

  function test_the_redirect_waits_for_an_admin() {
    update_option(Traps::redirect_flag('example'), 1);
    wp_set_current_user(self::factory()->user->create([ 'role' => 'subscriber' ]));
    $this->assertFalse(Traps::redirect_due('example'));
    // The flag survives for the next load that can redirect.
    $this->assertTrue((bool) get_option(Traps::redirect_flag('example')));

    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    $this->assertTrue(Traps::redirect_due('example'));
  }

  function test_a_malformed_trap_throws() {
    $this->trap([ 'to' => ['since', '2.13'] ]);
    $this->expectException(InvalidArgumentException::class);
    Traps::traps('example');
  }

  function test_a_version_given_as_a_number_still_compares() {
    $this->trap([ 'to' => ['at_least', 2.13], 'from' => ['below', 2.13] ]);
    $this->assertSame(['first'], $this->update('2.12', '2.14'));
  }

  function test_the_new_names_are_the_ones_in_use() {
    $this->assertSame('tangible_onboarder_traps', Traps::FILTER);
    $this->assertSame('tangible_onboarder_versions', Traps::VERSIONS);
    $this->assertSame('tangible_onboarder_traps_fired', Traps::FIRED);
    $this->assertSame('tangible_onboarder_trap_redirect__example', Traps::redirect_flag('example'));
    $this->assertSame('tangible_onboarder_onboarded', Onboarder::ONBOARDED);
  }

  function test_marking_onboarded_keeps_the_first_time() {
    $this->assertFalse(Onboarder::was_onboarded('example'));
    Onboarder::mark_onboarded('example');
    $map = get_option(Onboarder::ONBOARDED);
    $map['example'] = 1;
    update_option(Onboarder::ONBOARDED, $map);
    Onboarder::mark_onboarded('example');
    $this->assertTrue(Onboarder::was_onboarded('example'));
    $this->assertSame(1, get_option(Onboarder::ONBOARDED)['example']);
  }

  function test_no_traps_means_nothing_fires() {
    $this->assertSame([], $this->update(null, '9.9'));
    $this->assertFalse((bool) get_option(Traps::redirect_flag('example')));
  }
}
