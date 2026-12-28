/**
 * The Powerbeans player block in the editor: a placeholder. The player itself
 * is printed by PHP (Powerbeans_Player::render_block) on the published post.
 * Plain JavaScript on purpose, so the plugin needs no build step.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'powerbeans/player', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps( {
					style: {
						border: '1px dashed currentColor',
						borderRadius: '4px',
						padding: '12px 16px',
						opacity: 0.8,
					},
				} ),
				el( 'strong', null, __( 'Powerbeans player', 'powerbeans-text-to-speech' ) ),
				el(
					'div',
					{ style: { fontSize: '13px' } },
					__( 'The player shows here on posts that have audio.', 'powerbeans-text-to-speech' )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
