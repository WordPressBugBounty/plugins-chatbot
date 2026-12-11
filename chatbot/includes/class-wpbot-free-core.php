<?php
/**
 * WPBot Core in WPBot Free: loads the bundled WPBot Core (includes/wpbot-core/) and registers
 * WPBot Free as its host, whichever modules the package ships.
 *
 * AI Writer, SEO & AI Search, Social and AI Marketing also load WPBot Core, but a package can
 * leave them out (WoowBot plan D2, packaging PK2): the chatbot's knowledge base and AI services
 * need WPBot Core all the same.
 *
 * Loaded from qcld-wpwbot.php before the module loaders.
 *
 * @package WPBot
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '7.4', '<' ) || ! file_exists( __DIR__ . '/wpbot-core/wpbot-core.php' ) ) {
	return;
}

// The loader inside picks the newest bundled copy, so another WPBot plugin never loads it twice.
require_once __DIR__ . '/wpbot-core/wpbot-core.php';

if ( ! function_exists( 'qcld_wpbot_free_core_register' ) ) {
	/**
	 * Register WPBot Free as the WPBot Core host (the module loaders define the same function;
	 * whichever file loads first defines it).
	 *
	 * @return void
	 */
	function qcld_wpbot_free_core_register() {
		require_once __DIR__ . '/class-wpbot-free-core-adapter.php';
		\QuantumCloud\WPBotCore\Core::instance()->register_host( QCLD_WPBot_Free_Core_Adapter::instance() );
	}
	add_action( 'qcld_wpbot_core/loaded', 'qcld_wpbot_free_core_register' );
}
