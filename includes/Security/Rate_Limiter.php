<?php
/**
 * Public REST request rate limiting.
 *
 * @package ItsDZ\Doczur\Security
 */

namespace ItsDZ\Doczur\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Applies fixed-window limits without storing raw IP addresses.
 */
final class Rate_Limiter {
	/**
	 * Consume one request from a rate-limit bucket.
	 *
	 * @param string $action Action identifier.
	 * @param int    $limit  Maximum requests per window.
	 * @param int    $window Window length in seconds.
	 * @return true|\WP_Error
	 */
	public function consume( $action, $limit, $window ) {
		$limit  = max( 1, absint( $limit ) );
		$window = max( 1, absint( $window ) );
		$key    = 'itsdz_rate_' . md5( sanitize_key( $action ) . '|' . $this->get_ip_hash() );
		$bucket = get_transient( $key );

		if ( ! is_array( $bucket ) || empty( $bucket['reset'] ) || time() >= (int) $bucket['reset'] ) {
			$bucket = array(
				'count' => 0,
				'reset' => time() + $window,
			);
		}

		if ( (int) $bucket['count'] >= $limit ) {
			return new \WP_Error(
				'itsdz_rate_limited',
				__( 'Too many requests. Please try again shortly.', 'itsmanzur-docs' ),
				array(
					'status'      => 429,
					'retry_after' => max( 1, (int) $bucket['reset'] - time() ),
				)
			);
		}

		++$bucket['count'];
		set_transient( $key, $bucket, $window );

		return true;
	}

	/**
	 * Return a site-specific irreversible client identifier.
	 *
	 * @return string
	 */
	public function get_ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';

		/**
		 * Filter the visitor IP address used for rate limiting.
		 *
		 * Behind a CDN or reverse proxy every visitor can share one address and
		 * therefore one limit. Return the address from the proxy's own header,
		 * for example `$_SERVER['HTTP_CF_CONNECTING_IP']`. Only do so when all
		 * traffic passes through that proxy, because visitors can forge headers.
		 *
		 * @param string $ip Remote address, or `unknown`.
		 */
		$ip = (string) apply_filters( 'itsdz_client_ip', $ip );

		if ( 'unknown' !== $ip && ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = 'unknown';
		}

		return hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}
}
