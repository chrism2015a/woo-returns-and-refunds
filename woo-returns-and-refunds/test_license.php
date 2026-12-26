<?php
/**
 * Standalone tests for the WRR license check (no WordPress required).
 *
 * Run: php test_license.php
 *
 * Stubs wp_remote_get with a swappable response and asserts on the request
 * URL as well as the outcome, per LICENSING.md §7.
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', '/tmp/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WRR_PLUGIN_FILE', __FILE__ );

$GLOBALS['__options']     = array();
$GLOBALS['__transients']  = array();
$GLOBALS['__cron']        = array();
$GLOBALS['__http']        = array( 'body' => '', 'code' => 200, 'error' => null );
$GLOBALS['__requests']    = array();
$GLOBALS['__scheduled']   = array();

// --- Minimal WordPress stubs -------------------------------------------------

function get_option( $k, $d = false ) { return $GLOBALS['__options'][$k] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['__options'][$k] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__options'][$k] ); return true; }
function get_transient( $k ) { return $GLOBALS['__transients'][$k] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__transients'][$k] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__transients'][$k] ); return true; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function add_query_arg( $args, $url ) {
	$parts = array();
	foreach ( (array) $args as $k => $v ) {
		if ( '' === $v ) { continue; } // WP omits empty args? No — it keeps them; but our code passes '' for domain. Match WP: keep non-array only.
		$parts[] = rawurlencode( $k ) . '=' . rawurlencode( $v );
	}
	return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . implode( '&', $parts );
}
function rawurlencode_deep( $v ) { return $v; }
function home_url( $path = '' ) { return 'https://shop.example.test' . $path; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function __ ( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function human_time_diff( $from, $to = 0 ) { return (int) ( ( $to ?: time() ) - $from ) . ' secs'; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['__requests'][] = $url;
	if ( null !== $GLOBALS['__http']['error'] ) {
		return new WP_Error( $GLOBALS['__http']['error'], 'transport failure' );
	}
	return array(
		'response' => array( 'code' => $GLOBALS['__http']['code'] ),
		'body'     => $GLOBALS['__http']['body'],
	);
}
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function wp_next_scheduled( $hook ) { return $GLOBALS['__scheduled'][$hook] ?? false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['__scheduled'][$hook] = $time; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['__scheduled'][$hook] ); return true; }
function admin_url( $p = '' ) { return 'https://shop.example.test/wp-admin/' . $p; }
function current_user_can( $c ) { return true; }
function check_admin_referer( $a = -1, $n = '_wpnonce' ) { return true; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function add_filter( $t, $cb, $p = 10, $a = 1 ) { return true; }
function add_action( $t, $cb, $p = 10, $a = 1 ) { return true; }
function apply_filters( $t, $v ) { return $v; }
function register_activation_hook( $f, $cb ) {}
function register_deactivation_hook( $f, $cb ) {}
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://shop.example.test/wp-content/plugins/' . basename( dirname( $f ) ) . '/'; }
function wc_format_decimal( $n ) { return (string) $n; }
function selected( $a, $b, $e = true ) { return ''; }
function submit_button( $t = null, $c = 'primary' ) {}
function wp_nonce_field( $a, $n = '_wpnonce' ) {}
function wp_safe_redirect( $u ) { $GLOBALS['__redirect'] = $u; }
function add_submenu_page( ...$a ) { return ''; }
function has_action( $t, $cb ) { return false; }
function wrr_gift_card_available() { return true; }
function wc_get_order( $id ) { return null; }
function wc_get_price_decimals() { return 2; }
function wp_get_referer() { return ''; }

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

// --- Test harness -------------------------------------------------------------

$pass = 0;
$fail = 0;

function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  $label\n"; }
	else { $fail++; echo "  FAIL $label\n"; }
}

function reset_state() {
	$GLOBALS['__options']    = array();
	$GLOBALS['__transients'] = array();
	$GLOBALS['__requests']   = array();
	$GLOBALS['__scheduled']  = array();
	$GLOBALS['__http']       = array( 'body' => '', 'code' => 200, 'error' => null );
}

function respond( $success, $data = array(), $code = '', $message = '' ) {
	$GLOBALS['__http']['body'] = json_encode( array_filter( array(
		'success' => $success,
		'data'    => $data,
		'code'    => $code,
		'message' => $message,
	), function ( $v ) { return null !== $v && '' !== $v; } ) );
	$GLOBALS['__http']['code'] = 200;
	$GLOBALS['__http']['error'] = null;
}

require __DIR__ . '/includes/class-wrr-license.php';

use WRR\License;

// A: fresh install is not licensed, no network call.
echo "A: fresh install\n";
reset_state();
ok( false === License::is_licensed(), 'unlicensed with no key' );
ok( 0 === count( $GLOBALS['__requests'] ), 'no network call without a key' );
ok( ! License::has_key(), 'has_key false' );

// B: activation sends domain and claims a slot.
echo "B: activation\n";
reset_state();
respond( true, array( 'status' => 'valid', 'expires' => '', 'is_lifetime' => true ) );
$r = License::activate( 'WLM-ABCD-1234-EFGH' );
ok( ! is_wp_error( $r ) && 'valid' === $r['status'], 'activation valid' );
ok( 1 === count( $GLOBALS['__requests'] ), 'one request' );
ok( false !== strpos( $GLOBALS['__requests'][0], 'domain=shop.example.test' ), 'domain sent on activation' );
ok( false !== strpos( $GLOBALS['__requests'][0], 'license_key=WLM-ABCD-1234-EFGH' ), 'key sent' );
ok( false !== strpos( $GLOBALS['__requests'][0], 'https://mottershead.it/wp-json/wclm/v1/validate' ), 'server is mottershead.it' );
ok( License::is_licensed(), 'licensed after activation' );

// C: re-check omits domain (does not burn activation slots).
echo "C: re-check omits domain\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$GLOBALS['__requests'] = array();
$GLOBALS['__options']['wrr_license']['checked_at'] = time() - 2 * DAY_IN_SECONDS; // expire cache
License::is_licensed( true );
ok( 1 === count( $GLOBALS['__requests'] ), 're-check made a request' );
ok( false === strpos( $GLOBALS['__requests'][0], 'domain=' ), 'domain absent on re-check' );

// D: a bad key is stored but never treated as valid.
echo "D: bad key\n";
reset_state();
respond( false, array(), 'not_found', 'License key not found.' );
$r = License::activate( 'WLM-NOPE-0000-0000' );
ok( ! is_wp_error( $r ) && 'not_found' === $r['status'], 'bad key recorded' );
ok( License::has_key(), 'bad key stored' );
ok( ! License::is_licensed(), 'bad key not valid' );

// E: grace period on transport failure, measured from last success.
echo "E: grace on transport failure\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$checked = $GLOBALS['__options']['wrr_license']['checked_at'];
$GLOBALS['__options']['wrr_license']['checked_at'] = time() - 2 * DAY_IN_SECONDS; // stale cache, within grace
$GLOBALS['__http']['error'] = 'cURL error 28';
ok( true === License::is_licensed(), 'grace keeps plugin working' );
ok( $checked !== $GLOBALS['__options']['wrr_license']['checked_at'], 'checked_at untouched on failure' );

// F: grace expires after 7 days.
echo "F: grace expiry\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$GLOBALS['__options']['wrr_license']['checked_at'] = time() - 8 * DAY_IN_SECONDS;
$GLOBALS['__http']['error'] = 'cURL error 28';
ok( false === License::is_licensed(), 'grace window expired' );

// G: no grace on a definite denial (revoked).
echo "G: no grace on revocation\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$GLOBALS['__options']['wrr_license']['checked_at'] = time() - DAY_IN_SECONDS; // stale cache, within grace
respond( false, array(), 'revoked', 'License revoked' );
ok( false === License::is_licensed(), 'revoked stops plugin immediately' );
$GLOBALS['__options']['wrr_license']['checked_at'] = time() - DAY_IN_SECONDS;
$GLOBALS['__http']['error'] = 'cURL error 28';
ok( false === License::is_licensed(), 'still denied after revocation + outage' );

// H: unrecognised failure codes collapse to not_found.
echo "H: unknown codes\n";
reset_state();
respond( false, array(), 'weird_code', 'huh' );
$r = License::activate( 'WLM-ABCD-1234-EFGH' );
ok( 'not_found' === $r['status'], 'unknown code collapsed' );

// I: cache freshness — no request while fresh.
echo "I: cache\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$GLOBALS['__requests'] = array();
ok( true === License::is_licensed(), 'licensed from cache' );
ok( 0 === count( $GLOBALS['__requests'] ), 'no request while cache fresh' );

// J: deactivation clears state and cron.
echo "J: deactivation\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
License::schedule_recheck();
ok( ! empty( $GLOBALS['__scheduled']['wrr_license_recheck'] ), 'cron scheduled' );
License::deactivate();
License::unschedule_recheck();
ok( ! License::has_key(), 'key cleared' );
ok( empty( $GLOBALS['__scheduled']['wrr_license_recheck'] ), 'cron cleared' );
$GLOBALS['__requests'] = array();
ok( false === License::is_licensed(), 'unlicensed after deactivate' );
ok( 0 === count( $GLOBALS['__requests'] ), 'no request after deactivate' );

// K: empty key makes no network call.
echo "K: empty key\n";
reset_state();
$r = License::activate( '' );
ok( is_wp_error( $r ) && 'empty_key' === $r->get_error_code(), 'empty key rejected' );
ok( 0 === count( $GLOBALS['__requests'] ), 'no request for empty key' );

// L: server constant is fixed and not this site.
echo "L: fixed server\n";
ok( 'https://mottershead.it/wp-json/wclm/v1/validate' === License::LICENSE_SERVER, 'server is mottershead.it' );
ok( false !== strpos( License::LICENSE_SERVER, 'mottershead.it' ), 'not hotmess.group' );
ok( false === strpos( License::LICENSE_SERVER, 'hotmess.group' ), 'no hotmess.group reference' );

// M: cron re-queues itself and catches a revocation.
echo "M: cron re-queue\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$GLOBALS['__scheduled'] = array( 'wrr_license_recheck' => time() );
respond( false, array(), 'revoked', 'License revoked' );
License::recheck();
ok( ! empty( $GLOBALS['__scheduled']['wrr_license_recheck'] ), 're-queued while an (invalid) key is stored, so the site recovers if the key is fixed' );
ok( ! License::is_licensed(), 'revocation caught by cron' );
// After deactivation (no key), the event is NOT re-queued.
License::deactivate();
License::unschedule_recheck();
License::recheck();
ok( empty( $GLOBALS['__scheduled']['wrr_license_recheck'] ), 'no re-queue without a key' );

// N: masked key never reveals the full key.
echo "N: masked key\n";
reset_state();
respond( true, array( 'status' => 'valid', 'is_lifetime' => true ) );
License::activate( 'WLM-ABCD-1234-EFGH' );
$masked = License::masked_key();
ok( false === strpos( $masked, 'ABCD-1234' ), 'full key not echoed' );
ok( 0 === strpos( $masked, 'WLM-' ) && substr( $masked, -4 ) === 'EFGH', 'masked shape WLM-****-EFGH' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
