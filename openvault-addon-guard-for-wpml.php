<?php
/**
 * Plugin Name:       OpenVault Add-on Guard for WPML
 * Plugin URI:        https://openvault.pro
 * Description:       Warns you when WPML silently stops loading one of its add-ons (String Translation, WooCommerce Multilingual, ACFML…) because their versions no longer match. The add-on still shows as active, but everything translated with it appears in the original language. Checks after every plugin update and once a day, shows a notice in the dashboard and emails you.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            OpenVault
 * Author URI:        https://openvault.pro
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openvault-addon-guard-for-wpml
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPENVAULT_WAG_VERSION', '1.0.0' );
define( 'OPENVAULT_WAG_FILE', __FILE__ );

final class OpenVault_WPML_Addon_Guard {

	const STATE  = 'openvault_wag_state';
	const OPTION = 'openvault_wag_settings';
	const EVENT  = 'openvault_wag_check';
	const DAILY  = 'openvault_wag_daily';
	const DELAY  = 90;    // s: groups a batch of updates into one check.
	const REPEAT = 86400; // s: the email repeats once a day while it stays broken.
	const DEPS   = 'wpml-dependencies.json';
	const SLUG   = 'openvault-addon-guard';
	const ST     = 'wpml-string-translation';

	/** @var OpenVault_WPML_Addon_Guard|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'upgrader_process_complete', array( $this, 'schedule' ), 40, 0 );
		add_action( 'activated_plugin', array( $this, 'schedule' ), 10, 0 );
		add_action( 'deactivated_plugin', array( $this, 'schedule' ), 10, 0 );
		add_action( 'deleted_plugin', array( $this, 'schedule' ), 10, 0 );
		add_action( self::EVENT, array( $this, 'check' ), 10, 0 );
		add_action( self::DAILY, array( $this, 'check' ), 10, 0 );
		add_action( 'wp_loaded', array( $this, 'on_loaded' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_openvault_wag', array( $this, 'handle_action' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OPENVAULT_WAG_FILE ), array( $this, 'action_links' ) );
	}

	public static function enabled() {
		return ! ( defined( 'OPENVAULT_WPML_GUARD' ) && ! OPENVAULT_WPML_GUARD );
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array( 'email' => isset( $s['email'] ) ? (string) $s['email'] : (string) get_option( 'admin_email' ) );
	}

	/* ---------------------------------------------------------------------- */
	/* Diagnosis (pure)                                                        */
	/* ---------------------------------------------------------------------- */

	/** Drops a pre-release suffix ("5.4.0-b.1" → "5.4.0"), as WPML does. */
	public static function release( $version ) {
		return (string) preg_replace( '/-.*$/', '', (string) $version );
	}

	/**
	 * Version problems between WPML plugins.
	 *
	 * @param array $plugins  Installed WPML plugins by folder: name, version, active, requires (their wpml-dependencies.json).
	 * @param bool  $stand_in WPML replaced String Translation with its "outdated" stand-in in this request.
	 * @return string[] One sentence per problem.
	 */
	public static function problems( array $plugins, $stand_in = false ) {
		$out = array();
		$st  = false;
		foreach ( $plugins as $owner ) {
			if ( empty( $owner['active'] ) || empty( $owner['requires'] ) ) {
				continue;
			}
			foreach ( $owner['requires'] as $slug => $floor ) {
				if ( ! isset( $plugins[ $slug ] ) || empty( $plugins[ $slug ]['active'] ) ) {
					continue;
				}
				$have = self::release( $plugins[ $slug ]['version'] );
				if ( '' === $have || ! version_compare( $have, (string) $floor, '<' ) ) {
					continue;
				}
				$out[] = sprintf(
					/* translators: 1: add-on name, 2: its version, 3: minimum version, 4: plugin that asks for it, 5: its version */
					__( '%1$s %2$s is below the %3$s that %4$s %5$s needs: it is not loaded, even though it shows as active.', 'openvault-addon-guard-for-wpml' ),
					$plugins[ $slug ]['name'],
					$plugins[ $slug ]['version'],
					$floor,
					$owner['name'],
					$owner['version']
				);
				$st = $st || self::ST === $slug;
			}
		}
		if ( $stand_in && ! $st ) {
			$out[] = __( 'WPML has switched String Translation off (outdated stand-in): translated strings appear in the original language.', 'openvault-addon-guard-for-wpml' );
		}
		return $out;
	}

	/* ---------------------------------------------------------------------- */
	/* Inventory and check                                                     */
	/* ---------------------------------------------------------------------- */

	/** Installed WPML plugins: the ones with a wpml-dependencies.json in their folder. */
	public static function plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( false === strpos( $file, '/' ) ) {
				continue;
			}
			$slug = dirname( $file );
			$json = WP_PLUGIN_DIR . '/' . $slug . '/' . self::DEPS;
			if ( isset( $out[ $slug ] ) || ! is_readable( $json ) ) {
				continue;
			}
			$req          = json_decode( (string) file_get_contents( $json ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out[ $slug ] = array(
				'name'     => isset( $data['Name'] ) ? (string) $data['Name'] : $slug,
				'version'  => isset( $data['Version'] ) ? (string) $data['Version'] : '',
				'active'   => is_plugin_active( $file ) || ( is_multisite() && is_plugin_active_for_network( $file ) ),
				'requires' => is_array( $req ) ? array_map( 'strval', $req ) : array(),
			);
		}
		return $out;
	}

	/** Has WPML put its String Translation stand-in in place in this request? */
	public static function stand_in() {
		return isset( $GLOBALS['WPML_String_Translation'] )
			&& is_object( $GLOBALS['WPML_String_Translation'] )
			&& false !== stripos( get_class( $GLOBALS['WPML_String_Translation'] ), 'Outdated' );
	}

	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	/** Checks now and emails if needed (on a new problem, daily while broken, and once when fixed). */
	public function check() {
		if ( ! self::enabled() ) {
			return self::state();
		}
		$plugins  = self::plugins();
		$problems = $plugins ? self::problems( $plugins, self::stand_in() ) : array();
		$prev     = self::state();
		$now      = time();
		$sig      = $problems ? md5( implode( "\n", $problems ) ) : '';
		$state    = array(
			'wpml'     => ! empty( $plugins ),
			'plugins'  => $plugins,
			'problems' => $problems,
			'sig'      => $sig,
			'checked'  => $now,
			'sent'     => isset( $prev['sent'] ) ? (int) $prev['sent'] : 0,
		);
		if ( $problems ) {
			$changed = ( isset( $prev['sig'] ) ? $prev['sig'] : '' ) !== $sig;
			if ( ( $changed || $now - $state['sent'] >= self::REPEAT ) && $this->mail( $problems, $plugins ) ) {
				$state['sent'] = $now;
			}
		} elseif ( ! empty( $prev['sig'] ) ) {
			$this->mail( array(), $plugins );
			$state['sent'] = 0;
		}
		update_option( self::STATE, $state, false );
		return $state;
	}

	private function mail( array $problems, array $plugins ) {
		$to = array_filter( array_map( 'trim', explode( ',', self::settings()['email'] ) ), 'is_email' );
		if ( ! $to ) {
			return false;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $problems ) {
			/* translators: %s: site host */
			$subject = sprintf( __( '[%s] WPML is not loading part of its add-ons', 'openvault-addon-guard-for-wpml' ), $host );
			$body    = __( 'WPML has stopped loading some of its add-ons because their versions no longer match. They still show as active, but whatever was translated with them appears in the original language.', 'openvault-addon-guard-for-wpml' ) . "\n\n";
			foreach ( $problems as $p ) {
				$body .= '- ' . $p . "\n";
			}
			$body .= "\n" . __( 'What to do: update the WPML add-ons to the versions they ask for (or roll the core back). Always update WPML and its add-ons together.', 'openvault-addon-guard-for-wpml' ) . "\n";
		} else {
			/* translators: %s: site host */
			$subject = sprintf( __( '[%s] WPML add-ons are loading again', 'openvault-addon-guard-for-wpml' ), $host );
			$body    = __( 'The versions of the WPML plugins meet each other\'s minimums again.', 'openvault-addon-guard-for-wpml' ) . "\n";
		}
		$body .= "\n" . self::inventory_text( $plugins ) . "\n" . admin_url( 'tools.php?page=' . self::SLUG ) . "\n";
		return (bool) wp_mail( $to, $subject, $body );
	}

	private static function inventory_text( array $plugins ) {
		$lines = array( __( 'WPML plugins installed:', 'openvault-addon-guard-for-wpml' ) );
		foreach ( $plugins as $p ) {
			$lines[] = '- ' . $p['name'] . ' ' . $p['version'] . ( $p['active'] ? '' : ' (' . __( 'inactive', 'openvault-addon-guard-for-wpml' ) . ')' );
		}
		return implode( "\n", $lines );
	}

	/* ---------------------------------------------------------------------- */
	/* When to check                                                           */
	/* ---------------------------------------------------------------------- */

	/** In 90 s, by WP-Cron: groups update batches and makes no request inside the upgrader. */
	public function schedule() {
		if ( self::enabled() && ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time() + self::DELAY, self::EVENT );
		}
	}

	/** Daily cron, plus a safety net for changes made outside the upgrader (FTP, restored backups). */
	public function on_loaded() {
		if ( ! self::enabled() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + 300, 'daily', self::DAILY );
		}
		if ( self::stand_in() && empty( self::state()['sig'] ) ) {
			$this->schedule();
		}
	}

	/* ---------------------------------------------------------------------- */
	/* Dashboard                                                               */
	/* ---------------------------------------------------------------------- */

	public function notice() {
		if ( ! self::enabled() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$s = self::state();
		if ( empty( $s['problems'] ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'WPML is not loading part of its add-ons.', 'openvault-addon-guard-for-wpml' ) . '</strong> '
			. esc_html__( 'Whatever was translated with them appears in the original language. Update the WPML add-ons to the versions they ask for:', 'openvault-addon-guard-for-wpml' ) . '</p><ul style="list-style:disc;padding-left:20px">';
		foreach ( (array) $s['problems'] as $p ) {
			echo '<li>' . esc_html( $p ) . '</li>';
		}
		echo '</ul></div>';
	}

	public function menu() {
		add_management_page( __( 'WPML Add-on Guard', 'openvault-addon-guard-for-wpml' ), __( 'WPML Add-on Guard', 'openvault-addon-guard-for-wpml' ), 'manage_options', self::SLUG, array( $this, 'page' ) );
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'openvault-addon-guard-for-wpml' ) . '</a>' );
		return $links;
	}

	public function handle_action() {
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		check_admin_referer( 'openvault_wag_' . $do );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'openvault-addon-guard-for-wpml' ), 403 );
		}
		if ( 'save' === $do ) {
			$email = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
			update_option( self::OPTION, array( 'email' => implode( ', ', array_filter( array_map( 'trim', explode( ',', $email ) ), 'is_email' ) ) ), false );
		} elseif ( 'check' === $do ) {
			$this->check();
		}
		wp_safe_redirect( add_query_arg( 'wag_msg', $do, admin_url( 'tools.php?page=' . self::SLUG ) ) );
		exit;
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = self::state();
		$msg = isset( $_GET['wag_msg'] ) ? sanitize_key( wp_unslash( $_GET['wag_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WPML Add-on Guard', 'openvault-addon-guard-for-wpml' ); ?></h1>
			<?php if ( 'save' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'openvault-addon-guard-for-wpml' ); ?></p></div>
			<?php endif; ?>
			<p style="max-width:48rem"><?php esc_html_e( 'Each WPML plugin declares the minimum versions it needs from the others. When they do not match, WPML switches the outdated add-on off without any error: it still shows as active, but its translations stop appearing. This screen checks it after every plugin update and once a day.', 'openvault-addon-guard-for-wpml' ); ?></p>

			<h2><?php esc_html_e( 'Status', 'openvault-addon-guard-for-wpml' ); ?></h2>
			<?php if ( empty( $s['checked'] ) ) : ?>
				<p><?php esc_html_e( 'Not checked yet.', 'openvault-addon-guard-for-wpml' ); ?></p>
			<?php elseif ( empty( $s['wpml'] ) ) : ?>
				<p><?php esc_html_e( 'No WPML plugins found on this site.', 'openvault-addon-guard-for-wpml' ); ?></p>
			<?php elseif ( empty( $s['problems'] ) ) : ?>
				<p><span class="dashicons dashicons-yes-alt" style="color:#00a32a" aria-hidden="true"></span> <?php esc_html_e( 'All WPML plugins meet each other\'s minimum versions.', 'openvault-addon-guard-for-wpml' ); ?></p>
			<?php else : ?>
				<ul style="list-style:disc;padding-left:20px">
					<?php foreach ( (array) $s['problems'] as $p ) : ?>
						<li><?php echo esc_html( $p ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( ! empty( $s['plugins'] ) ) : ?>
				<table class="widefat striped" style="max-width:48rem">
					<thead><tr><th><?php esc_html_e( 'Plugin', 'openvault-addon-guard-for-wpml' ); ?></th><th><?php esc_html_e( 'Version', 'openvault-addon-guard-for-wpml' ); ?></th><th><?php esc_html_e( 'Active', 'openvault-addon-guard-for-wpml' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $s['plugins'] as $p ) : ?>
						<tr><td><?php echo esc_html( $p['name'] ); ?></td><td><?php echo esc_html( $p['version'] ); ?></td><td><?php echo $p['active'] ? esc_html__( 'Yes', 'openvault-addon-guard-for-wpml' ) : esc_html__( 'No', 'openvault-addon-guard-for-wpml' ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php if ( ! empty( $s['checked'] ) ) : ?>
				<p class="description">
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Last check: %s', 'openvault-addon-guard-for-wpml' ), wp_date( get_option( 'date_format' ) . ' H:i', (int) $s['checked'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=openvault_wag&do=check' ), 'openvault_wag_check' ) ); ?>"><?php esc_html_e( 'Check now', 'openvault-addon-guard-for-wpml' ); ?></a></p>

			<h2><?php esc_html_e( 'Alerts', 'openvault-addon-guard-for-wpml' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="openvault_wag">
				<input type="hidden" name="do" value="save">
				<?php wp_nonce_field( 'openvault_wag_save' ); ?>
				<p>
					<label for="wag-email"><?php esc_html_e( 'Email alerts to', 'openvault-addon-guard-for-wpml' ); ?></label><br>
					<input type="text" id="wag-email" name="email" class="regular-text" value="<?php echo esc_attr( self::settings()['email'] ); ?>">
				</p>
				<p class="description"><?php esc_html_e( 'Separate several addresses with commas. Leave it empty for no email. The alert repeats once a day while it stays broken and once more when it is fixed.', 'openvault-addon-guard-for-wpml' ); ?></p>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::EVENT );
		wp_clear_scheduled_hook( self::DAILY );
	}
}

add_action( 'plugins_loaded', array( 'OpenVault_WPML_Addon_Guard', 'instance' ) );
register_activation_hook( __FILE__, static function () {
	wp_schedule_single_event( time() + 10, OpenVault_WPML_Addon_Guard::EVENT );
} );
register_deactivation_hook( __FILE__, array( 'OpenVault_WPML_Addon_Guard', 'deactivate' ) );
