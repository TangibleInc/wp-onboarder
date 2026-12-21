<?php

use Tangible\Onboarder\Onboarder;

/**
 * Proves the harness: the package autoloads inside a loaded WordPress.
 * Replaced by real tests as the port lands.
 */
class SkeletonTest extends WP_UnitTestCase {
	public function test_the_package_autoloads_inside_wordpress() {
		$this->assertTrue( function_exists( 'add_action' ) );
		$this->assertSame( 1, Onboarder::SCHEMA );
	}
}
