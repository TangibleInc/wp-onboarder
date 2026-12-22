<?php

use Tangible\Onboarder\Activation;
use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\Redirects;
use Tangible\Onboarder\Traps;

/**
 * When a person is sent to setup without asking.
 */
class RedirectsTest extends WP_UnitTestCase {

  const BASENAME = 'doortest/doortest.php';

  function setUp(): void {
    parent::setUp();
    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    Onboarder::register(onboarder_test_plugin('doortest', [ 'version' => '2.0.0' ]));
    $this->steps([[ 'id' => 'first' ]]);
  }

  function tearDown(): void {
    remove_all_filters(Plan::FILTER);
    remove_all_filters(Traps::FILTER);
    remove_all_filters('wp_doing_ajax');
    foreach ([
      Activation::ACTIVATED, Activation::SNAPSHOT, Onboarder::ONBOARDED, Traps::VERSIONS, Traps::FIRED,
      Traps::redirect_flag('doortest'), 'tangible_onboarder_state__doortest',
    ] as $option) delete_option($option);
    delete_site_option(Traps::VERSIONS);
    (new ReflectionProperty(Activation::class, 'diff'))->setValue(null, null);
    (new ReflectionProperty(Redirects::class, 'just_activated'))->setValue(null, []);
    unset($_GET['activate'], $_GET['activate-multi'], $GLOBALS['pagenow']);
    parent::tearDown();
  }

  private function steps($steps) {
    add_filter(Plan::FILTER, function ($all, $facts, $name) use ($steps) {
      return $name === 'doortest' ? array_merge($all, $steps) : $all;
    }, 10, 3);
  }

  /** The plugin was activated by a person, and this is the next page load. */
  private function activate() {
    Activation::record(self::BASENAME, false, false);
    Redirects::notice_changes('doortest');
  }

  function test_registering_listens_for_activations() {
    onboarder_test_rewire(Redirects::class, 'listening', 'doortest');
    $this->assertSame(10, has_action('activated_plugin', [Activation::class, 'record']));
    $this->assertSame(10, has_action('deactivated_plugin', [Activation::class, 'forget']));
    $this->assertSame(0, has_action('admin_init', [Activation::class, 'newly_active']));
  }

