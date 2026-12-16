<?php
/**
 * Start Menu > Context Aware settings in every edition (owner, 15 December 2026: "in free make the
 * context awareness free also. not a pro feature anymore"). The settings section, its script and its
 * styles moved here from WPBot Pro's settings page; the hosts print it inside their settings form
 * with the action qcld_wpbot_chat/context_aware_section. Saving stays Menu_Rules::maybe_save().
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Context Aware settings section.
 */
final class Menu_Context_Admin {

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/context_aware_section', array( __CLASS__, 'render' ) );
	}

	/**
	 * Print the section (inside the host's settings form) and queue its script and styles.
	 *
	 * @return void
	 */
	public static function render() {
		self::enqueue();
		include dirname( __DIR__, 2 ) . '/templates/menu/context-aware.php';
	}

	/**
	 * The section's script (page rules editor, packs, keywords, preview, suggested questions) and styles.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$file = defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php';
		wp_enqueue_style( 'qcld-wpbot-context-aware', plugins_url( 'assets/admin/context-aware.css', $file ), array(), QCLD_WPBOT_CHAT_VERSION );
		wp_enqueue_script( 'qcld-wpbot-context-aware', plugins_url( 'assets/admin/context-aware.js', $file ), array( 'jquery' ), QCLD_WPBOT_CHAT_VERSION, true );
		wp_localize_script( 'qcld-wpbot-context-aware', 'qcldContextAware', self::strings() );
	}

	/**
	 * The script's texts.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'showQuestion'    => __( 'Show this question', 'chatbot' ),
			'question'        => __( 'Question', 'chatbot' ),
			'remove'          => __( 'Remove', 'chatbot' ),
			'suggestedByAi'   => __( 'Suggested by AI', 'chatbot' ),
			'questionsAdded'  => __( 'New suggestions added. Tick the ones to show, then save.', 'chatbot' ),
			'questionsFailed' => __( 'No questions could be suggested.', 'chatbot' ),
			'packAdded'       => __( 'rules added. Check them in the preview, then save.', 'chatbot' ),
			'packSkipped'     => __( 'Skipped (not in your start menu):', 'chatbot' ),
			'packFailed'      => __( 'The pack could not be added.', 'chatbot' ),
			'writing'         => __( 'Writing…', 'chatbot' ),
			'written'         => __( 'Done. Your own edits were kept.', 'chatbot' ),
			'writeFailed'     => __( 'The keywords could not be written.', 'chatbot' ),
			'byAi'            => __( 'Written by AI', 'chatbot' ),
			'first'           => __( 'Show first', 'chatbot' ),
			'only'            => __( 'Show only', 'chatbot' ),
			'hide'            => __( 'Hide', 'chatbot' ),
			'when'            => __( 'when', 'chatbot' ),
			'all'             => __( 'all conditions match', 'chatbot' ),
			'any'             => __( 'any condition matches', 'chatbot' ),
			'addCondition'    => __( 'Add a condition', 'chatbot' ),
			'removeCondition' => __( 'Remove condition', 'chatbot' ),
			'removeRule'      => __( 'Remove rule', 'chatbot' ),
			'greeting'        => __( 'Line above the menu (optional)', 'chatbot' ),
			'firstMenu'       => __( 'Start menu on this page', 'chatbot' ),
			'afterAnswer'     => __( 'Related buttons after this question', 'chatbot' ),
			'noRelated'       => __( 'No item matches closely enough: the whole start menu shows.', 'chatbot' ),
			'failed'          => __( 'The preview could not run.', 'chatbot' ),
			'loading'         => __( 'Working…', 'chatbot' ),
			'yes'             => __( 'Yes', 'chatbot' ),
			'no'              => __( 'No', 'chatbot' ),
			'contains'        => __( 'contains', 'chatbot' ),
			'notContains'     => __( 'does not contain', 'chatbot' ),
		);
	}
}
