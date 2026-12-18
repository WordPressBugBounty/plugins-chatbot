<?php
/**
 * The chatbot's status line under the WPBot header (owner, 12–13 December 2026: "when the user goes
 * to the dashboard he clearly sees that the chatbot is running off line without AI").
 *
 * One slim line on the ChatBot pages, AI / Settings and the WPBot dashboard:
 * - Off-grid mode: "Off-grid mode. Your chatbot answers from your own site. No AI, no key, no
 *   cost. Connect AI →"; or the AI service that answers.
 * - AI failing: "The AI is not answering, so your chatbot answers in Off-grid mode for now."
 * - Hidden from visitors: "Only you can see the chatbot" with "Show it".
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Status line.
 */
final class Status_Line {

	/**
	 * Hook the line.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_core/design_page_top', array( __CLASS__, 'render' ), 1 );
		add_action( 'admin_post_qcld_wpbot_chat_show_bot', array( __CLASS__, 'show_bot' ) );
	}

	/**
	 * Pages that show the line: the chatbot's pages, AI / Settings and the hosts' dashboards.
	 *
	 * @return string[]
	 */
	public static function pages() {
		$pages = array( 'wpbot_openAi', 'wpbot', 'wpbot-panel', 'wpbot-modules', 'qcld-wpbot-features', 'simple-text-response', 'wpbot-dashboard', 'wpbot-master-control', 'wpbot_master_control' );
		if ( class_exists( '\QuantumCloud\Chatbot\Admin\Admin_Pages' ) ) {
			$pages = array_merge( $pages, array_keys( \QuantumCloud\Chatbot\Admin\Admin_Pages::pages() ) );
		}

		/**
		 * Admin pages (slugs) that show the chatbot's status line.
		 *
		 * @param string[] $pages Page slugs.
		 */
		return array_values( array_unique( (array) apply_filters( 'qcld_wpbot_chat/status_line_pages', $pages ) ) );
	}

	/**
	 * The line's parts for the current state.
	 *
	 * @return array{state:string,text:string,link:string,link_url:string,hidden:bool}
	 */
	public static function state() {
		$hidden = '1' === (string) get_option( 'disable_wp_chatbot', '' );
		$out    = array(
			'state'    => 'ai',
			'text'     => '',
			'link'     => '',
			'link_url' => '',
			'hidden'   => $hidden,
		);
		if ( Mode::is_on() ) {
			$out['state']    = 'offgrid';
			$out['text']     = __( 'Your chatbot answers from your own site. No AI, no key, no cost.', 'chatbot' );
			$out['link']     = __( 'Connect AI →', 'chatbot' );
			$out['link_url'] = Offgrid::wizard_url( 'connect' );
			return $out;
		}
		$provider = \QuantumCloud\Chatbot\Ai\Provider_Settings::answering_provider();
		if ( '' === $provider ) {
			$out['state']    = 'none';
			$out['text']     = __( 'No AI service answers and Off-grid mode is off.', 'chatbot' );
			$out['link']     = __( 'Set up', 'chatbot' );
			$out['link_url'] = Offgrid::wizard_url();
			return $out;
		}
		if ( Mode::ai_failing() ) {
			$out['state']    = 'failing';
			$out['text']     = __( 'The AI is not answering, so your chatbot answers in Off-grid mode until it works again.', 'chatbot' );
			$out['link']     = __( 'Check the AI service', 'chatbot' );
			$out['link_url'] = admin_url( 'admin.php?page=wpbot_openAi&section=providers' );
			return $out;
		}
		$providers = '\QuantumCloud\WPBotCore\AI\Providers';
		$def       = class_exists( $providers ) && method_exists( $providers, 'get' ) ? $providers::get( $provider ) : null;
		/* translators: %s: AI service name. */
		$out['text'] = sprintf( __( 'Your chatbot answers with AI (%s).', 'chatbot' ), $def && ! empty( $def['label'] ) ? (string) $def['label'] : ucfirst( $provider ) );
		return $out;
	}

