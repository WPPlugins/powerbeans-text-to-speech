<?php
/**
 * Account status from the engine's /private/account.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns the account response into one of the states the connect plan lists
 * (parrot-platform docs/plans/wordpress-plugin-connect.md):
 *
 * - trial:    no subscription yet, free tokens left
 * - plan:     active (or trialing) subscription
 * - past_due: payment problem, audio keeps working
 * - paused:   cancelled, not subscribed, or out of tokens; existing audio keeps playing
 * - active:   no billing on the account (sales-run publishers) and no cap
 * - revoked:  the key was rejected, e.g. disconnected from the dashboard
 * - error:    the API could not be reached
 */
class Powerbeans_Account {

	const CACHE_KEY = 'powerbeans_account';
	const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	// How long the engine can take to count the tokens of a new audio.
	const PENDING_SPEND = 2 * MINUTE_IN_SECONDS;

	/*
	 * Tokens per article when the engine doesn't say (older engines): full
	 * audio 5 plus summary 1, the engine's prices with both audios on.
	 */
	const DEFAULT_ARTICLE_TOKENS = 6;

	/**
	 * The account status, cached for a few minutes.
	 *
	 * @param bool $refresh Skip the cache.
	 * @return array{state:string,plan:?string,tokensLeft:?int,unit:?string,publisher:?string,language:?string,audio:?array}|null Null when not connected.
	 */
	public static function status( $refresh = false ) {
		if ( ! Powerbeans_Connection::is_connected() ) {
			return null;
		}
		$cached = $refresh ? false : get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$status = self::from_response( Powerbeans_Api::account() );
		// Errors are retried sooner than real answers.
		set_transient( self::CACHE_KEY, $status, 'error' === $status['state'] ? MINUTE_IN_SECONDS : self::CACHE_TTL );
		return $status;
	}

	/**
	 * The status for the settings page: read from Powerbeans again, so a plan
	 * or audio setting changed on the dashboard shows at once. The cache is
	 * kept while an audio was started in the last two minutes, because the
	 * engine takes its tokens only when the audio is made and a fresh answer
	 * would show them as still there.
	 *
	 * @return array|null Like status().
	 */
	public static function fresh_status() {
		$cached  = get_transient( self::CACHE_KEY );
		$pending = is_array( $cached ) && isset( $cached['spentAt'] ) && time() - $cached['spentAt'] < self::PENDING_SPEND;
		return self::status( ! $pending );
	}

	/**
	 * Audio tokens one new article costs: full audio and summary as set on
	 * the Powerbeans site.
	 *
	 * @param array|null $status Powerbeans_Account::status().
	 * @return int
	 */
	public static function article_tokens( $status ) {
		return $status && $status['audio'] ? $status['audio']['tokensPerArticle'] : self::DEFAULT_ARTICLE_TOKENS;
	}

	/**
	 * Tokens one new article costs, for texts that name the number. Zero
	 * when there is no number to show: the account has no cap, is counted
	 * in characters, the site makes no audio, or the engine didn't say.
	 *
	 * @param array|null $status Powerbeans_Account::status().
	 * @return int
	 */
	public static function billed_article_tokens( $status ) {
		if ( ! $status || ! $status['audio'] || null === $status['tokensLeft'] || 'characters' === $status['unit'] ) {
			return 0;
		}
		return $status['audio']['tokensPerArticle'];
	}

	/**
	 * How many more articles the token balance pays for. An article can use
	 * up the balance: 5 tokens pay for a 5-token article.
	 *
	 * @param array|null $status Powerbeans_Account::status().
	 * @return int|null Null when it can't be counted: no cap, a balance in
	 *                  characters, or a site that makes no audio.
	 */
	public static function articles_left( $status ) {
		if ( ! $status || null === $status['tokensLeft'] || 'characters' === $status['unit'] ) {
			return null;
		}
		$per_article = self::article_tokens( $status );
		if ( $per_article < 1 ) {
			return null;
		}
		return intdiv( $status['tokensLeft'], $per_article );
	}

