<?php
/**
 * Plugin Name: Ask First
 * Description: Checks a plugin version with PHPatch's Update Desk before this site updates to it. A demo for the Open Agentic Web Challenge.
 * Version: 0.7.1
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
 * The guard looks twice. Before the download, when the address or WordPress's offer names the version,
 * so an unsafe ZIP isn't even fetched. And after unpacking, at the version written in the plugin itself,
 * so an uploaded ZIP, an address without a version or a mislabelled package is checked too.
 * It is off until an administrator turns it on, because it sends the plugin's name and version.
 */
add_filter( 'upgrader_pre_download', 'ask_first_guard', 10, 4 );
function ask_first_guard( $reply, $package, $upgrader = null, $extra = array() ) {
	$GLOBALS['ask_first_open'] = false;
	if ( false !== $reply || ! get_option( 'ask_first_guard' ) ) {
		return $reply;
	}
	$wanted = ask_first_wanted( (string) $package, (array) $extra );
	$why    = $wanted ? ask_first_stop( $wanted ) : null;
	return $why ? new WP_Error( 'ask_first_refused', $why ) : $reply;
}

add_filter( 'upgrader_source_selection', 'ask_first_guard_files', 20, 4 );
function ask_first_guard_files( $source, $remote_source = '', $upgrader = null, $extra = array() ) {
	$is_plugin = ! empty( $extra['plugin'] ) || 'plugin' === ( $extra['type'] ?? '' ) || ( class_exists( 'Plugin_Upgrader' ) && $upgrader instanceof Plugin_Upgrader );
	if ( ! $is_plugin || ! get_option( 'ask_first_guard' ) ) {
		return $source;
	}
	if ( is_wp_error( $source ) ) {
		ask_first_not_installed( $source );
		return $source;
	}
	$wanted = ask_first_unpacked( (string) $source, (array) $extra );
	$why    = $wanted ? ask_first_stop( $wanted ) : null;
	return $why ? new WP_Error( 'ask_first_refused', $why ) : $source;
}

/** Decides once per plugin version in a request, and keeps the record. Returns the reason to stop, or null. */
function ask_first_stop( $wanted ) {
	global $ask_first_allowed;
	$key = $wanted['plugin'] . ' ' . $wanted['version'];
	if ( isset( $ask_first_allowed[ $key ] ) ) {
		return null;
	}
	$decision = ask_first_decide( $wanted );
	ask_first_record( $wanted, $decision );
	if ( $decision['stop'] ) {
		return $decision['why'];
	}
	$ask_first_allowed[ $key ] = true;
	return null;
}

