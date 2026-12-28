<?php
/**
 * The stored connection to Powerbeans.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes what the dashboard returned when the site connected.
 *
 * The push key is a secret that can create audio on the publisher's account,
 * so it lives in its own option that is never autoloaded. The rest (site id,
 * public key, hosts) is public: the public key ends up in every page anyway.
 */
class Powerbeans_Connection {

	const OPTION          = 'powerbeans_connection';
	const PUSH_KEY_OPTION = 'powerbeans_push_key';

	/**
	 * The connection, or null when the site is not connected.
	 *
	 * @return array{siteId:string,publicKey:string,apiBase:string,cdnBase:string,connectedAt:int}|null
	 */
	public static function get() {
		$connection = get_option( self::OPTION );
		if ( ! is_array( $connection ) || empty( $connection['siteId'] ) || ! self::push_key() ) {
			return null;
		}
		return $connection;
	}

	/**
	 * Whether the site is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return null !== self::get();
	}

	/**
	 * The private key used to push articles, or an empty string.
	 *
	 * @return string
	 */
	public static function push_key() {
		$key = get_option( self::PUSH_KEY_OPTION );
		return is_string( $key ) ? $key : '';
	}

	/**
	 * Saves the exchange response.
	 *
	 * @param array $keys Response of /api/wordpress/exchange.
	 * @return bool False when the response is incomplete.
	 */
	public static function save( array $keys ) {
		foreach ( array( 'siteId', 'publicKey', 'pushKey', 'apiBase', 'cdnBase' ) as $field ) {
			if ( empty( $keys[ $field ] ) || ! is_string( $keys[ $field ] ) ) {
				return false;
			}
		}
		$api_base = esc_url_raw( untrailingslashit( $keys['apiBase'] ), array( 'https' ) );
		$cdn_base = esc_url_raw( untrailingslashit( $keys['cdnBase'] ), array( 'https' ) );
		if ( ! $api_base || ! $cdn_base ) {
			return false;
		}

		update_option( self::PUSH_KEY_OPTION, $keys['pushKey'], false );
		update_option(
			self::OPTION,
			array(
				'siteId'      => sanitize_text_field( $keys['siteId'] ),
				'publicKey'   => sanitize_text_field( $keys['publicKey'] ),
				'apiBase'     => $api_base,
				'cdnBase'     => $cdn_base,
				'connectedAt' => time(),
			)
		);
		Powerbeans_Account::forget();
		return true;
	}

	/**
	 * Forgets the connection on this side. The dashboard keeps its record
	 * until the publisher disconnects there or the key fails.
	 */
	public static function clear() {
		delete_option( self::OPTION );
		delete_option( self::PUSH_KEY_OPTION );
		Powerbeans_Account::forget();
	}
}
