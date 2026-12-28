<?php
/**
 * The connect flow: send the admin to the dashboard, take the code back.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * OAuth-style authorization code flow with PKCE (S256):
 *
 * 1. "Connect" posts to admin-post.php. We create a verifier and a state, keep
 *    them in a transient tied to the admin, and redirect to the dashboard's
 *    /connect/wordpress with the challenge.
 * 2. The dashboard sends the admin back to the settings page with
 *    ?code=&state= (or ?error=&state=).
 * 3. We check the state belongs to this admin, trade the code plus verifier
 *    for the keys, and redirect to the settings page without the code.
 *
 * The contract is in parrot-platform docs/implementation/wordpress-plugin-connect.md.
 */
class Powerbeans_Connect {

	const CONNECT_ACTION    = 'powerbeans_connect';
	const DISCONNECT_ACTION = 'powerbeans_disconnect';
	const STATE_TTL         = HOUR_IN_SECONDS;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( __CLASS__, 'start' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( __CLASS__, 'disconnect' ) );
	}

	/**
	 * Step 1: redirect to the dashboard.
	 */
	public static function start() {
		self::check_request( self::CONNECT_ACTION );

		$verifier = self::base64url( random_bytes( 32 ) );
		$state    = bin2hex( random_bytes( 16 ) );
		set_transient(
			self::transient_key( $state ),
			array(
				'verifier' => $verifier,
				'user'     => get_current_user_id(),
			),
			self::STATE_TTL
		);

		$query = array(
			'site_url'       => home_url( '/' ),
			'return_url'     => Powerbeans_Settings::url(),
			'state'          => $state,
			'code_challenge' => self::base64url( hash( 'sha256', $verifier, true ) ),
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => POWERBEANS_VERSION,
			// Fills in the sign-up form for someone without an account yet.
			'email'          => wp_get_current_user()->user_email,
		);
		$url   = untrailingslashit( POWERBEANS_DASHBOARD_URL ) . '/connect/wordpress?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );

		// The dashboard is a different host, so wp_safe_redirect would refuse it.
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Step 2 and 3: runs when the settings page loads. Does nothing unless the
	 * request is a return from the dashboard.
	 */
	public static function maybe_handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state parameter is the CSRF check here.
		if ( ! isset( $_GET['state'] ) || ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable

		$pending = self::take_pending( $state );
		if ( ! $pending ) {
			self::finish( 'expired' );
		}
		if ( '' === $code ) {
			self::finish( 'cancelled' );
		}

		$result = Powerbeans_Api::exchange( $code, $pending['verifier'] );
		if ( 200 !== $result['status'] || ! is_array( $result['body'] ) ) {
			self::finish( 400 === $result['status'] ? 'expired' : 'failed' );
		}
		if ( ! Powerbeans_Connection::save( $result['body'] ) ) {
			self::finish( 'failed' );
		}
		self::finish( 'connected' );
	}

	/**
	 * Forgets the keys on this site.
	 */
	public static function disconnect() {
		self::check_request( self::DISCONNECT_ACTION );
		Powerbeans_Connection::clear();
		wp_safe_redirect( Powerbeans_Settings::url( array( 'powerbeans_notice' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * Returns and deletes the pending flow for a state, so a state works once
	 * and only for the admin who started it.
	 *
	 * @param string $state State from the return URL.
	 * @return array{verifier:string,user:int}|null
	 */
	private static function take_pending( $state ) {
		if ( ! preg_match( '/^[0-9a-f]{32}$/', $state ) ) {
			return null;
		}
		$key     = self::transient_key( $state );
		$pending = get_transient( $key );
		if ( ! is_array( $pending ) || (int) $pending['user'] !== get_current_user_id() ) {
			return null;
		}
		delete_transient( $key );
		return $pending;
	}

	/**
	 * Redirects to the settings page with a notice, dropping code and state
	 * from the address bar.
	 *
	 * @param string $notice Notice id, see Powerbeans_Settings::notices().
	 */
	private static function finish( $notice ) {
		wp_safe_redirect( Powerbeans_Settings::url( array( 'powerbeans_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Dies unless the request is a POST from an admin with a valid nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function check_request( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'powerbeans-text-to-speech' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Transient name for a pending flow.
	 *
	 * @param string $state State.
	 * @return string
	 */
	private static function transient_key( $state ) {
		return 'powerbeans_connect_' . $state;
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