/** The plugin and version written in the unpacked files. Its folder is the name WordPress.org knows it by. */
function ask_first_unpacked( $source, $extra ) {
	global $wp_filesystem;
	if ( $wp_filesystem ) {
		$source = str_replace( $wp_filesystem->wp_content_dir(), trailingslashit( WP_CONTENT_DIR ), $source );
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( (array) glob( rtrim( $source, '/' ) . '/*.php' ) as $file ) {
		$data = get_plugin_data( $file, false, false );
		if ( ! empty( $data['Name'] ) && ! empty( $data['Version'] ) ) {
			$plugin = ! empty( $extra['plugin'] ) ? dirname( $extra['plugin'] ) : strtolower( basename( $source ) );
			return array(
				'plugin'    => $plugin,
				'version'   => $data['Version'],
				'installed' => isset( ask_first_plugins( 0 )[ $plugin ] ),
				'offered'   => ( ask_first_offers()[ $plugin ] ?? null ) === $data['Version'],
			);
		}
	}
	return null;
}

/** The versions WordPress itself offers, folder name => version. */
function ask_first_offers() {
	$offers  = get_site_transient( 'update_plugins' );
	$offered = array();
	foreach ( (array) ( $offers->response ?? array() ) as $file => $offer ) {
		$offered[ dirname( $file ) ] = is_object( $offer ) ? (string) ( $offer->new_version ?? '' ) : '';
	}
	return $offered;
}

/** Which plugin and version is about to be installed. Null when the address doesn't say. */
function ask_first_wanted( $package, $extra ) {
	$plugins = ask_first_plugins( 0 );
	$offered = ask_first_offers();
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

/** What PHPatch knows about one version, or null without an answer. Answers are kept for ten minutes. */
function ask_first_facts( $plugin, $version ) {
	global $ask_first_down;
	$key   = 'ask_first_facts_' . md5( "$plugin $version" );
	$found = get_transient( $key );
	if ( is_array( $found ) ) {
		return $found;
	}
	// After one failure, a bulk update doesn't wait again for each plugin.
	if ( (int) $ask_first_down > time() - 30 ) {
		return null;
	}
	$found = ask_first_ask( "$plugin $version" )[0] ?? null;
	if ( ! $found ) {
		$ask_first_down = time();
		return null;
	}
	set_transient( $key, $found, 10 * MINUTE_IN_SECONDS );
	return $found;
}

/** PHPatch's answer for a list, one plugin and version per line, cut down to what the guard uses. */
function ask_first_ask( $list ) {
	$answer = wp_remote_post(
		ASK_FIRST_CHECKER,
		array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'list' => $list ) ),
		)
	);
	$data   = is_wp_error( $answer ) ? null : json_decode( wp_remote_retrieve_body( $answer ), true );
	$found  = array();
	foreach ( (array) ( $data['results'] ?? array() ) as $one ) {
		if ( is_array( $one ) && ! empty( $one['verdict'] ) && is_array( $one['vulns'] ?? null ) ) {
			$found[] = array(
				'verdict' => $one['verdict'],
				'version' => (string) ( $one['version'] ?? '' ),
				'name'    => $one['name'] ?? '',
				'holes'   => count( $one['vulns'] ),
				'worst'   => $one['vulns'] ? max( array_map( 'floatval', array_column( $one['vulns'], 'score' ) ?: array( 0 ) ) ) : 0,
				'target'  => $one['target'] ?? null,
			);
		}
	}
	return $found;
}

/**
 * For a plugin whose safe version this site can't run: the version it can run with the fewest known holes.
 * It has to have fewer than the installed version, and none more serious than that version's worst.
 * Null when the site can run the safe version, or WordPress.org doesn't say. 'version' is '' when none qualifies or there's no answer.
 */
function ask_first_best( $plugin, $target = '' ) {
	$mine = ask_first_plugins( 0 )[ $plugin ] ?? null;
	if ( $mine && ! $target ) {
		$target = ask_first_facts( $plugin, $mine['installed'] )['target'] ?? '';
	}
	if ( ! $mine || ! $target ) {
		return null;
	}
	$key  = 'ask_first_best_' . md5( $plugin . ' ' . $mine['installed'] . ' ' . $target . ' ' . PHP_VERSION . ' ' . get_bloginfo( 'version' ) );
	$best = get_transient( $key );
	if ( is_array( $best ) ) {
		return $best;
	}
	$no = ask_first_misfit( $plugin, $target, $mine['file'] );
	if ( ! $no ) {
		return null;
	}
	$best = array( 'version' => '', 'holes' => 0, 'worst' => 0, 'had' => 0, 'limit' => 0, 'target' => $target, 'misfit' => $no );
	$now  = ask_first_facts( $plugin, $mine['installed'] );
	if ( ! $now ) {
		return $best;
	}
	$best['had']   = $now['holes'];
	$best['limit'] = $now['worst'];
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	$info = plugins_api( 'plugin_information', array( 'slug' => $plugin, 'fields' => array( 'versions' => true, 'sections' => false, 'reviews' => false ) ) );
	$all  = array_filter(
		is_wp_error( $info ) ? array() : array_map( 'strval', array_keys( (array) ( $info->versions ?? array() ) ) ),
		function ( $v ) use ( $mine ) {
			return preg_match( '/^\d+(\.\d+)*$/', $v ) && version_compare( $v, $mine['installed'], '>' );
		}
	);
	usort( $all, 'version_compare' );
	// The checker takes up to 200 at a time.
	$rated = $all ? ask_first_ask( implode( "\n", array_map( function ( $v ) use ( $plugin ) { return "$plugin $v"; }, array_slice( $all, -200 ) ) ) ) : array();
	if ( ! $rated ) {
		return $best;
	}
	$groups = array();
	foreach ( $rated as $one ) {
		if ( in_array( $one['verdict'], array( 'vulnerable', 'clear', 'minor' ), true ) && $one['holes'] < $now['holes'] && $one['worst'] <= $now['worst'] ) {
			$groups[ sprintf( '%05d %05.1f', $one['holes'], $one['worst'] ) ][] = $one;
		}
	}
	ksort( $groups );
	foreach ( array_slice( $groups, 0, 8 ) as $same ) {
		// What a plugin needs goes up over time, so the lowest of several equal versions is the likeliest to run.
		usort( $same, function ( $a, $b ) { return version_compare( $a['version'], $b['version'] ); } );
		if ( '' === ask_first_misfit( $plugin, $same[0]['version'], $mine['file'] ) ) {
			$best = array_merge( $best, array_intersect_key( $same[0], array( 'version' => 1, 'holes' => 1, 'worst' => 1 ) ) );
			break;
		}
	}
	set_transient( $key, $best, 10 * MINUTE_IN_SECONDS );
	return $best;
}

