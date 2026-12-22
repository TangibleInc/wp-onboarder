<?php
/**
 * Plugin Name:       Onboarder Demo
 * Description:       Test fixture for tangible/wp-onboarder. Bundles the package the way a real plugin does.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * Author:            Tangible
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       onboarder-demo
 */

defined( 'ABSPATH' ) || exit;

// The Jetpack autoloader: across every plugin on the site, the newest tagged copy of a package wins.
require_once __DIR__ . '/vendor/autoload_packages.php';

// Packages keep their own text domain; this plugin's language pack translates them.
\Tangible\PackageTranslations\PackageTranslations::register( __DIR__ . '/jetpack_vendor/i18n-map.php' );

// The plugin describes itself once, and hands that to each package it uses.
$onboarder_demo = new \Tangible\Foundation\Plugin(
	slug: 'onboarder-demo',
	title: 'Onboarder Demo',
	version: '0.1.0',
	file: __FILE__,
);

\Tangible\Onboarder\Onboarder::register(
	$onboarder_demo,
	array(
		'exit_url'    => admin_url( 'tools.php?page=onboarder-demo' ),
		'short_title' => 'Demo',
		'welcome'     => array(
			'headline' => 'A setup wizard,',
			'accent'   => 'already built.',
			'bullets'  => array( 'Steps a plugin registers', 'Asked once per site', 'Works offline' ),
			'inset'    => array(
				'type'  => 'features',
				'items' => array(
					array(
						'icon'  => 'dashicons-admin-appearance',
						'label' => 'Styles',
					),
					array(
						'icon'  => 'dashicons-admin-page',
						'label' => 'Content',
					),
					array(
						'icon'  => 'dashicons-admin-network',
						'label' => 'Keys',
					),
				),
			),
			'stats'    => array(
				array(
					'value' => '5',
					'label' => 'steps',
				),
				array(
					'value' => '0',
					'label' => 'remote requests',
				),
				array(
					'value' => '1',
					'label' => 'package',
				),
			),
		),
	)
);

require_once __DIR__ . '/includes/setup.php';

add_action(
	'admin_menu',
	function () {
		add_management_page(
			__( 'Onboarder Demo', 'onboarder-demo' ),
			__( 'Onboarder Demo', 'onboarder-demo' ),
			'manage_options',
			'onboarder-demo',
			function () {
				echo '<div class="wrap"><h1>' . esc_html__( 'Onboarder Demo', 'onboarder-demo' ) . '</h1>';
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %d: the onboarder's storage schema version. */
						__( 'Onboarder loaded. Storage schema: %d', 'onboarder-demo' ),
						\Tangible\Onboarder\Onboarder::SCHEMA
					)
				) . '</p>';
				echo '<p><a class="button button-primary" href="' . esc_url( \Tangible\Onboarder\Wizard::setup_url( 'onboarder-demo' ) ) . '">' . esc_html__( 'Open setup', 'onboarder-demo' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=onboarder_demo_reset' ), 'onboarder_demo_reset' ) ) . '">' . esc_html__( 'Start setup over', 'onboarder-demo' ) . '</a></p>';
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: the saved setup answers, as JSON. */
						__( 'Saved by setup: %s', 'onboarder-demo' ),
						(string) wp_json_encode( get_option( 'onboarder_demo_settings', array() ) )
					)
				) . '</p></div>';
			}
		);
	}
);
