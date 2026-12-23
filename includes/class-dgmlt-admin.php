<?php
/** Administrator-only controls. @package DigiterMigrationLite */
defined( 'ABSPATH' ) || exit;

final class DGMLT_Admin {
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_dgmlt_backup', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_dgmlt_download', array( __CLASS__, 'download' ) );
		add_filter( 'plugin_action_links_digiter-migration-lite/digiter-migration-lite.php', array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=digiter-migration-lite' ) ) . '">' . esc_html__( 'Backups', 'digiter-migration-lite' ) . '</a>';
			$links[] = '<a href="https://digiter.org/shop/?product=digiter-migration-pro" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Buy Full version', 'digiter-migration-lite' ) . '</a>';
		}
		return $links;
	}

	public static function menu() {
		add_menu_page( __( 'Digiter Migration Lite', 'digiter-migration-lite' ), __( 'Migration Lite', 'digiter-migration-lite' ), 'manage_options', 'digiter-migration-lite', array( __CLASS__, 'page' ), 'dashicons-migrate', 80 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_digiter-migration-lite' !== $hook ) { return; }
		$main = dirname( __DIR__ ) . '/digiter-migration-lite.php';
		wp_enqueue_style( 'dgmlt-admin', plugins_url( 'assets/admin.css', $main ), array(), '1.0.3' );
		wp_enqueue_script( 'dgmlt-admin', plugins_url( 'assets/admin.js', $main ), array( 'wp-i18n' ), '1.0.3', true );
		wp_set_script_translations( 'dgmlt-admin', 'digiter-migration-lite' );
		wp_localize_script( 'dgmlt-admin', 'dgmltConfig', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'dgmlt_backup' ) ) );
	}

	private static function authorize() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'digiter-migration-lite' ), '', array( 'response' => 403 ) );
		}
	}

	public static function ajax() {
		self::authorize();
		check_ajax_referer( 'dgmlt_backup', 'nonce' );
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		try {
			if ( 'start' === $operation ) {
				$job = DGMLT_Backup::create();
			} elseif ( 'step' === $operation ) {
				$job = DGMLT_Backup::step( $id );
			} elseif ( 'remove' === $operation ) {
				DGMLT_Backup::owned( $id, true );
				DGMLT_Backup::remove( $id );
				wp_send_json_success( array( 'removed' => true ) );
			} else {
				throw new RuntimeException( esc_html__( 'Unknown backup operation.', 'digiter-migration-lite' ) );
			}
			wp_send_json_success( array_intersect_key( $job, array_flip( array( 'id', 'phase', 'rows', 'files', 'skipped', 'error', 'table' ) ) ) );
		} catch ( Throwable $error ) {
			wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
		}
	}

	public static function download() {
		self::authorize();
		check_admin_referer( 'dgmlt_download' );
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		try {
			$job = DGMLT_Backup::owned( $id );
			if ( 'done' !== $job['phase'] ) {
				throw new RuntimeException( esc_html__( 'Only completed backups can be downloaded.', 'digiter-migration-lite' ) );
			}
			$lock = DGMLT_Backup::lock( $id );
			$path = DGMLT_Backup::directory( $id ) . '/backup.zip';
			if ( ! is_file( $path ) || is_link( $path ) ) {
				DGMLT_Backup::unlock( $lock );
				throw new RuntimeException( esc_html__( 'The backup file is unavailable. Create a new backup.', 'digiter-migration-lite' ) );
			}
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="digiter-migration-lite-' . gmdate( 'Y-m-d-His', $job['created'] ) . '.zip"' );
			header( 'Content-Length: ' . filesize( $path ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile, WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary download after capability, nonce, ownership, completion and path checks; escaping corrupts the archive.
			readfile( $path );
			DGMLT_Backup::unlock( $lock );
			exit;
		} catch ( Throwable $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 400 ) );
		}
	}

	public static function page() {
		self::authorize();
		?>
		<div class="wrap dgmlt">
			<header class="dgmlt-hero">
				<div><span class="dgmlt-label">DIGITER · <?php esc_html_e( 'FREE EDITION', 'digiter-migration-lite' ); ?></span><h1>Digiter Migration Lite</h1><p><?php esc_html_e( 'Your database. Your content. A portable backup you control.', 'digiter-migration-lite' ); ?></p><div class="dgmlt-badges"><span><?php esc_html_e( 'Portable ZIP', 'digiter-migration-lite' ); ?></span><span><?php esc_html_e( 'Local processing', 'digiter-migration-lite' ); ?></span><span><?php esc_html_e( 'No license required', 'digiter-migration-lite' ); ?></span></div></div>
				<img src="<?php echo esc_url( plugins_url( 'assets/migration-icon.webp', dirname( __DIR__ ) . '/digiter-migration-lite.php' ) ); ?>" alt="" width="180" height="180">
			</header>
			<nav class="dgmlt-nav"><a href="#dgmlt-backup"><?php esc_html_e( 'Backup', 'digiter-migration-lite' ); ?></a><a href="#dgmlt-restore"><?php esc_html_e( 'Restore instructions', 'digiter-migration-lite' ); ?></a><a href="#dgmlt-full"><?php esc_html_e( 'Full version', 'digiter-migration-lite' ); ?></a></nav>
			<div class="dgmlt-grid">
			<section class="dgmlt-card" id="dgmlt-backup"><h2><?php esc_html_e( 'Create a manual migration backup', 'digiter-migration-lite' ); ?></h2><p><?php esc_html_e( 'Export this site’s database tables and wp-content files into a standard ZIP. The ZIP includes numbered SQL files, a manifest and restore instructions.', 'digiter-migration-lite' ); ?></p><p><?php esc_html_e( 'Pause edits, orders and other site writes until the backup finishes. This is a batched live export, not a transactional snapshot. Keep this page open while it runs; you can resume after reopening it.', 'digiter-migration-lite' ); ?></p><p class="dgmlt-note"><?php esc_html_e( 'Requires MySQL/MariaDB, PHP ZIP and private temporary storage. WordPress core, wp-config.php, symlinks, caches and known backup folders are excluded. Files outside wp-content and custom database routines require a separate backup.', 'digiter-migration-lite' ); ?></p><button type="button" class="button button-primary" id="dgmlt-start"><?php esc_html_e( 'Create backup', 'digiter-migration-lite' ); ?></button><p id="dgmlt-status" role="status" aria-live="polite"></p><noscript><?php esc_html_e( 'Enable JavaScript to create and resume backups.', 'digiter-migration-lite' ); ?></noscript></section>
			<section class="dgmlt-card"><h2><?php esc_html_e( 'Your temporary backups', 'digiter-migration-lite' ); ?></h2><p><?php esc_html_e( 'Download completed backups to secure storage. They contain private site data and are not encrypted. Temporary copies expire after 24 hours and are removed on deactivation. Cleanup runs when WordPress cron executes.', 'digiter-migration-lite' ); ?></p>
			<?php $dgmlt_found = false; foreach ( get_option( 'dgmlt_jobs', array() ) as $dgmlt_job ) : if ( (int) $dgmlt_job['owner'] !== get_current_user_id() ) { continue; } $dgmlt_found = true; ?>
			<div class="dgmlt-job"><strong><?php echo esc_html( wp_date( 'Y-m-d H:i', $dgmlt_job['created'] ) ); ?></strong><span><?php echo esc_html( $dgmlt_job['phase'] ); ?></span><p><?php echo esc_html( $dgmlt_job['rows'] . ' ' . __( 'rows', 'digiter-migration-lite' ) . ' · ' . $dgmlt_job['files'] . ' ' . __( 'files', 'digiter-migration-lite' ) . ' · ' . $dgmlt_job['skipped'] . ' ' . __( 'excluded entries', 'digiter-migration-lite' ) ); ?></p>
			<?php if ( 'done' === $dgmlt_job['phase'] ) : ?><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="dgmlt_download"><input type="hidden" name="id" value="<?php echo esc_attr( $dgmlt_job['id'] ); ?>"><?php wp_nonce_field( 'dgmlt_download' ); ?><button class="button button-primary"><?php esc_html_e( 'Download ZIP', 'digiter-migration-lite' ); ?></button></form><?php elseif ( 'failed' !== $dgmlt_job['phase'] ) : ?><button class="button" data-dgmlt-resume="<?php echo esc_attr( $dgmlt_job['id'] ); ?>"><?php esc_html_e( 'Resume backup', 'digiter-migration-lite' ); ?></button><?php endif; ?>
			<?php if ( $dgmlt_job['error'] ) : ?><p><?php echo esc_html( $dgmlt_job['error'] ); ?></p><?php endif; ?><button class="button" data-dgmlt-remove="<?php echo esc_attr( $dgmlt_job['id'] ); ?>"><?php esc_html_e( 'Remove temporary copy', 'digiter-migration-lite' ); ?></button></div>
			<?php endforeach; if ( ! $dgmlt_found ) : ?><p><?php esc_html_e( 'No temporary backups yet.', 'digiter-migration-lite' ); ?></p><?php endif; ?>
			</section>
			<section class="dgmlt-card" id="dgmlt-restore"><h2><?php esc_html_e( 'Restore or move your site', 'digiter-migration-lite' ); ?></h2><ol><li><?php esc_html_e( 'Download and extract the ZIP on your computer. Read RESTORE.txt and manifest.json. Test on staging first and preserve a destination backup.', 'digiter-migration-lite' ); ?></li><li><?php esc_html_e( 'Install matching WordPress core on the destination and configure a fresh database with the source table prefix. Restore wp-content with your hosting file manager or SFTP.', 'digiter-migration-lite' ); ?></li><li><?php esc_html_e( 'Import all database/*.sql files in filename order using your database tool or concatenate them into one SQL file. The instructions include commands. SQL replaces tables with the same names.', 'digiter-migration-lite' ); ?></li><li><?php esc_html_e( 'If the domain or path changes, use a serialization-aware tool such as WP-CLI search-replace. Check login, media, plugins and permalinks before switching traffic.', 'digiter-migration-lite' ); ?></li></ol><p><?php esc_html_e( 'Manual restoration is free and does not require the Full version. Lite ZIP files are a separate open format; do not upload them to the Full version’s DGM4 importer.', 'digiter-migration-lite' ); ?></p></section>
			<section class="dgmlt-card dgmlt-full" id="dgmlt-full">
				<h2><?php esc_html_e( 'Lite and Full compared', 'digiter-migration-lite' ); ?></h2>
				<p><strong><?php esc_html_e( 'Lite (free)', 'digiter-migration-lite' ); ?></strong><br>
					<?php esc_html_e( 'Create or resume one backup at a time on a single site. The unencrypted ZIP contains SQL files, local wp-content files and instructions for a manual restore with your hosting tools.', 'digiter-migration-lite' ); ?></p>
				<p><strong><?php esc_html_e( 'Digiter Migration Pro (optional Full edition)', 'digiter-migration-lite' ); ?></strong><br>
					<?php esc_html_e( 'Schedule backups, encrypt them with a password and restore in stages with rollback and emergency recovery. Portable mode preserves the destination server configuration. Complete mode supports recovery on the same server.', 'digiter-migration-lite' ); ?></p>
				<p><strong><?php esc_html_e( 'Before switching', 'digiter-migration-lite' ); ?></strong><br>
					<?php esc_html_e( 'Download your backups before deactivating Lite. Temporary copies expire after 24 hours and deactivation removes them. Pro cannot import Lite ZIPs. For a staged restore, create a new DGM4 backup in Pro, optionally encrypted as a DGE1 package.', 'digiter-migration-lite' ); ?></p>
				<p><?php esc_html_e( 'Review the price and renewal terms in Digiter Shop. If you buy Pro, deactivate Lite and install the separate ZIP through Plugins > Add New > Upload Plugin. Activate Pro and enter your license.', 'digiter-migration-lite' ); ?></p>
				<p>
					<a href="<?php echo esc_url( 'https://digiter.org/demo/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full demo simulation', 'digiter-migration-lite' ); ?></a> |
					<a href="<?php echo esc_url( 'https://digiter.org/digiter-shop-documentation/digiter-migration-pro/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full documentation', 'digiter-migration-lite' ); ?></a> |
					<a href="<?php echo esc_url( 'https://digiter.org/shop/?product=digiter-migration-pro' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Digiter Shop', 'digiter-migration-lite' ); ?></a>
				</p>
				<p class="dgmlt-note"><?php esc_html_e( 'Lite sends no data to Digiter and never downloads or installs Pro.', 'digiter-migration-lite' ); ?></p>
			</section>
			</div>
		</div>
		<?php
	}
}
