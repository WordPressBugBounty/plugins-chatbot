<?php
/**
 * AI / Settings › Features (owner, 14 December 2026): the switches for WPBot's extra features
 * (AI Writer, SEO & AI Search, Email and Outreach, Social, Site Insight, Asset Cache, Help Center).
 * They are not chatbot modules, so they are not on ChatBot › Modules (WPBot Pro) or ChatBot ›
 * Features (WPBot Free): a "Features" button at the top of AI / Settings, left of "Setup wizard",
 * opens a panel with them. The setup wizard's tools step uses the same list (Ai_Wizard::tools()).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Extra features panel.
 */
final class Suite_Features {

	/**
	 * The admin-post action and nonce.
	 */
	const ACTION = 'qcld_wpbot_chat_suite_features';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
	}

	/**
	 * Ids of the extra features (registry ids; Help Center keeps its own switch).
	 *
	 * @return string[]
	 */
	public static function ids() {
		/**
		 * Registry ids that are WPBot's extra features, not chatbot modules: they are switched on
		 * AI / Settings › Features and left out of ChatBot › Modules and ChatBot › Features.
		 *
		 * @param string[] $ids Ids.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/suite_feature_ids', array( 'ai-writer', 'seo-ai-search', 'ai-marketing', 'social', 'site-insight', 'asset-cache', 'help-center' ) ) ) );
	}

	/**
	 * Whether a registry id or stored path is an extra feature.
	 *
	 * @param string $id_or_path Registry id, or the path stored in wpbot_master_addons.
	 * @return bool
	 */
	public static function is_suite( $id_or_path ) {
		$id_or_path = (string) $id_or_path;
		if ( in_array( $id_or_path, self::ids(), true ) ) {
			return true;
		}
		return in_array( $id_or_path, self::paths(), true );
	}

	/**
	 * Stored paths of the extra features the registry knows.
	 *
	 * @return string[]
	 */
	public static function paths() {
		$registry = function_exists( 'qcld_wpbot_chat_modules' ) ? qcld_wpbot_chat_modules() : null;
		$paths    = array();
		if ( $registry ) {
			foreach ( self::ids() as $id ) {
				$module = $registry->get( $id );
				if ( $module ) {
					$paths[] = (string) $module['path'];
				}
			}
		}
		return $paths;
	}

	/**
	 * What switching a feature off stops (from the host), id => sentence.
	 *
	 * @return array<string,string>
	 */
	public static function warnings() {
		/**
		 * What switching each extra feature off stops (id => sentence), shown before it is saved.
		 *
		 * @param array<string,string> $warnings Warnings.
		 */
		return array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/suite_feature_warnings', array() ) );
	}

	/**
	 * The "Features" button and its panel (AI / Settings header), '' when there is nothing to switch.
	 *
	 * @return string
	 */
	public static function html() {
		$tools = Ai_Wizard::tools();
		if ( ! $tools || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$warnings = self::warnings();
		$back     = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$html     = '<button type="button" class="qcwp-btn" id="wpbot-suite-features-open" aria-haspopup="dialog" aria-controls="wpbot-suite-features"><span class="dashicons dashicons-screenoptions" aria-hidden="true"></span>' . esc_html__( 'Features', 'chatbot' ) . '</button>';
		$html    .= '<dialog class="qcwp-suite-dialog" id="wpbot-suite-features" aria-labelledby="wpbot-suite-features-title">';
		$html    .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		$html    .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '"><input type="hidden" name="features_sent" value="1">';
		$html    .= '<div class="qcwp-suite-dialog__head"><h2 id="wpbot-suite-features-title">' . esc_html__( 'Features', 'chatbot' ) . '</h2><button type="button" class="qcwp-btn is-small" data-suite-close>' . esc_html__( 'Close', 'chatbot' ) . '</button></div>';
		$html    .= '<p class="qcwp-help">' . esc_html__( 'Switch on the tools you use. A tool that is off does not load at all; its settings and data are kept.', 'chatbot' ) . '</p><div class="qcwp-suite-dialog__list">';
		foreach ( $tools as $tool ) {
			$warn  = isset( $warnings[ $tool['id'] ] ) ? $warnings[ $tool['id'] ] : '';
			$html .= '<label class="qcwp-switch"><span><strong>' . esc_html( $tool['label'] ) . '</strong><small>' . esc_html( $tool['help'] ) . ( ! empty( $tool['needsAi'] ) ? ' ' . esc_html__( 'Needs AI.', 'chatbot' ) : '' ) . '</small></span>'
				. '<input type="checkbox" role="switch" name="features[]" value="' . esc_attr( $tool['id'] ) . '"' . checked( ! empty( $tool['on'] ), true, false ) . ( '' !== $warn ? ' data-warn="' . esc_attr( $warn ) . '"' : '' ) . ' data-name="' . esc_attr( $tool['label'] ) . '"></label>';
		}
		$html .= '</div><div class="qcwp-actions"><button type="submit" class="qcwp-btn is-primary">' . esc_html__( 'Save features', 'chatbot' ) . '</button></div></form></dialog>';
		$html .= '<script>(function(){var d=document.getElementById("wpbot-suite-features"),o=document.getElementById("wpbot-suite-features-open");if(!d||!o){return;}'
			. 'var boxes=[].slice.call(d.querySelectorAll("input[name=\'features[]\']")),was={};boxes.forEach(function(b){was[b.value]=b.checked;});'
			. 'o.addEventListener("click",function(){if(d.showModal){d.showModal();}else{d.setAttribute("open","");}});'
			. 'd.querySelector("[data-suite-close]").addEventListener("click",function(){if(d.close){d.close();}else{d.removeAttribute("open");}});'
			. 'd.querySelector("form").addEventListener("submit",function(e){var off=boxes.filter(function(b){return was[b.value]&&!b.checked&&b.getAttribute("data-warn");});'
			. 'if(off.length&&!window.confirm(off.map(function(b){return b.getAttribute("data-name")+": "+b.getAttribute("data-warn");}).join("\n\n"))){e.preventDefault();}});'
			. 'if(/[?&]features=open/.test(location.search)){o.click();}})();</script>';
		return $html;
	}

	/**
	 * Save the panel.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chatbot' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$on = isset( $_POST['features'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['features'] ) ) : array();
		Ai_Wizard::save_tools( $on );
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		$back = '' !== $back ? $back : admin_url( 'admin.php?page=wpbot_openAi' );
		wp_safe_redirect( add_query_arg( 'updated', '1', remove_query_arg( 'features', $back ) ) );
		exit;
	}
}
