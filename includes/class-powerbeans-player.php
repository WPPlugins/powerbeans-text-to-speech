<?php
/**
 * The audio player on posts.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Powerbeans widget above the post content. The widget finds the
 * audio for the page's address with the site's public key and stays hidden
 * when there is none, so it is safe on posts that were never synced.
 *
 * It can also be placed by hand with the "Powerbeans player" block or the
 * [powerbeans_player] shortcode. A post or a block-theme template that does
 * so is left alone by the automatic placement, and the widget is printed
 * only once per page either way.
 */
class Powerbeans_Player {

	const OPTION    = 'powerbeans_player';
	const SHORTCODE = 'powerbeans_player';
	const HANDLE    = 'powerbeans-widget';
	const BLOCK     = 'powerbeans/player';

	/**
	 * Whether the widget was already printed on this page.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Registers the "Powerbeans player" block. Its editor script is plain
	 * JavaScript, so there is no build step.
	 */
	public static function register_block() {
		$dir = dirname( POWERBEANS_FILE ) . '/blocks/player';
		wp_register_script(
			'powerbeans-player-block',
			plugins_url( 'blocks/player/editor.js', POWERBEANS_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			POWERBEANS_VERSION,
			true
		);
		wp_set_script_translations( 'powerbeans-player-block', 'powerbeans-text-to-speech' );
		register_block_type( $dir, array( 'render_callback' => array( __CLASS__, 'shortcode' ) ) );
	}

	/**
	 * Whether the post, or the block theme's template for it, already places
	 * the player with the block or the shortcode.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function placed_by_hand( $post ) {
		global $_wp_current_template_content;
		return has_block( self::BLOCK, $post )
			|| has_shortcode( $post->post_content, self::SHORTCODE )
			|| ( is_string( $_wp_current_template_content ) && has_block( self::BLOCK, $_wp_current_template_content ) );
	}

	/**
	 * Whether the player is added to posts automatically. On by default.
	 *
	 * @return bool
	 */
	public static function auto_enabled() {
		return '0' !== get_option( self::OPTION, '1' );
	}

	/**
	 * Prepends the widget to the main post's content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if (
			! self::auto_enabled()
			|| ! is_singular( Powerbeans_Sync::post_types() )
			|| ! in_the_loop()
			|| ! is_main_query()
			|| post_password_required()
			|| ! get_post()
			|| self::placed_by_hand( get_post() )
		) {
			return $content;
		}
		return self::markup() . $content;
	}

	/**
	 * The [powerbeans_player] shortcode and the Powerbeans player block. Empty
	 * outside a single post's page, e.g. in lists, feeds and the editor.
	 *
	 * @return string
	 */
	public static function shortcode() {
		return is_singular() ? self::markup() : '';
	}

	/**
	 * The widget container, once per page, and its loader script.
	 *
	 * @return string
	 */
	private static function markup() {
		$connection = Powerbeans_Connection::get();
		if ( ! $connection || self::$printed ) {
			return '';
		}
		self::$printed = true;

		wp_enqueue_script(
			self::HANDLE,
			$connection['cdnBase'] . '/powerbeans-widget-latest.js',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the CDN file is versioned by its own release.
			array( 'in_footer' => true )
		);
		return '<div id="powerbeans-widget" apikey="' . esc_attr( $connection['publicKey'] ) . '"></div>' . self::editor_note();
	}

	/**
	 * A note under the hidden player for people who can edit the post, saying
	 * why it has no audio. Visitors never see it.
	 *
	 * @return string
	 */
	private static function editor_note() {
		$post = get_post();
		if ( ! $post || ! is_singular() || ! current_user_can( 'edit_post', $post->ID ) || Powerbeans_Sync::has_audio( $post->ID ) ) {
			return '';
		}
		$last = Powerbeans_Sync::last( $post->ID );
		if ( ! $last ) {
			$reason = __( 'It was not sent to Powerbeans yet.', 'powerbeans-text-to-speech' );
		} elseif ( '' !== $last['message'] ) {
			$reason = $last['message'];
		} else {
			$reason = Powerbeans_Sync::label( $last ) . '.';
		}
		return '<p class="powerbeans-editor-note" style="font-size:13px;padding:8px 12px;border-left:4px solid #dba617;background:#fcf9e8;color:#1d2327;">'
			. esc_html(
				sprintf(
					/* translators: %s: why the post has no audio. */
					__( 'Only editors see this note. Readers don\'t see a player here because this post has no audio yet. %s', 'powerbeans-text-to-speech' ),
					$reason
				)
			)
			. '</p>';
	}
}
