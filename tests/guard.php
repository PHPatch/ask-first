<?php
// Runs the guard against stand-ins for the few WordPress functions it uses: php tests/guard.php
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
$GLOBALS['t'] = array( 'guard' => 1, 'offers' => null, 'answer' => null, 'asked' => array() );
class WP_Error { public $m; function __construct( $c, $m = '' ) { $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_filter() {}
function add_action() {}
function get_option( $n, $d = false ) { return array( 'ask_first_guard' => $GLOBALS['t']['guard'], 'ask_first_record' => $GLOBALS['t']['record'] ?? $d )[ $n ] ?? $d; }
function get_site_transient() { return $GLOBALS['t']['offers']; }
function plugin_basename() { return 'ask-first/ask-first.php'; }
function get_plugins() { return array(
	'contact-form-7/wp-contact-form-7.php' => array( 'Name' => 'Contact Form 7', 'Version' => '5.3.1' ),
	'wp-rocket/wp-rocket.php'              => array( 'Name' => 'WP Rocket', 'Version' => '3.24.1' ),
); }
const MINUTE_IN_SECONDS = 60;
define( 'WP_CONTENT_DIR', '/none' );
function trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; }
function register_activation_hook() {}
function get_transient( $k ) { return $GLOBALS['t']['kept'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['t']['kept'][ $k ] = $v; }
function get_plugin_data( $f ) { $h = file_get_contents( $f ); $g = function ( $n ) use ( $h ) { return preg_match( "/$n: *(.+)/", $h, $m ) ? trim( $m[1] ) : ''; }; return array( 'Name' => $g( 'Plugin Name' ), 'Version' => $g( 'Version' ) ); }
function wp_get_current_user() { return (object) array( 'user_login' => 'sam' ); }
function wp_doing_cron() { return false; }
function update_option( $n, $v ) { if ( 'ask_first_record' === $n ) { $GLOBALS['t']['record'] = $v; } }
function wp_remote_get( $url ) { $GLOBALS['t']['read'] = $url; return $GLOBALS['t']['file']; }
function wp_remote_retrieve_response_code( $a ) { return $a['code']; }
function is_php_version_compatible( $v ) { return '' === $v || version_compare( PHP_VERSION, $v, '>=' ); }
function is_wp_version_compatible( $v ) { return '' === $v || version_compare( '7.2', $v, '>=' ); }
function get_bloginfo() { return '7.2'; }
function wp_json_encode( $x ) { return json_encode( $x ); }
function sanitize_text_field( $x ) { return trim( strip_tags( $x ) ); }
function wp_remote_retrieve_body( $a ) { return $a['body']; }
function wp_remote_post( $url, $args ) { $GLOBALS['t']['asked'][] = json_decode( $args['body'], true )['list']; return $GLOBALS['t']['answer']; }
require dirname( __DIR__ ) . '/wordpress/ask-first/ask-first.php';

$says = function ( $verdict, $holes = 0, $target = null ) {
	return array( 'body' => json_encode( array( 'results' => array( array( 'verdict' => $verdict, 'name' => 'Contact Form 7', 'vulns' => array_fill( 0, $holes, array() ), 'target' => $target ) ) ) ) );
};
$try = function ( $answer, $package = 'https://downloads.wordpress.org/plugin/contact-form-7.5.3.2.zip', $extra = array(), $guard = 1 ) {
	unset( $GLOBALS['t']['kept'], $GLOBALS['ask_first_down'], $GLOBALS['ask_first_allowed'] );
	$GLOBALS['t']['answer'] = $answer; $GLOBALS['t']['guard'] = $guard; $GLOBALS['t']['asked'] = array();
	$r = ask_first_guard( false, $package, null, $extra );
	return is_wp_error( $r ) ? $r->get_error_message() : $r;
};
$n = 0;
$same = function ( $want, $got, $what ) use ( &$n ) { $n++; if ( $want !== $got ) { echo "FAILED: $what\n  wanted " . var_export( $want, true ) . "\n  got    " . var_export( $got, true ) . "\n"; exit( 1 ); } };

$same( 'Ask First stopped this. Contact Form 7 5.3.2 still has 6 known holes. The lowest version with none is 6.2.5.', $try( $says( 'vulnerable', 6, '6.2.5' ) ), 'a version with holes is stopped' );
$same( array( 'contact-form-7 5.3.2' ), $GLOBALS['t']['asked'], 'only the name and version are sent' );
$same( false, $try( $says( 'clear' ) ), 'a version with nothing known goes through' );
$same( false, $try( $says( 'vulnerable', 2, null ) ), 'with no better version, the update goes through' );
$same( true, false !== strpos( $try( new WP_Error( 'x', 'timeout' ) ), 'couldn’t reach PHPatch' ), 'no answer stops the update' );
$same( true, false !== strpos( $try( array( 'body' => '<html>busy</html>' ) ), 'couldn’t reach PHPatch' ), 'an unreadable answer stops the update' );
$same( false, $try( $says( 'vulnerable', 6, '6.2.5' ), 'https://downloads.wordpress.org/plugin/contact-form-7.5.3.2.zip', array(), 0 ), 'off means off' );
$same( array(), $GLOBALS['t']['asked'], 'and nothing is sent' );
$same( true, false !== strpos( $try( $says( 'vulnerable', 6, '9' ), 'https://downloads.wordpress.org/plugin/akismet.1.0.zip' ), 'stopped this' ), 'a new plugin is checked too' );
$same( true, false !== strpos( $try( $says( 'vulnerable', 2, null ), 'https://downloads.wordpress.org/plugin/akismet.1.0.zip' ), 'know of a better version' ), 'a new plugin with holes is stopped even with no better version' );
$same( true, false !== strpos( $try( $says( 'vulnerable', 6, '6.2.5' ), 'http://downloads.wordpress.org/plugin/contact-form-7.5.3.2.zip' ), 'stopped this' ), 'the http address is checked too' );
$same( false, $try( $says( 'vulnerable', 6, '9' ), 'https://example.com/other.zip' ), 'a ZIP from elsewhere that WordPress did not offer is not checked' );
$same( false, $try( $says( 'vulnerable', 6, '9' ), 'https://downloads.wordpress.org/theme/astra.4.0.zip' ), 'themes are left alone' );
$GLOBALS['t']['offers'] = (object) array( 'response' => array( 'wp-rocket/wp-rocket.php' => (object) array( 'new_version' => '3.24.2' ) ) );
$try( $says( 'vulnerable', 2, '3.24.4' ), 'https://example.com/private/rocket.zip?key=secret', array( 'plugin' => 'wp-rocket/wp-rocket.php' ) );
$same( array( 'wp-rocket 3.24.2' ), $GLOBALS['t']['asked'], 'a paid plugin is checked by its offered version, and its download link is not sent' );
$GLOBALS['t']['offers']->response['contact-form-7/wp-contact-form-7.php'] = (object) array( 'new_version' => '6.2.7' );
$same( false, $try( new WP_Error( 'x', 'timeout' ), 'https://downloads.wordpress.org/plugin/contact-form-7.6.2.7.zip' ), 'an outage does not hold back the version WordPress offers' );
$same( true, false !== strpos( $try( new WP_Error( 'x', 'timeout' ) ), 'couldn’t reach PHPatch' ), 'an outage still stops any other version' );
$GLOBALS['t']['record'] = array();
$try( $says( 'vulnerable', 6, '6.2.5' ) );
$try( $says( 'clear' ), 'https://downloads.wordpress.org/plugin/contact-form-7.6.2.5.zip' );
$row = $GLOBALS['t']['record'][1];
$same( array( 'Contact Form 7', '5.3.1', '5.3.2', true, 'sam' ), array( $row['plugin'], $row['from'], $row['version'], $row['stopped'], $row['by'] ), 'a stopped version is in the record' );
$same( array( '6.2.5', false, 'PHPatch knows of no hole in this version.' ), array( $GLOBALS['t']['record'][0]['version'], $GLOBALS['t']['record'][0]['stopped'], $GLOBALS['t']['record'][0]['why'] ), 'so is an allowed one, newest first' );
$try( $says( 'unrecognised' ), 'https://downloads.wordpress.org/plugin/akismet.1.0.zip' );
$same( 0, strpos( $GLOBALS['t']['record'][0]['why'], 'Not checked' ), 'the record never calls an unknown plugin clean' );
for ( $i = 0; $i < 120; $i++ ) { $try( $says( 'clear' ) ); }
$same( 100, count( $GLOBALS['t']['record'] ), 'the record keeps the newest hundred' );
$head = function ( $php, $wp, $code = 200 ) { $GLOBALS['t']['file'] = array( 'code' => $code, 'body' => "<?php\n/*\n * Plugin Name: X\n * Requires at least: $wp\n * Requires PHP: $php\n */" ); return ask_first_misfit( 'contact-form-7', '6.2.5', 'contact-form-7/wp-contact-form-7.php' ); };
$same( '', $head( '7.4', '6.0' ), 'a version this site can run' );
$same( 'https://plugins.svn.wordpress.org/contact-form-7/tags/6.2.5/wp-contact-form-7.php', $GLOBALS['t']['read'], 'read from that exact version' );
$same( 0, strpos( $head( '99.1', '6.0' ), 'It needs PHP 99.1 (this site runs ' ), 'a version that needs a newer PHP' );
$same( 'It needs WordPress 8.0 (this site runs 7.2).', $head( '7.4', '8.0' ), 'a version that needs a newer WordPress' );
$same( null, $head( '7.4', '6.0', 404 ), 'no answer is not a yes' );
// The second look, at the unpacked files.
$unpack = function ( $folder, $version ) {
	$dir = sys_get_temp_dir() . '/ask-first-test-' . getmypid() . "/$folder";
	is_dir( $dir ) || mkdir( $dir, 0700, true );
	file_put_contents( "$dir/main.php", "<?php\n/*\nPlugin Name: X\nVersion: $version\n*/" );
	return "$dir/";
};
$files = function ( $answer, $source, $extra = array( 'type' => 'plugin' ), $guard = 1 ) {
	unset( $GLOBALS['t']['kept'], $GLOBALS['ask_first_down'], $GLOBALS['ask_first_allowed'] );
	$GLOBALS['t']['answer'] = $answer; $GLOBALS['t']['guard'] = $guard; $GLOBALS['t']['asked'] = array();
	$r = ask_first_guard_files( $source, '', null, $extra );
	return is_wp_error( $r ) ? $r->get_error_message() : $r;
};
$old = $unpack( 'contact-form-7', '5.3.2' );
$same( true, false !== strpos( $files( $says( 'vulnerable', 6, '6.2.5' ), $old ), 'stopped this' ), 'an uploaded ZIP is checked' );
$same( array( 'contact-form-7 5.3.2' ), $GLOBALS['t']['asked'], 'by the version in its own files' );
$same( $old, $files( $says( 'clear' ), $old ), 'a clean one goes through' );
$same( $old, $files( $says( 'vulnerable', 6, '9' ), $old, array( 'type' => 'theme' ) ), 'themes are left alone here too' );
$same( $old, $files( $says( 'vulnerable', 6, '9' ), $old, array( 'type' => 'plugin' ), 0 ), 'off means off here too' );
$GLOBALS['t']['offers']->response['contact-form-7/wp-contact-form-7.php'] = (object) array( 'new_version' => '6.2.7' );
$same( true, false !== strpos( $files( new WP_Error( 'x', 'down' ), $old, array( 'plugin' => 'contact-form-7/wp-contact-form-7.php' ) ), 'couldn’t reach' ), 'a package that is not the version offered gets no outage pass' );
$GLOBALS['t']['record'] = array();
$try( $says( 'clear' ) );
ask_first_guard_files( $old, '', null, array( 'type' => 'plugin' ) );
$same( array( 1, 1 ), array( count( $GLOBALS['t']['asked'] ), count( $GLOBALS['t']['record'] ) ), 'one install is asked about and recorded once' );
$try( new WP_Error( 'x', 'down' ) );
ask_first_guard( false, 'https://downloads.wordpress.org/plugin/akismet.1.0.zip' );
$same( 1, count( $GLOBALS['t']['asked'] ), 'an outage is waited for once, not once per plugin' );
exec( 'rm -rf ' . escapeshellarg( sys_get_temp_dir() . '/ask-first-test-' . getmypid() ) );
echo "$n checks passed\n";
