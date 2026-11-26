<?php
/**
 * Admin page (DiceGem Games menu): Start, Games and Settings tabs, catalog consent and refresh, game pages tools and privacy text.
 *
 * @package DiceGem_Games
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the setting and the privacy text.
 */
function dicegem_admin_init() {
	register_setting(
		'dicegem_games',
		DICEGEM_OPTION,
		array(
			'type'              => 'object',
			'sanitize_callback' => 'dicegem_sanitize_settings',
		)
	);
	wp_add_privacy_policy_content(
		__( 'DiceGem Games', 'dicegem-games' ),
		wp_kses_post( wpautop( dicegem_privacy_text() ) )
	);
}
add_action( 'admin_init', 'dicegem_admin_init' );

/**
 * Suggested privacy policy text.
 *
 * @return string Plain text paragraphs.
 */
function dicegem_privacy_text() {
	return __( 'This site embeds games from DiceGem (dicegem.com). When you play an embedded game, it is loaded from play.dicegem.com, which receives your IP address and browser details like any website. The games send anonymous play events (game loaded, started, ended) together with this site\'s address and its publisher ID. No account, name or email is collected.', 'dicegem-games' )
		. "\n\n"
		/* translators: 1: privacy policy URL, 2: terms of service URL. */
		. sprintf( __( 'DiceGem privacy policy: %1$s. Terms of service: %2$s.', 'dicegem-games' ), 'https://dicegem.com/privacy-policy/', 'https://dicegem.com/terms-of-service/' );
}

/**
 * Cleans submitted settings; an invalid publisher ID keeps the previous value, and so do the two lists the
 * settings form does not carry (they are edited on the Games tab).
 *
 * @param mixed $input Submitted values.
 * @return array Clean settings.
 */
function dicegem_sanitize_settings( $input ) {
	$input  = is_array( $input ) ? $input : array();
	$old    = dicegem_settings();
	$pub_id = isset( $input['pub_id'] ) ? sanitize_text_field( $input['pub_id'] ) : '';
	if ( '' !== $pub_id && ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $pub_id ) ) {
		add_settings_error( DICEGEM_OPTION, 'dicegem_pub_id', __( 'Publisher ID may only contain letters, numbers, "-" and "_" (up to 64). The previous value was kept.', 'dicegem-games' ) );
		$pub_id = $old['pub_id'];
	}
	$ratio   = isset( $input['ratio'] ) ? (string) $input['ratio'] : '';
	$slug    = isset( $input['pages_slug'] ) ? sanitize_title( $input['pages_slug'] ) : '';
	$slugs   = function ( $value ) {
		$value = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		return array_values( array_unique( array_filter( array_map( 'sanitize_title', $value ) ) ) );
	};
	return array(
		'pub_id'           => $pub_id,
		'credit'           => ! empty( $input['credit'] ),
		'casino'           => ! empty( $input['casino'] ),
		'ratio'            => in_array( $ratio, DICEGEM_RATIOS, true ) ? $ratio : '16:10',
		'click_to_play'    => ! empty( $input['click_to_play'] ),
		'pages'            => ! empty( $input['pages'] ),
		'pages_slug'       => '' === $slug ? 'games' : $slug,
		'pages_categories' => $slugs( isset( $input['pages_categories'] ) ? $input['pages_categories'] : $old['pages_categories'] ),
		'pages_exclude'    => $slugs( isset( $input['pages_exclude'] ) ? $input['pages_exclude'] : $old['pages_exclude'] ),
		'covers'           => ! empty( $input['covers'] ),
	);
}

/**
 * Opens a settings row: the label and one line of help. The caller prints the control and closes the row.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $help  One line under the label.
 * @param string $class Extra class of the row.
 */
function dicegem_row_open( $key, $label, $help, $class = '' ) {
	printf(
		'<div class="dicegem-row %4$s"><div class="dicegem-row__text"><label for="dicegem_%1$s">%2$s</label><p id="dicegem_%1$s-help">%3$s</p></div>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_html( $help ),
		esc_attr( $class )
	);
}

/**
 * A settings row with an on/off switch.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $help  One line under the label.
 */
function dicegem_switch_row( $key, $label, $help ) {
	dicegem_row_open( $key, $label, $help );
	printf(
		'<input type="checkbox" class="dicegem-switch" role="switch" id="dicegem_%1$s" name="%2$s[%1$s]" value="1" aria-describedby="dicegem_%1$s-help"%3$s></div>',
		esc_attr( $key ),
		esc_attr( DICEGEM_OPTION ),
		checked( dicegem_settings()[ $key ], true, false )
	);
}

/**
 * Address of the plugin's admin page.
 *
 * @param string $tab Tab to open.
 * @return string URL.
 */
function dicegem_admin_url( $tab = 'start' ) {
	return admin_url( 'admin.php?page=dicegem-games' . ( 'start' === $tab ? '' : '&tab=' . $tab ) );
}

