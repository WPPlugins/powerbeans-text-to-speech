<?php
/**
 * Audio box in the post editor.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * A side box on each synced post type showing the post's audio status, with
 * "Create audio" for a post that has none and "Regenerate audio" when the
 * text changed since the audio was made. The buttons are links to
 * admin-post.php that send the post right away and come back to the editor.
 * A meta box works in both the block and the classic editor without a build
 * step.
 */
class Powerbeans_Editor {

	const SEND_ACTION       = 'powerbeans_send';
	const REGENERATE_ACTION = 'powerbeans_regenerate';
	const NOTICE            = 'powerbeans_editor_notice_';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'admin_post_' . self::SEND_ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::REGENERATE_ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Adds the box to synced post types while connected.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 */
	public static function add_box( $post_type, $post ) {
		if ( ! Powerbeans_Connection::is_connected() || ! in_array( $post_type, Powerbeans_Sync::post_types(), true ) ) {
			return;
		}
		add_meta_box( 'powerbeans', __( 'Powerbeans audio', 'powerbeans-text-to-speech' ), array( __CLASS__, 'render' ), $post_type, 'side' );
	}

	/**
	 * Prints the box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render( $post ) {
		$notice = get_transient( self::NOTICE . get_current_user_id() );
		if ( $notice ) {
			delete_transient( self::NOTICE . get_current_user_id() );
			echo '<p><strong>' . esc_html( $notice ) . '</strong></p>';
		}

		if ( '' !== $post->post_password ) {
			echo '<p>' . esc_html__( 'Password-protected posts get no audio.', 'powerbeans-text-to-speech' ) . '</p>';
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			echo '<p>' . esc_html( self::before_publish_text() ) . '</p>';
			self::player_hint();
			return;
		}

		$last = Powerbeans_Sync::last( $post->ID );
		if ( $last ) {
			printf(
				'<p>%s<br><span class="description">%s</span></p>',
				esc_html( Powerbeans_Sync::label( $last ) ),
				/* translators: %s: time since, e.g. "5 mins". */
				esc_html( sprintf( __( 'Checked %s ago', 'powerbeans-text-to-speech' ), human_time_diff( $last['at'] ) ) )
			);
			if ( '' !== $last['message'] ) {
				echo '<p class="description">' . esc_html( $last['message'] ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Not sent to Powerbeans yet.', 'powerbeans-text-to-speech' ) . '</p>';
		}

		if ( current_user_can( 'edit_post', $post->ID ) ) {
			if ( ! Powerbeans_Sync::has_audio( $post->ID ) ) {
				self::button( self::SEND_ACTION, $post->ID, __( 'Create audio', 'powerbeans-text-to-speech' ), 'button-primary' );
			} elseif ( ! empty( $last['outdated'] ) ) {
				echo '<p class="description">' . esc_html( self::outdated_text() ) . '</p>';
				self::button( self::REGENERATE_ACTION, $post->ID, __( 'Regenerate audio', 'powerbeans-text-to-speech' ), 'button' );
			}
		}
		self::player_hint();
	}

	/**
	 * Says the audio is older than the text, and what regenerating costs
	 * when the account pays in tokens.
	 *
	 * @return string
	 */
	private static function outdated_text() {
		$tokens = Powerbeans_Account::billed_article_tokens( Powerbeans_Account::status() );
		if ( ! $tokens ) {
			return __( 'The text changed after the audio was made. Regenerate it to match.', 'powerbeans-text-to-speech' );
		}
		/* translators: %s: number of tokens. */
		return sprintf( _n( 'The text changed after the audio was made. Regenerate it to match (uses %s token).', 'The text changed after the audio was made. Regenerate it to match (uses %s tokens).', $tokens, 'powerbeans-text-to-speech' ), number_format_i18n( $tokens ) );
	}

	/**
	 * What publishing will do for a post that is not published yet: create
	 * the audio, leave it to the Create audio button, or hold it for tokens.
	 *
	 * @return string
	 */
	private static function before_publish_text() {
		if ( ! Powerbeans_Sync::auto_create() ) {
			return __( 'This site doesn\'t create audio automatically. After you publish, click Create audio.', 'powerbeans-text-to-speech' );
		}
		$status = Powerbeans_Account::status();
		if ( $status && ( 'paused' === $status['state'] || 0 === Powerbeans_Account::articles_left( $status ) ) ) {
			return __( 'There aren\'t enough tokens to create this audio. Choose a plan on the Powerbeans dashboard, or ask your site admin and then click Create audio after you publish.', 'powerbeans-text-to-speech' );
		}
		return __( 'Audio is created when you publish, usually in less than a minute.', 'powerbeans-text-to-speech' );
	}

	/**
	 * When the player is not placed automatically, says how to add it.
	 */
	private static function player_hint() {
		if ( Powerbeans_Player::auto_enabled() ) {
			return;
		}
		printf(
			'<p class="description">%s</p>',
			sprintf(
				/* translators: %s: shortcode. */
				esc_html__( 'The player is not placed automatically. Add the Powerbeans player block, or %s, where the player should appear.', 'powerbeans-text-to-speech' ),
				'<code>[' . esc_html( Powerbeans_Player::SHORTCODE ) . ']</code>'
			)
		);
	}

	/**
	 * Prints one action link styled as a button.
	 *
	 * @param string $action  admin-post action.
	 * @param int    $post_id Post ID.
	 * @param string $label   Button text.
	 * @param string $class   Button class.
	 */
	private static function button( $action, $post_id, $label, $class ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => $action,
					'post_id' => $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			$action . '_' . $post_id
		);
		printf( '<p><a class="%s" href="%s">%s</a></p>', esc_attr( $class ), esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * Sends or regenerates the post, then returns to the editor.
	 */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked below with the post id in the action.
		$action  = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		// phpcs:enable
		check_admin_referer( $action . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'powerbeans-text-to-speech' ), 403 );
		}

		$regenerate = self::REGENERATE_ACTION === $action || Powerbeans_Sync::needs_rebuild( $post_id );
		$result     = Powerbeans_Sync::send( $post_id, $regenerate );
		if ( null === $result && $regenerate ) {
			$notice = __( 'The last audio for this post is still being made. Try again in a few minutes.', 'powerbeans-text-to-speech' );
		} elseif ( Powerbeans_Sync::has_audio( $post_id ) ) {
			$notice = __( 'Sent. The audio will be ready in less than a minute.', 'powerbeans-text-to-speech' );
		} else {
			$notice = __( 'Not sent. See the status below.', 'powerbeans-text-to-speech' );
		}
		set_transient( self::NOTICE . get_current_user_id(), $notice, MINUTE_IN_SECONDS );

		wp_safe_redirect( get_edit_post_link( $post_id, 'url' ) );
		exit;
	}
}
