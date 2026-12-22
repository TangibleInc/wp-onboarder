<?php

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

$tests_dir = getenv( 'WP_PHPUNIT__DIR' ) ?: dirname( __DIR__, 2 ) . '/vendor/wp-phpunit/wp-phpunit';

require $tests_dir . '/includes/bootstrap.php';

/**
 * A plugin's description of itself, as tests need one: only the slug matters
 * to most of them, so the rest is derived from it.
 */
function onboarder_test_plugin( string $slug, array $facts = [] ): Tangible\Foundation\Plugin {
	return new Tangible\Foundation\Plugin(
		slug: $slug,
		title: $facts['title'] ?? $slug,
		version: $facts['version'] ?? '1.0.0',
		file: $facts['file'] ?? WP_PLUGIN_DIR . "/{$slug}/{$slug}.php",
	);
}

/**
 * Wire a plugin's hooks again. WordPress's test case puts the hooks back as
 * they were after every test, and the registry outlives a test, so a plugin
 * registered in an earlier test would otherwise have none.
 */
function onboarder_test_rewire( string $class, string $guard, string $slug ): void {
	( new ReflectionProperty( $class, $guard ) )->setValue( null, false );
	$class::add( $slug );
}
