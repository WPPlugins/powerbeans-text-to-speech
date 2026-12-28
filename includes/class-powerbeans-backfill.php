<?php
/**
 * Audio for posts published before the site was connected.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends older posts, newest first, a few at a time in a cron event that
 * reschedules itself until the list is done. It stops early when the account
 * runs out of tokens or the site is disconnected; posts already sent keep
 * their audio.
 *
 * State lives in one option:
 * {status: running|done|stopped, queue: int[], total, sent, reason, started}
 */
class Powerbeans_Backfill {

	const OPTION       = 'powerbeans_backfill';
	const HOOK         = 'powerbeans_backfill';
	const START_ACTION = 'powerbeans_backfill_start';
	const STOP_ACTION  = 'powerbeans_backfill_stop';
	const BATCH        = 5;
	const INTERVAL     = MINUTE_IN_SECONDS;
	const MAX_POSTS    = 500;
	const SCAN_LIMIT   = 2000;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_post_' . self::START_ACTION, array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_' . self::STOP_ACTION, array( __CLASS__, 'handle_stop' ) );
	}

	/**
	 * The current or last run.
	 *
	 * @return array|null
	 */
	public static function state() {
		$state = get_option( self::OPTION );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Whether a run is in progress.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = self::state();
		return $state && 'running' === $state['status'];
	}

	/**
	 * Published posts that have no audio yet, newest first. Looks at the
	 * newest SCAN_LIMIT posts only, so huge archives stay fast.
	 *
	 * @return int[]
	 */
	public static function pending_posts() {
		$ids = get_posts(
			array(
				'post_type'        => Powerbeans_Sync::post_types(),
				'post_status'      => 'publish',
				'has_password'     => false,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'posts_per_page'   => self::SCAN_LIMIT,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		update_meta_cache( 'post', $ids );

		return array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					$last = Powerbeans_Sync::last( $id );
					// No text, or a retry already waiting: nothing to do here.
					return ! Powerbeans_Sync::has_audio( $id )
						&& ! ( $last && in_array( $last['result'], array( 'skipped', 'retrying' ), true ) );
				}
			)
		);
	}

	/**
	 * Starts sending the newest $count posts without audio.
	 *
	 * @param int $count Number of posts.
	 * @return int Posts queued.
	 */
	public static function start( $count ) {
		$queue = array_slice( self::pending_posts(), 0, max( 0, min( (int) $count, self::MAX_POSTS ) ) );
		if ( ! $queue ) {
			return 0;
		}
		update_option(
			self::OPTION,
			array(
				'status'  => 'running',
				'queue'   => $queue,
				'total'   => count( $queue ),
				'sent'    => 0,
				'reason'  => '',
				'started' => time(),
			),
			false
		);
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time(), self::HOOK );
		return count( $queue );
	}

	/**
	 * Stops a run; posts already sent keep their audio.
	 *
	 * @param string $reason cancelled, paused, revoked or disconnected.
	 */
	public static function stop( $reason ) {
		wp_clear_scheduled_hook( self::HOOK );
		$state = self::state();
		if ( ! $state || 'running' !== $state['status'] ) {
			return;
		}
		$state['status'] = 'stopped';
		$state['reason'] = $reason;
		$state['queue']  = array();
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Cron callback: sends the next batch, then schedules the next one.
	 */
	public static function run() {
		$state = self::state();
		if ( ! $state || 'running' !== $state['status'] ) {
			return;
		}
		if ( ! Powerbeans_Connection::is_connected() ) {
			self::stop( 'disconnected' );
			return;
		}

		$batch = array_splice( $state['queue'], 0, self::BATCH );
		foreach ( $batch as $post_id ) {
			$result = Powerbeans_Sync::send( $post_id, Powerbeans_Sync::needs_rebuild( $post_id ) );
			++$state['sent'];
			if ( 'paused' === $result || 'revoked' === $result ) {
				update_option( self::OPTION, $state, false );
				self::stop( $result );
				return;
			}
		}

		if ( $state['queue'] ) {
			update_option( self::OPTION, $state, false );
			wp_schedule_single_event( time() + self::INTERVAL, self::HOOK );
			return;
		}
		$state['status'] = 'done';
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Settings page form: start a run.
	 */
	public static function handle_start() {
		check_admin_referer( self::START_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'powerbeans-text-to-speech' ), 403 );
		}
		$count  = isset( $_POST['powerbeans_count'] ) ? absint( $_POST['powerbeans_count'] ) : 0;
		$queued = Powerbeans_Connection::is_connected() && ! self::is_running() ? self::start( $count ) : 0;
		wp_safe_redirect( Powerbeans_Settings::url( array( 'powerbeans_notice' => $queued ? 'backfill_started' : 'backfill_empty' ) ) );
		exit;
	}

	/**
	 * Settings page form: stop the run.
	 */
	public static function handle_stop() {
		check_admin_referer( self::STOP_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'powerbeans-text-to-speech' ), 403 );
		}
		self::stop( 'cancelled' );
		wp_safe_redirect( Powerbeans_Settings::url( array( 'powerbeans_notice' => 'backfill_stopped' ) ) );
		exit;
	}
}