/**
 * Tabs of the admin page.
 *
 * @return string[] Tab key => label.
 */
function dicegem_admin_tabs() {
	return array(
		'start'    => __( 'Start', 'dicegem-games' ),
		'games'    => __( 'Games', 'dicegem-games' ),
		'settings' => __( 'Settings', 'dicegem-games' ),
	);
}

/**
 * Loads the admin style and script on the plugin's page only.
 *
 * @param string $hook Current admin page.
 */
function dicegem_admin_assets( $hook ) {
	if ( 'toplevel_page_dicegem-games' !== $hook ) {
		return;
	}
	$chosen     = dicegem_settings()['pages_categories'];
	$categories = array();
	foreach ( dicegem_categories() as $slug => $name ) {
		$categories[ $slug ] = ! $chosen || in_array( $slug, $chosen, true );
	}
	wp_enqueue_style( 'dicegem-games-admin', DICEGEM_URL . 'assets/admin.css', array( 'dicegem-games' ), DICEGEM_VERSION );
	wp_enqueue_script( 'dicegem-games-admin', DICEGEM_URL . 'assets/admin.js', array(), DICEGEM_VERSION, true );
	wp_add_inline_script(
		'dicegem-games-admin',
		'window.dicegemAdmin = ' . wp_json_encode(
			array(
				'url'      => admin_url( 'admin-ajax.php' ),
				/* translators: 1: games done, 2: games in total. */
				'progress' => __( '%1$d of %2$d games', 'dicegem-games' ),
				/* translators: 1: pages created, 2: pages updated. */
				'done'     => __( 'Done: %1$d pages created, %2$d updated.', 'dicegem-games' ),
				'error'    => __( 'The import stopped. Reload the page and try again; games already imported are kept.', 'dicegem-games' ),
				'copied'      => __( 'Copied', 'dicegem-games' ),
				'failed'      => __( 'That did not save. Reload the page and try again.', 'dicegem-games' ),
				/* translators: %d: number of games. */
				'shownOne'    => __( '%d game', 'dicegem-games' ),
				/* translators: %d: number of games. */
				'shownMany'   => __( '%d games', 'dicegem-games' ),
				'nonce'       => wp_create_nonce( 'dicegem_games' ),
				'importNonce' => wp_create_nonce( 'dicegem_import' ),
				'categories'  => $categories,
			)
		) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'dicegem_admin_assets' );

/**
 * Adds the DiceGem Games menu. Priority 9: the game pages list (the post type's own entry) lands right under Start.
 */
function dicegem_admin_menu() {
	add_menu_page(
		__( 'DiceGem Games', 'dicegem-games' ),
		__( 'DiceGem Games', 'dicegem-games' ),
		'manage_options',
		'dicegem-games',
		'dicegem_admin_page',
		'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZmlsbC1ydWxlPSJldmVub2RkIiBkPSJNMTIgMS41IDIyLjUgOSAxMiAyMi41IDEuNSA5Wm0wIDYuNmEyLjQgMi40IDAgMSAwIDAgNC44IDIuNCAyLjQgMCAwIDAgMC00LjhaIi8+PC9zdmc+',
		58
	);
	add_submenu_page( 'dicegem-games', __( 'DiceGem Games', 'dicegem-games' ), __( 'Start', 'dicegem-games' ), 'manage_options', 'dicegem-games', 'dicegem_admin_page' );
}
add_action( 'admin_menu', 'dicegem_admin_menu', 9 );

/**
 * Adds the game categories screen under the menu, after the game pages list.
 */
function dicegem_admin_menu_categories() {
	if ( dicegem_pages_enabled() ) {
		add_submenu_page( 'dicegem-games', __( 'Game categories', 'dicegem-games' ), __( 'Game categories', 'dicegem-games' ), 'manage_categories', 'edit-tags.php?taxonomy=' . DICEGEM_TAXONOMY . '&amp;post_type=' . DICEGEM_POST_TYPE );
	}
}
add_action( 'admin_menu', 'dicegem_admin_menu_categories', 11 );

/**
 * Keeps the DiceGem Games menu open on the game categories screen.
 *
 * @param string $file Parent menu file.
 * @return string
 */
function dicegem_parent_file( $file ) {
	$screen = get_current_screen();
	return $screen && DICEGEM_TAXONOMY === $screen->taxonomy ? 'dicegem-games' : $file;
}
add_filter( 'parent_file', 'dicegem_parent_file' );

/**
 * Opens the Start tab once after the plugin is activated on its own.
 */
function dicegem_activation_redirect() {
	if ( ! get_option( DICEGEM_ACTIVATED ) ) {
		return;
	}
	delete_option( DICEGEM_ACTIVATED );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a single activation from a bulk one.
	if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_safe_redirect( dicegem_admin_url() );
	exit;
}
add_action( 'admin_init', 'dicegem_activation_redirect' );

/**
 * One line about the catalog copy in use.
 *
 * @return string Plain text.
 */
function dicegem_catalog_status() {
	$backup = dicegem_backup();
	if ( ! $backup['time'] ) {
		return __( 'The catalog has not been downloaded yet.', 'dicegem-games' );
	}
	$count = count( $backup['games'] );
	/* translators: 1: number of games, 2: date and time. */
	return sprintf( _n( '%1$d game, last updated %2$s.', '%1$d games, last updated %2$s.', $count, 'dicegem-games' ), $count, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['time'] ) );
}

