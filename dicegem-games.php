<?php
/**
 * Plugin Name:       DiceGem Games
 * Plugin URI:        https://dicegem.com/developers/
 * Description:       Free HTML5 games from DiceGem: embed one with a shortcode or block, or add a whole games section with a page per game. No sign-up.
 * Version:           1.3.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            DiceGem
 * Author URI:        https://dicegem.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dicegem-games
 *
 * @package DiceGem_Games
 */

defined( 'ABSPATH' ) || exit;

define( 'DICEGEM_VERSION', '1.3.1' );
define( 'DICEGEM_FILE', __FILE__ );
define( 'DICEGEM_DIR', plugin_dir_path( __FILE__ ) );
define( 'DICEGEM_URL', plugin_dir_url( __FILE__ ) );

require_once DICEGEM_DIR . 'includes/catalog.php';
require_once DICEGEM_DIR . 'includes/render.php';
require_once DICEGEM_DIR . 'includes/blocks.php';
require_once DICEGEM_DIR . 'includes/pages.php';

if ( is_admin() ) {
	require_once DICEGEM_DIR . 'includes/admin.php';
}
