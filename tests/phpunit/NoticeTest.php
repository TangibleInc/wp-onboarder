<?php

use Tangible\Onboarder\Notice;
use Tangible\Onboarder\Onboarder;
use Tangible\Onboarder\Plan;
use Tangible\Onboarder\PluginRow;

/**
 * The ways back into setup: the "setup pending" notice and the Plugins-screen link.
 */
class NoticeTest extends WP_UnitTestCase {

  function setUp(): void {
    parent::setUp();
    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    Onboarder::register(onboarder_test_plugin('noticetest', [ 'title' => 'Notice Test' ]));
    $this->steps([[ 'id' => 'first', 'weight' => 1 ], [ 'id' => 'second', 'weight' => 2 ], [ 'id' => 'done', 'weight' => 3, 'terminal' => true ]]);
  }

  function tearDown(): void {
    remove_all_filters(Plan::FILTER);
    remove_all_filters(Notice::FILTER);
    foreach ([Notice::DISMISSED, Onboarder::ONBOARDED, 'tangible_onboarder_state__noticetest'] as $option) delete_option($option);
    unset($_GET['page']);
    wp_dequeue_script('tangible-onboarder-notice');
    parent::tearDown();
  }

  private function steps($steps) {
    add_filter(Plan::FILTER, function ($all, $facts, $name) use ($steps) {
      return $name === 'noticetest' ? array_merge($all, $steps) : $all;
    }, 10, 3);
  }

  private function html() {
    ob_start();
    Notice::render('noticetest');
    return ob_get_clean();
  }

  function test_registering_wires_the_notice_and_the_plugins_screen_link() {
    onboarder_test_rewire(Notice::class, 'door_open', 'noticetest');
    PluginRow::add('noticetest');
    $this->assertNotFalse(has_action('wp_ajax_' . Notice::ACTION, [Notice::class, 'handle_dismiss']));
    $this->assertTrue(has_filter('plugin_action_links_noticetest/noticetest.php'));
  }

  function test_the_notice_names_the_plugin_what_is_left_and_the_way_back() {
    $html = $this->html();
    $this->assertStringContainsString('<strong>Notice Test</strong>: setup has 2 steps left.', $html);
    $this->assertStringContainsString('href="' . esc_url(admin_url('admin.php?page=noticetest-setup')) . '">Continue setup</a>', $html);
    $this->assertStringContainsString('class="notice notice-info is-dismissible"', $html);
    $this->assertStringContainsString('data-tangible-onboarder-notice="noticetest"', $html);
    $this->assertTrue(wp_script_is('tangible-onboarder-notice', 'enqueued'));
  }

  function test_one_step_left_is_singular() {
    Plan::mark('noticetest', 'first', 'done');
    $this->assertStringContainsString('setup has 1 step left.', $this->html());
  }

  function test_no_notice_once_nothing_is_left_to_ask() {
    Plan::mark('noticetest', 'first', 'done');
    Plan::mark('noticetest', 'second', 'skipped');
    $this->assertNull(Notice::pending('noticetest'));
    $this->assertSame('', $this->html());
  }

  function test_no_notice_for_someone_who_cannot_set_the_plugin_up() {
    wp_set_current_user(self::factory()->user->create([ 'role' => 'editor' ]));
    $this->assertSame('', $this->html());
  }

  function test_no_notice_on_the_plugins_own_setup_page() {
    $_GET['page'] = 'noticetest-setup';
    $this->assertSame('', $this->html());
    // Another plugin's setup page still shows it.
    $_GET['page'] = 'other-setup';
    $this->assertNotSame('', $this->html());
  }

  function test_no_notice_for_a_plugin_that_never_registered() {
    $this->assertNull(Notice::pending('never-registered'));
  }

  function test_closing_the_notice_is_remembered_for_the_site() {
    $this->assertFalse(Notice::is_dismissed('noticetest'));
    Notice::dismiss('noticetest');
    $this->assertTrue(Notice::is_dismissed('noticetest'));
    $this->assertSame('', $this->html());
    // For everyone who could see it, not only whoever closed it.
    wp_set_current_user(self::factory()->user->create([ 'role' => 'administrator' ]));
    $this->assertSame('', $this->html());
  }

  function test_a_sticky_notice_has_no_close_button_and_ignores_a_dismissal() {
    Notice::dismiss('noticetest');
    add_filter(Notice::FILTER, function ($notice, $name) {
      return $name === 'noticetest' ? [ 'sticky' => true, 'text' => 'add your license key to finish setup.' ] + $notice : $notice;
    }, 10, 2);
    $html = $this->html();
    $this->assertStringContainsString('class="notice notice-warning"', $html);
    $this->assertStringNotContainsString('is-dismissible', $html);
    $this->assertStringNotContainsString('data-tangible-onboarder-notice', $html);
    $this->assertStringContainsString('<strong>Notice Test</strong>: add your license key to finish setup.', $html);
    $this->assertFalse(wp_script_is('tangible-onboarder-notice', 'enqueued'));
  }

  function test_the_filters_text_is_escaped() {
    add_filter(Notice::FILTER, fn ($notice) => [ 'text' => '<script>x</script>' ] + $notice);
    $this->assertStringNotContainsString('<script>', $this->html());
  }

  function test_the_filter_can_hide_the_notice() {
    add_filter(Notice::FILTER, '__return_false');
    $this->assertSame('', $this->html());
  }

  function test_the_plugins_screen_link_counts_what_is_left() {
    $links = PluginRow::links([ 'deactivate' => '<a>Deactivate</a>' ], 'noticetest');
    $this->assertSame('<a href="' . esc_url(admin_url('admin.php?page=noticetest-setup')) . '">Setup (2 steps left)</a>', $links[0]);
    $this->assertSame('<a>Deactivate</a>', $links['deactivate']);

    Plan::mark('noticetest', 'first', 'done');
    $this->assertStringContainsString('>Setup (1 step left)</a>', PluginRow::links([], 'noticetest')[0]);
    // Still there when nothing is pending, and after the notice was closed.
    Plan::mark('noticetest', 'second', 'done');
    Notice::dismiss('noticetest');
    $this->assertStringContainsString('>Setup</a>', PluginRow::links([], 'noticetest')[0]);
  }

  function test_the_plugins_screen_link_is_only_for_someone_who_can_set_the_plugin_up() {
    wp_set_current_user(self::factory()->user->create([ 'role' => 'editor' ]));
    $this->assertSame([], PluginRow::links([], 'noticetest'));
  }
}
