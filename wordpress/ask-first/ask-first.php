<?php
/**
 * Plugin Name: Ask First
 * Description: Checks a plugin version with PHPatch's Update Desk before this site updates to it. A demo for the Open Agentic Web Challenge.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: PHPatch
 * License: MIT
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ASK_FIRST_GATE = 'https://fernway-web-care.amplify.app/js/ask-first.js';
const ASK_FIRST_DESK = 'https://phpatch-update-desk.amplify.app';

/** This site's own plugins, folder name => file, name and version. */
function ask_first_plugins() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$found = array();
	foreach ( get_plugins() as $file => $data ) {
		$slug = dirname( $file );
		if ( '.' !== $slug && dirname( plugin_basename( __FILE__ ) ) !== $slug ) {
			$found[ $slug ] = array( 'plugin' => $slug, 'file' => $file, 'name' => $data['Name'], 'installed' => $data['Version'] );
		}
	}
	return array_slice( $found, 0, 20, true );
}

add_action(
	'admin_menu',
	function () {
		$page = add_menu_page( 'Ask First', 'Ask First', 'update_plugins', 'ask-first', 'ask_first_page', 'dashicons-shield', 3 );
		// Keep other plugins' setup notices off this one page.
		add_action(
			'load-' . $page,
			function () {
				remove_all_actions( 'admin_notices' );
				remove_all_actions( 'all_admin_notices' );
			}
		);
	}
);

function ask_first_page() {
	$settings = array(
		'gate'    => ASK_FIRST_GATE,
		'desk'    => ASK_FIRST_DESK,
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'ask_first_update' ),
		'plugins' => array_values( ask_first_plugins() ),
		'suggest' => get_option( 'ask_first_suggest', array() ),
	);
	?>
	<div class="wrap" id="ask-first">
		<h1>Ask First</h1>
		<p class="af-lead">An update can close one security hole and leave others open. This page asks PHPatch’s Update Desk about the exact version first, and updates only if it knows of no hole left.</p>
		<table class="widefat striped">
			<thead><tr><th scope="col">Plugin</th><th scope="col">Installed</th><th scope="col">Update to</th><th scope="col">What PHPatch says</th></tr></thead>
			<tbody id="af-rows"></tbody>
		</table>
		<p>
			<button type="button" class="button button-primary" id="af-update">Check and update</button>
			<button type="button" class="button" id="af-find">Find safe versions</button>
		</p>
		<p id="af-status" role="status"></p>
		<p class="description">
			Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation.
			Not affiliated with or endorsed by WordPress or any plugin maker.
			The check runs in your browser. Back up a real site before you update it.
		</p>
	</div>
	<style>
		#ask-first { max-width: 900px } #ask-first .af-lead { font-size: 15px; max-width: 70ch }
		#ask-first input { width: 8em } #af-status { font-size: 15px; font-weight: 600; min-height: 1.5em }
		#ask-first .bad { color: #b32d2e } #ask-first .good { color: #007017 }
		.af-card { max-width: 440px; border: 1px solid #8c8f94; border-radius: 4px; padding: 20px } .af-card h2 { margin-top: 0 }
		.af-card::backdrop { background: rgba(0, 0, 0, .5) }
	</style>
	<script type="application/json" id="af-settings"><?php echo wp_json_encode( $settings, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	<?php // phpcs:ignore WordPress.WP.EnqueuedResources ?>
	<script type="module" src="<?php echo esc_url( plugins_url( 'ask-first-admin.js', __FILE__ ) ); ?>"></script>
	<?php
}

/** Installs one exact version from WordPress.org over an installed plugin. */
add_action(
	'wp_ajax_ask_first_update',
	function () {
		check_ajax_referer( 'ask_first_update' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( 'You can’t update plugins on this site.', 403 );
		}
		$slug    = sanitize_key( wp_unslash( $_POST['plugin'] ?? '' ) );
		$version = sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) );
		$plugins = ask_first_plugins();
		if ( ! isset( $plugins[ $slug ] ) || ! preg_match( '/^\d+(\.\d+)*$/', $version ) ) {
			wp_send_json_error( 'That plugin or version can’t be used.', 400 );
		}
		if ( ! version_compare( $version, $plugins[ $slug ]['installed'], '>' ) ) {
			wp_send_json_error( 'That isn’t newer than the installed version.', 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file     = $plugins[ $slug ]['file'];
		$active   = is_plugin_active( $file );
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$done     = $upgrader->install( "https://downloads.wordpress.org/plugin/$slug.$version.zip", array( 'overwrite_package' => true ) );
		if ( true !== $done ) {
			$error  = is_wp_error( $done ) ? $done : $skin->get_errors();
			$detail = $error->get_error_data();
			wp_send_json_error( trim( ( $error->get_error_message() ? $error->get_error_message() : 'WordPress couldn’t install that version.' ) . ' ' . ( is_string( $detail ) ? wp_strip_all_tags( $detail ) : '' ) ), 500 );
		}
		if ( $active && ! is_plugin_active( $file ) ) {
			activate_plugin( $file );
		}
		wp_clean_plugins_cache();
		$after = ask_first_plugins();
		wp_send_json_success( array( 'installed' => $after[ $slug ]['installed'] ?? null ) );
	}
);