  function test_a_just_activated_plugin_sends_an_admin_to_setup_once() {
    $this->activate();
    $this->assertTrue(Redirects::after_activation('doortest'));
    $this->assertFalse(Redirects::after_activation('doortest'));
    // And not on the next load either: the note was read.
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_a_plugin_nobody_just_activated_sends_nobody() {
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_only_someone_who_can_set_the_plugin_up_is_sent() {
    wp_set_current_user(self::factory()->user->create([ 'role' => 'editor' ]));
    $this->activate();
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_a_bulk_activation_is_not_an_invitation() {
    $_GET['activate-multi'] = 'true';
    $this->activate();
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_a_plugin_already_set_up_here_is_not_opened_again() {
    Onboarder::mark_onboarded('doortest');
    $this->activate();
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_a_plugin_with_nothing_to_ask_stays_out_of_the_way() {
    remove_all_filters(Plan::FILTER);
    $this->steps([[ 'id' => 'done', 'terminal' => true ]]);
    $this->activate();
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  function test_a_background_request_leaves_the_activation_for_the_page_load() {
    Activation::record(self::BASENAME, false, false);
    add_filter('wp_doing_ajax', '__return_true');
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_activation('doortest'));
    remove_all_filters('wp_doing_ajax');
    Redirects::notice_changes('doortest');
    $this->assertTrue(Redirects::after_activation('doortest'));
  }

  function test_an_activation_nothing_noted_is_recognised_where_wordpress_lands_it() {
    update_option(Activation::SNAPSHOT, ['a/a.php'], false);
    update_option('active_plugins', ['a/a.php', self::BASENAME]);
    $GLOBALS['pagenow'] = 'plugins.php';
    // Not on any other page.
    $this->assertFalse(Redirects::after_activation('doortest'));
    $_GET['activate'] = 'true';
    $this->assertTrue(Redirects::after_activation('doortest'));
  }

  function test_another_plugins_activation_is_not_this_ones() {
    update_option(Activation::SNAPSHOT, ['a/a.php', self::BASENAME], false);
    update_option('active_plugins', ['a/a.php', self::BASENAME, 'other/other.php']);
    $GLOBALS['pagenow'] = 'plugins.php';
    $_GET['activate'] = 'true';
    $this->assertFalse(Redirects::after_activation('doortest'));
  }

  private function trap() {
    add_filter(Traps::FILTER, function ($traps, $name) {
      if ($name === 'doortest') $traps[] = [ 'id' => 'new-step', 'to' => ['at_least', '2.0.0'] ];
      return $traps;
    }, 10, 2);
  }

  function test_a_fresh_install_fires_no_trap() {
    $this->trap();
    $this->activate();
    $this->assertFalse(Redirects::after_update('doortest'));
    $this->assertSame('2.0.0', get_option(Traps::VERSIONS)['doortest']);
  }

  function test_an_update_that_matches_a_trap_sends_an_admin_to_setup_once() {
    $this->trap();
    update_option(Traps::VERSIONS, [ 'doortest' => '1.9.0' ], false);
    Redirects::notice_changes('doortest');
    $this->assertTrue(Redirects::after_update('doortest'));
    $this->assertFalse(Redirects::after_update('doortest'));
    // The next load is not an update.
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_update('doortest'));
  }

  function test_a_trap_waits_for_someone_who_can_act_on_it() {
    $this->trap();
    update_option(Traps::VERSIONS, [ 'doortest' => '1.9.0' ], false);
    $admin = get_current_user_id();
    wp_set_current_user(self::factory()->user->create([ 'role' => 'editor' ]));
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_update('doortest'));
    wp_set_current_user($admin);
    $this->assertTrue(Redirects::after_update('doortest'));
  }

  function test_an_update_with_no_trap_sends_nobody() {
    update_option(Traps::VERSIONS, [ 'doortest' => '1.9.0' ], false);
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_update('doortest'));
  }

  /** The trap of a plugin whose first release with a wizard is 2.0.0. */
  private function first_wizard_trap() {
    add_filter(Traps::FILTER, function ($traps, $name) {
      if ($name === 'doortest') $traps[] = [
        'id' => 'first-wizard', 'to' => ['at_least', '2.0.0'], 'from' => ['below', '2.0.0'], 'onboarded' => 'never_this_plugin',
      ];
      return $traps;
    }, 10, 2);
  }

  private function assert_the_next_load_sends_nobody() {
    Redirects::notice_changes('doortest');
    $this->assertFalse(Redirects::after_activation('doortest'));
    $this->assertFalse(Redirects::after_update('doortest'));
    $this->assertSame([], get_option(Traps::FIRED, []));
  }

  function test_a_fresh_install_over_rest_is_not_an_update() {
    $this->first_wizard_trap();
    Activation::record(self::BASENAME, false, true);
    $this->assert_the_next_load_sends_nobody();
  }

  function test_a_fresh_network_activation_is_not_an_update_on_any_site() {
    $this->first_wizard_trap();
    Activation::record(self::BASENAME, true, false);
    $this->assert_the_next_load_sends_nobody();
    if (is_multisite()) {
      switch_to_blog(self::factory()->blog->create());
      $this->assert_the_next_load_sends_nobody();
      restore_current_blog();
    }
  }

  function test_a_fresh_install_first_looked_at_after_the_window_is_not_an_update() {
    $this->first_wizard_trap();
    Activation::record(self::BASENAME, false, false);
    update_option(Activation::ACTIVATED, [ self::BASENAME => time() - Activation::WINDOW - 1 ], false);
    $this->assert_the_next_load_sends_nobody();
  }

  function test_an_activation_nothing_noted_sends_an_admin_to_setup_only_once() {
    $this->first_wizard_trap();
    // No copy was listening, so the landing page is the only sign.
    update_option(Activation::SNAPSHOT, ['a/a.php'], false);
    update_option('active_plugins', ['a/a.php', self::BASENAME]);
    $GLOBALS['pagenow'] = 'plugins.php';
    $_GET['activate'] = 'true';
    Redirects::notice_changes('doortest');
    $this->assertTrue(Redirects::after_activation('doortest'));
    // Not a second time, for an update that never was.
    $this->assertFalse(Redirects::after_update('doortest'));
  }

  function test_an_update_from_a_release_without_the_onboarder_still_fires_its_trap() {
    $this->first_wizard_trap();
    // Another plugin's activation says nothing about this one.
    Activation::record('other/other.php', false, true);
    Redirects::notice_changes('doortest');
    $this->assertTrue(Redirects::after_update('doortest'));
  }

  function test_an_activation_does_not_hide_an_update_from_a_recorded_version() {
    $this->first_wizard_trap();
    update_option(Traps::VERSIONS, [ 'doortest' => '1.9.0' ], false);
    Activation::record(self::BASENAME, false, true);
    $this->assertSame('1.9.0', get_option(Traps::VERSIONS)['doortest']);
    Redirects::notice_changes('doortest');
    $this->assertTrue(Redirects::after_update('doortest'));
  }

  function test_an_update_after_a_network_activation_is_seen_from_the_version_activated() {
    $this->first_wizard_trap();
    // The network's record is a site's fallback; a site with its own keeps it.
    update_site_option(Traps::VERSIONS, [ 'doortest' => '1.9.0' ]);
    Activation::record(self::BASENAME, true, false);
    $this->assertSame([ 'from' => '1.9.0' ], Traps::detect_update('doortest', '2.0.0', false));
    $this->assertNull(Traps::detect_update('doortest', '2.0.0', false));
  }
}
