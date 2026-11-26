<?php
/**
 * Game pages: one post per game, imported from the catalog and kept in sync once a day.
 *
 * Each page is an ordinary post of the "dicegem_game" type whose content is the game block, the description and a
 * grid of related games, so the site's theme renders it like any post and the owner can edit it. Pages the owner
 * edited keep their text; only the data behind them (play address, cover) is refreshed.
 *
 * @package DiceGem_Games
 */

defined( 'ABSPATH' ) || exit;

const DICEGEM_POST_TYPE = 'dicegem_game';
const DICEGEM_TAXONOMY  = 'dicegem_category';
const DICEGEM_CRON      = 'dicegem_sync';
const DICEGEM_PAGES     = 'dicegem_pages';
const DICEGEM_SYNCED    = 'dicegem_pages_synced';
const DICEGEM_FLUSH     = 'dicegem_flush';
const DICEGEM_COVER_ERRORS = 'dicegem_cover_errors';
const DICEGEM_ACTIVATED = 'dicegem_activated';
const DICEGEM_BATCH     = 10;

/**
 * Whether the game pages feature is turned on.
 *
 * @return bool
 */
function dicegem_pages_enabled() {
	return (bool) dicegem_settings()['pages'];
}

/**
 * Registers the category taxonomy and the post type; both stay private while the feature is off.
 */
function dicegem_register_pages() {
	$enabled = dicegem_pages_enabled();
	$slug    = dicegem_settings()['pages_slug'];
	// The taxonomy first: its rewrite rules must come before the post type's, whose attachment rule would otherwise
	// swallow /games/category/<term>/.
	register_taxonomy(
		DICEGEM_TAXONOMY,
		DICEGEM_POST_TYPE,
		array(
			'labels'            => array(
				'name'          => __( 'Game categories', 'dicegem-games' ),
				'singular_name' => __( 'Game category', 'dicegem-games' ),
			),
			'public'            => $enabled,
			'show_ui'           => $enabled,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'hierarchical'      => true,
			'rewrite'           => array(
				'slug'       => $slug . '/category',
				'with_front' => false,
			),
		)
	);
	register_post_type(
		DICEGEM_POST_TYPE,
		array(
			'labels'          => array(
				'name'               => __( 'Games', 'dicegem-games' ),
				'singular_name'      => __( 'Game', 'dicegem-games' ),
				'menu_name'          => __( 'Games', 'dicegem-games' ),
				'all_items'          => __( 'Game pages', 'dicegem-games' ),
				'edit_item'          => __( 'Edit game', 'dicegem-games' ),
				'view_item'          => __( 'View game', 'dicegem-games' ),
				'search_items'       => __( 'Search games', 'dicegem-games' ),
				'not_found'          => __( 'No games found. Create them under DiceGem Games > Start.', 'dicegem-games' ),
				'not_found_in_trash' => __( 'No games in the trash.', 'dicegem-games' ),
			),
			'description'     => __( 'Game pages imported from DiceGem.', 'dicegem-games' ),
			'public'          => $enabled,
			'show_ui'         => $enabled,
			'show_in_rest'    => true,
			'show_in_menu'    => 'dicegem-games',
			'has_archive'     => $enabled,
			'rewrite'         => array(
				'slug'       => $slug,
				'with_front' => false,
			),
			'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			'taxonomies'      => array( DICEGEM_TAXONOMY ),
			'delete_with_user' => false,
		)
	);
	if ( get_option( DICEGEM_FLUSH ) ) {
		delete_option( DICEGEM_FLUSH );
		flush_rewrite_rules();
	}
}
add_action( 'init', 'dicegem_register_pages' );

/**
 * Schedules the daily sync while the feature is on, removes it while off.
 */