	/**
	 * Takes tokens off the cached balance after a sync started new audio. The
	 * engine counts them only once the audio is made, so without this a burst
	 * of syncs would all see the old balance.
	 *
	 * @param int  $tokens Tokens spent.
	 * @param bool $stale  The cached status no longer matches the site's
	 *                     settings, so it is kept for a minute only.
	 */
	public static function spend( $tokens, $stale = false ) {
		$cached = get_transient( self::CACHE_KEY );
		if ( ! is_array( $cached ) || null === $cached['tokensLeft'] ) {
			return;
		}
		$cached['tokensLeft'] = max( 0, $cached['tokensLeft'] - (int) $tokens );
		if ( 0 === $cached['tokensLeft'] ) {
			$cached['state'] = 'paused';
		}
		$cached['spentAt'] = time();
		set_transient( self::CACHE_KEY, $cached, $stale ? MINUTE_IN_SECONDS : self::CACHE_TTL );
	}

	/**
	 * Drops the cached status.
	 */
	public static function forget() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Maps an API response to a status. Public for tests.
	 *
	 * @param array{status:int,body:mixed} $response Response of Powerbeans_Api::account().
	 * @return array{state:string,plan:?string,tokensLeft:?int,unit:?string,publisher:?string,language:?string,audio:?array{full:bool,summary:bool,tokensPerArticle:int}}
	 */
	public static function from_response( array $response ) {
		$status = array(
			'state'      => 'error',
			'plan'       => null,
			'tokensLeft' => null,
			'unit'       => null,
			'publisher'  => null,
			'language'   => null,
			'audio'      => null,
		);

		if ( 401 === $response['status'] || 403 === $response['status'] ) {
			$status['state'] = 'revoked';
			return $status;
		}
		$body = $response['body'];
		if ( 200 !== $response['status'] || ! is_array( $body ) || ! isset( $body['publisher'] ) ) {
			return $status;
		}

		$publisher           = $body['publisher'];
		$billing             = isset( $publisher['billing'] ) && is_array( $publisher['billing'] ) ? $publisher['billing'] : null;
		$status['publisher'] = isset( $publisher['name'] ) ? (string) $publisher['name'] : null;
		$status['plan']      = $billing && ! empty( $billing['plan'] ) ? (string) $billing['plan'] : null;
		$status['language']  = isset( $body['site']['defaultOriginalLanguage'] ) ? sanitize_key( $body['site']['defaultOriginalLanguage'] ) : null;

		$audio = isset( $body['site']['audio'] ) ? $body['site']['audio'] : null;
		if ( is_array( $audio ) && isset( $audio['tokensPerArticle'] ) ) {
			$status['audio'] = array(
				'full'             => ! empty( $audio['full'] ),
				'summary'          => ! empty( $audio['summary'] ),
				'tokensPerArticle' => max( 0, (int) $audio['tokensPerArticle'] ),
			);
		}

		$monthly = isset( $body['usage']['monthly'] ) ? $body['usage']['monthly'] : null;
		if ( is_array( $monthly ) && isset( $monthly['limit'] ) ) {
			$status['tokensLeft'] = max( 0, (int) $monthly['limit'] - (int) $monthly['used'] );
			$status['unit']       = isset( $body['usage']['unit'] ) ? (string) $body['usage']['unit'] : null;
		}

		$out_of_tokens = 0 === $status['tokensLeft'];
		if ( empty( $publisher['billingActive'] ) || $out_of_tokens ) {
			$status['state'] = 'paused';
		} elseif ( $billing && 'past_due' === $billing['status'] ) {
			$status['state'] = 'past_due';
		} elseif ( $billing ) {
			$status['state'] = 'plan';
		} elseif ( null !== $status['tokensLeft'] ) {
			$status['state'] = 'trial';
		} else {
			$status['state'] = 'active';
		}
		return $status;
	}
}
