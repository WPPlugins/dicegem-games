/* DiceGem blocks in the editor. Games come from PHP (window.dicegemGames); the previews show covers from dicegem.com and never load a game. */
( function ( wp ) {
	const h = wp.element.createElement;
	const { __, _n, sprintf } = wp.i18n;
	const { useBlockProps, BlockControls, InspectorControls } = wp.blockEditor;
	const { ComboboxControl, PanelBody, Placeholder, RangeControl, SelectControl, TextControl, ToolbarButton, ToolbarGroup } = wp.components;
	const data = window.dicegemGames || { games: [], categories: {}, ratios: [], ratio: '16:10' };
	const size = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

	const gameOptions = data.games.map( ( game ) => ( { value: game.slug, label: game.title + ' (' + game.category + ')' } ) );
	const ratioOptions = [ { value: '', label: __( 'Automatic', 'dicegem-games' ) } ].concat(
		data.ratios.map( ( ratio ) => ( { value: ratio, label: ratio } ) )
	);
	const categoryOptions = [ { value: '', label: __( 'All categories', 'dicegem-games' ) } ].concat(
		Object.keys( data.categories ).map( ( slug ) => ( { value: slug, label: data.categories[ slug ] } ) )
	);

	/* Same sizing as dicegem_frame_style() in PHP: the chosen ratio, else 4:5 for portrait games, else the site default. */
	function frameStyle( game, ratio, width ) {
		const parts = /^([1-9]\d?):([1-9]\d?)$/.exec( ratio ) || ( game.portrait ? [ '', 4, 5 ] : /^(\d+):(\d+)$/.exec( data.ratio ) ) || [ '', 16, 10 ];
		const max = /^(\d{2,4})(px|%)?$/.exec( ( width || '' ).trim() );
		return {
			aspectRatio: parts[ 1 ] + ' / ' + parts[ 2 ],
			maxWidth: max ? max[ 1 ] + ( max[ 2 ] || 'px' ) : game.portrait ? '640px' : '100%',
		};
	}

	const cover = ( game ) =>
		game.thumb
			? h( 'img', { className: 'dicegem-card__cover', src: game.thumb, alt: '', width: 320, height: 180 } )
			: h( 'span', { className: 'dicegem-card__cover dicegem-card__cover--text', 'aria-hidden': true }, game.title );

	wp.blocks.registerBlockType( 'dicegem/game', {
		edit( { attributes, setAttributes } ) {
			const game = data.games.find( ( item ) => item.slug === attributes.game );
			const picker = h( ComboboxControl, {
				...size,
				label: __( 'Game', 'dicegem-games' ),
				value: attributes.game,
				options: gameOptions,
				onChange: ( slug ) => setAttributes( { game: slug || '' } ),
			} );
			return h(
				'div',
				useBlockProps(),
				game &&
					h(
						BlockControls,
						null,
						h( ToolbarGroup, null, h( ToolbarButton, { onClick: () => setAttributes( { game: '' } ) }, __( 'Replace', 'dicegem-games' ) ) )
					),
				h(
					InspectorControls,
					null,
					h(
						PanelBody,
						{ title: __( 'Game', 'dicegem-games' ) },
						picker,
						h( TextControl, {
							...size,
							label: __( 'Maximum width', 'dicegem-games' ),
							help: __( 'For example 800px or 80%. Empty fills the column.', 'dicegem-games' ),
							value: attributes.width,
							onChange: ( width ) => setAttributes( { width } ),
						} ),
						h( SelectControl, {
							...size,
							label: __( 'Aspect ratio', 'dicegem-games' ),
							value: attributes.ratio,
							options: ratioOptions,
							onChange: ( ratio ) => setAttributes( { ratio } ),
						} )
					)
				),
				game
					? h(
							'div',
							{ className: 'dicegem-game dicegem-editor-game' },
							h(
								'div',
								{ className: 'dicegem-frame', style: frameStyle( game, attributes.ratio, attributes.width ) },
								h( 'div', { className: 'dicegem-poster' }, cover( game ), h( 'span', { className: 'dicegem-poster__play', 'aria-hidden': true }, __( 'Play', 'dicegem-games' ) ) )
							),
							h(
								'p',
								{ className: 'dicegem-editor-note' },
								h( 'strong', { className: 'dicegem-editor-game__title' }, game.title ),
								' ',
								sprintf(
									/* translators: %s: category name. */
									__( '%s. Visitors play it right here on the page.', 'dicegem-games' ),
									game.category
								)
							)
					  )
					: h(
							Placeholder,
							{
								icon: 'games',
								label: __( 'DiceGem game', 'dicegem-games' ),
								instructions: attributes.game
									? /* translators: %s: game slug. */
									  sprintf( __( 'The game "%s" is not available on this site. Choose another one.', 'dicegem-games' ), attributes.game )
									: __( 'Choose a game to embed.', 'dicegem-games' ),
							},
							picker
					  )
			);
		},
		save: () => null,
	} );

	wp.blocks.registerBlockType( 'dicegem/grid', {
		edit( { attributes, setAttributes } ) {
			const games = data.games
				.filter( ( game ) => game.slug !== attributes.exclude && ( ! attributes.category || attributes.category === game.categorySlug ) )
				.slice( 0, attributes.count );
			const controls = [
				h( SelectControl, {
					...size,
					key: 'category',
					label: __( 'Category', 'dicegem-games' ),
					value: attributes.category,
					options: categoryOptions,
					onChange: ( category ) => setAttributes( { category } ),
				} ),
				h( RangeControl, {
					...size,
					key: 'count',
					label: __( 'Number of games', 'dicegem-games' ),
					value: attributes.count,
					min: 1,
					max: 48,
					onChange: ( count ) => setAttributes( { count: count || 12 } ),
				} ),
			];
			return h(
				'div',
				useBlockProps(),
				h( InspectorControls, null, h( PanelBody, { title: __( 'Grid', 'dicegem-games' ) }, controls ) ),
				h(
					'div',
					{ className: 'dicegem-grid dicegem-editor-grid' },
					h(
						'ul',
						{ className: 'dicegem-grid__list' },
						games.map( ( game ) =>
							h(
								'li',
								{ key: game.slug },
								h(
									'span',
									{ className: 'dicegem-card' },
									cover( game ),
									h( 'span', { className: 'dicegem-card__title' }, game.title ),
									h( 'span', { className: 'dicegem-card__category' }, game.category )
								)
							)
						)
					),
					h(
						'p',
						{ className: 'dicegem-editor-note' },
						games.length
							? sprintf(
									/* translators: 1: number of games shown, 2: category name. */
									_n(
										'%1$d game from %2$s. A click on a card plays the game above the grid.',
										'%1$d games from %2$s. A click on a card plays the game above the grid.',
										games.length,
										'dicegem-games'
									),
									games.length,
									attributes.category ? data.categories[ attributes.category ] : __( 'all categories', 'dicegem-games' )
							  )
							: __( 'No games match this grid.', 'dicegem-games' )
					)
				)
			);
		},
		save: () => null,
	} );
}( window.wp ) );