/** Whether a version is as good as the best one this site can run. */
function ask_first_as_good( $found, $best ) {
	return $best['version'] && $found['worst'] <= $best['limit'] && array( $found['holes'], $found['worst'] ) <= array( $best['holes'], $best['worst'] );
}

/** "1 known hole", "2 known holes". */
function ask_first_holes( $count ) {
	return $count . ' known ' . ( 1 === $count ? 'hole' : 'holes' );
}

/** Whether to stop this version, and why. The reason is kept in the record either way. */
function ask_first_decide( $wanted ) {
	$plugin  = $wanted['plugin'];
	$version = $wanted['version'];
	$found   = ask_first_facts( $plugin, $version );
	if ( ! $found ) {
		// An outage here must not hold back the update WordPress itself offers: it may be a security fix.
		return $wanted['offered']
			? array( 'stop' => false, 'why' => 'Not checked: PHPatch didn’t answer. Allowed because WordPress itself offered this version.' )
			: array( 'stop' => true, 'why' => 'Ask First couldn’t reach PHPatch, so nothing was installed. Try again in a minute, or turn the guard off.' );
	}
	if ( 'vulnerable' !== $found['verdict'] ) {
		$notes = array(
			'clear'  => 'PHPatch knows of no hole in this version.',
			'minor'  => 'PHPatch knows of no hole in this version, only minor notes.',
			'closed' => 'PHPatch knows of no hole in this version, but WordPress.org has closed this plugin.',
		);
		return array( 'stop' => false, 'why' => $notes[ $found['verdict'] ] ?? 'Not checked: PHPatch has no data on this plugin or version.' );
	}
	$count = $found['holes'];
	$holes = ask_first_holes( $count );
	// With no better version, refusing an update would only keep the older one in place.
	if ( empty( $found['target'] ) && $wanted['installed'] ) {
		return array( 'stop' => false, 'why' => "It still has $holes, but PHPatch doesn’t know of a better version." );
	}
	$stuck = '';
	$best  = ! empty( $found['target'] ) && $wanted['installed'] ? ask_first_best( $plugin, $found['target'] ) : null;
	if ( $best ) {
		// The site can't have the safe version yet, so the best one it can run beats staying put.
		if ( ask_first_as_good( $found, $best ) ) {
			return array( 'stop' => false, 'why' => sprintf( 'It still has %1$s, but %2$s has %3$d. This site can’t run %4$s, the lowest version with none. %5$s', $holes, ask_first_plugins( 0 )[ $plugin ]['installed'], $best['had'], sanitize_text_field( $best['target'] ), $best['misfit'] ) );
		}
		$stuck = ' This site can’t run that version. ' . $best['misfit'] . ( $best['version'] ? ' The best one it can run is ' . $best['version'] . ', with ' . ask_first_holes( $best['holes'] ) . '.' : '' );
	}
	$better = empty( $found['target'] ) ? 'PHPatch doesn’t know of a better version.' : 'The lowest version with none is ' . sanitize_text_field( $found['target'] ) . '.';
	return array( 'stop' => true, 'why' => sprintf( 'Ask First stopped this. %1$s %2$s still has %3$s. %4$s', sanitize_text_field( $found['name'] ), $version, $holes, $better . $stuck ) );
}

const ASK_FIRST_KEEP = 100;

