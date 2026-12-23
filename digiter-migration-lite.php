<?php
/**
 * Plugin Name: Digiter Migration Lite
 * Plugin URI: https://digiter.org/digiter-shop-documentation/digiter-migration-pro/
 * Description: Create portable database and wp-content ZIP backups for manual WordPress migration, with a guided restore checklist.
 * Version: 1.0.2
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Author: Digiter
 * Author URI: https://digiter.org/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: digiter-migration-lite
 *
 * @package DigiterMigrationLite
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-dgmlt-backup.php';
require_once __DIR__ . '/includes/class-dgmlt-admin.php';
DGMLT_Admin::boot();
add_action( 'dgmlt_cleanup', array( 'DGMLT_Backup', 'cleanup' ) );
register_deactivation_hook( __FILE__, array( 'DGMLT_Backup', 'deactivate' ) );