	/**
	 * Print the line on the chatbot's pages.
	 *
	 * @return void
	 */
	public static function render() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the page slug.
		if ( '' === $page || ! in_array( $page, array_map( 'sanitize_key', self::pages() ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
	}

	/**
	 * The line's HTML.
	 *
	 * @return string
	 */
	public static function html() {
		$state = self::state();
		$label = array(
			'offgrid' => __( 'Off-grid mode.', 'chatbot' ),
			'failing' => __( 'Off-grid answers.', 'chatbot' ),
			'none'    => __( 'Chatbot.', 'chatbot' ),
			'ai'      => __( 'AI mode.', 'chatbot' ),
		);
		$html  = '<div class="wpb-status-line is-' . esc_attr( $state['state'] ) . '" role="status" data-wpb-move="1"><span class="wpb-status-line__main"><span class="wpb-status-line__dot" aria-hidden="true"></span><span><b>' . esc_html( $label[ $state['state'] ] ) . '</b> ' . esc_html( $state['text'] ) . '</span>';
		if ( '' !== $state['link'] ) {
			$html .= ' <a href="' . esc_url( $state['link_url'] ) . '">' . esc_html( $state['link'] ) . '</a>';
		}
		$html .= '</span><span class="wpb-status-line__side">';
		if ( $state['hidden'] ) {
			$html .= '<span>' . esc_html__( 'Only you can see the chatbot', 'chatbot' ) . '</span> <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=qcld_wpbot_chat_show_bot' ), 'qcld_wpbot_chat_show_bot' ) ) . '">' . esc_html__( 'Show it to visitors', 'chatbot' ) . '</a>';
		} else {
			$html .= '<span>' . esc_html__( 'Visible to visitors', 'chatbot' ) . '</span>';
		}
		$html .= '</span></div>';
		// Under the page title (owner, 13 December 2026): the line is printed above the page head and
		// moved into it as soon as the page is read; a page without the head keeps it where it is.
		$html .= '<script>(function(){function m(){var l=document.querySelector(".wpb-status-line[data-wpb-move]");if(!l){return;}var t=document.querySelector(".wpb-pagehead__text");if(t){var h=t.querySelector(".wpb-pagehead__title");if(h){h.insertAdjacentElement("afterend",l);}else{t.appendChild(l);}t.classList.add("has-status");l.classList.add("is-in-head");}l.removeAttribute("data-wpb-move");}if("loading"===document.readyState){document.addEventListener("DOMContentLoaded",m);}else{m();}})();</script>';
		return $html . self::style();
	}

	/**
	 * "Show it to visitors" from the line.
	 *
	 * @return void
	 */
	public static function show_bot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chatbot' ), 403 );
		}
		check_admin_referer( 'qcld_wpbot_chat_show_bot' );
		update_option( 'disable_wp_chatbot', '' );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=wpbot_openAi' ) );
		exit;
	}

	/**
	 * The line's look (WPBot Core design tokens; Light, Dark and the GRID).
	 *
	 * @return string
	 */
	private static function style() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<style>.wpb-status-line{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 16px;margin:0 0 16px;padding:10px 16px;border-radius:8px;background:var(--wpb-accent-soft,#e9f6ee);color:var(--wpb-text,#161616);font-size:13px;line-height:1.5}'
			. '.wpb-status-line.is-failing,.wpb-status-line.is-none{background:var(--wpb-warn-bg,#fdf6e7)}'
			. '.wpb-status-line.is-ai{background:var(--wpb-soft,#f6f6f4)}'
			. '.wpb-status-line__main{display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px}'
			. '.wpb-status-line__dot{width:8px;height:8px;border-radius:50%;background:var(--wpb-accent,#15803d);flex:none}'
			. '.wpb-status-line.is-failing .wpb-status-line__dot,.wpb-status-line.is-none .wpb-status-line__dot{background:#b7791f}'
			. '.wpb-status-line a{color:var(--wpb-accent-text,#137a3a);font-weight:600;text-decoration:none}.wpb-status-line a:hover,.wpb-status-line a:focus{text-decoration:underline}'
			. '.wpb-status-line__side{color:var(--wpb-muted,#45453f)}'
			. 'html.js .wpb-status-line[data-wpb-move]{display:none}'
			. '.wpb-status-line.is-in-head{display:inline-flex;justify-content:flex-start;gap:4px 12px;margin:0;padding:4px 12px;border-radius:999px;font-size:12.5px;line-height:1.4}'
			// To the right of the page title (owner, 17 December 2026); a description, if any, goes under both.
			. '.wpb-pagehead__text.has-status{display:flex;flex-wrap:wrap;align-items:baseline;gap:6px 16px}.wpb-pagehead__text.has-status>:not(.wpb-pagehead__title):not(.wpb-status-line){flex-basis:100%}.wpb-pagehead__text.has-status>.wpb-pagehead__title{margin:0}'
			. '.wpb-status-line.is-in-head .wpb-status-line__side{padding-left:12px;border-left:1px solid var(--wpb-line,#e4e4df)}'
			. '@media (max-width:600px){.wpb-status-line.is-in-head{display:flex;border-radius:10px}.wpb-status-line.is-in-head .wpb-status-line__side{padding-left:18px;border-left:0}}</style>';
	}
}