/**
 * Admin page: header, tabs and the current tab.
 */
function dicegem_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of tab.
	$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'start';
	$tabs    = dicegem_admin_tabs();
	if ( ! isset( $tabs[ $current ] ) ) {
		$current = 'start';
	}
	?>
	<div class="wrap dicegem-admin">
		<header class="dicegem-head">
			<h1 class="dicegem-head__title">
				<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#f2b01e" d="M12 1.5 22.5 9 12 22.5 1.5 9Z"/><circle fill="#150f33" cx="12" cy="10.5" r="2.4"/></svg>
				<?php esc_html_e( 'DiceGem Games', 'dicegem-games' ); ?>
			</h1>
			<p class="dicegem-head__lead"><?php esc_html_e( 'Free browser games for your site. No account, no key.', 'dicegem-games' ); ?></p>
			<nav class="dicegem-tabs" aria-label="<?php esc_attr_e( 'DiceGem Games sections', 'dicegem-games' ); ?>">
				<?php foreach ( $tabs as $tab => $label ) : ?>
					<a href="<?php echo esc_url( dicegem_admin_url( $tab ) ); ?>"<?php echo $tab === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</header>
		<hr class="wp-header-end">
		<?php
		settings_errors();
		if ( 'settings' === $current ) {
			dicegem_tab_settings();
		} elseif ( ! dicegem_connected() ) {
			echo '<div class="dicegem-panels">';
			dicegem_connect_panel();
			echo '</div>';
		} elseif ( 'games' === $current ) {
			dicegem_tab_games();
		} else {
			dicegem_tab_start();
		}
		?>
	</div>
	<?php
}

/**
 * Shown until an administrator agrees to download the catalog: what is sent to dicegem.com, and the button that starts it.
 */
function dicegem_connect_panel() {
	?>
	<section class="dicegem-panel dicegem-panel--feature">
		<h2><?php esc_html_e( 'Download the game catalog', 'dicegem-games' ); ?></h2>
		<p><?php esc_html_e( 'The list of games comes from dicegem.com. Nothing is sent to DiceGem until you press the button below.', 'dicegem-games' ); ?></p>
		<p>
			<?php
			printf(
				/* translators: %s: address of the game catalog. */
				esc_html__( 'After that, this site downloads %s now and again about twice a day. As with any request WordPress makes, DiceGem receives the address of this site and its WordPress version (in the User-Agent header) and the IP address of your server.', 'dicegem-games' ),
				'<code>' . esc_html( DICEGEM_CATALOG_URL ) . '</code>'
			);
			?>
		</p>
		<p>
			<a href="https://dicegem.com/privacy-policy/"><?php esc_html_e( 'DiceGem privacy policy', 'dicegem-games' ); ?></a> |
			<a href="https://dicegem.com/terms-of-service/"><?php esc_html_e( 'Terms of service', 'dicegem-games' ); ?></a>
		</p>
		<form class="dicegem-actions" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="dicegem_refresh">
			<?php wp_nonce_field( 'dicegem_refresh' ); ?>
			<button type="submit" id="dicegem-connect" class="dicegem-button dicegem-button--primary"><?php esc_html_e( 'Download the game catalog', 'dicegem-games' ); ?></button>
		</form>
	</section>
	<?php
}

/**
 * Start tab: the two ways to use the plugin.
 */
