<?php
/**
 * Launcher first, widget on demand.
 *
 * The widget's styles and scripts (the host's, found by URL) are taken out of
 * the page's queue; the page gets a small inline launcher (assets/js/launcher.js)
 * and a JSON list of what to load. The chat icon shows at once; the widget
 * loads on the first interaction with it, on browser idle when a setting needs
 * the widget early (auto-open, retargeting, keep open). Pages with an inline
 * chat shortcode load the widget normally (its markup carries inline scripts).
 * Nothing render-blocking, one inline script.
 *
 * Hosts opt in by giving widget_assets() on their adapter. Site owners can turn
 * it off with the option qcld_wpbot_chat_lazy_widget = "0" or the filter.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Widget;

use QuantumCloud\Chatbot\Leads\Lead_Settings;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Lazy widget loader.
 */
final class Lazy_Loader {

	/**
	 * Options that need the widget soon after the page loads.
	 */
	const EAGER_OPTIONS = array( 'enable_wp_chatbot_auto_open', 'enable_wp_chatbot_exit_intent', 'enable_wp_chatbot_scroll_open', 'enable_wp_chatbot_open_initial', 'wp_keep_chat_window_open', 'enable_wp_chatbot_ret_user_show', 'enable_wp_chatbot_floating_notification', 'qc_wpbot_floating_notification' );

	/**
	 * Shortcodes that show the chat (or part of it: the voice message recorder) inside the page.
	 */
	const INLINE_SHORTCODES = array( 'wpwbot', 'chatbot-widget', 'wpbot-page', 'wpwbot_app', 'wpbot-click-chat', 'wpbot-floating-icon', 'wpwbot_products', 'wpwbot_cart', 'wpbot_voice_message', 'wpbotvoicemessage', 'wpbotvoicemessage-click' );

	/**
	 * Host settings: url (assets under it belong to the widget), exclude (sub-paths that do not),
	 * include (sub-paths inside an excluded one that do; the longest match decides).
	 *
	 * @var array
	 */
	private static $assets = array();

	/**
	 * Deferred handles.
	 *
	 * @var array{scripts:string[],styles:string[]}
	 */
	private static $deferred = array(
		'scripts' => array(),
		'styles'  => array(),
	);

	/**
	 * The chatbot is switched off on this page: the widget's assets are dropped (B6).
	 *
	 * @var bool
	 */
	private static $off = false;

	/**
	 * The launcher was printed on this page.
	 *
	 * @var bool
	 */
	private static $launched = false;

