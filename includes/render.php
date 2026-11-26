<?php
/**
 * Front-end markup shared by the shortcodes and the blocks.
 *
 * @package DiceGem_Games
 */

defined( 'ABSPATH' ) || exit;

const DICEGEM_RATIOS = array( '16:10', '16:9', '4:3', '3:2', '1:1', '4:5', '9:16' );

/**
 * Parses a "W:H" ratio.
 *
 * @param string $ratio Ratio such as "16:9".
 * @return int[]|null Width and height, or null when the value is not a ratio.
 */
function dicegem_parse_ratio( $ratio ) {
	if ( ! preg_match( '/^([1-9]\d?):([1-9]\d?)$/', trim( (string) $ratio ), $parts ) ) {
		return null;
	}
	return array( (int) $parts[1], (int) $parts[2] );
}

/**
 * Inline style that sizes the game frame: fixed aspect ratio, never taller than the screen.
 * Defaults match dicegem.com: 16:10 (or the site setting) for landscape, 4:5 at most 640px wide for portrait.
 *
 * @param array  $game  Clean game.
 * @param string $ratio Requested ratio, '' for automatic.
 * @param string $width Requested maximum width ("800", "800px" or "80%"), '' for full width.
 * @return string CSS declarations.
 */
function dicegem_frame_style( array $game, $ratio = '', $width = '' ) {
	$portrait = 'portrait' === $game['orientation'];
	$size     = dicegem_parse_ratio( $ratio );
	if ( ! $size ) {
		$size = $portrait ? array( 4, 5 ) : dicegem_parse_ratio( dicegem_settings()['ratio'] );
	}
	if ( ! $size ) {
		$size = array( 16, 10 );
	}
	$max = preg_match( '/^(\d{2,4})(px|%)?$/', trim( (string) $width ), $parts ) ? $parts[1] . ( empty( $parts[2] ) ? 'px' : $parts[2] ) : ( $portrait ? '640px' : '100%' );
	return sprintf( 'aspect-ratio:%1$d / %2$d;max-width:min(%3$s, calc(85vh * %1$d / %2$d))', $size[0], $size[1], $max );
}

/**
 * Cover of a game: its image, or its title on a coloured tile when it has none.
 *
 * @param array $game Clean game.
 * @return string HTML.
 */
function dicegem_cover( array $game ) {
	return '' === $game['thumb']
		? '<span class="dicegem-card__cover dicegem-card__cover--text" aria-hidden="true">' . esc_html( $game['title'] ) . '</span>'
		: '<img class="dicegem-card__cover" src="' . esc_url( $game['thumb'] ) . '" alt="" loading="lazy" width="320" height="180">';
}

/**
 * Game iframe inside its sized frame, with the full screen button under it (shown by play.js where the browser
 * allows full screen).
 *
 * With a poster the game waits for the visitor: the poster covers the frame and play.js loads the game on a click.
 * Without JavaScript the copy inside noscript loads right away.
 *
 * @param string $src    Iframe address, '' for an empty frame.
 * @param string $title  Accessible title.
 * @param string $style  Frame style from dicegem_frame_style().
 * @param string $poster Poster markup from dicegem_poster(), '' to load the game at once.
 * @return string HTML.
 */
function dicegem_frame( $src, $title, $style, $poster = '' ) {
	$attrs = '="' . esc_url( $src ) . '" title="' . esc_attr( $title ) . '" loading="lazy" allow="fullscreen; autoplay" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox" allowfullscreen';
	$inner = '' === $poster
		? '<iframe src' . $attrs . '></iframe>'
		: $poster . '<noscript><iframe src' . $attrs . '></iframe></noscript><iframe data-src' . $attrs . ' hidden></iframe>';
	return '<div class="dicegem-frame" style="' . esc_attr( $style ) . '">' . $inner . '</div>'
		. '<div class="dicegem-tools"><button type="button" class="dicegem-full" hidden>' . esc_html__( 'Full screen', 'dicegem-games' ) . '</button></div>';
}

/**
 * Poster shown in place of a game until the visitor presses Play.
 *
 * @param array $game Clean game.
 * @return string HTML.
 */
function dicegem_poster( array $game ) {
	return sprintf(
		'<button type="button" class="dicegem-poster" aria-label="%1$s">%2$s<span class="dicegem-poster__play" aria-hidden="true">%3$s</span></button>',
		/* translators: %s: game title. */
		esc_attr( sprintf( __( 'Play %s', 'dicegem-games' ), $game['title'] ) ),
		dicegem_cover( $game ),
		esc_html__( 'Play', 'dicegem-games' )
	);
}

/**
 * Iframe address for a game, with the publisher ID when one is set.
 *
 * @param array $game Clean game.
 * @return string URL.
 */
function dicegem_play_src( array $game ) {
	$pub_id = dicegem_settings()['pub_id'];
	return '' === $pub_id ? $game['play_url'] : add_query_arg( 'pub', $pub_id, $game['play_url'] );
}

/**
 * Optional credit line; empty unless the site owner turned it on.
 *
 * @param string $href Link target on dicegem.com.
 * @return string HTML.
 */
