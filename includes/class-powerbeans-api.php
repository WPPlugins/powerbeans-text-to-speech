<?php
/**
 * HTTP calls to the dashboard and the Powerbeans API.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrappers around wp_remote_request. Every call returns an array with
 * `status` (0 when the request itself failed) and the decoded `body`.
 */
class Powerbeans_Api {

	const TIMEOUT = 15;

	/**
	 * Trades a one-time connect code for the site's keys.
	 *
	 * @param string $code          Code from the dashboard redirect.
	 * @param string $code_verifier PKCE verifier stored when the flow started.
	 * @return array{status:int,body:mixed}
	 */
	public static function exchange( $code, $code_verifier ) {
		return self::request(
			'POST',
			untrailingslashit( POWERBEANS_DASHBOARD_URL ) . '/api/wordpress/exchange',
			array(
				'code'          => $code,
				'code_verifier' => $code_verifier,
				'site_url'      => home_url( '/' ),
			)
		);
	}

	/**
	 * Publisher, site, billing and usage for the connected site.
	 *
	 * @return array{status:int,body:mixed}
	 */
	public static function account() {
		return self::private_request( 'GET', '/private/account' );
	}

	/**
	 * Calls the engine's private API with the push key.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under apiBase, starting with a slash.
	 * @param array|null $body   JSON body.
	 * @return array{status:int,body:mixed}
	 */
	public static function private_request( $method, $path, $body = null ) {
		$connection = Powerbeans_Connection::get();
		if ( ! $connection ) {
			return array(
				'status' => 0,
				'body'   => null,
			);
		}
		return self::request(
			$method,
			$connection['apiBase'] . $path,
			$body,
			array( 'x-api-key' => Powerbeans_Connection::push_key() )
		);
	}

	/**
	 * Sends a JSON request.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $url     Full URL.
	 * @param array|null $body    JSON body.
	 * @param array      $headers Extra headers.
	 * @return array{status:int,body:mixed}
	 */
	private static function request( $method, $url, $body = null, array $headers = array() ) {
		$args = array(
			'method'  => $method,
			'timeout' => self::TIMEOUT,
			'headers' => array_merge(
				array(
					'Accept'     => 'application/json',
					'User-Agent' => 'Powerbeans-WordPress/' . POWERBEANS_VERSION . '; ' . home_url( '/' ),
				),
				$headers
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'body'   => null,
			);
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => json_decode( wp_remote_retrieve_body( $response ), true ),
		);
	}
}
