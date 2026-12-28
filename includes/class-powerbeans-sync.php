<?php
/**
 * Push on publish: send posts to the engine's /private/contents/sync.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Publishing (or updating) a post schedules a one-off cron event, so the
 * editor never waits on Powerbeans. The event sends the post's address,
 * title and plain text. The engine creates audio for new addresses and
 * otherwise only reports whether the audio is outdated; it never regenerates
 * on its own.
 *
 * The result of the last sync is kept in post meta for the posts list and
 * the editor box.
 */
class Powerbeans_Sync {

	const HOOK         = 'powerbeans_sync_post';
	const META         = '_powerbeans_sync';
	const ATTEMPTS     = '_powerbeans_sync_attempts';
	const MAX_ATTEMPTS = 4;
	// The languages the Powerbeans dashboard offers when a site is created.
	const LANGUAGES    = array( 'en', 'es', 'pt', 'fr', 'it', 'nl', 'de', 'da', 'fi', 'sv' );
	// Audios this site started, for the review request on the settings page.
	const AUDIO_COUNT  = 'powerbeans_audio_count';

	const AUTO_CREATE     = 'powerbeans_auto_create';
	const AUTO_REGENERATE = 'powerbeans_auto_regenerate';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Post types that get audio. Filter `powerbeans_post_types` to add more.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return (array) apply_filters( 'powerbeans_post_types', array( 'post' ) );
	}

	/**
	 * Whether publishing a post creates its audio. On by default; when off,
	 * audio is created from the editor box or the Older posts section.
	 *
	 * @return bool
	 */
	public static function auto_create() {
		return '0' !== get_option( self::AUTO_CREATE, '1' );
	}

	/**
	 * Whether saving a published post with changed text regenerates its
	 * audio. Off by default, since each regeneration uses tokens.
	 *
	 * @return bool
	 */
	public static function auto_regenerate() {
		return '1' === get_option( self::AUTO_REGENERATE, '0' );
	}

	/**
	 * Schedules a sync when a post is published or a published post is saved.
	 * Posts without audio are only sent when audio is created on publish;
	 * posts with audio are always checked, which is free and tells the editor
	 * box whether the audio is outdated.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! self::is_eligible( $post ) || ! Powerbeans_Connection::is_connected() ) {
			return;
		}
		if ( ! self::auto_create() && ! self::has_audio( $post->ID ) ) {
			return;
		}
		delete_post_meta( $post->ID, self::ATTEMPTS );
		self::schedule( $post->ID, 0 );
	}

	/**
	 * Schedules one sync for a post, unless one is already waiting.
	 *
	 * @param int $post_id Post ID.
	 * @param int $delay   Seconds from now.
	 */
	public static function schedule( $post_id, $delay ) {
		$args = array( (int) $post_id );
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK, $args );
		}
	}

	/**
	 * Whether a post should get audio. Audio is public: anyone with the post's
	 * address can play it. Sites that restrict some posts (memberships,
	 * paywalls) can keep them out with the powerbeans_is_eligible filter.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_eligible( $post ) {
		$eligible = $post instanceof WP_Post
			&& in_array( $post->post_type, self::post_types(), true )
			&& '' === $post->post_password
			&& ! wp_is_post_revision( $post )
			&& ! wp_is_post_autosave( $post );
		return $eligible && (bool) apply_filters( 'powerbeans_is_eligible', true, $post );
	}

	/**
	 * Whether Powerbeans has the post without audio, so creating its audio
	 * means regenerating it.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function needs_rebuild( $post_id ) {
		$last = self::last( $post_id );
		return $last && 'noaudio' === $last['result'];
	}

	/**
	 * Cron callback: sends one post, then regenerates its audio when the
	 * text changed and the site asked for that.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function run( $post_id ) {
		$result = self::send( $post_id );
		if ( ! self::auto_regenerate() || ! in_array( $result, array( 'unchanged', 'reactivated' ), true ) ) {
			return;
		}
		$last = self::last( $post_id );
		if ( ! empty( $last['outdated'] ) && null === self::send( $post_id, true ) ) {
			// The previous audio is still being made: check again later.
			self::schedule( $post_id, 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Sends one post now and records the result.
	 *
	 * Posts that never got audio, and regenerations, cost tokens. When the
	 * account clearly can't pay for them, the post is marked paused instead of
	 * sent: the engine would otherwise accept it and skip the audio quietly,
	 * and later syncs of that address would report it as unchanged.
	 *
	 * @param int  $post_id    Post ID.
	 * @param bool $regenerate Rebuild existing audio from the current text.
	 * @return string|null The recorded result, or null when nothing was sent
	 *                     (not eligible, not connected, or a regeneration the
	 *                     engine refused while the last one is still running).
	 */
	public static function send( $post_id, $regenerate = false ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! self::is_eligible( $post ) || ! Powerbeans_Connection::is_connected() ) {
			return null;
		}

		$payload = self::payload( $post );
		if ( '' === $payload['text']['content'] ) {
			return self::record( $post_id, 'skipped', __( 'The post has no text.', 'powerbeans-text-to-speech' ) );
		}

		$costs_tokens = $regenerate || ! self::has_audio( $post_id );
		if ( $costs_tokens && ! self::can_afford( $payload ) ) {
			return self::record( $post_id, 'paused', self::short_of_tokens_message() );
		}
		if ( $regenerate ) {
			$payload['regenerate'] = true;
		}

		$response = Powerbeans_Api::private_request( 'POST', '/private/contents/sync', $payload );
		$status   = $response['status'];
		$body     = is_array( $response['body'] ) ? $response['body'] : array();
		$message  = isset( $body['message'] ) && is_string( $body['message'] ) ? $body['message'] : '';

		if ( 200 === $status || 201 === $status ) {
			delete_post_meta( $post_id, self::ATTEMPTS );
			$action = isset( $body['action'] ) ? sanitize_key( $body['action'] ) : 'unchanged';
			if ( 'created' === $action || 'regenerated' === $action ) {
				/*
				 * The engine says what the audio uses. When that isn't what the
				 * cached status expected, the site's audio settings changed on
				 * the dashboard, so the status is read again soon.
				 */
				$expected = self::tokens_spent( $payload );
				$spent    = isset( $body['tokens'] ) && is_numeric( $body['tokens'] ) ? max( 0, (int) $body['tokens'] ) : $expected;
				Powerbeans_Account::spend( $spent, $spent !== $expected );
				update_option( self::AUDIO_COUNT, (int) get_option( self::AUDIO_COUNT, 0 ) + 1, false );
			}
			if ( ! empty( $body['missingAudio'] ) ) {
				return self::record( $post_id, 'noaudio', __( 'Powerbeans has this post but no audio for it. Create audio to make it.', 'powerbeans-text-to-speech' ), ! empty( $body['outdated'] ) );
			}
			return self::record( $post_id, $action, '', ! empty( $body['outdated'] ) );
		}

		if ( 402 === $status ) {
			// Out of tokens or no active plan: the settings page explains.
			Powerbeans_Account::forget();
			return self::record( $post_id, 'paused', __( 'New audio is paused. Choose a plan on the Powerbeans dashboard.', 'powerbeans-text-to-speech' ) );
		}
		if ( 401 === $status || 403 === $status ) {
			Powerbeans_Account::forget();
			return self::record( $post_id, 'revoked', __( 'This site is no longer connected to Powerbeans.', 'powerbeans-text-to-speech' ) );
		}
		if ( 409 === $status && $regenerate ) {
			// The previous audio is still being made; keep its result.
			return null;
		}

		if ( 0 === $status || 429 === $status || $status >= 500 ) {
			$attempts = (int) get_post_meta( $post_id, self::ATTEMPTS, true ) + 1;
			if ( $attempts < self::MAX_ATTEMPTS ) {
				update_post_meta( $post_id, self::ATTEMPTS, $attempts );
				// 2, 4 and 8 minutes.
				self::schedule( $post_id, MINUTE_IN_SECONDS * ( 2 ** $attempts ) );
				return self::record( $post_id, 'retrying', $message );
			}
			delete_post_meta( $post_id, self::ATTEMPTS );
		}
		/* translators: %d: HTTP status code. */
		return self::record( $post_id, 'failed', $message ? $message : sprintf( __( 'Powerbeans returned an error (%d).', 'powerbeans-text-to-speech' ), $status ) );
	}

	/**
	 * Whether the last sync left the post with audio on Powerbeans.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_audio( $post_id ) {
		// Not 'noaudio': Powerbeans has that post, but its audio was never made.
		$last = self::last( $post_id );
		return $last && in_array( $last['result'], array( 'created', 'regenerated', 'reactivated', 'unchanged' ), true );
	}

	/**
	 * Whether the account has the tokens to make audio for a payload. Unknown
	 * balances (no cap, or the API unreachable) are left to the engine.
	 *
	 * @param array $payload Sync request body.
	 * @return bool
	 */
	private static function can_afford( array $payload ) {
		$status = Powerbeans_Account::status();
		if ( ! $status ) {
			return true;
		}
		if ( 'paused' === $status['state'] ) {
			return false;
		}
		if ( null === $status['tokensLeft'] ) {
			return true;
		}
		$needed = 'characters' === $status['unit'] ? self::characters( $payload ) : Powerbeans_Account::article_tokens( $status );
		return $status['tokensLeft'] >= $needed;
	}

	/**
	 * Why a post was held back for tokens, with the numbers when the balance
	 * is counted in tokens.
	 *
	 * @return string
	 */
	private static function short_of_tokens_message() {
		$status = Powerbeans_Account::status();
		if ( null === Powerbeans_Account::articles_left( $status ) ) {
			return __( 'Not enough tokens left for new audio. Choose a plan on the Powerbeans dashboard.', 'powerbeans-text-to-speech' );
		}
		$needed = Powerbeans_Account::article_tokens( $status );
		$text   = sprintf(
			/* translators: 1: tokens an audio uses, 2: tokens left. */
			__( 'Not enough tokens. This audio uses %1$s, you have %2$s left.', 'powerbeans-text-to-speech' ),
			number_format_i18n( $needed ),
			number_format_i18n( $status['tokensLeft'] )
		);
		return $text . ' ' . __( 'Choose a plan on the Powerbeans dashboard, or ask your site admin.', 'powerbeans-text-to-speech' );
	}

	/**
	 * Tokens a new audio takes from the balance, so a run of syncs can't
	 * outspend it before the cached status refreshes.
	 *
	 * @param array $payload Sync request body.
	 * @return int
	 */
	private static function tokens_spent( array $payload ) {
		$status = Powerbeans_Account::status();
		return $status && 'characters' === $status['unit'] ? self::characters( $payload ) : Powerbeans_Account::article_tokens( $status );
	}

	/**
	 * Characters of text Powerbeans reads for a payload.
	 *
	 * @param array $payload Sync request body.
	 * @return int
	 */
	private static function characters( array $payload ) {
		return mb_strlen( $payload['text']['title'] ) + mb_strlen( $payload['text']['content'] );
	}

	/**
	 * The sync request body for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function payload( $post ) {
		$payload = array(
			'url'              => get_permalink( $post ),
			'originalLanguage' => self::language(),
			'text'             => array(
				'title'   => self::plain_text( get_the_title( $post ) ),
				'content' => self::plain_text( self::content_html( $post ) ),
			),
		);
		$image = get_the_post_thumbnail_url( $post, 'large' );
		if ( $image ) {
			$payload['imageUrl'] = $image;
		}
		$category = self::category( $post );
		if ( '' !== $category ) {
			$payload['category'] = $category;
		}
		return apply_filters( 'powerbeans_sync_payload', $payload, $post );
	}

	/*
	 * Page builders that keep the article inside their own shortcodes, e.g.
	 * [vc_row][vc_column][vc_column_text]Text[/vc_column_text]...: WPBakery
	 * (vc_), Divi 4 (et_pb_), Avada (fusion_), tagDiv (tdc_, td_), Enfold (av_)
	 * and Cornerstone (cs_).
	 */
	const BUILDER_PREFIXES = 'vc_|et_pb_|fusion_|tdc_|td_|av_|cs_';

	// Builder modules that hold code, not text. Dropped with what they enclose.
	const BUILDER_CODE = 'vc_raw_html|vc_raw_js|et_pb_code|et_pb_fullwidth_code|fusion_code|av_codeblock';

	/**
	 * The post's content as HTML, before it is reduced to plain text.
	 *
	 * Blocks are rendered and other shortcodes are removed with what they
	 * enclose (galleries, forms, embeds). Page builders get their own handling,
	 * because the sync runs in wp-admin and WP-Cron, where they do not render
	 * the post as they do on the site:
	 *
	 * - Elementor keeps the layout in post meta, so it is asked to render it.
	 * - Shortcode builders wrap all the text in shortcodes, so only their tags
	 *   are removed and the text between them stays.
	 *
	 * Use the powerbeans_content_html filter for a builder that is not covered.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function content_html( $post ) {
		$html = self::elementor_html( $post );
		if ( '' === $html ) {
			$html = do_blocks( strip_shortcodes( self::unwrap_builder_shortcodes( $post->post_content ) ) );
		}
		return (string) apply_filters( 'powerbeans_content_html', $html, $post );
	}

	/**
	 * Removes page-builder shortcode tags and keeps the text between them.
	 * Works on the text alone, so it does not matter whether the builder has
	 * registered its shortcodes in this request (strip_shortcodes would delete
	 * the whole article if it had, and leave the raw tags in if it had not).
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function unwrap_builder_shortcodes( $content ) {
		if ( false === strpos( $content, '[' ) || ! preg_match( '/\[(?:' . self::BUILDER_PREFIXES . ')/', $content ) ) {
			return $content;
		}
		$content = preg_replace( '/\[(' . self::BUILDER_CODE . ')\b[^\]]*\].*?\[\/\1\]/s', '', $content );
		// Headings that WPBakery keeps in an attribute instead of between tags.
		$content = preg_replace_callback(
			'/\[vc_custom_heading\b[^\]]*?\btext="([^"]*)"[^\]]*\]/',
			static function ( $match ) {
				return "\n<p>" . $match[1] . "</p>\n";
			},
			$content
		);
		// A line break for each tag, so neighbouring modules do not run together.
		return preg_replace( '/\[\/?(?:' . self::BUILDER_PREFIXES . ')[a-z0-9_]*\b[^\]]*\]/i', "\n", $content );
	}

	/**
	 * The post as Elementor renders it, or an empty string when the post was
	 * not built with Elementor (or Elementor cannot render it here).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function elementor_html( $post ) {
		if ( 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}
		try {
			$elementor = \Elementor\Plugin::$instance;
			if ( ! $elementor || empty( $elementor->frontend ) ) {
				return '';
			}
			return (string) $elementor->frontend->get_builder_content_for_display( $post->ID );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * The slug of the post's main category, which Powerbeans uses to suggest
	 * articles from the same section. The primary category chosen in Yoast
	 * SEO or Rank Math when there is one, otherwise the first category. The
	 * site's default category ("Uncategorized") says nothing, so it is left out.
	 *
	 * @param WP_Post $post Post.
	 * @return string Empty when the post has no category to send.
	 */
	public static function category( $post ) {
		if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			return '';
		}
		$terms = get_the_category( $post->ID );
		if ( ! $terms ) {
			return '';
		}
		$default = (int) get_option( 'default_category' );
		$primary = 0;
		foreach ( array( '_yoast_wpseo_primary_category', 'rank_math_primary_category' ) as $meta_key ) {
			$primary = (int) get_post_meta( $post->ID, $meta_key, true );
			if ( $primary ) {
				break;
			}
		}

		$chosen = null;
		foreach ( $terms as $term ) {
			if ( (int) $term->term_id === $default ) {
				continue;
			}
			if ( (int) $term->term_id === $primary ) {
				$chosen = $term;
				break;
			}
			if ( null === $chosen ) {
				$chosen = $term;
			}
		}
		// Slugs of non-Latin names are stored percent-encoded.
		return $chosen ? mb_substr( urldecode( $chosen->slug ), 0, 100 ) : '';
	}

	/**
	 * HTML to plain text, one line per paragraph, heading or list item.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain_text( $html ) {
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|h[1-6]|li|blockquote|div|figcaption|tr|pre)>#i', "$0\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		$text = preg_replace( '/[ \t]+/', ' ', $text );
		$text = preg_replace( '/ *\n[\s]*/', "\n", $text );
		return trim( $text );
	}

	/**
	 * The site's audio language: the one set on Powerbeans, else the
	 * WordPress language when Powerbeans supports it, else English.
	 *
	 * @return string
	 */
	public static function language() {
		$status = Powerbeans_Account::status();
		if ( $status && ! empty( $status['language'] ) ) {
			return $status['language'];
		}
		$locale = strtolower( substr( get_locale(), 0, 2 ) );
		return in_array( $locale, self::LANGUAGES, true ) ? $locale : 'en';
	}

	/**
	 * The last sync result for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{result:string,message:string,outdated:bool,at:int}|null
	 */
	public static function last( $post_id ) {
		$meta = get_post_meta( $post_id, self::META, true );
		return is_array( $meta ) ? $meta : null;
	}

	/**
	 * Saves the sync result.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $result   created, regenerated, reactivated, unchanged, paused, revoked, retrying, failed or skipped.
	 * @param string $message  Error text, if any.
	 * @param bool   $outdated Whether the audio was made from older text.
	 * @return string The result.
	 */
	private static function record( $post_id, $result, $message = '', $outdated = false ) {
		update_post_meta(
			$post_id,
			self::META,
			array(
				'result'   => $result,
				'message'  => $message,
				'outdated' => $outdated,
				'at'       => time(),
			)
		);
		return $result;
	}

	/**
	 * A short label for a sync result, for the posts list and the editor.
	 * Audio made from older text is still "Audio": the editor box and the
	 * posts list say so next to it.
	 *
	 * @param array $last Powerbeans_Sync::last().
	 * @return string
	 */
	public static function label( array $last ) {
		$labels = array(
			'created'     => __( 'Creating audio', 'powerbeans-text-to-speech' ),
			'regenerated' => __( 'Regenerating', 'powerbeans-text-to-speech' ),
			'reactivated' => __( 'Audio', 'powerbeans-text-to-speech' ),
			'unchanged'   => __( 'Audio', 'powerbeans-text-to-speech' ),
			'paused'      => __( 'Paused', 'powerbeans-text-to-speech' ),
			'revoked'     => __( 'Not connected', 'powerbeans-text-to-speech' ),
			'retrying'    => __( 'Retrying', 'powerbeans-text-to-speech' ),
			'failed'      => __( 'Failed', 'powerbeans-text-to-speech' ),
			'skipped'     => __( 'No text', 'powerbeans-text-to-speech' ),
			'noaudio'     => __( 'No audio', 'powerbeans-text-to-speech' ),
		);
		return isset( $labels[ $last['result'] ] ) ? $labels[ $last['result'] ] : $last['result'];
	}
}
