<?php
/**
 * Audio column in the posts list.
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the last sync result per post, so a publisher can see which posts
 * have audio and why one doesn't.
 */
class Powerbeans_Posts_List {

	const COLUMN = 'powerbeans';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Adds the column to each synced post type.
	 */
	public static function register() {
		if ( ! Powerbeans_Connection::is_connected() ) {
			return;
		}
		foreach ( Powerbeans_Sync::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'cell' ), 10, 2 );
		}
	}

	/**
	 * Adds the column header.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$columns[ self::COLUMN ] = __( 'Audio', 'powerbeans-text-to-speech' );
		return $columns;
	}

	/**
	 * Prints the cell.
	 *
	 * @param string $column  Column id.
	 * @param int    $post_id Post ID.
	 */
	public static function cell( $column, $post_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$last = Powerbeans_Sync::last( $post_id );
		if ( ! $last ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		$hint = $last['message'];
		if ( '' === $hint && ! empty( $last['outdated'] ) ) {
			$hint = __( 'The text changed after the audio was made.', 'powerbeans-text-to-speech' );
		}
		printf(
			'<span title="%s">%s</span>',
			esc_attr( $hint ),
			esc_html( Powerbeans_Sync::label( $last ) )
		);
	}
}
