<?php
/**
 * Settings → Powerbeans.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * The settings page: connect, account status, older posts, settings, disconnect.
 */
class Powerbeans_Settings {

	const SLUG          = 'powerbeans';
	const SUPPORT_EMAIL = 'support@powerbeans.ai';
	const HELP_URL      = 'https://help.powerbeans.ai';

	// The review request: shown once the site has made this many audios.
	const REVIEW_URL            = 'https://wordpress.org/support/plugin/powerbeans/reviews/#new-post';
	const REVIEW_AFTER          = 10;
	const REVIEW_DISMISSED      = 'powerbeans_review_dismissed';
	const DISMISS_REVIEW_ACTION = 'powerbeans_dismiss_review';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( POWERBEANS_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_' . self::DISMISS_REVIEW_ACTION, array( __CLASS__, 'dismiss_review' ) );
	}

	/**
	 * URL of the settings page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::SLUG ) );
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function add_page() {
		$hook = add_options_page(
			__( 'Powerbeans', 'powerbeans-text-to-speech' ),
			__( 'Powerbeans', 'powerbeans-text-to-speech' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( 'load-' . $hook, array( 'Powerbeans_Connect', 'maybe_handle_return' ) );
	}

	/**
	 * Registers the options saved through options.php.
	 */
	public static function register_settings() {
		$options = array(
			Powerbeans_Player::OPTION        => '1',
			Powerbeans_Sync::AUTO_CREATE     => '1',
			Powerbeans_Sync::AUTO_REGENERATE => '0',
		);
		foreach ( $options as $option => $default ) {
			register_setting(
				self::SLUG,
				$option,
				array(
					'type'              => 'string',
					'default'           => $default,
					'sanitize_callback' => static function ( $value ) {
						return $value ? '1' : '0';
					},
				)
			);
		}
	}