function dicegem_credit( $href ) {
	if ( ! dicegem_settings()['credit'] ) {
		return '';
	}
	return '<p class="dicegem-credit">' . sprintf(
		/* translators: %s: link to dicegem.com with the text "DiceGem". */
		esc_html__( 'Play more free games on %s', 'dicegem-games' ),
		'<a href="' . esc_url( $href ) . '">DiceGem</a>'
	) . '</p>';
}

/**
 * Notice under casino-style games.
 *
 * @param bool $hidden Whether the note starts hidden (grid player).
 * @return string HTML.
 */
function dicegem_casino_note( $hidden = false ) {
	return '<p class="dicegem-note"' . ( $hidden ? ' hidden' : '' ) . '>' . esc_html__( 'Virtual credits only, no real money. 18+', 'dicegem-games' ) . '</p>';
}

/**
 * A problem shown only to people who can edit posts; visitors see nothing.
 *
 * @param string $message Plain-text message.
 * @return string HTML.
 */
function dicegem_editor_notice( $message ) {
	return current_user_can( 'edit_posts' ) ? '<p class="dicegem-notice">' . esc_html( $message ) . '</p>' : '';
}

/**
 * Renders [dicegem game="slug"] and the dicegem/game block.
 *
 * @param array|string $atts    Shortcode or block attributes: game, width, ratio.
 * @param string       $wrapper Attributes of the outer element.
 * @return string HTML.
 */
function dicegem_render_game( $atts, $wrapper = 'class="dicegem-game"' ) {
	$atts  = shortcode_atts(
		array(
			'game'  => '',
			'width' => '',
			'ratio' => '',
		),
		$atts,
		'dicegem'
	);
	$slug  = (string) $atts['game'];
	$games = dicegem_games();
	if ( ! isset( $games[ $slug ] ) ) {
		$catalog = dicegem_catalog();
		return dicegem_editor_notice(
			isset( $catalog[ $slug ] )
				? __( 'DiceGem: casino-style games are turned off in DiceGem Games > Settings.', 'dicegem-games' )
				/* translators: %s: game slug. */
				: sprintf( __( 'DiceGem: unknown game "%s".', 'dicegem-games' ), $slug )
		);
	}
	$game = $games[ $slug ];
	wp_enqueue_style( 'dicegem-games' );
	wp_enqueue_script( 'dicegem-games-play' );
	return '<div ' . $wrapper . '>'
		. dicegem_frame( dicegem_play_src( $game ), $game['title'], dicegem_frame_style( $game, $atts['ratio'], $atts['width'] ), dicegem_settings()['click_to_play'] ? dicegem_poster( $game ) : '' )
		. ( dicegem_is_casino( $game ) ? dicegem_casino_note() : '' )
		. dicegem_credit( $game['url'] )
		. '</div>';
}

/**
 * Renders [dicegem_grid category="board-games" count="6"] and the dicegem/grid block.
 *
 * Cards link to the game's page on this site when one exists, otherwise to dicegem.com.
 *
 * @param array|string $atts    Shortcode or block attributes: category (name or slug, '' for all), count, exclude (slug).
 * @param string       $wrapper Attributes of the outer element.
 * @return string HTML.
 */
function dicegem_render_grid( $atts, $wrapper = 'class="dicegem-grid"' ) {
	$atts     = shortcode_atts(
		array(
			'category' => '',
			'count'    => 12,
			'exclude'  => '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A shortcode attribute, not a query argument.
		),
		$atts,
		'dicegem_grid'
	);
	$category = sanitize_title( $atts['category'] );
	$games    = dicegem_games();
	unset( $games[ (string) $atts['exclude'] ] );
	if ( '' !== $category ) {
		$games = array_filter(
			$games,
			function ( $game ) use ( $category ) {
				return $game['category_slug'] === $category;
			}
		);
	}
	$games = array_slice( $games, 0, min( 100, max( 1, absint( $atts['count'] ) ) ) );
	if ( ! $games ) {
		return dicegem_editor_notice( __( 'DiceGem: no games match this grid.', 'dicegem-games' ) );
	}
	wp_enqueue_style( 'dicegem-games' );
	wp_enqueue_script( 'dicegem-games-grid' );
	wp_enqueue_script( 'dicegem-games-play' );

	$links = dicegem_page_links( array_keys( $games ) );
	$cards = '';
	foreach ( $games as $slug => $game ) {
		$cards .= sprintf(
			'<li><a class="dicegem-card" href="%1$s" data-play="%2$s" data-frame-style="%3$s" data-title="%4$s"%5$s>%6$s<span class="dicegem-card__title">%4$s</span><span class="dicegem-card__category">%7$s</span></a></li>',
			esc_url( isset( $links[ $slug ] ) ? $links[ $slug ] : $game['url'] ),
			esc_url( dicegem_play_src( $game ) ),
			esc_attr( dicegem_frame_style( $game ) ),
			esc_html( $game['title'] ),
			dicegem_is_casino( $game ) ? ' data-casino' : '',
			dicegem_cover( $game ),
			esc_html( $game['category'] )
		);
	}
	return '<div ' . $wrapper . '>'
		. '<div class="dicegem-grid__player" hidden>' . dicegem_frame( '', '', '' ) . ( dicegem_settings()['casino'] ? dicegem_casino_note( true ) : '' ) . '</div>'
		. '<ul class="dicegem-grid__list">' . $cards . '</ul>'
		. dicegem_credit( 'https://dicegem.com/' )
		. '</div>';
}
