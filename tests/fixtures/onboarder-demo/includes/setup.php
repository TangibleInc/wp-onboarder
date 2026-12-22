<?php
/**
 * The demo's setup wizard: one step per thing the onboarder can render.
 *
 * It is what the package's design is reviewed on and what the browser tests
 * walk through, so it uses every render helper and every layout key.
 */

defined( 'ABSPATH' ) || exit;

use Tangible\Onboarder\Ui;

/** What the wizard has saved so far. */
function onboarder_demo_settings() {
	$settings = get_option( 'onboarder_demo_settings', array() );
	return is_array( $settings ) ? $settings : array();
}

/** Save one answer. */
function onboarder_demo_save( $key, $value ) {
	$settings         = onboarder_demo_settings();
	$settings[ $key ] = $value;
	update_option( 'onboarder_demo_settings', $settings, false );
}

/** One field from the wizard's form. The onboarder checked the nonce before any handler runs. */
function onboarder_demo_posted( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the onboarder before a step's handler runs.
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
}

add_filter(
	'tangible_onboarder_steps',
	function ( $steps, $facts, $plugin_name ) {
		if ( 'onboarder-demo' !== $plugin_name ) {
			return $steps;
		}

		// Option cards, side by side: pick one.
		$steps[] = array(
			'id'           => 'style',
			'label'        => __( 'Style', 'onboarder-demo' ),
			'weight'       => 10,
			'submit_label' => __( 'Use this style', 'onboarder-demo' ),
			'render'       => function () {
				$chosen = onboarder_demo_settings()['style'] ?? 'classic';
				echo '<h2>' . esc_html__( 'Choose a style', 'onboarder-demo' ) . '</h2>';
				echo '<p class="step-intro">' . esc_html__( 'You can change this later in the plugin settings.', 'onboarder-demo' ) . '</p>';
				Ui::option_group(
					__( 'Style', 'onboarder-demo' ),
					function () use ( $chosen ) {
						Ui::option_card(
							array(
								'name'        => 'style',
								'value'       => 'classic',
								'title'       => __( 'Classic', 'onboarder-demo' ),
								'description' => __( 'Close to what your theme already does.', 'onboarder-demo' ),
								'badge'       => __( 'Recommended', 'onboarder-demo' ),
								'bullets'     => array( __( 'Keeps your colours', 'onboarder-demo' ), __( 'Nothing to configure', 'onboarder-demo' ) ),
								'checked'     => 'classic' === $chosen,
							)
						);
						Ui::option_card(
							array(
								'name'        => 'style',
								'value'       => 'modern',
								'title'       => __( 'Modern', 'onboarder-demo' ),
								'description' => __( 'A new look, with its own colours.', 'onboarder-demo' ),
								'bullets'     => array( __( 'Rounded cards', 'onboarder-demo' ), __( 'Larger type', 'onboarder-demo' ) ),
								'checked'     => 'modern' === $chosen,
							)
						);
					},
					2
				);
			},
			'handle'       => function () {
				$style = onboarder_demo_posted( 'style' );
				if ( ! in_array( $style, array( 'classic', 'modern' ), true ) ) {
					return false;
				}
				onboarder_demo_save( 'style', $style );
				return true;
			},
		);

		// Toggle rows in a card, with a running total and a facts panel beside them.
		$steps[] = array(
			'id'     => 'content',
			'label'  => __( 'Content', 'onboarder-demo' ),
			'weight' => 20,
			'render' => function () {
				$on = onboarder_demo_settings()['content'] ?? array( 'posts', 'pages' );
				echo '<h2>' . esc_html__( 'Choose what to include', 'onboarder-demo' ) . '</h2>';
				echo '<p class="step-intro">' . esc_html__( 'Turn off anything you want left alone.', 'onboarder-demo' ) . '</p>';
				echo '<div class="tgbl-card">';
				Ui::toggle_group(
					__( 'Content to include', 'onboarder-demo' ),
					function () use ( $on ) {
						$rows = array(
							'posts'   => array( __( 'Posts', 'onboarder-demo' ), __( 'Your blog posts.', 'onboarder-demo' ), 120 ),
							'pages'   => array( __( 'Pages', 'onboarder-demo' ), __( 'Your site pages.', 'onboarder-demo' ), 14 ),
							'courses' => array( __( 'Courses', 'onboarder-demo' ), __( 'Found on this site.', 'onboarder-demo' ), 6 ),
						);
						foreach ( $rows as $key => $row ) {
							Ui::toggle_row(
								array(
									'name'        => 'content[' . $key . ']',
									'title'       => $row[0],
									'description' => $row[1],
									'meta'        => number_format_i18n( $row[2] ),
									'count'       => $row[2],
									'checked'     => in_array( $key, $on, true ),
								)
							);
						}
					}
				);
				echo '</div>';
				$total = 0;
				foreach ( array( 'posts' => 120, 'pages' => 14, 'courses' => 6 ) as $key => $count ) {
					$total += in_array( $key, $on, true ) ? $count : 0;
				}
				echo '<p class="tgbl-estimate"><span>';
				echo wp_kses(
					sprintf(
						/* translators: %s: number of items. */
						__( '%s items will be included.', 'onboarder-demo' ),
						'<b data-tgbl-estimate>' . esc_html( number_format_i18n( $total ) ) . '</b>'
					),
					array( 'b' => array( 'data-tgbl-estimate' => true ) )
				);
				echo '</span></p>';
			},
			'aside'  => function () {
				echo '<span class="lbl">' . esc_html__( 'On this site', 'onboarder-demo' ) . '</span><dl>';
				echo '<dt>' . esc_html__( 'Posts', 'onboarder-demo' ) . '</dt><dd>120</dd>';
				echo '<dt>' . esc_html__( 'Pages', 'onboarder-demo' ) . '</dt><dd>14</dd>';
				echo '<dt>' . esc_html__( 'Courses', 'onboarder-demo' ) . '</dt><dd>6</dd></dl>';
			},
			'handle' => function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the onboarder before a step's handler runs.
				$posted = isset( $_POST['content'] ) && is_array( $_POST['content'] ) ? array_keys( array_map( 'sanitize_text_field', wp_unslash( $_POST['content'] ) ) ) : array();
				onboarder_demo_save( 'content', array_values( array_intersect( array( 'posts', 'pages', 'courses' ), array_map( 'sanitize_key', $posted ) ) ) );
				return true;
			},
		);

		// A field whose handler runs a test, and can refuse with a reason.
		$steps[] = array(
			'id'           => 'key',
			'label'        => __( 'Key', 'onboarder-demo' ),
			'weight'       => 30,
			'width'        => 'narrow',
			'submit_label' => __( 'Test the key', 'onboarder-demo' ),
			'render'       => function () {
				echo '<h2>' . esc_html__( 'Add a key', 'onboarder-demo' ) . '</h2>';
				echo '<p class="step-intro">' . esc_html__( 'Optional. Any key starting with "demo-" passes the test.', 'onboarder-demo' ) . '</p>';
				echo '<div class="tgbl-card"><p class="tgbl-field"><label>' . esc_html__( 'Key', 'onboarder-demo' );
				echo '<br /><input type="text" name="demo_key" value="" autocomplete="off" /></label>';
				echo '<span class="tgbl-field__hint whisper">' . esc_html__( 'Skip this step to carry on without one.', 'onboarder-demo' ) . '</span></p></div>';
			},
			'handle'       => function () {
				$key = onboarder_demo_posted( 'demo_key' );
				if ( '' === $key ) {
					return false;
				}
				if ( ! str_starts_with( $key, 'demo-' ) ) {
					return new WP_Error( 'onboarder_demo_key', __( 'That key was refused. Demo keys start with "demo-".', 'onboarder-demo' ) );
				}
				onboarder_demo_save( 'key', $key );
				return true;
			},
		);

		// A question answered from the footer: two buttons of equal standing, no skip.
		$steps[] = array(
			'id'        => 'tips',
			'label'     => __( 'Tips', 'onboarder-demo' ),
			'weight'    => 40,
			'width'     => 'narrow',
			'skippable' => false,
			'actions'   => array(
				'no'  => array( 'label' => __( 'No tips', 'onboarder-demo' ) ),
				'yes' => array(
					'label' => __( 'Show tips', 'onboarder-demo' ),
					'style' => 'primary',
				),
			),
			'render'    => function () {
				echo '<h2>' . esc_html__( 'Show tips in the editor?', 'onboarder-demo' ) . '</h2>';
				echo '<p class="step-intro">' . esc_html__( 'Short hints beside the settings they explain.', 'onboarder-demo' ) . '</p>';
			},
			'handle'    => function () {
				onboarder_demo_save( 'tips', onboarder_demo_posted( 'answer' ) );
				return true;
			},
		);

		return $steps;
	},
	10,
	3
);

