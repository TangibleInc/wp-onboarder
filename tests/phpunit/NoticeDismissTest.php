<?php

use Tangible\Onboarder\Notice;
use Tangible\Onboarder\Onboarder;

/**
 * The close button's request: who may record a dismissal.
 *
 * @group ajax
 */
class NoticeDismissTest extends WP_Ajax_UnitTestCase {

  function setUp(): void {
    parent::setUp();
    Onboarder::register(onboarder_test_plugin('dismisstest'));
    onboarder_test_rewire(Notice::class, 'door_open', 'dismisstest');
  }

  function tearDown(): void {
    delete_option(Notice::DISMISSED);
    parent::tearDown();
  }

  private function post($slug, $nonce_for = null) {
    $_POST = [ 'plugin' => $slug, '_wpnonce' => wp_create_nonce(Notice::nonce_action($nonce_for ?? $slug)) ];
    $_REQUEST = $_POST;
    try {
      $this->_handleAjax(Notice::ACTION);
    } catch (WPAjaxDieContinueException $e) {
      return json_decode($this->_last_response, true);
    } catch (WPAjaxDieStopException $e) {
      return $e->getMessage();
    }
    $this->fail('the request did not end');
  }

  function test_an_admin_closes_the_notice() {
    $this->_setRole('administrator');
    $this->assertTrue($this->post('dismisstest')['success']);
    $this->assertTrue(Notice::is_dismissed('dismisstest'));
  }

  function test_a_logged_in_user_who_cannot_set_the_plugin_up_is_refused() {
    // Their nonce is good: every logged-in user can make one. The capability is what refuses.
    $this->_setRole('subscriber');
    $this->assertFalse($this->post('dismisstest')['success']);
    $this->assertFalse(Notice::is_dismissed('dismisstest'));
  }

  function test_a_nonce_for_another_plugin_is_refused() {
    $this->_setRole('administrator');
    $this->assertSame('-1', $this->post('dismisstest', 'other'));
    $this->assertFalse(Notice::is_dismissed('dismisstest'));
  }

  function test_a_plugin_that_never_registered_is_refused() {
    $this->_setRole('administrator');
    $this->assertFalse($this->post('never-registered')['success']);
    $this->assertSame([], get_option(Notice::DISMISSED, []));
  }
}
