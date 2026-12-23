=== Digiter Migration Lite ===
Contributors: digiterorg
Tags: backup, migration, database backup, export, restore
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Export WordPress database SQL and wp-content files in a portable ZIP, resume backups and restore manually with hosting tools.

== Description ==

[Website: digiter.org](https://digiter.org/) | [Full version / Shop](https://digiter.org/shop/?product=digiter-migration-pro) | [Full-edition demo simulations](https://digiter.org/demo/)

Digiter Migration Lite creates a standard ZIP containing your site's database tables, wp-content files, a manifest and manual restoration instructions. Restore through your hosting tools without buying another plugin.

**Lite video overview**

https://www.youtube.com/watch?v=35jWuufyEwM

**What you can back up with Lite**

* Start or resume a backup from the dashboard. Lite exports a single WordPress site's MySQL or MariaDB tables as numbered SQL files, along with local wp-content files, a manifest and RESTORE.txt.
* Only the administrator who started a backup can download it. Lite stores the unencrypted ZIP outside the web root. Save it somewhere private and restore it manually with your hosting tools at no cost.
* Leave the page open while the backup runs. Lite runs one backup at a time and has no built-in size cap. Available disk space, PHP limits and ZIP support still matter.

All Lite features work without an account, license, trial period or remote service. Lite loads no remote assets, collects no telemetry and never downloads or installs the Full plugin.

**What the separate Full version adds**

* Schedule backups in **Digiter Migration Pro** and optionally protect them with a password. Pro uses DGM4 packages with optional DGE1 encryption.
* Move a site in stages. Portable mode preserves the destination server configuration and updates supported URLs and paths in serialized WordPress data.
* Use Complete mode for same-server recovery. Pro checks the package before restoring and provides rollback and emergency recovery tools.

**Before switching editions**

**Pro cannot import Lite ZIPs.** Keep them for manual restoration or create a new backup in Pro for a staged restore. Download Lite backups within 24 hours of starting the job and before deactivating Lite. Deactivation removes temporary copies.

See the [Full documentation](https://digiter.org/digiter-shop-documentation/digiter-migration-pro/) and review the license and renewal terms in Digiter Shop. If you buy Pro, download the plugin ZIP and license from your order. Deactivate Lite, install the Pro ZIP through Plugins > Add New > Upload Plugin, then activate Pro and enter your license.

**Before backing up**

Pause edits, uploads, orders and other writes until completion. This is a batched live export, not an atomic snapshot. Test restoration on staging before relying on a backup. Single-site MySQL/MariaDB only; PHP ZIP and private writable system temporary storage are required. SQLite, database views and spatial columns are unsupported. Large individual files or rows can exceed host limits.

**Scope and exclusions**

Includes database tables with the current site's prefix and local wp-content files. Excludes WordPress core, wp-config.php, files outside wp-content, symlinks, special files, .git, .svn, .env, debug.log, cache, upgrade, upgrade-temp-backup, backup/backups, updraft, ai1wm-backups and names beginning with digiter-migration-. These exclusions apply at every directory level. Custom database triggers, routines and events are not included. Copy custom configuration, external uploads and symlink targets separately. Unreadable files stop the export rather than producing a silently incomplete backup.

**Restoring for free**

Extract the ZIP locally, install clean compatible WordPress core on the destination, configure a fresh database with the source table prefix, copy wp-content and import every database/*.sql file in filename order. RESTORE.txt includes Linux/macOS and PowerShell commands to combine chunks into one database.sql file. SQL replaces matching tables: preserve the destination first. Use a serialization-aware tool such as WP-CLI search-replace when the domain or filesystem path changes. Verify login, media, plugins and permalinks before switching traffic.

**Privacy and retention**

Backups include users, password hashes, private content and plugin settings/secrets in database tables and files. ZIPs are not encrypted. Download to secure private storage and encrypt stored copies as needed. Job metadata is stored in dgmlt_jobs; archives stay in a random per-site private system temporary directory. Downloads expire after 24 hours. Hourly WordPress cron removes expired copies when cron executes. Deactivation removes temporary copies; download them first. No data leaves the server except when you explicitly download your backup or follow an external shop link in your browser.

**Source and licensing**

Readable PHP, JavaScript and CSS are included. No build step is required. Original Digiter graphics and code are GPL-2.0-or-later. Both directory screenshots show the actual Lite interface.

== Installation ==

1. Install the ZIP through Plugins > Add New > Upload Plugin.
2. Activate Digiter Migration Lite and open Migration Lite in the dashboard.
3. Pause site writes, create a backup and keep the page open until completion.
4. Download the ZIP and test the RESTORE.txt procedure on staging.

== Frequently Asked Questions ==

= Does Lite require a license or Full purchase? =
No. Backup, download and manual restoration are fully available for free.

= Does this automatically restore over my live site? =
No. Lite exports a portable archive. Restore deliberately with your hosting tools following RESTORE.txt. There is no automatic importer in Lite.

= Can I use it on multisite or SQLite? =
No. This release supports single-site MySQL/MariaDB installations.

= Can I use Lite ZIP files in the Full importer? =
No. The formats are different. Restore Lite ZIPs manually; the Full edition creates its own DGM4/DGE1 packages.

= Why did the backup stop? =
Check your login, PHP ZIP, disk space and PHP limits. Reload and resume an interrupted request. If a job reports failure, resolve the cause, remove it and create a new backup. Files and database rows must fit within the host's processing limits.

== Screenshots ==

1. Actual Digiter Migration Lite dashboard with local backup, manual restore instructions and an optional Full version link.
2. The Lite manual restoration instructions and standard ZIP backup controls.

== Changelog ==

= 1.0.3 =
* Clarify what a Lite ZIP contains, how to restore it manually and when to use Migration Pro.

= 1.0.2 =
* Recreate missing private temporary storage before locking the job registry.
* Clean up expired entries after hosting temporary-directory cleanup without PHP warnings.

= 1.0.1 =
* Make the website and Full version shop links visible at the beginning of the description and provide the product homepage link.

= 1.0.0 =
* Initial release with portable SQL/wp-content backups, private downloads, manual restore instructions and optional Full version purchase guidance.

== Upgrade Notice ==

= 1.0.0 =
Initial free standalone release.