// The last screen is the onboarder's own; the demo adds to it.
add_filter(
	'tangible_onboarder_done',
	function ( $done, $plugin ) {
		if ( 'onboarder-demo' !== $plugin->slug ) {
			return $done;
		}
		$done['summary'] = __( 'Everything here can be changed later.', 'onboarder-demo' );
		$done['links'][] = array(
			'label' => __( 'How the onboarder decides what to ask', 'onboarder-demo' ),
			'url'   => 'https://github.com/TangibleInc/wp-onboarder#readme',
			'kind'  => __( 'Article', 'onboarder-demo' ),
		);
		$done['links'][] = array(
			'label' => __( 'Writing a setup step', 'onboarder-demo' ),
			'url'   => 'https://github.com/TangibleInc/wp-onboarder/blob/main/src/Wizard.php',
			'kind'  => __( 'Code', 'onboarder-demo' ),
		);
		return $done;
	},
	10,
	2
);

// For development and the browser tests: forget every answer, and that setup ever ran here.
add_action(
	'admin_post_onboarder_demo_reset',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'onboarder-demo' ), 403 );
		}
		check_admin_referer( 'onboarder_demo_reset' );
		delete_option( 'onboarder_demo_settings' );
		delete_option( 'tangible_onboarder_state__onboarder-demo' );
		// And the onboarder's own records of this plugin, so the site is one it was never set up on.
		foreach ( array( \Tangible\Onboarder\Onboarder::ONBOARDED, \Tangible\Onboarder\Notice::DISMISSED ) as $option ) {
			$map = get_option( $option, array() );
			if ( is_array( $map ) && isset( $map['onboarder-demo'] ) ) {
				unset( $map['onboarder-demo'] );
				update_option( $option, $map, false );
			}
		}
		wp_safe_redirect( admin_url( 'tools.php?page=onboarder-demo' ) );
		exit;
	}
);
