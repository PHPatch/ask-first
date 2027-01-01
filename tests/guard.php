<?php
// Runs the guard against stand-ins for the few WordPress functions it uses: php tests/guard.php
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
$GLOBALS['t'] = array( 'guard' => 1, 'offers' => null, 'answer' => null, 'asked' => array() );
class WP_Error { public $m; function __construct( $c, $m = '' ) { $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_filter() {}
function add_action() {}
function get_option( $n, $d = false ) { return 'ask_first_guard' === $n ? $GLOBALS['t']['guard'] : $d; }
function get_site_transient() { return $GLOBALS['t']['offers']; }
function plugin_basename() { return 'ask-first/ask-first.php'; }
function get_plugins() { return array(
	'contact-form-7/wp-contact-form-7.php' => array( 'Name' => 'Contact Form 7', 'Version' => '5.3.1' ),
	'wp-rocket/wp-rocket.php'              => array( 'Name' => 'WP Rocket', 'Version' => '3.24.1' ),
); }
function wp_json_encode( $x ) { return json_encode( $x ); }
function sanitize_text_field( $x ) { return trim( strip_tags( $x ) ); }
function wp_remote_retrieve_body( $a ) { return $a['body']; }
function wp_remote_post( $url, $args ) { $GLOBALS['t']['asked'][] = json_decode( $args['body'], true )['list']; return $GLOBALS['t']['answer']; }
require dirname( __DIR__ ) . '/wordpress/ask-first/ask-first.php';

$says = function ( $verdict, $holes = 0, $target = null ) {
	return array( 'body' => json_encode( array( 'results' => array( array( 'verdict' => $verdict, 'name' => 'Contact Form 7', 'vulns' => array_fill( 0, $holes, array() ), 'target' => $target ) ) ) ) );
};
$try = function ( $answer, $package = 'https://downloads.wordpress.org/plugin/contact-form-7.5.3.2.zip', $extra = array(), $guard = 1 ) {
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
echo "$n checks passed\n";