function dicegem_tab_start() {
	$games   = dicegem_games();
	$example = $games ? reset( $games ) : array(
		'slug'          => 'chess',
		'category_slug' => 'board-games',
	);
	$codes   = array(
		__( 'One game', 'dicegem-games' )        => sprintf( '[dicegem game="%s"]', $example['slug'] ),
		__( 'A grid of games', 'dicegem-games' ) => sprintf( '[dicegem_grid category="%s" count="6"]', $example['category_slug'] ),
	);
	$enabled = dicegem_pages_enabled();
	$stats   = dicegem_page_stats();
	$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$section = home_url( user_trailingslashit( dicegem_settings()['pages_slug'] ) );
	$rows    = array(
		__( 'Published pages', 'dicegem-games' )   => number_format_i18n( $stats['published'] ),
		__( 'Draft pages', 'dicegem-games' )       => number_format_i18n( $stats['drafts'] ),
		__( 'Covers downloaded', 'dicegem-games' ) => number_format_i18n( $stats['covers'] ) . ( $stats['errors'] ? ' ' . sprintf(
			/* translators: %s: list of game slugs. */
			__( '(failed: %s)', 'dicegem-games' ),
			implode( ', ', array_slice( $stats['errors'], 0, 10 ) )
		) : '' ),
		__( 'Last sync', 'dicegem-games' )         => $stats['synced'] ? wp_date( $format, $stats['synced'] ) : __( 'Never', 'dicegem-games' ),
		__( 'Next daily sync', 'dicegem-games' )   => $stats['next'] ? wp_date( $format, $stats['next'] ) : __( 'Not scheduled', 'dicegem-games' ),
	);
	$update  = __( 'Update game pages', 'dicegem-games' );
	$index   = 0;
	?>
	<div class="dicegem-panels">
		<section class="dicegem-panel">
			<h2><?php esc_html_e( 'Add a game to a post or page', 'dicegem-games' ); ?></h2>
			<p><?php esc_html_e( 'Paste a shortcode where the game should appear. In the block editor, add the "DiceGem game" block and pick a game from the list.', 'dicegem-games' ); ?></p>
			<?php foreach ( $codes as $label => $code ) : ?>
				<div class="dicegem-snippet">
					<span class="dicegem-snippet__label"><?php echo esc_html( $label ); ?></span>
					<div class="dicegem-code">
						<code id="dicegem-code-<?php echo esc_attr( ++$index ); ?>"><?php echo esc_html( $code ); ?></code>
						<button type="button" class="dicegem-button dicegem-button--copy" data-dicegem-copy="dicegem-code-<?php echo esc_attr( $index ); ?>"><?php esc_html_e( 'Copy', 'dicegem-games' ); ?></button>
					</div>
				</div>
			<?php endforeach; ?>
			<div class="dicegem-actions">
				<a class="dicegem-button dicegem-button--ghost" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>"><?php esc_html_e( 'Write a post with a game', 'dicegem-games' ); ?></a>
			</div>
		</section>
		<section class="dicegem-panel dicegem-panel--feature">
			<h2><?php esc_html_e( 'Build a games section', 'dicegem-games' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: address of the games section. */
					esc_html__( 'One page for every game at %s, with an archive and category pages. New games are added once a day, and pages you edit keep your changes.', 'dicegem-games' ),
					'<code>' . esc_html( $section ) . '</code>'
				);
				?>
			</p>
			<dl class="dicegem-stats" id="dicegem-stats"<?php echo $enabled || $stats['published'] || $stats['drafts'] ? '' : ' hidden'; ?>>
				<?php foreach ( $rows as $label => $value ) : ?>
					<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<?php if ( $stats['trashed'] ) : ?>
				<form class="dicegem-trash" id="dicegem-restore" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="dicegem_restore_pages">
					<?php wp_nonce_field( 'dicegem_restore_pages' ); ?>
					<p>
						<?php
						/* translators: %d: number of pages. */
						echo esc_html( sprintf( _n( '%d game page is in the trash. Updates leave pages in the trash alone.', '%d game pages are in the trash. Updates leave pages in the trash alone.', $stats['trashed'], 'dicegem-games' ), $stats['trashed'] ) );
						?>
					</p>
					<button type="submit" class="dicegem-button dicegem-button--ghost dicegem-button--small"><?php esc_html_e( 'Restore from the trash', 'dicegem-games' ); ?></button>
				</form>
			<?php endif; ?>
			<form class="dicegem-actions" id="dicegem-import" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="dicegem_import">
				<input type="hidden" name="enable" value="1">
				<?php wp_nonce_field( 'dicegem_import' ); ?>
				<button type="submit" class="dicegem-button dicegem-button--primary" data-update="<?php echo esc_attr( $update ); ?>"><?php echo esc_html( $enabled ? $update : __( 'Create the games section', 'dicegem-games' ) ); ?></button>
				<a class="dicegem-button dicegem-button--ghost dicegem-section__open" href="<?php echo esc_url( $section ); ?>"<?php echo $enabled ? '' : ' hidden'; ?>><?php esc_html_e( 'Open the games section', 'dicegem-games' ); ?></a>
				<progress hidden max="1" value="0"></progress>
				<p class="dicegem-import__status" role="status"></p>
			</form>
		</section>
	</div>
	<p class="dicegem-foot">
		<?php echo esc_html( dicegem_catalog_status() ); ?>
		<a href="<?php echo esc_url( dicegem_admin_url( 'games' ) ); ?>"><?php esc_html_e( 'Browse the games', 'dicegem-games' ); ?></a>
	</p>
	<?php
}

/**
 * Games tab: every game with its cover, a preview, its shortcode and, while game pages are on, its page switch.
 */
