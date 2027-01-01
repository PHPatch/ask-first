<?php
/**
 * Plugin Name: Ask First
 * Description: Checks a plugin version with PHPatch's Update Desk before this site updates to it. A demo for the Open Agentic Web Challenge.
 * Version: 0.3.0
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
// The Update Desk runs in a browser. WordPress updates on the server, so the guard asks the desk's own source.
const ASK_FIRST_CHECKER = 'https://phpatch-safe-version.amplify.app/api/check';

/**
 * The guard. It sees every plugin WordPress downloads from WordPress.org, new or updated: "update
 * now", bulk and automatic updates, WP-CLI, and other plugins or agents that use WordPress's own
 * updater. For a plugin from elsewhere, it sees updates that WordPress itself offers.
 * It is off until an administrator turns it on, because it sends the plugin's name and version.
 */
add_filter( 'upgrader_pre_download', 'ask_first_guard', 10, 4 );
function ask_first_guard( $reply, $package, $upgrader = null, $extra = array() ) {
	if ( false !== $reply || ! get_option( 'ask_first_guard' ) ) {
		return $reply;
	}
	$wanted = ask_first_wanted( (string) $package, (array) $extra );
	if ( ! $wanted ) {
		return $reply;
	}
	$why = ask_first_refusal( $wanted );
	return $why ? new WP_Error( 'ask_first_refused', $why ) : $reply;
}

/** Which plugin and version is about to be installed. Null for anything the guard can't name. */
function ask_first_wanted( $package, $extra ) {
	$plugins = ask_first_plugins( 0 );
	$offers  = get_site_transient( 'update_plugins' );
	$offered = array();
	foreach ( (array) ( $offers->response ?? array() ) as $file => $offer ) {
		$offered[ dirname( $file ) ] = is_object( $offer ) ? (string) ( $offer->new_version ?? '' ) : '';
	}
	if ( preg_match( '#^https?://downloads\.wordpress\.org/plugin/([a-z0-9_-]+)\.(\d[^/?]*)\.zip#i', $package, $m ) ) {
		$plugin  = strtolower( $m[1] );
		$version = $m[2];
	} elseif ( ! empty( $extra['plugin'] ) && isset( $plugins[ dirname( $extra['plugin'] ) ] ) ) {
		$plugin  = dirname( $extra['plugin'] );
		$version = $offered[ $plugin ] ?? '';
	} else {
		return null;
	}
	if ( '' === $version ) {
		return null;
	}
	return array(
		'plugin'    => $plugin,
		'version'   => $version,
		'installed' => isset( $plugins[ $plugin ] ),
		'offered'   => ( $offered[ $plugin ] ?? null ) === $version,
	);
}

/** Why this version may not be installed, or null when it may. */
function ask_first_refusal( $wanted ) {
	$plugin  = $wanted['plugin'];
	$version = $wanted['version'];
	$answer = wp_remote_post(
		ASK_FIRST_CHECKER,
		array(
			'timeout' => 15,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'list' => "$plugin $version" ) ),
		)
	);
	$data   = is_wp_error( $answer ) ? null : json_decode( wp_remote_retrieve_body( $answer ), true );
	$found  = $data['results'][0] ?? null;
	if ( ! is_array( $found ) || empty( $found['verdict'] ) || ! is_array( $found['vulns'] ?? null ) ) {
		// An outage here must not hold back the update WordPress itself offers: it may be a security fix.
		return $wanted['offered'] ? null : 'Ask First couldn’t reach PHPatch, so nothing was installed. Try again in a minute, or turn the guard off.';
	}
	// With no better version, refusing an update would only keep the older one in place.
	if ( 'vulnerable' !== $found['verdict'] || ( empty( $found['target'] ) && $wanted['installed'] ) ) {
		return null;
	}
	$count = count( $found['vulns'] );
	$better = empty( $found['target'] ) ? 'PHPatch doesn’t know of a better version.' : 'The lowest version with none is ' . sanitize_text_field( $found['target'] ) . '.';
	return sprintf( 'Ask First stopped this. %1$s %2$s still has %3$d known %4$s. %5$s', sanitize_text_field( $found['name'] ), $version, $count, 1 === $count ? 'hole' : 'holes', $better );
}

/** This site's own plugins, folder name => file, name and version. */
function ask_first_plugins( $limit = 20 ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$found = array();
	foreach ( get_plugins() as $file => $data ) {
		$slug = dirname( $file );
		if ( '.' !== $slug && dirname( plugin_basename( __FILE__ ) ) !== $slug ) {
			$found[ $slug ] = array( 'plugin' => $slug, 'file' => $file, 'name' => $data['Name'], 'installed' => $data['Version'] );
		}
	}
	return $limit ? array_slice( $found, 0, $limit, true ) : $found;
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
		'guard'   => (bool) get_option( 'ask_first_guard' ),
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
			<button type="button" class="button" id="af-skip" hidden>Install without asking</button>
		</p>
		<p id="af-status" role="status"></p>
		<div class="af-guard">
			<label><input type="checkbox" id="af-guard"> <strong>Guard every plugin install and update on this site</strong></label>
			<p>Then WordPress’s own “update now”, automatic updates and scripts can’t install a version with a known hole when a better one exists. For each one, this site sends the plugin’s name and version to phpatch-safe-version.amplify.app. ZIP files from anywhere but WordPress.org aren’t checked, unless WordPress itself offers them as an update.</p>
			<p id="af-try" hidden>“Install without asking” skips this page’s check, as a script or an AI agent could. The guard still answers.</p>
		</div>
		<p class="description">
			Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation.
			Not affiliated with or endorsed by WordPress or any plugin maker.
			Back up a real site before you update it.
		</p>
	</div>
	<style>
		#ask-first { max-width: 900px } #ask-first .af-lead { font-size: 15px; max-width: 70ch }
		#ask-first input { width: 8em } #af-status { font-size: 15px; font-weight: 600; min-height: 1.5em }
		#ask-first .bad { color: #b32d2e } #ask-first .good { color: #007017 }
		.af-guard { border-left: 4px solid #2271b1; background: #fff; padding: 12px 16px; margin: 16px 0 } .af-guard p { margin: 6px 0 0; max-width: 75ch } #ask-first .af-guard input { width: 1rem }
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

/** Turns the guard on or off. */
add_action(
	'wp_ajax_ask_first_guard',
	function () {
		check_ajax_referer( 'ask_first_update' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( 'You can’t change this.', 403 );
		}
		update_option( 'ask_first_guard', '1' === ( $_POST['on'] ?? '' ) ? 1 : 0 );
		wp_send_json_success( array( 'on' => (bool) get_option( 'ask_first_guard' ) ) );
	}
);
