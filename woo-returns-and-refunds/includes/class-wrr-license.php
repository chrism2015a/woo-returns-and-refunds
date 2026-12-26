<?php
/**
 * License key validation against the Mottershead IT license store.
 *
 * Follows the pattern documented in LICENSING.md: the `domain` argument is
 * sent only on deliberate activation (its presence registers an activation),
 * successful checks are cached for 24h, a daily cron re-checks so revocations
 * are noticed on quiet sites, and only transport failures earn the grace
 * window — a definite denial (revoked/expired/limit) stops the plugin at once.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * License validation.
 */
class License {

const OPTION           = 'wrr_license';
const LICENSE_SERVER   = 'https://mottershead.it/wp-json/wclm/v1/validate';
const PRODUCT_ID       = 0; // 0 = do not restrict the key to one product.
const CACHE_TTL        = DAY_IN_SECONDS; // 24 hours.
const GRACE_PERIOD     = 7 * DAY_IN_SECONDS; // From the last successful check.
const RECHECK_INTERVAL = DAY_IN_SECONDS; // Daily cron re-check.
const CRON_HOOK        = 'wrr_license_recheck';

/**
 * Whether a license key has been entered.
 *
 * @return bool
 */
public static function has_key() {
$s = self::stored();

return ! empty( $s['license_key'] );
}

/**
 * The stored license state, or defaults for a fresh install.
 *
 * @return array
 */
protected static function stored() {
$s = get_option( self::OPTION, array() );

return wp_parse_args( is_array( $s ) ? $s : array(), array(
'license_key'     => '',
'status'          => '',
'expires'         => '',
'is_lifetime'     => false,
'checked_at'      => 0,
'failure_code'    => '',
'failure_message' => '',
) );
}

/**
 * Whether the site is licensed.
 *
 * @param bool $force Force a network re-check (cron/activation).
 * @return bool
 */
public static function is_licensed( $force = false ) {
$s = self::stored();

if ( empty( $s['license_key'] ) ) {
return false;
}

if ( ! $force && 'valid' === $s['status'] && self::cache_is_fresh( $s ) ) {
return true; // No network call while the cache is fresh.
}

$result = self::check( $s['license_key'], false );

if ( is_wp_error( $result ) ) {
// Only a transport problem earns the grace period. A definite "no"
// from the store — revoked, expired, over the activation limit — is
// an answer, not an outage, so it stops the plugin immediately.
// check() returns WP_Error only for transport failures (cURL errors,
// non-2xx responses, unreadable bodies); definite denials come back
// as array results with a failure code.
if ( 'valid' === $s['status'] && self::within_grace( $s ) ) {
return true;
}

self::record_failure( $result );

return false;
}

self::record_success( $result );

return 'valid' === $result['status'];
}

/**
 * Activate a key: verifies it and claims an activation slot for this site.
 *
 * @param string $key The license key.
 * @return array|\WP_Error Result data, or a WP_Error on failure.
 */
public static function activate( $key ) {
$key = sanitize_text_field( $key );

if ( '' === $key ) {
return new \WP_Error( 'empty_key', __( 'Please enter a license key.', 'woo-returns-and-refunds' ) );
}

// The ONLY place `domain` is sent: its presence registers an activation.
$result = self::check( $key, true );

if ( is_wp_error( $result ) ) {
return $result;
}

$s = self::stored();
$s['license_key'] = $key;

if ( 'valid' === $result['status'] ) {
$s['checked_at']      = time();
$s['status']          = $result['status'];
$s['expires']         = $result['expires'];
$s['is_lifetime']     = $result['is_lifetime'];
$s['failure_code']    = '';
$s['failure_message'] = '';
update_option( self::OPTION, $s );
} else {
$s['status']          = $result['status'];
$s['expires']         = $result['expires'];
$s['is_lifetime']     = $result['is_lifetime'];
$s['failure_code']    = $result['status'];
$s['failure_message'] = $result['message'];
update_option( self::OPTION, $s );
}

return $result;
}

/**
 * Deactivate: forget the key and all cached state.
 */
public static function deactivate() {
delete_option( self::OPTION );
}

/**
 * The stored key, masked for display (never echo the full key back).
 *
 * @return string
 */
public static function masked_key() {
$s   = self::stored();
$key = (string) $s['license_key'];

if ( '' === $key ) {
return '';
}

if ( strlen( $key ) <= 8 ) {
return str_repeat( '*', strlen( $key ) );
}

return substr( $key, 0, 4 ) . str_repeat( '*', strlen( $key ) - 8 ) . substr( $key, -4 );
}

/**
 * Human-readable status line for the settings screen.
 *
 * @return array{label: string, class: string}
 */
public static function status_display() {
$s = self::stored();

if ( empty( $s['license_key'] ) ) {
return array(
'label' => __( 'Not licensed — enter a license key below.', 'woo-returns-and-refunds' ),
'class' => 'wrr-license-none',
);
}

if ( 'valid' === $s['status'] && self::cache_is_fresh( $s ) ) {
return array(
'label' => __( 'Licensed (verified).', 'woo-returns-and-refunds' ),
'class' => 'wrr-license-valid',
);
}

if ( 'valid' === $s['status'] && self::within_grace( $s ) ) {
return array(
'label' => __( 'License store unreachable — running on the grace period.', 'woo-returns-and-refunds' ),
'class' => 'wrr-license-grace',
);
}

$code = $s['failure_code'];

$messages = array(
'not_found'         => __( 'License key not found.', 'woo-returns-and-refunds' ),
'inactive'          => __( 'License is inactive.', 'woo-returns-and-refunds' ),
'revoked'           => __( 'License has been revoked.', 'woo-returns-and-refunds' ),
'expired'           => __( 'License has expired.', 'woo-returns-and-refunds' ),
'activation_limit'  => __( 'Activation limit reached for this license.', 'woo-returns-and-refunds' ),
'product_mismatch'  => __( 'License does not cover this product.', 'woo-returns-and-refunds' ),
);

$label = isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'License check failed.', 'woo-returns-and-refunds' );

if ( ! empty( $s['checked_at'] ) ) {
/* translators: %s: human-readable time difference. */
$label .= ' ' . sprintf( __( 'Last successful check: %s ago.', 'woo-returns-and-refunds' ), human_time_diff( (int) $s['checked_at'] ) );
}

return array(
'label' => $label,
'class' => 'wrr-license-invalid',
);
}