/** Adds one decision to the record. Only the newest hundred are kept. */
function ask_first_record( $wanted, $decision ) {
	$plugins = ask_first_plugins( 0 );
	$user    = wp_get_current_user();
	$by      = defined( 'WP_CLI' ) && WP_CLI ? 'WP-CLI' : ( wp_doing_cron() ? 'WordPress, automatically' : ( $user->user_login ? $user->user_login : 'Unknown' ) );
	$record  = (array) get_option( 'ask_first_record', array() );
	array_unshift(
		$record,
		array(
			'when'    => time(),
			'plugin'  => $plugins[ $wanted['plugin'] ]['name'] ?? $wanted['plugin'],
			'from'    => $plugins[ $wanted['plugin'] ]['installed'] ?? '',
			'version' => $wanted['version'],
			'stopped' => $decision['stop'],
			'why'     => str_replace( 'Ask First stopped this. ', '', $decision['why'] ),
			'by'      => $by,
		)
	);
	update_option( 'ask_first_record', array_slice( $record, 0, ASK_FIRST_KEEP ), false );
	$GLOBALS['ask_first_open'] = ! $decision['stop'];
}

/** The guard allowed this install, but WordPress then refused it, for example because it needs a newer PHP. */
function ask_first_not_installed( $error ) {
	$record = (array) get_option( 'ask_first_record', array() );
	if ( empty( $GLOBALS['ask_first_open'] ) || ! $record ) {
		return;
	}
	$detail              = $error->get_error_data();
	$record[0]['failed'] = true;
	$record[0]['why']   .= ' WordPress didn’t install it. ' . trim( wp_strip_all_tags( is_string( $detail ) ? $detail : $error->get_error_message() ) );
	update_option( 'ask_first_record', $record, false );
}

/** The record as the page shows it, with times in the site's own time zone. */
function ask_first_read_record() {
	return array_map(
		function ( $row ) {
			$row['when'] = wp_date( 'M j, Y, g:i A', $row['when'] );
			return $row;
		},
		array_values( (array) get_option( 'ask_first_record', array() ) )
	);
}

/** The top of a version's main file on WordPress.org, or '' when there is none. */
function ask_first_header( $slug, $version, $file ) {
	$answer = wp_remote_get(
		'https://plugins.svn.wordpress.org/' . rawurlencode( $slug ) . '/tags/' . rawurlencode( $version ) . '/' . rawurlencode( basename( $file ) ),
		array( 'timeout' => 10, 'limit_response_size' => 8192 )
	);
	if ( is_wp_error( $answer ) ) {
		$GLOBALS['ask_first_svn_down'] = time();
		return '';
	}
	return 200 === (int) wp_remote_retrieve_response_code( $answer ) ? (string) wp_remote_retrieve_body( $answer ) : '';
}

/**
 * Why this site can't run a version, or '' when it can. Null means WordPress.org didn't say.
 * It reads the header of that version's own main file, which is what WordPress checks at install time.
 */
function ask_first_misfit( $slug, $version, $file ) {
	global $ask_first_svn_down;
	$key  = 'ask_first_needs_' . md5( "$slug $version" );
	$head = get_transient( $key );
	if ( ! is_string( $head ) || '' === $head ) {
		// After WordPress.org fails once, a bulk update doesn't wait for it again.
		if ( (int) $ask_first_svn_down > time() - 30 ) {
			return null;
		}
		$head = ask_first_header( $slug, $version, $file );
		if ( '' !== $head ) {
			set_transient( $key, $head, 10 * MINUTE_IN_SECONDS );
		}
	}
	if ( ! preg_match( '/^[ \t\/*#@]*Plugin Name:/mi', $head ) ) {
		return null;
	}
	$needs = function ( $name ) use ( $head ) {
		return preg_match( '/^[ \t\/*#@]*' . $name . ':\s*([\d.]+)/mi', $head, $m ) ? $m[1] : '';
	};
	$php = $needs( 'Requires PHP' );
	$wp  = $needs( 'Requires at least' );
	$no  = array();
	if ( ! is_php_version_compatible( $php ) ) {
		$no[] = 'PHP ' . $php . ' (this site runs ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ')';
	}
	if ( ! is_wp_version_compatible( $wp ) ) {
		$no[] = 'WordPress ' . $wp . ' (this site runs ' . get_bloginfo( 'version' ) . ')';
	}
	return $no ? 'It needs ' . implode( ' and ', $no ) . '.' : '';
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