function dicegem_schedule() {
	if ( ! dicegem_pages_enabled() ) {
		wp_unschedule_hook( DICEGEM_CRON );
	} elseif ( ! wp_next_scheduled( DICEGEM_CRON ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', DICEGEM_CRON );
	}
}

/**
 * After the settings are saved: permalinks change with the feature switch and the section address, so does the sync schedule.
 *
 * @param mixed $old Previous settings (the option name when the option is first added).
 * @param mixed $new Saved settings.
 */
function dicegem_settings_saved( $old = null, $new = null ) {
	$same = is_array( $old ) && is_array( $new );
	foreach ( array( 'pages', 'pages_slug' ) as $key ) {
		$same = $same && isset( $old[ $key ], $new[ $key ] ) && $old[ $key ] === $new[ $key ];
	}
	if ( ! $same ) {
		update_option( DICEGEM_FLUSH, 1 );
	}
	dicegem_schedule();
}
add_action( 'add_option_' . DICEGEM_OPTION, 'dicegem_settings_saved', 10, 2 );
add_action( 'update_option_' . DICEGEM_OPTION, 'dicegem_settings_saved', 10, 2 );

/**
 * Activation: permalinks for the post type, daily sync when the feature was left on, Start tab on the next page view.
 */
function dicegem_activate() {
	dicegem_register_pages();
	flush_rewrite_rules();
	dicegem_schedule();
	add_option( DICEGEM_ACTIVATED, 1 );
}
register_activation_hook( DICEGEM_FILE, 'dicegem_activate' );

/**
 * Deactivation: no sync while the plugin is off.
 */
function dicegem_deactivate() {
	wp_unschedule_hook( DICEGEM_CRON );
	flush_rewrite_rules();
}
register_deactivation_hook( DICEGEM_FILE, 'dicegem_deactivate' );

/**
 * Game slug => post ID for every page the plugin created.
 *
 * @return int[]
 */
function dicegem_page_map() {
	return array_filter( (array) get_option( DICEGEM_PAGES, array() ), 'is_int' );
}

/**
 * Games that get a page: the allowed catalog narrowed by the chosen categories and the exclude list.
 *
 * @return array Games keyed by slug.
 */
function dicegem_page_games() {
	$settings   = dicegem_settings();
	$categories = array_flip( $settings['pages_categories'] );
	$games      = array_diff_key( dicegem_games(), array_flip( $settings['pages_exclude'] ) );
	if ( ! $categories ) {
		return $games;
	}
	return array_filter(
		$games,
		function ( $game ) use ( $categories ) {
			return isset( $categories[ $game['category_slug'] ] );
		}
	);
}

/**
 * Whether the owner changed a page since the plugin last wrote it.
 *
 * @param WP_Post $post Game page.
 * @return bool
 */
function dicegem_page_edited( WP_Post $post ) {
	return (bool) get_post_meta( $post->ID, '_dicegem_edited', true ) || $post->post_modified_gmt !== get_post_meta( $post->ID, '_dicegem_imported', true );
}

/**
 * Deletes a page's cover when the plugin downloaded it.
 *
 * @param int $post_id Game page.
 */
function dicegem_delete_cover( $post_id ) {
	$cover = get_post_thumbnail_id( $post_id );
	if ( $cover && get_post_meta( $cover, '_dicegem_source', true ) ) {
		wp_delete_attachment( $cover, true );
	}
}

/**
 * Deletes the game pages and their downloaded covers.
 *
 * @param bool $keep_edited Whether pages the owner changed stay.
 * @return int Pages deleted.
 */
function dicegem_delete_pages( $keep_edited ) {
	$ids     = get_posts(
		array(
			'post_type'      => DICEGEM_POST_TYPE,
			'post_status'    => array_keys( get_post_stati() ),
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'fields'         => 'ids',
		)
	);
	$map     = dicegem_page_map();
	$deleted = 0;
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( $keep_edited && $post && dicegem_page_edited( $post ) ) {
			continue;
		}
		dicegem_delete_cover( $id );
		if ( wp_delete_post( $id, true ) ) {
			++$deleted;
			$map = array_diff( $map, array( $id ) );
		}
	}
	update_option( DICEGEM_PAGES, $map );
	delete_option( DICEGEM_COVER_ERRORS );
	if ( ! $map ) {
		delete_option( DICEGEM_SYNCED );
	}
	return $deleted;
}

