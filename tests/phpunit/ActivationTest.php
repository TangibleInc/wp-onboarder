<?php

use Tangible\Onboarder\Activation;
use Tangible\Onboarder\Onboarder;

/**
 * Knowing which plugin was just activated.
 */
class ActivationTest extends WP_UnitTestCase {

  function tearDown(): void {
    foreach ([Activation::ACTIVATED, Activation::SNAPSHOT, Onboarder::ONBOARDED] as $option) delete_option($option);
    $this->forget_the_diff();
    parent::tearDown();
  }

  /** The diff is taken once per request; a test is many requests. */
  private function forget_the_diff() {
    (new ReflectionProperty(Activation::class, 'diff'))->setValue(null, null);
  }

  function test_activation_is_noticed_by_basename_and_consumed_once() {
    Activation::record('example/example.php', false, false);
    $this->assertTrue(Activation::consume('example/example.php'));
    $this->assertFalse(Activation::consume('example/example.php'));
  }

  function test_a_network_activation_leaves_nothing_behind() {
    Activation::record('example/example.php', true, false);
    $this->assertFalse(Activation::consume('example/example.php'));
  }

  function test_a_rest_activation_is_not_recorded() {
    // The block editor's installer, the mobile app: nobody is on the Plugins
    // screen, so the next admin load must not be sent to setup.
    Activation::record('example/example.php', false, true);
    $this->assertFalse(Activation::consume('example/example.php'));
    $this->assertSame([], get_option(Activation::ACTIVATED, []));
  }

  function test_an_activation_older_than_the_window_no_longer_counts() {
    update_option(Activation::ACTIVATED, [ 'example/example.php' => time() - Activation::WINDOW - 1 ]);
    $this->assertFalse(Activation::consume('example/example.php'));
    // And the stale note is gone.
    $this->assertSame([], get_option(Activation::ACTIVATED));
  }

  function test_the_first_look_only_takes_the_snapshot() {
    update_option('active_plugins', ['a/a.php']);
    $this->assertTrue(Activation::had_no_snapshot());
    $this->assertSame([], Activation::newly_active());
    $this->assertSame(['a/a.php'], get_option(Activation::SNAPSHOT));
  }

  function test_a_plugin_active_since_the_snapshot_is_newly_active() {
    update_option(Activation::SNAPSHOT, ['a/a.php'], false);
    update_option('active_plugins', ['a/a.php', 'example/example.php']);
    $this->assertFalse(Activation::had_no_snapshot());
    $this->assertSame(['example/example.php'], Activation::newly_active());
    // Asked again in the same request, the answer holds.
    $this->assertSame(['example/example.php'], Activation::newly_active());
    // On the next request it is no longer new.
    $this->forget_the_diff();
    $this->assertSame([], Activation::newly_active());
  }

  function test_a_deactivated_plugin_leaves_the_snapshot() {
    update_option(Activation::SNAPSHOT, ['a/a.php', 'example/example.php'], false);
    Activation::forget('example/example.php');
    $this->assertSame(['a/a.php'], get_option(Activation::SNAPSHOT));
    // A network deactivation doesn't touch this site's snapshot.
    Activation::forget('a/a.php', true);
    $this->assertSame(['a/a.php'], get_option(Activation::SNAPSHOT));
  }

  function test_only_a_sole_never_onboarded_wizard_is_guessed() {
    // The registry is per request and other tests register too, so every
    // plugin but ours is marked as set up first.
    Onboarder::register((object) [ 'slug' => 'soletest' ]);
    foreach (Onboarder::registered() as $name) {
      if ($name !== 'soletest') Onboarder::mark_onboarded($name);
    }
    $this->assertSame('soletest', Activation::sole_unonboarded());
    Onboarder::register((object) [ 'slug' => 'othertest' ]);
    $this->assertNull(Activation::sole_unonboarded());
  }
}