/** Right after activation, says once that the guard still has to be turned on. */
register_activation_hook(
	__FILE__,
	function () {
		update_option( 'ask_first_hello', 1, false );
	}
);
add_action(
	'admin_notices',
	function () {
		if ( ! get_option( 'ask_first_hello' ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		delete_option( 'ask_first_hello' );
		if ( ! get_option( 'ask_first_guard' ) ) {
			printf( '<div class="notice notice-info is-dismissible"><p>Ask First’s guard is off, so WordPress still installs any version. <a href="%s">Turn it on</a>.</p></div>', esc_url( admin_url( 'admin.php?page=ask-first' ) ) );
		}
	}
);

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
		'record'  => ask_first_read_record(),
		'plugins' => array_values( ask_first_plugins() ),
		'suggest' => get_option( 'ask_first_suggest', array() ),
	);
	?>
	<div class="wrap" id="ask-first">
		<h1>Ask First</h1>
		<p class="af-lead">An update can close one security hole and leave others open. This page asks PHPatch’s Update Desk about the exact version first, and updates only if it knows of no hole left. If this site can’t run such a version yet, it suggests the best one it can, and asks you first.</p>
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
			<p>Then WordPress’s own “update now”, automatic updates and scripts can’t install a version with a known hole when this site could run a better one. For each one, this site sends the plugin’s name and version to phpatch-safe-version.amplify.app. That includes ZIP files you upload, and plugins that aren’t on WordPress.org.</p>
			<p id="af-try" hidden>“Install without asking” skips this page’s check, as a script or an AI agent could. The guard still answers.</p>
		</div>
		<div id="af-record" hidden>
			<h2>What the guard decided</h2>
			<table class="widefat striped">
				<thead><tr><th scope="col">When</th><th scope="col">Plugin</th><th scope="col">Version</th><th scope="col">Decision</th><th scope="col">Why</th><th scope="col">Asked by</th></tr></thead>
				<tbody id="af-decisions"></tbody>
			</table>
			<p><button type="button" class="button" id="af-csv">Download as a spreadsheet (CSV)</button></p>
			<p class="description">The newest 100 decisions, kept on this site only, in its own time zone. “Allowed” means the guard didn’t stop it. “Not installed” means WordPress itself refused it after that. An administrator can change or delete this record, so it isn’t proof against one.</p>
		</div>
		<p class="description">
			Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation.
			Not affiliated with or endorsed by WordPress or any plugin maker.
			Back up a real site before you update it.
		</p>
	</div>
	<style>
		#ask-first [hidden] { display: none !important } #ask-first { max-width: 900px } #ask-first .af-lead { font-size: 15px; max-width: 70ch }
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

/** Says whether this site can run a version, before anyone approves it. */
add_action(
	'wp_ajax_ask_first_fits',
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
		wp_send_json_success( array( 'misfit' => ask_first_misfit( $slug, $version, $plugins[ $slug ]['file'] ) ) );
	}
);

/** The best version this site can run when it can't run the safe one. Only with the guard on, because it asks PHPatch from the server. */
add_action(
	'wp_ajax_ask_first_best',
	function () {
		check_ajax_referer( 'ask_first_update' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( 'You can’t update plugins on this site.', 403 );
		}
		$plugin  = sanitize_key( wp_unslash( $_POST['plugin'] ?? '' ) );
		$version = sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) );
		$best    = get_option( 'ask_first_guard' ) ? ask_first_best( $plugin ) : null;
		if ( $best && $version && $version !== $best['version'] ) {
			// The person typed another one. It counts if it is just as good.
			$found = ask_first_facts( $plugin, $version );
			$best  = $found && ask_first_as_good( $found, $best ) ? array_merge( $best, array( 'version' => $version, 'holes' => $found['holes'] ) ) : null;
		}
		wp_send_json_success( $best && $best['version'] ? $best : null );
	}
);

add_action(
	'wp_ajax_ask_first_record',
	function () {
		check_ajax_referer( 'ask_first_update' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( 'You can’t see this.', 403 );
		}
		wp_send_json_success( ask_first_read_record() );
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