	/**
	 * Hook, when the host gives its widget assets and the feature is on.
	 *
	 * @param object|null $host Host adapter.
	 * @return void
	 */
	public static function init( $host ) {
		if ( is_admin() || ! $host || ! method_exists( $host, 'widget_assets' ) ) {
			return;
		}
		$assets = (array) $host->widget_assets();
		if ( empty( $assets['url'] ) ) {
			return;
		}
		self::$assets = array(
			'url'     => trailingslashit( (string) $assets['url'] ),
			'exclude' => isset( $assets['exclude'] ) ? array_map( 'strval', (array) $assets['exclude'] ) : array(),
			'include' => isset( $assets['include'] ) ? array_map( 'strval', (array) $assets['include'] ) : array(),
		);
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'take' ), PHP_INT_MAX );
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), 1 );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'print_launcher' ), 1 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		// "Delay JavaScript execution" (WP Rocket and the like) must not hold back the launcher:
		// the visitor's first click on the icon is often the interaction that starts the delayed
		// scripts, so the click would be lost before the launcher bound it. Keep them running.
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'rocket_exclusions' ) );
	}

	/**
	 * Attributes that keep an inline script out of the common "delay JavaScript" optimizers (WP Rocket
	 * `nowprocket`, Autoptimize/LiteSpeed `data-no-optimize`, defer plugins `data-no-defer`, Cloudflare
	 * Rocket Loader `data-cfasync`, WP Meteor), so the launcher binds the icon's first click.
	 *
	 * @return string Leading-space attribute string.
	 */
	public static function skip_attrs() {
		return ' nowprocket data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" data-wpmeteor-nooptimize="true"';
	}

	/**
	 * Add the launcher (by the markers in its inline code) and the widget's own files (by path) to
	 * WP Rocket's "Delay JavaScript execution" exclusions, so the chat still opens on the first click
	 * with delay-JS on.
	 *
	 * @param array $exclusions Existing exclusions.
	 * @return array
	 */
	public static function rocket_exclusions( $exclusions ) {
		$exclusions = is_array( $exclusions ) ? $exclusions : array();
		$add        = array( 'qcld-wpbot-lazy', 'qcld-wpbot-launcher-config', 'qcldWpbotChatLoad' );
		if ( ! empty( self::$assets['url'] ) ) {
			$path = (string) wp_parse_url( self::$assets['url'], PHP_URL_PATH );
			if ( '' !== $path ) {
				$add[] = $path;
			}
		}
		return array_values( array_unique( array_merge( $exclusions, $add ) ) );
	}

	/**
	 * Whether the launcher is used on this request.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$on = '0' !== (string) get_option( 'qcld_wpbot_chat_lazy_widget', '1' );
		if ( is_customize_preview() || wp_is_json_request() || ( defined( 'WPBOT_LAZY_WIDGET_DISABLE' ) && WPBOT_LAZY_WIDGET_DISABLE ) ) {
			$on = false;
		}
		/**
		 * Whether the widget loads on demand behind the launcher.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/lazy_widget', $on );
	}

	/**
	 * Whether a URL is one of the widget's assets.
	 *
	 * @param string $src Asset URL.
	 * @param array  $assets url, exclude, include.
	 * @return bool
	 */
	public static function is_widget_asset( $src, array $assets ) {
		$src = (string) $src;
		$url = (string) $assets['url'];
		if ( '' === $src || '' === $url ) {
			return false;
		}
		$path = preg_replace( '#^https?:#', '', $src );
		$base = preg_replace( '#^https?:#', '', $url );
		if ( 0 !== strpos( $path, $base ) ) {
			return false;
		}
		$rel = substr( $path, strlen( $base ) );
		// The longest matching sub-path decides: "exclude" (not the widget's) or "include" (the
		// widget's, inside an excluded folder: the hosts' chat modules under includes/).
		$out = self::longest( $rel, $assets['exclude'] );
		$in  = self::longest( $rel, isset( $assets['include'] ) ? (array) $assets['include'] : array() );
		return 0 === $out || $in > $out;
	}

	/**
	 * Length of the longest prefix of $rel in $prefixes (0 = none).
	 *
	 * @param string   $rel      Path under the host's URL.
	 * @param string[] $prefixes Sub-paths.
	 * @return int
	 */
	private static function longest( $rel, array $prefixes ) {
		$best = 0;
		foreach ( $prefixes as $prefix ) {
			$prefix = (string) $prefix;
			if ( '' !== $prefix && 0 === strpos( $rel, $prefix ) && strlen( $prefix ) > $best ) {
				$best = strlen( $prefix );
			}
		}
		return $best;
	}

	/**
	 * The module's own chat window files (they sit outside the host's widget folder and need the
	 * host's widget script): live chat.
	 *
	 * @return string[]
	 */
	public static function module_handles() {
		/**
		 * Handles of the module's chat window files that load with the widget.
		 *
		 * @param string[] $handles Handles.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/lazy_widget_handles', array( \QuantumCloud\Chatbot\Live\Widget::HANDLE ) );
	}

	/**
	 * Take the widget's handles out of the queue (scripts and styles).
	 *
	 * @return void
	 */
	public static function take() {
		if ( ! self::enabled() || 'now' === self::mode() ) {
			return;
			// Inline chats print scripts that run while the page loads: load the widget normally.
		}
		foreach ( array(
			'scripts' => wp_scripts(),
			'styles'  => wp_styles(),
		) as $kind => $deps ) {
			foreach ( $deps->queue as $handle ) {
				$item = isset( $deps->registered[ $handle ] ) ? $deps->registered[ $handle ] : null;
				if ( $item && is_string( $item->src ) && ( self::is_widget_asset( $item->src, self::$assets ) || in_array( $handle, self::module_handles(), true ) ) ) {
					self::$deferred[ $kind ][] = $handle;
				}
			}
			if ( self::$deferred[ $kind ] ) {
				$deps->dequeue( self::$deferred[ $kind ] );
			}
		}
		// B6: with "Disable chatbot" on (and no chat shortcode on the page) nothing of the widget loads.
		self::$off = Options::on( 'disable_wp_chatbot' );
	}

	/**
	 * Whether the launcher waits for the widget on this page (the head printed its CSS).
	 *
	 * @return bool
	 */
	public static function waiting() {
		return ! self::$off && (bool) self::$deferred['scripts'];
	}

	/**
	 * Whether the launcher was printed on this page (it keeps the classes on <html> itself).
	 *
	 * @return bool
	 */
	public static function launched() {
		return self::$launched;
	}

	/**
	 * `qcld-wpbot-lazy` on <body> as well (support ticket 6552): the launcher CSS also matches it, so the
	 * icon stays fixed to the screen when a theme overwrites <html>'s class in the head and before the
	 * launcher script has put the class back (or when an optimizer runs it late). The launcher takes
	 * it off with the html class once the widget has loaded.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		$classes = is_array( $classes ) ? $classes : array();
		if ( self::waiting() ) {
			$classes[] = 'qcld-wpbot-lazy';
		}
		return $classes;
	}

	/**
	 * In the head: hide the widget's markup except the icon until its styles load.
	 *
	 * @return void
	 */
	public static function print_head() {
		if ( ! self::waiting() ) {
			return;
		}
		$delay = self::icon_delay();
		echo '<style id="qcld-wpbot-launcher-css">' . self::css() . ( $delay ? self::icon_wait_css() : '' ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from numbers and fixed text.
		echo '<script' . self::skip_attrs() . '>document.documentElement.classList.add("qcld-wpbot-lazy");' . ( $delay ? self::icon_wait_script( $delay ) : '' ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed text and an integer.
	}

	/**
	 * "Show the floating icon after N ms" (the hosts' option delay_wp_chatbot_floating_icon), counted
	 * from page load. 0 = at once.
	 *
	 * @return int Milliseconds.
	 */
	public static function icon_delay() {
		$ms = (int) Options::get( 'delay_wp_chatbot_floating_icon', 0 );
		/**
		 * Milliseconds after page load before the launcher's chat icon shows (0 = at once).
		 *
		 * @param int $ms Milliseconds.
		 */
		return max( 0, (int) apply_filters( 'qcld_wpbot_chat/icon_delay', max( 0, $ms ) ) );
	}

	/**
	 * Holds the icon hidden while <html> has qcld-wpbot-icon-wait (owner, 17 November 2026: the icon
	 * showed at once, vanished when the chat scripts started the host's delay, then came back).
	 *
	 * The launcher's own rule keeps the icon visible with !important, and !important beats any
	 * animation, so a host's timed keyframe could not hide it; this rule is !important too, more
	 * specific, and printed after it. Animations on the icon (the chat button design's rise) wait
	 * with it, so they play when it shows.
	 *
	 * @return string
	 */
	public static function icon_wait_css() {
		return 'html.qcld-wpbot-icon-wait body #wp-chatbot-ball,html.qcld-wpbot-icon-wait body #wp-chatbot-ball *{visibility:hidden!important;animation-play-state:paused!important}';
	}

	/**
	 * Adds qcld-wpbot-icon-wait to <html> and takes it off once $ms have passed since page load
	 * (performance.now(), as the hosts' chat scripts count their own delay).
	 *
	 * @param int $ms Milliseconds.
	 * @return string
	 */
	public static function icon_wait_script( $ms ) {
		return '(function(r,w){r.classList.add("qcld-wpbot-icon-wait");setTimeout(function(){r.classList.remove("qcld-wpbot-icon-wait")},Math.max(0,w-(window.performance&&performance.now?performance.now():0)))})(document.documentElement,' . max( 0, (int) $ms ) . ');';
	}

	/**
	 * Print the launcher before the footer scripts.
	 *
	 * @return void
	 */
	public static function print_launcher() {
		if ( ! self::enabled() ) {
			return;
		}
		if ( self::$off || ! self::$deferred['scripts'] ) {
			return;
			// The head did not hide the widget, or the chatbot is off.
		}
		self::take();
		// Widget assets enqueued late (add-ons in wp_footer).
		$config = array(
			'mode'     => self::mode(),
			'trigger'  => '#wp-chatbot-ball-container, #wp-chatbot-ball, .wp-chatbot-ball, .wp-chatbot-notification-container, .wpbot-click-chat, .wpbot-floating-icon, [data-wpbot-item]',
			'open'     => '.wp-chatbot-ball',
			'prefetch' => self::prefetch_delay(),
			'notify'   => self::notify_config(),
			'logo'     => Launcher_Design::live_logo(),
			'still'    => Launcher_Theme::logo_still_url(),
			// Classes on <html> the launcher keeps when a theme overwrites the attribute (ticket 6552),
			// and how long the icon waits (the head's qcld-wpbot-icon-wait).
			'keep'     => Html_Classes::expected(),
			'wait'     => self::icon_delay(),
			'styles'   => self::manifest( wp_styles(), self::$deferred['styles'], 'style' ),
			'scripts'  => self::manifest( wp_scripts(), self::$deferred['scripts'], 'script' ),
		);
		/**
		 * Launcher configuration (mode: interaction, idle or now; selectors; assets).
		 *
		 * @param array $config Config.
		 */
		$config = (array) apply_filters( 'qcld_wpbot_chat/launcher_config', $config );

		echo '<script type="application/json" id="qcld-wpbot-launcher-config"' . self::skip_attrs() . '>' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and & escaped.
		echo '<script id="qcld-wpbot-launcher-js"' . self::skip_attrs() . '>' . self::script() . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the module's own file.
		self::$launched = true;
	}

	/**
	 * Milliseconds after the page loaded before the widget's files are fetched
	 * into the browser cache (not run). 0 = never (default): on a slow line a
	 * click during the prefetch downloaded everything twice, and hosts without
	 * cache headers do not reuse prefetched files.
	 *
	 * @return int
	 */
	public static function prefetch_delay() {
		/**
		 * Delay before the widget's files are prefetched after the page loaded (0 turns it off).
		 *
		 * @param int $ms Milliseconds; default 0 (off).
		 */
		return max( 0, (int) apply_filters( 'qcld_wpbot_chat/prefetch_delay', 0 ) );
	}

	/**
	 * When to load: now (inline chat on the page), idle (a setting needs it) or interaction.
	 *
	 * @return string
	 */
	public static function mode() {
		/**
		 * When the widget loads: "now", "idle" or "interaction" ('' = the module decides). Hosts that
		 * show the chat inside a page without a shortcode (WPBot Pro's mobile app page) return "now".
		 *
		 * @param string $mode '' by default.
		 */
		$forced = (string) apply_filters( 'qcld_wpbot_chat/lazy_mode', '' );
		if ( in_array( $forced, array( 'now', 'idle', 'interaction' ), true ) ) {
			return $forced;
		}
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof \WP_Post ) {
			foreach ( self::INLINE_SHORTCODES as $tag ) {
				if ( has_shortcode( (string) $post->post_content, $tag ) ) {
					return 'now';
				}
			}
		}
		foreach ( self::eager_options() as $option ) {
			if ( Options::on( $option ) ) {
				return 'idle';
			}
		}
		if ( self::notification_on() && ! self::launcher_notification() ) {
			return 'idle';
		}
		if ( self::exit_survey_on() ) {
			return 'idle';
			// Lead capture watches for the visitor leaving the page from the start.
		}
		return 'interaction';
	}

	/**
	 * Options that, when on, need the widget soon after the page loads (it loads on idle).
	 * Add-ons that take over a setting (WPBot Pro's sales automations run exit intent, scroll and
	 * auto open from their own small script) take it out, so the widget waits for a touch.
	 *
	 * @return string[]
	 */
	public static function eager_options() {
		/**
		 * Options that load the widget on idle when on.
		 *
		 * @param string[] $options Option names (default `EAGER_OPTIONS`).
		 */
		$options = apply_filters( 'qcld_wpbot_chat/eager_options', self::EAGER_OPTIONS );
		return is_array( $options ) ? array_values( array_filter( $options, 'is_string' ) ) : self::EAGER_OPTIONS;
	}

	/**
	 * Whether lead capture's exit survey (WPBot Pro) is on: it asks when the pointer leaves the page,
	 * so its script must run before the visitor touches the chat.
	 *
	 * @return bool
	 */
	public static function exit_survey_on() {
		if ( ! Lead_Settings::feature( 'exit_survey' ) ) {
			return false;
		}
		$s = Lead_Settings::all();
		return ! empty( $s['exit_survey'] ) && isset( $s['exit_answers'] ) && '' !== trim( (string) $s['exit_answers'] );
	}

	/**
	 * Whether the launcher shows the floating notification box itself, so the widget still waits
	 * for the first touch (owner, 9 December 2026: only the launcher and the icon before a touch).
	 *
	 * The new chat button design styles the box with its own inline stylesheet and script, so the
	 * launcher only has to show it at the host's time and fill in the welcome line. The classic
	 * design styles the box in the widget's stylesheet: it keeps loading the widget on idle.
	 * Template 05 shows no box. Filter: qcld_wpbot_chat/launcher_notification.
	 *
	 * @return bool
	 */
	public static function launcher_notification() {
		$on = Launcher_Design::active() && 'template-05' !== (string) Options::get( 'qcld_wb_chatbot_theme', '' );
		/**
		 * Whether the launcher shows the notification box (true) or the widget loads on idle to show it.
		 *
		 * @param bool $on Default: the new chat button design is on.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/launcher_notification', $on );
	}

	/**
	 * What the launcher needs to show the notification box: when (milliseconds from page start: the
	 * hosts' icon delay plus their notification delay, as their chat scripts count it) and the
	 * welcome line (the hosts fill it in from their chat script, which has not loaded yet).
	 *
	 * @return array|null Null when the launcher does not show the box.
	 */
	public static function notify_config() {
		if ( ! self::notification_on() || ! self::launcher_notification() ) {
			return null;
		}
		return array(
			'delay'   => self::icon_delay() + max( 0, (int) Options::get( 'delay_floating_notification_box', 0 ) ),
			'welcome' => Options::text( 'qlcd_wp_chatbot_welcome' ),
			'back'    => Options::text( 'qlcd_wp_chatbot_welcome_back' ),
			'host'    => Options::text( 'qlcd_wp_chatbot_host' ),
			'history' => ! Options::on( 'disable_wp_chatbot_history' ),
		);
	}

	/**
	 * Whether the floating notification box shows by itself next to the icon (owner, 17 November 2026:
	 * it waited for the visitor to touch the icon, because the widget that shows it loaded only then).
	 *
	 * On unless "Disable Floating Notification Box" is ticked (or its mobile option, on a phone), or the
	 * floating icon it belongs to is turned off. Filter: qcld_wpbot_chat/lazy_notification.
	 *
	 * @return bool
	 */
	public static function notification_on() {
		$on = ! Options::on( 'disable_wp_chatbot_notification' )
			&& ! ( wp_is_mobile() && Options::on( 'disable_wp_chatbot_notification_mobile' ) )
			&& ( '' === (string) Options::get( 'enable_floating_icon', '' ) || Options::on( 'enable_floating_icon' ) );
		/**
		 * Whether the notification box needs the widget loaded without a click.
		 *
		 * @param bool $on Notification shows by itself.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/lazy_notification', $on );
	}

	/**
	 * Ordered list of what to load: dependencies the page does not print, then the handles.
	 *
	 * @param \WP_Dependencies $deps    Scripts or styles.
	 * @param string[]         $handles Deferred handles.
	 * @param string           $type    script or style.
	 * @return array[]
	 */
	public static function manifest( $deps, array $handles, $type ) {
		$printed        = clone $deps;
		$printed->to_do = array();
		$printed->all_deps( $deps->queue );
		$skip = array_merge( $printed->to_do, $deps->done );

		$wanted         = clone $deps;
		$wanted->to_do  = array();
		$wanted->done   = array();
		$wanted->groups = array();
		$wanted->all_deps( $handles );

		$list = array();
		foreach ( $wanted->to_do as $handle ) {
			if ( in_array( $handle, $skip, true ) || ! isset( $deps->registered[ $handle ] ) ) {
				continue;
			}
			$item = $deps->registered[ $handle ];
			$orig = self::src( $deps, $item );
			$src  = '' !== $orig ? self::filtered( $orig, $handle, $type ) : '';
			$orig = $orig !== $src ? $orig : '';
			if ( 'style' === $type ) {
				if ( '' === $src ) {
					continue;
				}
				$after  = $deps->get_data( $handle, 'after' );
				$list[] = array(
					'id'    => $handle,
					'src'   => $src,
					'orig'  => $orig,
					'media' => is_string( $item->args ) && '' !== $item->args ? $item->args : 'all',
					'after' => is_array( $after ) ? implode( "\n", $after ) : '',
				);
				continue;
			}
			$data   = $deps->get_data( $handle, 'data' );
			$before = $deps->get_data( $handle, 'before' );
			$after  = $deps->get_data( $handle, 'after' );
			$list[] = array(
				'id'     => $handle,
				'src'    => $src,
				'orig'   => $orig,
				'before' => trim( ( is_string( $data ) ? $data : '' ) . "\n" . ( is_array( $before ) ? implode( "\n", array_filter( $before, 'is_string' ) ) : '' ) ),
				'after'  => is_array( $after ) ? implode( "\n", array_filter( $after, 'is_string' ) ) : '',
			);
		}//end foreach
		return $list;
	}

	/**
	 * Full URL of an asset as WordPress would print it (with its version), before the loader filters.
	 *
	 * @param \WP_Dependencies $deps Scripts or styles.
	 * @param \_WP_Dependency  $item Item.
	 * @return string
	 */
	private static function src( $deps, $item ) {
		$src = is_string( $item->src ) ? $item->src : '';
		if ( '' === $src ) {
			return '';
		}
		if ( ! preg_match( '|^(https?:)?//|', $src ) && ! ( $deps->content_url && 0 === strpos( $src, $deps->content_url ) ) ) {
			$src = $deps->base_url . $src;
		}
		if ( null !== $item->ver ) {
			$src = add_query_arg( 'ver', false === $item->ver ? $deps->default_version : $item->ver, $src );
		}
		return esc_url_raw( $src );
	}

	/**
	 * URL after the loader filters (Asset Cache serves its minified copy here).
	 *
	 * @param string $src    Original URL.
	 * @param string $handle Handle.
	 * @param string $type   script or style.
	 * @return string
	 */
	private static function filtered( $src, $handle, $type ) {
		/** This filter is documented in wp-includes/class-wp-scripts.php */
		return esc_url_raw( (string) apply_filters( $type . '_loader_src', $src, $handle ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- core filters script_loader_src / style_loader_src.
	}

	/**
	 * Launcher CSS: only the icon shows until the widget's styles arrive.
	 *
	 * @return string
	 */
	public static function css() {
		$x    = (int) Options::get( 'wp_chatbot_position_x', 50 );
		$y    = (int) Options::get( 'wp_chatbot_position_y', 50 );
		$unit = '%' === (string) get_option( 'wp_chatbot_position_in' ) ? '%' : 'px';
		$x    = $x > 0 ? $x : 50;
		$y    = $y > 0 ? $y : 50;
		// The container is fixed, so it starts its own stacking context: the icon's z-index only counts
		// inside it. Without a z-index of its own the icon sat at the page's level 0, and any section with a
		// z-index (Divi sets them) covered it; it could not be clicked, so the widget never loaded (support
		// report, 20 November 2026). Same level as the widget's own stylesheet (common-style.css).
		return '.qcld-wpbot-lazy #wp-chatbot-chat-container{position:fixed;right:0;bottom:0;width:0;height:0;overflow:hidden;visibility:hidden;z-index:99999}'
			// The icon keeps this place until the widget has loaded: the widget's stylesheet arrives
			// before its scripts and moved the icon (and let the page cover it) in between (owner,
			// 17 November 2026), so the place is kept with !important.
			// The same rule for <body>, which a theme's script cannot wipe (ticket 6552), equally specific.
			. 'html.qcld-wpbot-lazy #wp-chatbot-ball,body.qcld-wpbot-lazy #wp-chatbot-ball{position:fixed!important;right:' . $x . $unit . '!important;bottom:' . $y . $unit . '!important;left:auto!important;top:auto!important;margin:0!important;z-index:999999!important;visibility:visible!important}'
			. '.qcld-wpbot-lazy #wp-chatbot-ball .wp-chatbot-ball{display:block;width:60px;height:60px;padding:0;border:0;border-radius:50%;background:transparent;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.25);overflow:hidden}'
			. '.qcld-wpbot-lazy #wp-chatbot-ball img{display:block;width:60px;height:60px;border-radius:50%;object-fit:cover}'
			. '.qcld-wpbot-lazy #wp-chatbot-ball .wp-chatbot-ball-animator{display:none}'
			. '.qcld-wpbot-loading #wp-chatbot-ball .wp-chatbot-ball{opacity:.7}'
			// The notification box the launcher shows (launcher_notification()): it is fixed to the
			// screen, so it is not clipped by the hidden container, only made visible again.
			. 'html.qcld-wpbot-lazy.qcld-wpbot-notify #wp-chatbot-notification-container.wp-chatbot-notification-container-sliding{visibility:visible}';
	}

	/**
	 * Launcher script (the module's file, read once per request).
	 *
	 * @return string
	 */
	private static function script() {
		$file = dirname( __DIR__, 2 ) . '/assets/js/launcher.js';
		$code = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$code = preg_replace( '#^\s*//.*$#m', '', $code );
		$code = preg_replace( '#/\*.*?\*/#s', '', $code );
		return str_replace( '</script', '<\/script', trim( preg_replace( "/\n\s*/", "\n", $code ) ) );
	}

	/**
	 * Deferred handles (tests, diagnostics).
	 *
	 * @return array
	 */
	public static function deferred() {
		return self::$deferred;
	}
}
