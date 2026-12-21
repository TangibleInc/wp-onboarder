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
				) . '</p></div>';
			}
		);
	}
);
