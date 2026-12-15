<?php
/**
 * "Needs AI · Connect AI →" on the screens of features that only work with AI, while Off-grid mode
 * is on (Off-grid round 1: no silent failures, no other "add an API key" nags).
 *
 * - AI Actions also offer "Use a form instead →": the Conversational Forms add-on, the off-grid way to
 *   collect answers (owner, 7 December 2026), or a link to get it when it is not installed.
 * - AI Advanced (Context Aware's AI pick, AI product picks), AI Insight and the other AI screens
 *   say what needs AI.
 *
 * WPBot Core's readiness check gives the same state to AI Writer, SEO & AI Search, Business Context
 * and every module that asks it.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Needs AI notes.
 */
final class Needs_Ai {

	/**
	 * Hook the notes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_core/design_page_top', array( __CLASS__, 'render' ), 6 );
	}

	/**
	 * Screens of AI-only features: page slug => what needs AI.
	 *
	 * @return array<string,string>
	 */
	public static function pages() {
		$pages = array(
			'wpbot_ai_actions'  => __( 'AI Actions ask visitors questions and act on their answers with AI.', 'chatbot' ),
			'qcld-wpbot-ai-pro' => __( 'AI Advanced (AI product picks, the AI pick of Context Aware, AI tools) uses AI.', 'chatbot' ),
		);

		/**
		 * Screens that say "Needs AI" in Off-grid mode: page slug => sentence.
		 *
		 * @param array $pages Pages.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/needs_ai_pages', $pages );
	}

	/**
	 * Where "Use a form instead →" goes: the Conversational Forms add-on's forms, else where to get it.
	 *
	 * @return array { url, label }
	 */
	public static function forms_link() {
		$installed = function_exists( 'qcformbuilder_forms_load' ) || defined( 'WFBCORE_PATH' ) || class_exists( 'Qcformbuilder_Forms' );
		if ( $installed ) {
			return array(
				'url'   => admin_url( 'admin.php?page=qcformbuilder-forms' ),
				'label' => __( 'Use a form instead →', 'chatbot' ),
			);
		}
		return array(
			'url'   => admin_url( 'plugin-install.php?s=conversational+forms+wpbot&tab=search&type=term' ),
			'label' => __( 'Get the free form builder →', 'chatbot' ),
		);
	}

	/**
	 * Print the note on an AI-only screen while Off-grid mode is on.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Mode::is_on() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the page slug.
		$pages = self::pages();
		if ( '' === $page || ! isset( $pages[ $page ] ) ) {
			return;
		}
		if ( 'wpbot_ai_actions' === $page ) {
			echo self::actions_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in actions_html().
			return;
		}
		echo self::html( (string) $pages[ $page ], false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
	}

	/**
	 * The AI Actions note (round 2): which forms run as guided forms without AI and which need AI.
	 *
	 * @return string
	 */
	public static function actions_html() {
		$guided = array();
		$ai     = array();
		foreach ( \QuantumCloud\Chatbot\Leads\Ai_Forms::forms() as $form ) {
			$action = array(
				'form'   => $form,
				'fields' => array(),
			);
			if ( Action_Runner::needs_ai( $action ) ) {
				$ai[] = (string) $form['title'];
			} else {
				$guided[] = (string) $form['title'];
			}
		}
		if ( ! $ai ) {
			return '<div class="wpb-needs-ai-note" role="note" style="margin:0 0 16px;padding:10px 16px;border-radius:8px;background:var(--wpb-soft,#f6f6f4);font-size:13px"><p style="margin:0">'
				. esc_html__( 'Off-grid mode is on: AI Actions run as guided forms. The chatbot asks each numbered question in turn and saves the answers as usual.', 'chatbot' ) . '</p></div>';
		}
		$what = __( 'AI Actions ask visitors questions and act on their answers with AI.', 'chatbot' );
		if ( $guided ) {
			/* translators: %s: AI Actions that run without AI. */
			$what .= ' ' . sprintf( __( 'These run as guided forms while Off-grid mode is on: %s.', 'chatbot' ), implode( ', ', $guided ) );
			/* translators: %s: AI Actions that need AI. */
			$what .= ' ' . sprintf( __( 'These need AI: %s. To run one without AI, write its instructions as numbered questions ("1. What is your name?").', 'chatbot' ), implode( ', ', $ai ) );
		} else {
			$what .= ' ' . __( 'To run one without AI, write its instructions as numbered questions ("1. What is your name?").', 'chatbot' );
		}
		return self::html( $what, true );
	}

	/**
	 * The note.
	 *
	 * @param string $what  What needs AI.
	 * @param bool   $forms Offer "Use a form instead →".
	 * @return string
	 */
	public static function html( $what, $forms = false ) {
		$extra = '';
		if ( $forms ) {
			$link  = self::forms_link();
			$extra = '<a class="wpb-needs-ai__link" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a>';
		}
		$mark = function_exists( 'qcld_wpbot_core_needs_ai_html' )
			? qcld_wpbot_core_needs_ai_html( $extra )
			: '<strong>' . esc_html__( 'Needs AI', 'chatbot' ) . '</strong> <a href="' . esc_url( Offgrid::wizard_url( 'connect' ) ) . '">' . esc_html__( 'Connect AI →', 'chatbot' ) . '</a> ' . $extra;
		if ( wp_style_is( 'qcld-wpbot-core-ai-readiness', 'registered' ) ) {
			wp_enqueue_style( 'qcld-wpbot-core-ai-readiness' );
		}
		return '<div class="wpb-needs-ai-note" role="note" style="margin:0 0 16px;padding:10px 16px;border-radius:8px;background:var(--wpb-soft,#f6f6f4);font-size:13px">'
			. '<p style="margin:0 0 6px">' . esc_html( $what ) . ' ' . esc_html__( 'Off-grid mode is on, so it does not run.', 'chatbot' ) . '</p>'
			. $mark . '</div>';
	}
}
