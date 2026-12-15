<?php
/**
 * The brand layer (WoowBot plan section 4.4): one place decides what the WoowBot brand changes on
 * the admin screens, and the product logo (same as WPBot Pro, owner, 17 November 2026).
 *
 * The brand is "wpbot" (WPBot Free) or "woowbot" (WoowBot Free, the same code built with the main
 * file qcld-woowbot.php, which defines QCLD_WPBOT_BRAND). For WoowBot the admin screens show the
 * WoowBot name, logo, colour and woowbot.pro links. The chat window is never branded: shoppers
 * never see WPBot, WoowBot, Pro or edition wording.
 *
 * WPBot Free's logo is images/wpbot-logo.webp (before module 0.88.3, the chatbot module's copy)
 * instead of the larger GIF WPBot Pro uses; without either it falls back to images/chatbot.png.
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_brand' ) ) {
	/**
	 * This plugin's brand: "woowbot" or "wpbot".
	 *
	 * @return string
	 */
	function qcld_wpbot_brand() {
		return ( defined( 'QCLD_WPBOT_BRAND' ) && 'woowbot' === QCLD_WPBOT_BRAND ) ? 'woowbot' : 'wpbot';
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_info' ) ) {
	/**
	 * What the brand decides: name, Pro name, website, upgrade link and admin colour.
	 *
	 * @param string $key One key, or '' for all of them.
	 * @return array|string
	 */
	function qcld_wpbot_brand_info( $key = '' ) {
		$woow = 'woowbot' === qcld_wpbot_brand();
		$info = array(
			'brand'   => qcld_wpbot_brand(),
			'name'    => $woow ? 'WoowBot' : 'WPBot',
			'pro'     => $woow ? 'WoowBot Pro' : 'WPBot Pro',
			'site'    => $woow ? 'https://www.woowbot.pro/' : 'https://www.wpbot.pro/',
			'upgrade' => $woow ? 'https://www.woowbot.pro/pricing/' : 'https://www.wpbot.pro/pricing/',
			'color'   => $woow ? '#a0408d' : '#5b4e96',
		);
		/**
		 * What the brand decides on the admin screens.
		 *
		 * @param array  $info  brand, name, pro, site, upgrade, color.
		 * @param string $brand woowbot or wpbot.
		 */
		$info = (array) apply_filters( 'qcld_wpbot_brand_info', $info, qcld_wpbot_brand() );
		if ( '' === $key ) {
			return $info;
		}
		return isset( $info[ $key ] ) ? (string) $info[ $key ] : '';
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_text' ) ) {
	/**
	 * Admin text in this plugin's brand: for WoowBot, "WPBot" becomes "WoowBot" and wpbot.pro links
	 * become woowbot.pro (the rules the old WoowBot Pro sync applied).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function qcld_wpbot_brand_text( $text ) {
		if ( 'woowbot' !== qcld_wpbot_brand() || ! is_string( $text ) || ( false === strpos( $text, 'WPBot' ) && false === stripos( $text, 'wpbot.pro' ) ) ) {
			return $text;
		}
		// The suite name ("WPBot - Growth Suite") is just the product name: WoowBot has no Growth Suite modules.
		$text = str_replace( array( 'WPBot - Growth Suite', 'WPBot – Growth Suite', 'WPBot &#8211; Growth Suite' ), 'WPBot', $text );
		return str_ireplace( array( 'www.wpbot.pro', '//wpbot.pro' ), array( 'www.woowbot.pro', '//woowbot.pro' ), str_replace( 'WPBot', 'WoowBot', $text ) );
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_links' ) ) {
	/**
	 * A WoowBot admin page's output ("WPBot Pro" in text that skips translation, such as the licence notice):
	 * wpbot.pro links lead to woowbot.pro, the WordPress.org support link
	 * to WoowBot's forum, and the suite name is the product name. Only links and that name change, never
	 * other markup.
	 *
	 * @param string $html Page output.
	 * @return string
	 */
	function qcld_wpbot_brand_links( $html ) {
		if ( 'woowbot' !== qcld_wpbot_brand() || ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		return str_replace(
			array( 'https://www.wpbot.pro', 'https://wpbot.pro', 'wordpress.org/support/plugin/chatbot/', 'WPBot - Growth Suite', 'WPBot &#8211; Growth Suite', 'WoowBot - Growth Suite', 'WPBot Pro' ),
			array( 'https://www.woowbot.pro', 'https://woowbot.pro', 'wordpress.org/support/plugin/woowbot-woocommerce-chatbot/', 'WoowBot', 'WoowBot', 'WoowBot', 'WoowBot Pro' ),
			$html
		);
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_logo_is_custom' ) ) {
	/**
	 * Whether another logo replaces the WPBot logo (WPBot Pro's White Label; never in WPBot Free).
	 *
	 * @return bool
	 */
	function qcld_wpbot_brand_logo_is_custom() {
		return false;
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_logo_url' ) ) {
	/**
	 * The logo shown in the admin headers.
	 *
	 * @return string URL.
	 */
	function qcld_wpbot_brand_logo_url() {
		$main = defined( 'QCLD_WPBOT_FREE_FILE' ) ? QCLD_WPBOT_FREE_FILE : dirname( __DIR__ ) . '/qcld-wpwbot.php';
		if ( 'woowbot' === qcld_wpbot_brand() && file_exists( dirname( __DIR__ ) . '/woowbot/images/woowbot-logo.png' ) ) {
			$url = plugins_url( 'woowbot/images/woowbot-logo.png', $main );
		} elseif ( file_exists( dirname( __DIR__ ) . '/images/wpbot-logo.webp' ) ) {
			// The host's own copy: the chatbot module dropped its copy when the chat button moved to the SVG mark (module 0.88.3).
			$url = plugins_url( 'images/wpbot-logo.webp', $main );
		} elseif ( file_exists( dirname( __DIR__ ) . '/includes/chatbot/assets/img/wpbot-logo.webp' ) ) {
			$url = plugins_url( 'includes/chatbot/assets/img/wpbot-logo.webp', $main );
		} else {
			$url = plugins_url( 'images/chatbot.png', $main );
		}
		/** This filter is documented in WPBot Pro's includes/wpbot-brand.php. */
		return (string) apply_filters( 'qcld_wpbot_brand_logo_url', $url, false );
	}
}

if ( ! function_exists( 'qcld_wpbot_brand_hook' ) ) {
	/**
	 * Translated admin text in the brand (gettext filters).
	 *
	 * @param string $translation Translated text.
	 * @return string
	 */
	function qcld_wpbot_brand_gettext( $translation ) {
		return qcld_wpbot_brand_text( $translation );
	}

	/**
	 * Menu titles are not always translated: the admin menu in the brand.
	 *
	 * @return void
	 */
	function qcld_wpbot_brand_admin_menu() {
		global $menu, $submenu;
		foreach ( (array) $menu as $index => $item ) {
			foreach ( array( 0, 3 ) as $field ) {
				if ( isset( $item[ $field ] ) ) {
					$menu[ $index ][ $field ] = qcld_wpbot_brand_text( $item[ $field ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the menu titles change.
				}
			}
		}
		foreach ( (array) $submenu as $parent => $items ) {
			foreach ( (array) $items as $index => $item ) {
				foreach ( array( 0, 3 ) as $field ) {
					if ( isset( $item[ $field ] ) ) {
						$submenu[ $parent ][ $index ][ $field ] = qcld_wpbot_brand_text( $item[ $field ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the menu titles change.
					}
				}
			}
		}
	}

	/**
	 * The brand colour on the admin screens (the admin stylesheets read --woobot-primary).
	 *
	 * @return void
	 */
	function qcld_wpbot_brand_admin_colour() {
		$colour = qcld_wpbot_brand_info( 'color' );
		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $colour ) ) {
			return;
		}
		echo '<style id="qcld-wpbot-brand-colour">:root,body{--woobot-primary:' . esc_html( $colour ) . ';--woobot-primary-color:' . esc_html( $colour ) . ';--woobot-primary-dark:' . esc_html( $colour ) . ';}</style>' . "\n";
	}

	/**
	 * WoowBot: the admin screens in its brand. Front-end and AJAX requests (the chat) are never changed.
	 *
	 * @return void
	 */
	function qcld_wpbot_brand_hook() {
		if ( 'woowbot' !== qcld_wpbot_brand() || ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		add_filter( 'gettext', 'qcld_wpbot_brand_gettext', 20 );
		add_filter( 'gettext_with_context', 'qcld_wpbot_brand_gettext', 20 );
		add_filter( 'ngettext', 'qcld_wpbot_brand_gettext', 20 );
		add_filter( 'admin_title', 'qcld_wpbot_brand_text', 20 );
		add_action( 'admin_menu', 'qcld_wpbot_brand_admin_menu', PHP_INT_MAX );
		add_action( 'admin_head', 'qcld_wpbot_brand_admin_colour', 99 );
		add_action(
			'admin_init',
			static function () {
				ob_start( 'qcld_wpbot_brand_links' );
			},
			0
		);
	}
	add_action( 'plugins_loaded', 'qcld_wpbot_brand_hook', 0 );
}

if ( ! function_exists( 'qcld_wpbot_woowbot_scope_hook' ) ) {
	/**
	 * The modules WoowBot leaves out (WoowBot plan D2), as the shared screens name them.
	 *
	 * @return array{sections: string[], spend: string[]}
	 */
	function qcld_wpbot_woowbot_left_out() {
		return array(
			// Permissions sections (WPBot Core).
			'sections' => array( 'writer', 'marketing', 'social', 'insight', 'seo', 'dashboard' ),
			// AI spending groups (WPBot Core).
			'spend'    => array( 'writer', 'seo', 'social', 'insights' ),
		);
	}

	/**
	 * WoowBot's text for the shared screens' sentences that list the modules WoowBot leaves out:
	 * original English text => WoowBot's text ('' hides a list item).
	 *
	 * @return array<string,string>
	 */
	function qcld_wpbot_woowbot_texts() {
		return array(
			'Which AI answers the chatbot, with a backup and a cheaper model for short questions. Your other AI features (writing, SEO, social and more) use these keys too, unless you give a feature its own keys.' => 'Which AI answers the chatbot, with a backup and a cheaper model for short questions. Your other AI features use these keys too, unless you give a feature its own keys.',
			'Every AI feature (writing, marketing emails, SEO, replies to reviews, social posts) reads this before it writes, so the results sound like you and get your facts right.' => 'The chatbot reads this before it answers, so its replies sound like you and get your facts right.',
			// Business Context "Used by" chips.
			'AI Writer'       => 'Chatbot',
			'SEO & AI Search' => '',
			'AI Marketing'    => '',
			'AI Outreach'     => '',
			'Email and Outreach' => '',
			'Social posts'    => '',
		);
	}

	/**
	 * Phrases inside longer admin texts that name a module WoowBot leaves out.
	 *
	 * @return array<string,string>
	 */
	function qcld_wpbot_woowbot_phrases() {
		return array(
			' Each answer tags the lead in AI Marketing.' => ' Each answer tags the lead.',
			' Each answer tags the lead in AI Outreach.' => ' Each answer tags the lead.',
			' Each answer tags the lead in Email and Outreach.' => ' Each answer tags the lead.',
			'Your other AI features (writing, SEO, social and more) use' => 'Your other AI features use',
		);
	}

	/**
	 * Translated admin text: whole sentences first, then phrases.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Original text.
	 * @return string
	 */
	function qcld_wpbot_woowbot_gettext( $translation, $text = '' ) {
		$texts = qcld_wpbot_woowbot_texts();
		// List items ('' or the chip names) change only in the Business Context screen's script.
		if ( isset( $texts[ $text ] ) && '' !== $texts[ $text ] && strlen( $text ) > 40 ) {
			return $texts[ $text ];
		}
		foreach ( qcld_wpbot_woowbot_phrases() as $from => $to ) {
			if ( false !== strpos( $translation, $from ) ) {
				$translation = str_replace( $from, $to, $translation );
			}
		}
		return $translation;
	}

	/**
	 * Permissions sections WoowBot has.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	function qcld_wpbot_woowbot_permission_sections( $sections ) {
		return array_diff_key( (array) $sections, array_flip( qcld_wpbot_woowbot_left_out()['sections'] ) );
	}

	/**
	 * AI spending groups WoowBot has.
	 *
	 * @param array $groups Groups.
	 * @return array
	 */
	function qcld_wpbot_woowbot_spend_features( $groups ) {
		return array_diff_key( (array) $groups, array_flip( qcld_wpbot_woowbot_left_out()['spend'] ) );
	}

	/**
	 * The product name on shared screens, in emails and requests: WoowBot (a White Label name wins).
	 *
	 * @param array $brand Brand.
	 * @return array
	 */
	function qcld_wpbot_woowbot_core_brand( $brand ) {
		$brand = (array) $brand;
		foreach ( array( 'name', 'pro_name' ) as $key ) {
			if ( isset( $brand[ $key ] ) && is_string( $brand[ $key ] ) ) {
				$brand[ $key ] = str_replace( 'WPBot', 'WoowBot', $brand[ $key ] );
			}
		}
		if ( empty( $brand['name'] ) ) {
			$brand['name'] = 'WoowBot';
		}
		return $brand;
	}

	/**
	 * Admin page text outside tags, scripts and styles: "WPBot" in text a screen prints without
	 * translating it reads "WoowBot". Attributes and code are never changed.
	 *
	 * @param string $html Page output.
	 * @return string
	 */
	function qcld_wpbot_woowbot_html_text( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'WPBot' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'#(<(script|style|textarea)\b.*?</\2\s*>)|>([^<]+)<#is',
			static function ( $m ) {
				if ( '' !== $m[1] ) {
					return $m[0];
				}
				return '>' . str_replace( 'WPBot', 'WoowBot', $m[3] ) . '<';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/**
	 * The shared screens' scripts (wp.i18n): the same texts, and "WPBot" reads "WoowBot". Chips and
	 * presets of left-out modules are hidden.
	 *
	 * @return void
	 */
	function qcld_wpbot_woowbot_admin_scripts() {
		$map = wp_json_encode( qcld_wpbot_woowbot_texts() );
		wp_add_inline_script(
			'wp-i18n',
			'(function(){if(!window.wp||!wp.hooks||!wp.hooks.addFilter){return;}var m=' . $map . ';wp.hooks.addFilter("i18n.gettext","qcld/woowbot",function(t,s){if(Object.prototype.hasOwnProperty.call(m,s)){return m[s];}return typeof t==="string"?t.split("WPBot").join("WoowBot"):t;});})();',
			'after'
		);
		wp_register_style( 'qcld-woowbot-scope', false, array(), '1' );
		wp_enqueue_style( 'qcld-woowbot-scope' );
		wp_add_inline_style( 'qcld-woowbot-scope', '.qcwc-bc__chip:empty,.qcwc-presets button[value="editors_writer"],.qcwc-presets button[value="authors_writer"]{display:none!important}' );
	}

	/**
	 * WoowBot's admin theme skin: glass (Light and Dark only).
	 *
	 * @return string
	 */
	function qcld_wpbot_woowbot_admin_skin() {
		return 'glass';
	}

	/**
	 * The glass skin's font: Inter (the WPBot hosts load no web font for the admin theme).
	 *
	 * @return string
	 */
	function qcld_wpbot_woowbot_admin_font() {
		return 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap';
	}

	/**
	 * WoowBot packages: the shared screens show only what WoowBot has (plan D2).
	 *
	 * @return void
	 */
	function qcld_wpbot_woowbot_scope_hook() {
		if ( 'woowbot' !== qcld_wpbot_brand() ) {
			return;
		}
		add_filter( 'qcld_wpbot_core/permission_sections', 'qcld_wpbot_woowbot_permission_sections', 99 );
		// The glass design (owner, 6 and 7 December 2026: one dashboard design for WoowBot, every page
		// in glass, Light and Dark only, no GRID): the chatbot module's Home and AI / Settings sections,
		// and the admin theme's glass skin on every WoowBot page.
		add_filter( 'qcld_wpbot_chat/glass_admin', '__return_true' );
		add_filter( 'qcld_admin_theme_skin', 'qcld_wpbot_woowbot_admin_skin' );
		add_filter( 'qcld_admin_theme_font_url', 'qcld_wpbot_woowbot_admin_font', 20 );
		add_filter(
			'qcld_wpbot_chat/glass_menu_parent',
			static function () {
				return 'wpbot_openAi';
			}
		);
		add_filter( 'qcld_wpbot_core/spend_features', 'qcld_wpbot_woowbot_spend_features', 99 );
		if ( ! function_exists( 'qcld_wpbot_is_active_white_label' ) || ! qcld_wpbot_is_active_white_label() ) {
			add_filter( 'qcld_wpbot_core/brand', 'qcld_wpbot_woowbot_core_brand', 99 );
		}
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		add_filter( 'gettext', 'qcld_wpbot_woowbot_gettext', 19, 2 );
		add_action( 'admin_enqueue_scripts', 'qcld_wpbot_woowbot_admin_scripts', 1 );
		if ( ! function_exists( 'qcld_wpbot_is_active_white_label' ) || ! qcld_wpbot_is_active_white_label() ) {
			add_action(
				'admin_init',
				static function () {
					ob_start( 'qcld_wpbot_woowbot_html_text' );
				},
				1
			);
		}
	}
	add_action( 'plugins_loaded', 'qcld_wpbot_woowbot_scope_hook', 0 );
}