	/**
	 * Adds "Settings" next to Deactivate on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'powerbeans-text-to-speech' ) . '</a>' );
		return $links;
	}

	/**
	 * Messages shown after a redirect, by id.
	 *
	 * @return array<string,array{0:string,1:string}> Notice type and text.
	 */
	private static function notices() {
		return array(
			'connected'        => array( 'success', __( 'Connected to Powerbeans. Publish a post and its audio appears above the text in less than a minute.', 'powerbeans-text-to-speech' ) ),
			'disconnected'     => array( 'success', __( 'This site is disconnected. Your Powerbeans account still lists it. To remove it there too, go to Settings on the Powerbeans dashboard.', 'powerbeans-text-to-speech' ) ),
			'cancelled'        => array( 'warning', __( 'Not connected. You cancelled on the Powerbeans page. Click Connect to try again.', 'powerbeans-text-to-speech' ) ),
			'expired'          => array( 'error', __( 'This connection link expired or was already used. Click Connect to try again.', 'powerbeans-text-to-speech' ) ),
			'failed'           => array(
				'error',
				/* translators: %s: support email address. */
				sprintf( __( 'We couldn\'t finish connecting to Powerbeans. Try again in a minute. If it keeps happening, write to %s.', 'powerbeans-text-to-speech' ), self::SUPPORT_EMAIL ),
			),
			'backfill_started' => array( 'success', __( 'Sending older posts to Powerbeans. You can leave this page; it continues in the background.', 'powerbeans-text-to-speech' ) ),
			'backfill_empty'   => array( 'warning', __( 'There were no posts to send.', 'powerbeans-text-to-speech' ) ),
			'backfill_stopped' => array( 'success', __( 'Stopped sending older posts. Posts already sent keep their audio.', 'powerbeans-text-to-speech' ) ),
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notices = self::notices();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['powerbeans_notice'] ) ? sanitize_key( $_GET['powerbeans_notice'] ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Powerbeans', 'powerbeans-text-to-speech' ); ?></h1>

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
			<?php endif; ?>

			<?php
			if ( Powerbeans_Connection::is_connected() ) {
				self::render_connected();
			} else {
				self::render_disconnected();
			}
			?>

			<h2><?php esc_html_e( 'Help', 'powerbeans-text-to-speech' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: support email address, as a link. 2: opening link tag. 3: closing link tag. */
					esc_html__( 'Found a problem or have a question? Write to %1$s, or see our %2$shelp center%3$s.', 'powerbeans-text-to-speech' ),
					'<a href="' . esc_url( 'mailto:' . self::SUPPORT_EMAIL . '?subject=' . rawurlencode( 'Powerbeans for WordPress ' . POWERBEANS_VERSION ) ) . '">' . esc_html( self::SUPPORT_EMAIL ) . '</a>',
					'<a href="' . esc_url( self::HELP_URL ) . '" target="_blank" rel="noopener">',
					'</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Not connected: explain and offer the Connect button.
	 */
	private static function render_disconnected() {
		?>
		<h2><?php esc_html_e( 'Add audio to your posts', 'powerbeans-text-to-speech' ); ?></h2>
		<p><?php esc_html_e( 'The Powerbeans Player reads your articles aloud in a natural voice. Once this site is connected, every post you publish gets audio and a player above the text.', 'powerbeans-text-to-speech' ); ?></p>
		<p><?php esc_html_e( 'New accounts get 10 free tokens to try it on your own posts. No credit card needed.', 'powerbeans-text-to-speech' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Powerbeans_Connect::CONNECT_ACTION ); ?>">
			<?php wp_nonce_field( Powerbeans_Connect::CONNECT_ACTION ); ?>
			<?php submit_button( __( 'Connect to Powerbeans', 'powerbeans-text-to-speech' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Connected: account status and Disconnect.
	 */
	private static function render_connected() {
		$status    = Powerbeans_Account::fresh_status();
		$dashboard = untrailingslashit( POWERBEANS_DASHBOARD_URL );
		$plan_link = '<a href="' . esc_url( $dashboard . '/subscription' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Choose a plan', 'powerbeans-text-to-speech' ) . '</a>';

		// The checkboxes say what each audio costs when the account pays in tokens.
		$per_post         = Powerbeans_Account::billed_article_tokens( $status );
		$create_label     = __( 'Create audio when a post is published', 'powerbeans-text-to-speech' );
		$regenerate_label = __( 'Regenerate audio when the text of a published post changes', 'powerbeans-text-to-speech' );
		$regenerate_help  = __( 'Each regeneration uses tokens, like new audio. When this is off, the post editor offers a Regenerate audio button after edits.', 'powerbeans-text-to-speech' );
		if ( $per_post ) {
			/* translators: %s: number of tokens. */
			$create_label = sprintf( _n( 'Create audio when a post is published. Each post uses %s token.', 'Create audio when a post is published. Each post uses %s tokens.', $per_post, 'powerbeans-text-to-speech' ), number_format_i18n( $per_post ) );
			/* translators: %s: number of tokens. */
			$regenerate_label = sprintf( _n( 'Regenerate audio when the text of a published post changes. Each update uses %s token.', 'Regenerate audio when the text of a published post changes. Each update uses %s tokens.', $per_post, 'powerbeans-text-to-speech' ), number_format_i18n( $per_post ) );
			$regenerate_help  = __( 'When this is off, the post editor offers a Regenerate audio button after edits.', 'powerbeans-text-to-speech' );
		}
		?>
		<h2><?php esc_html_e( 'Account', 'powerbeans-text-to-speech' ); ?></h2>
		<?php if ( 'revoked' === $status['state'] ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'This site was disconnected from your Powerbeans account. Disconnect here and connect again.', 'powerbeans-text-to-speech' ); ?></p></div>
		<?php elseif ( 'error' === $status['state'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'We could not reach Powerbeans to check your account. This page will try again in a minute.', 'powerbeans-text-to-speech' ); ?></p></div>
		<?php else : ?>
			<table class="form-table" role="presentation">
				<?php if ( $status['publisher'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Account', 'powerbeans-text-to-speech' ); ?></th><td><?php echo esc_html( $status['publisher'] ); ?></td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'Status', 'powerbeans-text-to-speech' ); ?></th><td><?php echo wp_kses_post( self::status_text( $status, $plan_link, $dashboard ) ); ?></td></tr>
				<?php if ( $status['audio'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Audio per article', 'powerbeans-text-to-speech' ); ?></th><td><?php echo esc_html( self::audio_text( $status ) ); ?></td></tr>
				<?php endif; ?>
			</table>
		<?php endif; ?>

		<?php self::render_review_request(); ?>

		<p>
			<a class="button" href="<?php echo esc_url( $dashboard ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the Powerbeans dashboard', 'powerbeans-text-to-speech' ); ?></a>
		</p>

		<?php self::render_backfill( $status, $plan_link ); ?>

		<h2><?php esc_html_e( 'Settings', 'powerbeans-text-to-speech' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
			<?php settings_fields( self::SLUG ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'New posts', 'powerbeans-text-to-speech' ); ?></th>
					<td>
						<?php self::checkbox( Powerbeans_Sync::AUTO_CREATE, Powerbeans_Sync::auto_create(), $create_label ); ?>
						<p class="description"><?php esc_html_e( 'Turn this off to choose which posts get audio, with the Create audio button in the post editor.', 'powerbeans-text-to-speech' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Edited posts', 'powerbeans-text-to-speech' ); ?></th>
					<td>
						<?php self::checkbox( Powerbeans_Sync::AUTO_REGENERATE, Powerbeans_Sync::auto_regenerate(), $regenerate_label ); ?>
						<p class="description"><?php echo esc_html( $regenerate_help ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Player', 'powerbeans-text-to-speech' ); ?></th>
					<td>
						<?php self::checkbox( Powerbeans_Player::OPTION, Powerbeans_Player::auto_enabled(), __( 'Automatically place the player above the text of each post', 'powerbeans-text-to-speech' ) ); ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: shortcode. */
								esc_html__( 'To choose the spot yourself, add the Powerbeans player block or the %s shortcode to a post or to your single post template. The player then shows only there.', 'powerbeans-text-to-speech' ),
								'<code>[' . esc_html( Powerbeans_Player::SHORTCODE ) . ']</code>'
							);
							echo '<br>' . esc_html__( 'Regardless of placement, the player is not shown on posts without audio.', 'powerbeans-text-to-speech' );
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save', 'powerbeans-text-to-speech' ), 'secondary' ); ?>
		</form>

		<h2><?php esc_html_e( 'Disconnect', 'powerbeans-text-to-speech' ); ?></h2>
		<p><?php esc_html_e( 'Stops sending new articles to Powerbeans from this site.', 'powerbeans-text-to-speech' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Powerbeans_Connect::DISCONNECT_ACTION ); ?>">
			<?php wp_nonce_field( Powerbeans_Connect::DISCONNECT_ACTION ); ?>
			<?php submit_button( __( 'Disconnect', 'powerbeans-text-to-speech' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Asks for a review on WordPress.org once the site has made a few
	 * audios. Only here, on the plugin's own page, and each administrator
	 * can dismiss it for good.
	 */
	private static function render_review_request() {
		if ( (int) get_option( Powerbeans_Sync::AUDIO_COUNT, 0 ) < self::REVIEW_AFTER || get_user_meta( get_current_user_id(), self::REVIEW_DISMISSED, true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( add_query_arg( 'action', self::DISMISS_REVIEW_ACTION, admin_url( 'admin-post.php' ) ), self::DISMISS_REVIEW_ACTION );
		?>
		<div class="notice notice-info inline">
			<p>
				<?php esc_html_e( 'Is Powerbeans working well for you? A review on WordPress.org helps other publishers find it.', 'powerbeans-text-to-speech' ); ?>
				<a href="<?php echo esc_url( self::REVIEW_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Leave a review', 'powerbeans-text-to-speech' ); ?></a>
				&nbsp;·&nbsp;
				<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Don\'t show this again', 'powerbeans-text-to-speech' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Hides the review request for the current user.
	 */
	public static function dismiss_review() {
		check_admin_referer( self::DISMISS_REVIEW_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'powerbeans-text-to-speech' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::REVIEW_DISMISSED, 1 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * A checkbox for a '1'/'0' option. The hidden field sends '0' when it is
	 * unticked.
	 *
	 * @param string $option  Option name.
	 * @param bool   $checked Current value.
	 * @param string $label   Label text.
	 */
	private static function checkbox( $option, $checked, $label ) {
		?>
		<input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $option ); ?>" value="1" <?php checked( $checked ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	/**
	 * Older posts: progress of a run, or the form to start one.
	 *
	 * @param array  $status    Powerbeans_Account::status().
	 * @param string $plan_link "Choose a plan" link HTML.
	 */
	private static function render_backfill( array $status, $plan_link ) {
		$state = Powerbeans_Backfill::state();
		?>
		<h2><?php esc_html_e( 'Older posts', 'powerbeans-text-to-speech' ); ?></h2>
		<?php
		if ( $state && 'running' === $state['status'] ) {
			?>
			<p>
				<?php
				/* translators: 1: posts sent, 2: posts in the run. */
				echo esc_html( sprintf( __( 'Sending older posts: %1$s of %2$s sent. A few posts go each minute; you can leave this page.', 'powerbeans-text-to-speech' ), number_format_i18n( $state['sent'] ), number_format_i18n( $state['total'] ) ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( Powerbeans_Backfill::STOP_ACTION ); ?>">
				<?php wp_nonce_field( Powerbeans_Backfill::STOP_ACTION ); ?>
				<?php submit_button( __( 'Stop', 'powerbeans-text-to-speech' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php
			return;
		}

		if ( $state ) {
			$reasons = array(
				'paused'       => __( 'Stopped: not enough tokens left.', 'powerbeans-text-to-speech' ),
				'revoked'      => __( 'Stopped: this site is no longer connected to Powerbeans.', 'powerbeans-text-to-speech' ),
				'disconnected' => __( 'Stopped: the site was disconnected.', 'powerbeans-text-to-speech' ),
				'cancelled'    => __( 'Stopped.', 'powerbeans-text-to-speech' ),
			);
			$summary = 'done' === $state['status']
				/* translators: %s: number of posts. */
				? sprintf( _n( 'Last run: %s post sent.', 'Last run: %s posts sent.', (int) $state['sent'], 'powerbeans-text-to-speech' ), number_format_i18n( $state['sent'] ) )
				/* translators: 1: posts sent, 2: posts in the run. */
				: sprintf( __( 'Last run: %1$s of %2$s posts sent.', 'powerbeans-text-to-speech' ), number_format_i18n( $state['sent'] ), number_format_i18n( $state['total'] ) )
					. ' ' . ( isset( $reasons[ $state['reason'] ] ) ? $reasons[ $state['reason'] ] : '' );
			echo '<p>' . esc_html( $summary ) . '</p>';
		}

		$pending = count( Powerbeans_Backfill::pending_posts() );
		if ( ! $pending ) {
			echo '<p>' . esc_html__( 'Every published post has been sent to Powerbeans.', 'powerbeans-text-to-speech' ) . '</p>';
			return;
		}

		if ( $status['audio'] && ! $status['audio']['tokensPerArticle'] ) {
			echo '<p>' . esc_html__( 'This site makes no audio for new articles, so there is nothing to send. See "Audio per article" above.', 'powerbeans-text-to-speech' ) . '</p>';
			return;
		}

		$by_tokens  = null !== $status['tokensLeft'] && 'characters' !== $status['unit'];
		$per_post   = Powerbeans_Account::article_tokens( $status );
		$affordable = $by_tokens && $per_post ? intdiv( $status['tokensLeft'], $per_post ) : $pending;
		$default    = min( $pending, $affordable, Powerbeans_Backfill::MAX_POSTS );
		?>
		<p>
			<?php
			/* translators: %s: number of posts. */
			echo esc_html( sprintf( _n( '%s published post doesn\'t have audio yet.', '%s published posts don\'t have audio yet.', $pending, 'powerbeans-text-to-speech' ), number_format_i18n( $pending ) ) );
			if ( $by_tokens ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: 1: tokens per article, 2: tokens left, 3: number of articles. */
						_n( 'Each article uses about %1$s tokens. You have %2$s left, enough for about %3$s article.', 'Each article uses about %1$s tokens. You have %2$s left, enough for about %3$s articles.', $affordable, 'powerbeans-text-to-speech' ),
						number_format_i18n( $per_post ),
						number_format_i18n( $status['tokensLeft'] ),
						number_format_i18n( $affordable )
					)
				);
				if ( $pending > 1 && $per_post ) {
					/* translators: %s: number of tokens. */
					echo ' ' . esc_html( sprintf( __( 'Adding audio to all of them takes about %s tokens.', 'powerbeans-text-to-speech' ), number_format_i18n( $pending * $per_post ) ) );
					// With no tokens at all, the next paragraph has the link.
					if ( $affordable && $affordable < $pending && 'paused' !== $status['state'] ) {
						echo ' ' . wp_kses_post( $plan_link );
					}
				}
			}
			?>
		</p>
		<?php if ( 'paused' === $status['state'] || ( $by_tokens && ! $affordable ) ) : ?>
			<p><?php echo wp_kses_post( esc_html__( 'You need more tokens to create audio for older posts.', 'powerbeans-text-to-speech' ) . ' ' . $plan_link ); ?></p>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Powerbeans_Backfill::START_ACTION ); ?>">
			<?php wp_nonce_field( Powerbeans_Backfill::START_ACTION ); ?>
			<label>
				<?php esc_html_e( 'Create audio for the newest', 'powerbeans-text-to-speech' ); ?>
				<input type="number" name="powerbeans_count" class="small-text" min="1" max="<?php echo esc_attr( min( $pending, Powerbeans_Backfill::MAX_POSTS ) ); ?>" value="<?php echo esc_attr( $default ); ?>">
				<?php esc_html_e( 'posts', 'powerbeans-text-to-speech' ); ?>
			</label>
			<?php submit_button( __( 'Start', 'powerbeans-text-to-speech' ), 'secondary', 'submit', false ); ?>
			<p class="description"><?php esc_html_e( 'Sending stops on its own when you run out of tokens. Posts already sent keep their audio.', 'powerbeans-text-to-speech' ); ?></p>
		</form>
		<?php
	}

	/**
	 * Which audios each new article gets and what that costs. This drives
	 * token use more than anything else on the page.
	 *
	 * @param array $status Powerbeans_Account::status(), with `audio` set.
	 * @return string
	 */
	private static function audio_text( array $status ) {
		$audio = $status['audio'];
		if ( $audio['full'] && $audio['summary'] ) {
			$text = __( 'Full article and summary.', 'powerbeans-text-to-speech' );
		} elseif ( $audio['full'] ) {
			$text = __( 'Full article only.', 'powerbeans-text-to-speech' );
		} elseif ( $audio['summary'] ) {
			$text = __( 'Summary only.', 'powerbeans-text-to-speech' );
		} else {
			return __( 'None: new posts get no audio. Turn on full or summary audio for this site on the Powerbeans dashboard.', 'powerbeans-text-to-speech' );
		}
		if ( 'characters' !== $status['unit'] ) {
			$tokens = $audio['tokensPerArticle'];
			/* translators: %s: number of tokens. */
			$text .= ' ' . sprintf( _n( 'Uses %s token per article.', 'Uses %s tokens per article.', $tokens, 'powerbeans-text-to-speech' ), number_format_i18n( $tokens ) );
		}
		return $text;
	}

	/**
	 * How many more articles the tokens left pay for, so nobody has to work
	 * out why a balance that looks like enough is not.
	 *
	 * @param array $status Powerbeans_Account::status().
	 * @return string Empty when it can't be counted.
	 */
	private static function articles_text( array $status ) {
		$articles = Powerbeans_Account::articles_left( $status );
		if ( null === $articles ) {
			return '';
		}
		if ( 0 === $articles ) {
			$per_article = Powerbeans_Account::article_tokens( $status );
			return sprintf(
				/* translators: %s: tokens per article. */
				_n( 'That\'s not enough for another article. Each one uses %s token.', 'That\'s not enough for another article. Each one uses %s tokens.', $per_article, 'powerbeans-text-to-speech' ),
				number_format_i18n( $per_article )
			);
		}
		/* translators: %s: number of articles. */
		return sprintf( _n( 'Enough for %s more article.', 'Enough for %s more articles.', $articles, 'powerbeans-text-to-speech' ), number_format_i18n( $articles ) );
	}

	/**
	 * One line describing the account state, as HTML.
	 *
	 * @param array  $status    Powerbeans_Account::status().
	 * @param string $plan_link "Choose a plan" link HTML.
	 * @param string $dashboard Dashboard base URL.
	 * @return string
	 */
	private static function status_text( array $status, $plan_link, $dashboard ) {
		$left     = null === $status['tokensLeft'] ? '' : number_format_i18n( $status['tokensLeft'] );
		$articles = self::articles_text( $status );
		switch ( $status['state'] ) {
			case 'trial':
				/* translators: %s: number of tokens. */
				return esc_html( trim( sprintf( _n( 'Free trial: %s token left.', 'Free trial: %s tokens left.', (int) $status['tokensLeft'], 'powerbeans-text-to-speech' ), $left ) . ' ' . $articles ) ) . ' ' . $plan_link;
			case 'plan':
				$text = $status['plan']
					/* translators: %s: plan name. */
					? sprintf( __( 'Plan: %s.', 'powerbeans-text-to-speech' ), $status['plan'] )
					: __( 'Active plan.', 'powerbeans-text-to-speech' );
				if ( '' !== $left && 'characters' === $status['unit'] ) {
					/* translators: %s: amount left, counted in characters. */
					$text .= ' ' . sprintf( __( '%s left this month.', 'powerbeans-text-to-speech' ), $left );
				} elseif ( '' !== $left ) {
					/* translators: %s: number of tokens. */
					$text .= ' ' . sprintf( _n( '%s token left this month.', '%s tokens left this month.', (int) $status['tokensLeft'], 'powerbeans-text-to-speech' ), $left );
				}
				return esc_html( trim( $text . ' ' . $articles ) );
			case 'past_due':
				return esc_html__( 'Your last payment didn\'t go through. Audio keeps working for now. Update your billing details to keep it running.', 'powerbeans-text-to-speech' )
					. ' <a href="' . esc_url( $dashboard . '/subscription' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Update billing', 'powerbeans-text-to-speech' ) . '</a>';
			case 'paused':
				return esc_html__( 'New audio is paused. The audio you already have keeps playing.', 'powerbeans-text-to-speech' ) . ' ' . $plan_link;
			default:
				return esc_html__( 'Active.', 'powerbeans-text-to-speech' );
		}
	}
}