/**
 * Takes every game page out of the trash, with the status it had before. The import leaves pages in the trash alone
 * (the owner hid them), so this is the way back.
 *
 * @return int Pages restored.
 */
function dicegem_restore_pages() {
	$ids      = get_posts(
		array(
			'post_type'      => DICEGEM_POST_TYPE,
			'post_status'    => 'trash',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'fields'         => 'ids',
		)
	);
	$restored = 0;
	add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
	foreach ( $ids as $id ) {
		if ( wp_untrash_post( $id ) ) {
			++$restored;
		}
	}
	remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
	return $restored;
}

/**
 * Numbers for the settings page.
 *
 * @return array{published: int, drafts: int, trashed: int, covers: int, errors: string[], synced: int, next: int}
 */
function dicegem_page_stats() {
	$counts = wp_count_posts( DICEGEM_POST_TYPE );
	$ids    = array_values( dicegem_page_map() );
	update_meta_cache( 'post', $ids );
	$covers = 0;
	foreach ( $ids as $id ) {
		if ( get_post_thumbnail_id( $id ) ) {
			++$covers;
		}
	}
	return array(
		'published' => (int) $counts->publish,
		'drafts'    => (int) $counts->draft,
		'trashed'   => (int) $counts->trash,
		'covers'    => $covers,
		'errors'    => array_keys( (array) get_option( DICEGEM_COVER_ERRORS, array() ) ),
		'synced'    => (int) get_option( DICEGEM_SYNCED ),
		'next'      => (int) wp_next_scheduled( DICEGEM_CRON ),
	);
}

/**
 * Shows the catalog cover for a game page that has no featured image (cover downloads turned off or failed).
 *
 * @param string $html    Featured image markup, '' when there is none.
 * @param int    $post_id Post.
 * @return string
 */
function dicegem_remote_cover_html( $html, $post_id ) {
	if ( '' !== $html || DICEGEM_POST_TYPE !== get_post_type( $post_id ) ) {
		return $html;
	}
	$thumb = get_post_meta( $post_id, '_dicegem_thumb', true );
	if ( ! $thumb ) {
		return $html;
	}
	return '<img class="wp-post-image dicegem-cover" src="' . esc_url( $thumb ) . '" alt="" loading="lazy" width="1200" height="800">';
}
add_filter( 'post_thumbnail_html', 'dicegem_remote_cover_html', 10, 2 );

/**
 * Permalinks of the published game pages among the given games, for grids and credits.
 *
 * @param string[] $slugs Game slugs.
 * @return string[] Slug => permalink; empty while the feature is off.
 */
