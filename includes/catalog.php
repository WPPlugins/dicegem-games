<?php
/**
 * Game catalog: fetches games.json, keeps only safe entries, caches it.
 *
 * @package DiceGem_Games
 */

defined( 'ABSPATH' ) || exit;

const DICEGEM_CATALOG_URL = 'https://dicegem.com/api/games.json';
const DICEGEM_TRANSIENT   = 'dicegem_catalog';
const DICEGEM_BACKUP      = 'dicegem_catalog_backup';
const DICEGEM_OPTION      = 'dicegem_settings';
const DICEGEM_CONNECTED   = 'dicegem_connected';

/**
 * Plugin settings merged with their defaults.
 *
 * @return array{pub_id: string, credit: bool, casino: bool, ratio: string, click_to_play: bool, pages: bool, pages_slug: string, pages_categories: string[], pages_exclude: string[], covers: bool}
 */
function dicegem_settings() {
	return wp_parse_args(
		(array) get_option( DICEGEM_OPTION, array() ),
		array(
			'pub_id'           => '',
			'credit'           => false,
			'casino'           => false,
			'ratio'            => '16:10',
			'click_to_play'    => true,
			'pages'            => false,
			'pages_slug'       => 'games',
			'pages_categories' => array(),
			'pages_exclude'    => array(),
			'covers'           => true,
		)
	);
}

/**
 * Reads a string field from a raw catalog entry.
 *
 * @param array  $game Raw entry.
 * @param string $key  Field name.
 * @return string Trimmed value, or '' when missing or not a string.
 */
function dicegem_field( array $game, $key ) {
	return isset( $game[ $key ] ) && is_string( $game[ $key ] ) ? trim( $game[ $key ] ) : '';
}

/**
 * Validates one catalog entry and keeps only the fields the plugin uses.
 *
 * Only games served from play.dicegem.com with a page on dicegem.com are accepted.
 *
 * @param mixed $raw Entry from games.json.
 * @return array|null Clean game, or null when the entry is rejected.
 */
function dicegem_validate_game( $raw ) {
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$game = array(
		'slug'        => dicegem_field( $raw, 'slug' ),
		'title'       => dicegem_field( $raw, 'title' ),
		'description' => dicegem_field( $raw, 'description' ),
		'category'    => dicegem_field( $raw, 'category' ),
		'url'         => dicegem_field( $raw, 'url' ),
		'play_url'    => dicegem_field( $raw, 'play_url' ),
		'thumb'       => dicegem_field( $raw, 'thumb' ),
	);
	if ( ! preg_match( '/^[a-z0-9-]+$/', $game['slug'] )
		|| '' === $game['title']
		|| 0 !== strpos( $game['play_url'], 'https://play.dicegem.com/' )
		|| 0 !== strpos( $game['url'], 'https://dicegem.com/' ) ) {
		return null;
	}
	if ( ! preg_match( '#^https://([a-z0-9-]+\.)?dicegem\.com/#', $game['thumb'] ) ) {
		$game['thumb'] = '';
	}
	$orientation           = dicegem_field( $raw, 'orientation' );
	$game['orientation']   = in_array( $orientation, array( 'landscape', 'portrait' ), true ) ? $orientation : 'any';
	$game['category_slug'] = sanitize_title( $game['category'] );
	return $game;
}

/**
 * Whether an administrator agreed to download the catalog from dicegem.com (the button on the plugin's admin page).
 *
 * @return bool
 */
function dicegem_connected() {
	return (bool) get_option( DICEGEM_CONNECTED );
}

/**
 * Downloads and validates the catalog; contacts dicegem.com only after an administrator agreed to it.
 *
 * @return array|null Games keyed by slug, or null when not agreed, the fetch fails or nothing is valid.
 */
function dicegem_fetch_catalog() {
	if ( ! dicegem_connected() ) {
		return null;
	}
	/**
	 * Filters the catalog address (used by tests and staging sites).
	 *
	 * @param string $url Catalog JSON address.
	 */
	$url      = (string) apply_filters( 'dicegem_games_catalog_url', DICEGEM_CATALOG_URL );
	$response = wp_safe_remote_get( $url, array( 'timeout' => 10 ) );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! isset( $data['games'] ) || ! is_array( $data['games'] ) ) {
		return null;
	}
	$games = array();
	foreach ( $data['games'] as $raw ) {
		$game = dicegem_validate_game( $raw );
		if ( $game ) {
			$games[ $game['slug'] ] = $game;
		}
	}
	return $games ? $games : null;
}

/**
 * The last catalog that was fetched successfully.
 *
 * @return array{time: int, games: array}
 */
function dicegem_backup() {
	$backup = get_option( DICEGEM_BACKUP );
	return is_array( $backup ) && isset( $backup['games'] ) ? $backup : array(
		'time'  => 0,
		'games' => array(),
	);
}

/**
 * Fetches the catalog now and caches it for 12 hours.
 *
 * On failure the last good copy is cached for an hour so a down catalog
 * does not slow every page view.
 *
 * @return array|null Fresh games, or null when the fetch failed.
 */
function dicegem_refresh_catalog() {
	$games = dicegem_fetch_catalog();
	if ( null === $games ) {
		set_transient( DICEGEM_TRANSIENT, dicegem_backup()['games'], HOUR_IN_SECONDS );
		return null;
	}
	update_option(
		DICEGEM_BACKUP,
		array(
			'time'  => time(),
			'games' => $games,
		),
		false
	);
	set_transient( DICEGEM_TRANSIENT, $games, 12 * HOUR_IN_SECONDS );
	return $games;
}

/**
 * Whether a game belongs to the casino category.
 *
 * @param array $game Clean game.
 * @return bool
 */
function dicegem_is_casino( array $game ) {
	return 'casino-games' === $game['category_slug'];
}

/**
 * Every valid game, cached; casino games included.
 *
 * @return array Games keyed by slug.
 */
function dicegem_catalog() {
	$games = get_transient( DICEGEM_TRANSIENT );
	if ( is_array( $games ) ) {
		return $games;
	}
	$games = dicegem_refresh_catalog();
	return null === $games ? dicegem_backup()['games'] : $games;
}

/**
 * Categories of the games this site may show.
 *
 * @return string[] Category slug => name, sorted by name.
 */
function dicegem_categories() {
	$categories = array_column( dicegem_games(), 'category', 'category_slug' );
	asort( $categories );
	return $categories;
}

/**
 * Games this site may show: casino games only when the setting allows them.
 *
 * @return array Games keyed by slug.
 */
function dicegem_games() {
	$games = dicegem_catalog();
	if ( dicegem_settings()['casino'] ) {
		return $games;
	}
	return array_filter(
		$games,
		function ( $game ) {
			return ! dicegem_is_casino( $game );
		}
	);
}
