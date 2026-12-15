<?php
/**
 * WPBot's admin notices show only on WPBot pages (owner, 13 December 2026: "set the notifications
 * to show only on wpbot pages").
 *
 * Every notice this plugin prints (its own, its bundled modules', its add-ons') is hooked to one of
 * WordPress's notice hooks. On a screen that is not a WPBot page, this class takes those callbacks
 * off the hook just before it runs, so the Dashboard, Posts, Plugins and every other screen stay
 * clean. On WPBot pages nothing changes: WPBot Core's design moves the notices into its Notices bell.
 *
 * A callback is this plugin's when the file that declares it lies in this plugin's folder. Notices
 * of WordPress and other plugins are never touched. One notice answers the user's own action on a
 * WordPress screen and stays there: the "kept out of the knowledge base" message after the Posts
 * list's bulk action.
 *
 * The same file ships in WPBot Pro (botmaster) and WPBot Free (chatbot).
 *
 * @package WPBot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QCLD_WPBot_Notice_Scope' ) ) {

	/**
	 * Keeps the plugin's admin notices on WPBot pages.
	 */
	final class QCLD_WPBot_Notice_Scope {

		/**
		 * The notice hooks WordPress fires above a screen.
		 */
		const HOOKS = array( 'admin_notices', 'network_admin_notices', 'user_admin_notices', 'all_admin_notices' );

		/**
		 * Callbacks that may print on any screen: they answer the user's action on that screen.
		 */
		const KEEP = array(
			'QuantumCloud\\WPBotCore\\Knowledge\\Kb_Exclude::bulk_notice',
		);

		/**
		 * This plugin's folder (normalised, with a trailing slash).
		 *
		 * @var string
		 */
		private static $dir = '';

		/**
		 * Whether the current screen is a WPBot page (null: not worked out yet).
		 *
		 * @var bool|null
		 */
		private static $here = null;

		/**
		 * Hook in.
		 *
		 * @param string $plugin_dir This plugin's folder.
		 * @return void
		 */
		public static function init( $plugin_dir ) {
			if ( ! is_admin() || '' !== self::$dir ) {
				return;
			}
			self::$dir = self::folder( $plugin_dir );
			foreach ( self::HOOKS as $hook ) {
				add_action( $hook, array( __CLASS__, 'scope' ), PHP_INT_MIN );
			}
		}

		/**
		 * Before a notice hook runs: off a WPBot page, take this plugin's callbacks off it.
		 *
		 * @return void
		 */
		public static function scope() {
			global $wp_filter;
			$hook = current_action();
			if ( self::on_wpbot_page() || empty( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks ) ) {
				return;
			}
			foreach ( self::to_remove( (array) $wp_filter[ $hook ]->callbacks, self::$dir, $hook ) as $item ) {
				remove_action( $hook, $item[1], $item[0] );
			}
		}

		/**
		 * The callbacks of a hook that are this plugin's notices.
		 *
		 * @param array  $callbacks The hook's callbacks by priority (WP_Hook::$callbacks).
		 * @param string $dir       This plugin's folder.
		 * @param string $hook      The hook.
		 * @return array<int, array{0:int, 1:callable}> Priority and callback of each one to take off.
		 */
		public static function to_remove( array $callbacks, $dir, $hook ) {
			$dir = self::folder( $dir );
			$out = array();
			if ( '/' === $dir ) {
				return $out;
			}
			foreach ( $callbacks as $priority => $list ) {
				foreach ( (array) $list as $callback ) {
					$callback_fn = isset( $callback['function'] ) ? $callback['function'] : null;
					if ( null === $callback_fn || self::kept( $callback_fn, $hook ) ) {
						continue;
					}
					$file = self::file( $callback_fn );
					if ( '' !== $file && 0 === strpos( $file, $dir ) ) {
						$out[] = array( (int) $priority, $callback_fn );
					}
				}
			}
			return $out;
		}

		/**
		 * The file that declares a callback ('' when it can't be told).
		 *
		 * @param mixed $callback_fn A callback.
		 * @return string Normalised path.
		 */
		public static function file( $callback_fn ) {
			try {
				if ( $callback_fn instanceof Closure ) {
					$reflection = new ReflectionFunction( $callback_fn );
				} elseif ( is_string( $callback_fn ) && false !== strpos( $callback_fn, '::' ) ) {
					$reflection = new ReflectionMethod( $callback_fn );
				} elseif ( is_string( $callback_fn ) ) {
					if ( ! function_exists( $callback_fn ) ) {
						return '';
					}
					$reflection = new ReflectionFunction( $callback_fn );
				} elseif ( is_array( $callback_fn ) && isset( $callback_fn[0], $callback_fn[1] ) && ( is_object( $callback_fn[0] ) || is_string( $callback_fn[0] ) ) && is_string( $callback_fn[1] ) ) {
					$reflection = new ReflectionMethod( $callback_fn[0], $callback_fn[1] );
				} elseif ( is_object( $callback_fn ) && method_exists( $callback_fn, '__invoke' ) ) {
					$reflection = new ReflectionMethod( $callback_fn, '__invoke' );
				} else {
					return '';
				}
			} catch ( ReflectionException $e ) {
				return '';
			}
			$file = $reflection->getFileName();
			return is_string( $file ) && '' !== $file ? str_replace( '\\', '/', $file ) : '';
		}

		/**
		 * The name of a callback ("Class::method" or "function"; '' for a closure).
		 *
		 * @param mixed $callback_fn A callback.
		 * @return string
		 */
		public static function name( $callback_fn ) {
			if ( is_string( $callback_fn ) ) {
				return ltrim( $callback_fn, '\\' );
			}
			if ( is_array( $callback_fn ) && isset( $callback_fn[0], $callback_fn[1] ) && is_string( $callback_fn[1] ) ) {
				$class = is_object( $callback_fn[0] ) ? get_class( $callback_fn[0] ) : (string) $callback_fn[0];
				return ltrim( $class, '\\' ) . '::' . $callback_fn[1];
			}
			return '';
		}

		/**
		 * Whether a callback stays on every screen.
		 *
		 * @param mixed  $callback_fn A callback.
		 * @param string $hook     The hook.
		 * @return bool
		 */
		private static function kept( $callback_fn, $hook ) {
			$name = self::name( $callback_fn );
			$keep = __CLASS__ . '::scope' === $name || in_array( $name, self::KEEP, true );
			if ( function_exists( 'apply_filters' ) ) {
				/**
				 * Whether one of WPBot's notice callbacks may print outside WPBot pages.
				 *
				 * @param bool   $keep     Whether it stays.
				 * @param mixed  $callback_fn The callback.
				 * @param string $hook     The notice hook.
				 */
				$keep = (bool) apply_filters( 'qcld_wpbot_notice_everywhere', $keep, $callback_fn, $hook );
			}
			return $keep;
		}

		/**
		 * Whether the current admin screen is a WPBot page.
		 *
		 * @return bool
		 */
		public static function on_wpbot_page() {
			if ( null !== self::$here ) {
				return self::$here;
			}
			$here = false;
			// A page of a WPBot menu (WPBot Core's design and its Notices bell).
			if ( class_exists( '\\QuantumCloud\\WPBotCore\\Admin\\Design' ) && method_exists( '\\QuantumCloud\\WPBotCore\\Admin\\Design', 'active' ) ) {
				$here = (bool) \QuantumCloud\WPBotCore\Admin\Design::active();
			}
			// A screen under the WPBot menu (its post types and taxonomies too).
			if ( ! $here && class_exists( '\\QuantumCloud\\WPBotCore\\Admin\\Controls' ) && method_exists( '\\QuantumCloud\\WPBotCore\\Admin\\Controls', 'is_wpbot_screen' ) ) {
				$here = (bool) \QuantumCloud\WPBotCore\Admin\Controls::is_wpbot_screen();
			}
			// A page the ChatBot menu lists, add-ons' pages and post types included (WPBot Pro).
			if ( ! $here && class_exists( 'QCLD_WPBot_Admin_Nav' ) && method_exists( 'QCLD_WPBot_Admin_Nav', 'locate' ) ) {
				$here = null !== QCLD_WPBot_Admin_Nav::locate();
			}
			/**
			 * Whether the current admin screen is a WPBot page, where WPBot's notices show.
			 *
			 * @param bool $here Whether it is.
			 */
			$here = (bool) apply_filters( 'qcld_wpbot_notices_here', $here );
			// Worked out once the screen is known (the notice hooks run after it).
			if ( did_action( 'current_screen' ) ) {
				self::$here = $here;
			}
			return $here;
		}

		/**
		 * Forget the cached answer (tests).
		 *
		 * @return void
		 */
		public static function reset() {
			self::$here = null;
			self::$dir  = '';
		}

		/**
		 * A folder, normalised with a trailing slash.
		 *
		 * @param string $dir Folder.
		 * @return string
		 */
		private static function folder( $dir ) {
			return rtrim( str_replace( '\\', '/', (string) $dir ), '/' ) . '/';
		}
	}
}