function dicegem_page_links( array $slugs ) {
	if ( ! dicegem_pages_enabled() ) {
		return array();
	}
	$ids = array_intersect_key( dicegem_page_map(), array_flip( $slugs ) );
	if ( ! $ids ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'              => DICEGEM_POST_TYPE,
			'post__in'               => array_values( $ids ),
			'posts_per_page'         => count( $ids ),
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$links = array();
	foreach ( $posts as $post ) {
		$links[ array_search( $post->ID, $ids, true ) ] = get_permalink( $post );
	}
	return $links;
}

/**
 * Block markup of a freshly imported page: the game, its description and related games.
 *
 * @param array $game Clean game.
 * @return string Post content.
 */
function dicegem_page_content( array $game ) {
	$content = sprintf( '<!-- wp:dicegem/game {"game":"%s"} /-->', $game['slug'] ) . "\n\n";
	if ( '' !== $game['description'] ) {
		$content .= "<!-- wp:paragraph -->\n<p>" . esc_html( wp_strip_all_tags( $game['description'] ) ) . "</p>\n<!-- /wp:paragraph -->\n\n";
	}
	$content .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">"
		/* translators: %s: category name, such as "Board Games". */
		. esc_html( sprintf( __( 'More %s', 'dicegem-games' ), $game['category'] ) )
		. "</h2>\n<!-- /wp:heading -->\n\n"
		. sprintf( '<!-- wp:dicegem/grid {"category":"%s","count":6,"exclude":"%s"} /-->', $game['category_slug'], $game['slug'] );
	/**
	 * Filters the content of a game page when it is created or refreshed.
	 *
	 * @param string $content Block markup.
	 * @param array  $game    Catalog entry: slug, title, description, category, category_slug, url, play_url, thumb, orientation.
	 */
	return (string) apply_filters( 'dicegem_games_page_content', $content, $game );
}

/**
 * Downloads the game's cover into the media library as the page's featured image, once per cover address.
 *
 * @param int   $post_id Game page.
 * @param array $game    Clean game.
 */
function dicegem_import_cover( $post_id, array $game ) {
	update_post_meta( $post_id, '_dicegem_thumb', $game['thumb'] );
	$old = get_post_thumbnail_id( $post_id );
	if ( '' === $game['thumb'] || ! dicegem_settings()['covers']
		|| ( $old && ( ! get_post_meta( $old, '_dicegem_source', true ) || get_post_meta( $old, '_dicegem_source', true ) === $game['thumb'] ) ) ) {
		return; // Nothing to fetch, downloads off, the owner's own cover, or this cover already.
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$title  = wp_strip_all_tags( $game['title'] );
	$result = download_url( $game['thumb'] );
	if ( ! is_wp_error( $result ) ) {
		$result = media_handle_sideload(
			array(
				'name'     => $game['slug'] . '.' . pathinfo( (string) wp_parse_url( $game['thumb'], PHP_URL_PATH ), PATHINFO_EXTENSION ),
				'tmp_name' => $result,
			),
			$post_id,
			$title
		);
	}
	$errors = (array) get_option( DICEGEM_COVER_ERRORS, array() );
	if ( is_wp_error( $result ) ) {
		$errors[ $game['slug'] ] = $result->get_error_message();
		update_option( DICEGEM_COVER_ERRORS, $errors, false );
		return;
	}
	unset( $errors[ $game['slug'] ] );
	update_option( DICEGEM_COVER_ERRORS, $errors, false );
	dicegem_delete_cover( $post_id );
	update_post_meta( $result, '_dicegem_source', $game['thumb'] );
	update_post_meta( $result, '_wp_attachment_image_alt', $title );
	set_post_thumbnail( $post_id, $result );
}

/**
 * Creates or refreshes the page of one game.
 *
 * @param array $game Clean game.
 * @param int[] $map  Slug => post ID, updated in place.
 * @return string 'created', 'updated' or '' when nothing changed or the write failed.
 */
function dicegem_import_game( array $game, array &$map ) {
	$post = isset( $map[ $game['slug'] ] ) ? get_post( $map[ $game['slug'] ] ) : null;
	if ( $post && DICEGEM_POST_TYPE !== $post->post_type ) {
		$post = null;
	}
	$hash    = md5( wp_json_encode( $game ) );
	$retired = $post && get_post_meta( $post->ID, '_dicegem_retired', true );
	if ( $post && ! $retired && get_post_meta( $post->ID, '_dicegem_hash', true ) === $hash ) {
		if ( ! get_post_thumbnail_id( $post->ID ) ) {
			dicegem_import_cover( $post->ID, $game ); // Downloads turned on later, or an earlier download failed.
		}
		return '';
	}
	// Any change the owner made (text, status, slug) sets post_modified; from then on only the data is refreshed.
	$edited = $post && dicegem_page_edited( $post );
	$data   = $edited ? array() : array(
		'post_title'   => wp_strip_all_tags( $game['title'] ),
		'post_name'    => $game['slug'],
		'post_excerpt' => wp_strip_all_tags( $game['description'] ),
		'post_content' => dicegem_page_content( $game ),
	);
	if ( $retired ) {
		$data['post_status'] = 'publish';
	}
	if ( $post ) {
		$id = $post->ID;
		if ( $edited ) {
			update_post_meta( $id, '_dicegem_edited', 1 );
		}
		if ( $data && is_wp_error( wp_update_post( wp_slash( array( 'ID' => $id ) + $data ), true ) ) ) {
			return '';
		}
	} else {
		$id = wp_insert_post(
			wp_slash(
				$data + array(
					'post_type'      => DICEGEM_POST_TYPE,
					'post_status'    => 'publish',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return '';
		}
	}
	if ( $data ) {
		update_post_meta( $id, '_dicegem_imported', get_post_field( 'post_modified_gmt', $id, 'raw' ) );
	}
	if ( ! $edited ) {
		wp_set_object_terms( $id, $game['category'], DICEGEM_TAXONOMY );
	}
	delete_post_meta( $id, '_dicegem_retired' );
	foreach ( array( 'slug', 'play_url', 'url', 'orientation' ) as $key ) {
		update_post_meta( $id, '_dicegem_' . $key, $game[ $key ] );
	}
	update_post_meta( $id, '_dicegem_hash', $hash );
	dicegem_import_cover( $id, $game );
	$map[ $game['slug'] ] = $id;
	return $post ? 'updated' : 'created';
}

/**
 * Sets pages of games that left the catalog (or the allowed set) to draft; they come back when the game does.
 *
 * @param int[] $map   Slug => post ID.
 * @param array $games Games this site may show.
 */
function dicegem_retire_pages( array $map, array $games ) {
	foreach ( array_diff_key( $map, array_flip( array_column( $games, 'slug' ) ) ) as $id ) {
		if ( 'publish' !== get_post_status( $id ) ) {
			continue;
		}
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		update_post_meta( $id, '_dicegem_retired', 1 );
		update_post_meta( $id, '_dicegem_imported', get_post_field( 'post_modified_gmt', $id, 'raw' ) );
	}
}

/**
 * Imports one batch of games; the first batch refreshes the catalog, the last one retires missing games.
 *
 * @param int $offset Position in the catalog to start from.
 * @param int $limit  Games per batch.
 * @return array{created: int, updated: int, offset: int, total: int, done: bool}
 */
function dicegem_import_batch( $offset, $limit = DICEGEM_BATCH ) {
	if ( 0 === $offset ) {
		dicegem_refresh_catalog();
	}
	$games = array_values( dicegem_page_games() );
	$total = count( $games );
	$map   = dicegem_page_map();
	$stats = array(
		'created' => 0,
		'updated' => 0,
	);
	foreach ( array_slice( $games, $offset, $limit ) as $game ) {
		$result = dicegem_import_game( $game, $map );
		if ( '' !== $result ) {
			++$stats[ $result ];
		}
	}
	update_option( DICEGEM_PAGES, $map );
	$done = $offset + $limit >= $total;
	if ( $done && $total ) {
		dicegem_retire_pages( $map, $games );
		update_option( DICEGEM_SYNCED, time(), false );
	}
	return $stats + array(
		'offset' => min( $offset + $limit, $total ),
		'total'  => $total,
		'done'   => $done,
	);
}

/**
 * Cron: imports a batch and books the next one a little later until the catalog is done.
 *
 * @param int $offset Position to continue from; 0 for the daily run.
 */
function dicegem_cron_sync( $offset = 0 ) {
	if ( ! dicegem_pages_enabled() ) {
		return;
	}
	$result = dicegem_import_batch( (int) $offset, 25 );
	if ( ! $result['done'] ) {
		wp_schedule_single_event( time() + 30, DICEGEM_CRON, array( $result['offset'] ) );
	}
}
add_action( DICEGEM_CRON, 'dicegem_cron_sync' );