function dicegem_tab_games() {
	$games      = dicegem_games();
	$enabled    = dicegem_pages_enabled();
	$with_page  = dicegem_page_games();
	$excluded   = array_flip( dicegem_settings()['pages_exclude'] );
	$chosen     = dicegem_settings()['pages_categories'];
	$categories = dicegem_categories();
	if ( ! $games ) {
		?>
		<section class="dicegem-panel">
			<h2><?php esc_html_e( 'No games yet', 'dicegem-games' ); ?></h2>
			<p><?php esc_html_e( 'The game catalog could not be downloaded. Open Settings and click "Refresh catalog now".', 'dicegem-games' ); ?></p>
		</section>
		<?php
		return;
	}
	?>
	<div class="dicegem-toolbar">
		<label class="screen-reader-text" for="dicegem-search"><?php esc_html_e( 'Search games', 'dicegem-games' ); ?></label>
		<input type="search" id="dicegem-search" class="dicegem-search" placeholder="<?php esc_attr_e( 'Search games', 'dicegem-games' ); ?>" autocomplete="off">
		<div class="dicegem-chips" role="group" aria-label="<?php esc_attr_e( 'Categories', 'dicegem-games' ); ?>">
			<button type="button" class="dicegem-chip" data-dicegem-category="" aria-pressed="true"><?php esc_html_e( 'All', 'dicegem-games' ); ?></button>
			<?php foreach ( $categories as $slug => $name ) : ?>
				<button type="button" class="dicegem-chip" data-dicegem-category="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $name ); ?></button>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="dicegem-listhead">
		<p id="dicegem-count" role="status"></p>
		<?php if ( $enabled ) : ?>
			<div class="dicegem-bulk" id="dicegem-bulk" hidden>
				<span id="dicegem-bulk-label"><?php esc_html_e( 'Pages for this category', 'dicegem-games' ); ?></span>
				<button type="button" class="dicegem-switch" role="switch" aria-checked="true" aria-labelledby="dicegem-bulk-label"></button>
				<progress hidden max="1" value="0"></progress>
			</div>
		<?php else : ?>
			<p class="dicegem-hint">
				<?php esc_html_e( 'Want a page on your site for each game?', 'dicegem-games' ); ?>
				<a href="<?php echo esc_url( dicegem_admin_url() ); ?>"><?php esc_html_e( 'Create the games section', 'dicegem-games' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
	<p class="dicegem-import__status" id="dicegem-bulk-status" role="status"></p>
	<ul class="dicegem-games">
		<?php foreach ( $games as $slug => $game ) : ?>
			<?php
			$slug        = (string) $slug;
			$category_on = ! $chosen || in_array( $game['category_slug'], $chosen, true );
			?>
			<li data-title="<?php echo esc_attr( strtolower( $game['title'] ) ); ?>" data-category="<?php echo esc_attr( $game['category_slug'] ); ?>"<?php echo isset( $excluded[ $slug ] ) ? ' data-excluded' : ''; ?>>
				<button type="button" class="dicegem-games__cover" data-dicegem-play="<?php echo esc_url( dicegem_play_src( $game ) ); ?>" data-frame-style="<?php echo esc_attr( dicegem_frame_style( $game ) ); ?>" data-title="<?php echo esc_attr( $game['title'] ); ?>"<?php echo dicegem_is_casino( $game ) ? ' data-casino' : ''; ?>>
					<?php echo dicegem_cover( $game ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside dicegem_cover(). ?>
					<span class="screen-reader-text">
						<?php
						/* translators: %s: game title. */
						echo esc_html( sprintf( __( 'Preview %s', 'dicegem-games' ), $game['title'] ) );
						?>
					</span>
				</button>
				<div class="dicegem-games__body">
					<strong><?php echo esc_html( $game['title'] ); ?></strong>
					<span><?php echo esc_html( $game['category'] ); ?></span>
				</div>
				<div class="dicegem-games__tools">
					<button type="button" class="dicegem-button dicegem-button--ghost dicegem-button--small" data-dicegem-copy="<?php echo esc_attr( sprintf( '[dicegem game="%s"]', $slug ) ); ?>"><?php esc_html_e( 'Copy shortcode', 'dicegem-games' ); ?></button>
					<?php if ( $enabled ) : ?>
						<label class="dicegem-games__page">
							<?php esc_html_e( 'Page', 'dicegem-games' ); ?>
							<button type="button" class="dicegem-switch" role="switch" data-dicegem-page="<?php echo esc_attr( $slug ); ?>" aria-checked="<?php echo isset( $with_page[ $slug ] ) ? 'true' : 'false'; ?>"<?php disabled( ! $category_on ); ?>></button>
						</label>
					<?php endif; ?>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<p id="dicegem-empty" class="dicegem-hint" hidden><?php esc_html_e( 'No games match. Try another word or category.', 'dicegem-games' ); ?></p>
	<dialog class="dicegem-preview" id="dicegem-preview" aria-labelledby="dicegem-preview-title">
		<div class="dicegem-preview__bar">
			<strong class="dicegem-preview__title" id="dicegem-preview-title"></strong>
			<button type="button" class="dicegem-button dicegem-button--ghost dicegem-button--small" data-dicegem-close><?php esc_html_e( 'Close', 'dicegem-games' ); ?></button>
		</div>
		<?php
		echo dicegem_frame( '', '', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside dicegem_frame().
		if ( dicegem_settings()['casino'] ) {
			echo dicegem_casino_note( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside dicegem_casino_note().
		}
		?>
	</dialog>
	<?php
}

/**
 * Settings tab: the settings in four groups, then the catalog and the delete tool.
 */
function dicegem_tab_settings() {
	$settings = dicegem_settings();
	?>
	<form action="options.php" method="post">
		<?php settings_fields( 'dicegem_games' ); ?>
		<div class="dicegem-panels">
			<section class="dicegem-panel">
				<h2><?php esc_html_e( 'Appearance', 'dicegem-games' ); ?></h2>
				<?php dicegem_row_open( 'ratio', __( 'Default aspect ratio', 'dicegem-games' ), __( 'For landscape games without a ratio of their own. Portrait games use 4:5.', 'dicegem-games' ) ); ?>
					<select id="dicegem_ratio" name="<?php echo esc_attr( DICEGEM_OPTION ); ?>[ratio]" aria-describedby="dicegem_ratio-help">
						<?php foreach ( DICEGEM_RATIOS as $ratio ) : ?>
							<option value="<?php echo esc_attr( $ratio ); ?>"<?php selected( $settings['ratio'], $ratio ); ?>><?php echo esc_html( $ratio ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php dicegem_switch_row( 'click_to_play', __( 'Play button first', 'dicegem-games' ), __( 'Shows the cover and loads the game when the visitor presses Play, so your pages load faster.', 'dicegem-games' ) ); ?>
				<?php dicegem_switch_row( 'credit', __( 'Credit link', 'dicegem-games' ), __( 'Shows "Play more free games on DiceGem" under games and grids. The games work the same either way.', 'dicegem-games' ) ); ?>
			</section>
			<section class="dicegem-panel">
				<h2><?php esc_html_e( 'Content', 'dicegem-games' ); ?></h2>
				<?php
				dicegem_switch_row( 'casino', __( 'Casino-style games', 'dicegem-games' ), __( 'Slots, roulette, blackjack and similar. Virtual credits only, no real money; an 18+ note is shown under them.', 'dicegem-games' ) );
				dicegem_switch_row( 'covers', __( 'Download covers', 'dicegem-games' ), __( 'Saves the cover of each game page in your media library. When off, covers load from dicegem.com.', 'dicegem-games' ) );
				?>
			</section>
			<section class="dicegem-panel">
				<h2><?php esc_html_e( 'Games section', 'dicegem-games' ); ?></h2>
				<?php
				dicegem_switch_row( 'pages', __( 'A page for each game', 'dicegem-games' ), __( 'Adds game pages, a games archive and category pages to this site. New games arrive once a day.', 'dicegem-games' ) );
				dicegem_row_open( 'pages_slug', __( 'Address', 'dicegem-games' ), __( 'Where the game pages live. Changing it moves every game page.', 'dicegem-games' ), 'dicegem-row--stack' );
				?>
					<div class="dicegem-address">
						<code><?php echo esc_html( home_url( '/' ) ); ?></code>
						<input type="text" id="dicegem_pages_slug" name="<?php echo esc_attr( DICEGEM_OPTION ); ?>[pages_slug]" value="<?php echo esc_attr( $settings['pages_slug'] ); ?>" maxlength="64" aria-describedby="dicegem_pages_slug-help">
						<code>/</code>
					</div>
				</div>
			</section>
			<section class="dicegem-panel">
				<h2><?php esc_html_e( 'Advanced', 'dicegem-games' ); ?></h2>
				<?php dicegem_row_open( 'pub_id', __( 'Publisher ID', 'dicegem-games' ), __( 'Only if DiceGem gave you one. It is added to game addresses so plays from your site can be counted.', 'dicegem-games' ), 'dicegem-row--stack' ); ?>
					<input type="text" id="dicegem_pub_id" name="<?php echo esc_attr( DICEGEM_OPTION ); ?>[pub_id]" value="<?php echo esc_attr( $settings['pub_id'] ); ?>" pattern="[A-Za-z0-9_\-]{1,64}" maxlength="64" aria-describedby="dicegem_pub_id-help">
				</div>
			</section>
		</div>
		<p class="dicegem-savebar"><button type="submit" id="submit" class="dicegem-button dicegem-button--primary"><?php esc_html_e( 'Save changes', 'dicegem-games' ); ?></button></p>
	</form>
	<div class="dicegem-panels">
		<?php
		if ( ! dicegem_connected() ) {
			dicegem_connect_panel();
		} else {
			?>
		<section class="dicegem-panel">
			<h2><?php esc_html_e( 'Game catalog', 'dicegem-games' ); ?></h2>
			<p>
				<?php echo esc_html( dicegem_catalog_status() ); ?>
				<?php esc_html_e( 'It refreshes itself twice a day.', 'dicegem-games' ); ?>
			</p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="dicegem_refresh">
				<?php wp_nonce_field( 'dicegem_refresh' ); ?>
				<button type="submit" id="dicegem-refresh" class="dicegem-button dicegem-button--ghost"><?php esc_html_e( 'Refresh catalog now', 'dicegem-games' ); ?></button>
			</form>
		</section>
			<?php
		}
		?>
		<?php if ( dicegem_pages_enabled() ) : ?>
			<section class="dicegem-panel">
				<h2><?php esc_html_e( 'Delete game pages', 'dicegem-games' ); ?></h2>
				<p><?php esc_html_e( 'Removes the game pages and the covers the plugin downloaded. Games embedded in your own posts stay.', 'dicegem-games' ); ?></p>
				<form class="dicegem-actions" id="dicegem-delete" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-confirm="<?php esc_attr_e( 'Delete all game pages and their downloaded covers? Visitors will get "page not found" for them until you create them again.', 'dicegem-games' ); ?>">
					<input type="hidden" name="action" value="dicegem_delete_pages">
					<?php wp_nonce_field( 'dicegem_delete_pages' ); ?>
					<label class="dicegem-check"><input type="checkbox" name="keep_edited" value="1" checked> <?php esc_html_e( 'Keep pages I edited', 'dicegem-games' ); ?></label>
					<button type="submit" class="dicegem-button dicegem-button--danger"><?php esc_html_e( 'Delete game pages', 'dicegem-games' ); ?></button>
				</form>
			</section>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Stores a notice for the next page view and returns to the admin page.
 *
 * @param string $tab     Tab to return to.
 * @param string $code    Notice code.
 * @param string $message Notice text.
 * @param string $type    'error' or 'success'.
 */
function dicegem_admin_redirect( $tab, $code, $message, $type = 'success' ) {
	add_settings_error( DICEGEM_OPTION, $code, $message, $type );
	set_transient( 'settings_errors', get_settings_errors(), 30 );
	wp_safe_redirect( add_query_arg( 'settings-updated', 1, dicegem_admin_url( $tab ) ) );
	exit;
}

/**
 * Changes some settings and keeps the rest.
 *
 * @param array $changes Setting key => new value.
 */
function dicegem_update_settings( array $changes ) {
	update_option( DICEGEM_OPTION, $changes + dicegem_settings() );
}

/**
 * Turns the game pages feature on (the "Create the games section" button).
 */
function dicegem_enable_pages() {
	dicegem_update_settings( array( 'pages' => true ) );
}

/**
 * Checks a Games tab request and returns the slug it names.
 *
 * @param string $field Request field holding a game or category slug.
 * @return string Slug.
 */
function dicegem_ajax_games_slug( $field ) {
	check_ajax_referer( 'dicegem_games' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	if ( ! dicegem_pages_enabled() ) {
		wp_send_json_error( __( 'Game pages are turned off.', 'dicegem-games' ), 400 );
	}
	return isset( $_POST[ $field ] ) ? sanitize_title( wp_unslash( $_POST[ $field ] ) ) : '';
}

/**
 * Ajax: gives one game a page or takes it away, at once.
 */
function dicegem_ajax_game_page() {
	$slug  = dicegem_ajax_games_slug( 'slug' );
	$games = dicegem_games();
	if ( ! isset( $games[ $slug ] ) ) {
		wp_send_json_error( __( 'Unknown game.', 'dicegem-games' ), 400 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in dicegem_ajax_games_slug().
	$exclude = array_merge( array_diff( dicegem_settings()['pages_exclude'], array( $slug ) ), empty( $_POST['on'] ) ? array( $slug ) : array() );
	dicegem_update_settings( array( 'pages_exclude' => $exclude ) );
	$allowed = dicegem_page_games();
	$map     = dicegem_page_map();
	if ( isset( $allowed[ $slug ] ) ) {
		dicegem_import_game( $allowed[ $slug ], $map );
		update_option( DICEGEM_PAGES, $map );
	} elseif ( isset( $map[ $slug ] ) ) {
		dicegem_retire_pages( array( $slug => $map[ $slug ] ), $allowed );
	}
	wp_send_json_success( array( 'on' => isset( $allowed[ $slug ] ) ) );
}
add_action( 'wp_ajax_dicegem_game_page', 'dicegem_ajax_game_page' );

/**
 * Ajax: turns game pages on or off for a whole category; the import that follows creates or drafts the pages.
 */
function dicegem_ajax_category_pages() {
	$category = dicegem_ajax_games_slug( 'category' );
	$all      = array_keys( dicegem_categories() );
	if ( ! in_array( $category, $all, true ) ) {
		wp_send_json_error( __( 'Unknown category.', 'dicegem-games' ), 400 );
	}
	$chosen = dicegem_settings()['pages_categories'];
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in dicegem_ajax_games_slug().
	$chosen = array_merge( array_diff( $chosen ? $chosen : $all, array( $category ) ), empty( $_POST['on'] ) ? array() : array( $category ) );
	$chosen = array_values( array_intersect( $all, $chosen ) );
	if ( ! $chosen ) {
		wp_send_json_error( __( 'At least one category keeps its pages. To remove every page, use "Delete game pages" in Settings.', 'dicegem-games' ), 400 );
	}
	// An empty list means every category, new ones included.
	dicegem_update_settings( array( 'pages_categories' => count( $chosen ) === count( $all ) ? array() : $chosen ) );
	wp_send_json_success();
}
add_action( 'wp_ajax_dicegem_category_pages', 'dicegem_ajax_category_pages' );

/**
 * Handles "Delete game pages".
 */
function dicegem_handle_delete_pages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	check_admin_referer( 'dicegem_delete_pages' );
	$deleted = dicegem_delete_pages( ! empty( $_POST['keep_edited'] ) );
	/* translators: %d: number of pages. */
	dicegem_admin_redirect( 'settings', 'dicegem_delete', sprintf( _n( '%d game page deleted.', '%d game pages deleted.', $deleted, 'dicegem-games' ), $deleted ) );
}
add_action( 'admin_post_dicegem_delete_pages', 'dicegem_handle_delete_pages' );

/**
 * Handles "Restore from the trash".
 */
function dicegem_handle_restore_pages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	check_admin_referer( 'dicegem_restore_pages' );
	$restored = dicegem_restore_pages();
	/* translators: %d: number of pages. */
	dicegem_admin_redirect( 'start', 'dicegem_restore', sprintf( _n( '%d game page restored.', '%d game pages restored.', $restored, 'dicegem-games' ), $restored ) );
}
add_action( 'admin_post_dicegem_restore_pages', 'dicegem_handle_restore_pages' );

/**
 * Ajax: imports one batch for the progress bar on the Start tab; the first one may turn the feature on.
 */
function dicegem_ajax_import() {
	check_ajax_referer( 'dicegem_import' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	if ( ! dicegem_pages_enabled() ) {
		if ( empty( $_POST['enable'] ) ) {
			wp_send_json_error( __( 'Game pages are turned off.', 'dicegem-games' ), 400 );
		}
		dicegem_enable_pages();
	}
	wp_send_json_success( dicegem_import_batch( isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0 ) );
}
add_action( 'wp_ajax_dicegem_import', 'dicegem_ajax_import' );

/**
 * Without JavaScript the button starts the import in the background (WP-Cron).
 */
function dicegem_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	check_admin_referer( 'dicegem_import' );
	if ( ! dicegem_pages_enabled() ) {
		dicegem_enable_pages();
	}
	wp_schedule_single_event( time() - 1, DICEGEM_CRON, array( 0 ) );
	spawn_cron();
	dicegem_admin_redirect( 'start', 'dicegem_import', __( 'The import runs in the background. Reload this page in a few minutes to see the result.', 'dicegem-games' ) );
}
add_action( 'admin_post_dicegem_import', 'dicegem_handle_import' );

/**
 * Handles "Download the game catalog" (the administrator's agreement, recorded here) and "Refresh catalog now".
 */
function dicegem_handle_refresh() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'dicegem-games' ), 403 );
	}
	check_admin_referer( 'dicegem_refresh' );
	$tab = dicegem_connected() ? 'settings' : 'start';
	update_option( DICEGEM_CONNECTED, 1 );
	$games = dicegem_refresh_catalog();
	if ( null === $games ) {
		dicegem_admin_redirect( $tab, 'dicegem_refresh', __( 'The catalog could not be downloaded; the last good copy is still in use.', 'dicegem-games' ), 'error' );
	}
	/* translators: %d: number of games. */
	dicegem_admin_redirect( $tab, 'dicegem_refresh', sprintf( _n( 'Catalog refreshed: %d game.', 'Catalog refreshed: %d games.', count( $games ), 'dicegem-games' ), count( $games ) ) );
}
add_action( 'admin_post_dicegem_refresh', 'dicegem_handle_refresh' );

/**
 * Adds a Settings link on the Plugins screen.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function dicegem_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( dicegem_admin_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'dicegem-games' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( DICEGEM_FILE ), 'dicegem_action_links' );