/**
 * Timestamp of the last successful check, or 0.
 *
 * @return int
 */
public static function last_checked_at() {
$s = self::stored();

return (int) $s['checked_at'];
}

/**
 * The site domain used for activation.
 *
 * @return string
 */
public static function site_domain() {
$host = wp_parse_url( home_url(), PHP_URL_HOST );

return $host ? $host : '';
}

/**
 * Whether the cached result is still fresh.
 *
 * @param array $s Stored state.
 * @return bool
 */
protected static function cache_is_fresh( $s ) {
return ! empty( $s['checked_at'] )
&& ( time() - (int) $s['checked_at'] ) < self::CACHE_TTL;
}

/**
 * Whether the grace window (from the last successful check) still applies.
 *
 * @param array $s Stored state.
 * @return bool
 */
protected static function within_grace( $s ) {
return ! empty( $s['checked_at'] )
&& ( time() - (int) $s['checked_at'] ) < self::GRACE_PERIOD;
}

/**
 * Query the license store.
 *
 * @param string $key        License key.
 * @param bool   $claim_slot Whether to send `domain` (registers an activation).
 * @return array|\WP_Error {status, expires, is_lifetime, message} or WP_Error on transport failure.
 */
	protected static function check( $key, $claim_slot ) {
		$args = array(
			'license_key' => $key,
		);

		// Only claim a slot when the user is deliberately activating: the mere
		// presence of `domain` registers an activation on the store, so it must
		// be omitted entirely (not sent empty) on every other check.
		if ( $claim_slot ) {
			$args['domain'] = self::site_domain();
		}

		if ( self::PRODUCT_ID ) {
			$args['product_id'] = self::PRODUCT_ID;
		}

		$response = wp_remote_get(
			add_query_arg( rawurlencode_deep( $args ), self::LICENSE_SERVER ),
			array( 'timeout' => 15 )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error( 'error', sprintf( __( 'License store returned HTTP %d.', 'woo-returns-and-refunds' ), $code ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'error', __( 'License store returned an unreadable response.', 'woo-returns-and-refunds' ) );
		}

		if ( empty( $body['success'] ) ) {
			// Collapse unrecognised codes rather than trusting the wire.
			$code = isset( $body['code'] ) ? sanitize_key( $body['code'] ) : 'not_found';
			$known = array( 'not_found', 'inactive', 'revoked', 'expired', 'activation_limit', 'product_mismatch' );

			if ( ! in_array( $code, $known, true ) ) {
				$code = 'not_found';
			}

			$message = isset( $body['message'] ) ? sanitize_text_field( $body['message'] ) : '';

			return array(
				'status'      => $code,
				'expires'     => '',
				'is_lifetime' => false,
				'message'     => $message,
			);
		}

		$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();

		return array(
			'status'      => isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'unknown',
			'expires'     => isset( $data['expires'] ) ? sanitize_text_field( $data['expires'] ) : '',
			'is_lifetime' => ! empty( $data['is_lifetime'] ),
			'message'     => '',
		);
	}

/**
 * Persist a successful check result.
 *
 * @param array $result Check result.
 */
protected static function record_success( $result ) {
$s = self::stored();

$s['status']          = $result['status'];
$s['expires']         = $result['expires'];
$s['is_lifetime']     = $result['is_lifetime'];
$s['checked_at']      = time();
$s['failure_code']    = '';
$s['failure_message'] = '';

update_option( self::OPTION, $s );
}

/**
 * Record a transport failure WITHOUT touching checked_at, so the grace
 * window is measured from the last successful check and a flapping store
 * can never extend it indefinitely.
 *
 * @param \WP_Error $error Transport error.
 */
protected static function record_failure( $error ) {
$s = self::stored();

$s['failure_code']    = 'error';
$s['failure_message'] = $error->get_error_message();

update_option( self::OPTION, $s );
}

/**
 * Cron callback: force a re-check, then re-queue (single events fire once).
 */
public static function recheck() {
self::is_licensed( true );

wp_clear_scheduled_hook( self::CRON_HOOK );

if ( self::has_key() ) {
wp_schedule_single_event( time() + self::RECHECK_INTERVAL, self::CRON_HOOK );
}
}

/**
 * Schedule the daily re-check if not already queued. Queued from both the
 * admin and the front end ('wp' does not fire in admin).
 */
public static function schedule_recheck() {
if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
wp_schedule_single_event( time() + self::RECHECK_INTERVAL, self::CRON_HOOK );
}
}

/**
 * Clear the cron event (deactivation).
 */
public static function unschedule_recheck() {
wp_clear_scheduled_hook( self::CRON_HOOK );
}

/**
 * Whether refund processing should run.
 *
 * Gates the value-producing endpoints (see LICENSING.md §3d): the refund
 * form handler and Refunder::process(), after their own nonce/capability
 * checks, so the license state cannot be used as an oracle.
 *
 * @return bool
 */
public static function refund_gate() {
return self::is_licensed();
}
}
