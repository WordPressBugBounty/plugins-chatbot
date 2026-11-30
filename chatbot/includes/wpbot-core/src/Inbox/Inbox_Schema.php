<?php
/**
 * Table of the Global Inbox item list (messaging channels track, owner decision D4).
 *
 * Own migration option, as the wpbot-core rules ask of every track that is not the version
 * owner: qcld_wpbot_core_inbox_db_version. Forward-only, safe to run twice.
 *
 * Version 1: the item table. One row per conversation, comment or review that a module shows in
 * WPBot › Inbox; the module keeps the record itself and is the only writer of its rows.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Inbox;

use QuantumCloud\WPBotCore\Storage\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Inbox schema.
 */
final class Inbox_Schema {

	const VERSION = '1';

	const OPTION = 'qcld_wpbot_core_inbox_db_version';

	const ITEMS = 'qcld_wpbot_core_inbox_items';

	/**
	 * Hook the installer.
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 6 );
	}

	/**
	 * Install or upgrade when the signature changed.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_option( self::OPTION ) !== self::signature() ) {
			self::install();
		}
	}

	/**
	 * Version plus a hash of the definitions.
	 *
	 * @return string
	 */
	public static function signature() {
		return self::VERSION . ':' . md5( implode( '', self::definitions() ) );
	}

	/**
	 * Run dbDelta.
	 *
	 * @return void
	 */
	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::definitions() as $sql ) {
			dbDelta( $sql );
		}
		update_option( self::OPTION, self::signature(), true );
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		return Schema::table( self::ITEMS );
	}

	/**
	 * CREATE TABLE statements.
	 *
	 * @return string[]
	 */
	public static function definitions() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$items   = self::table();
		return array(
			"CREATE TABLE {$items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(40) NOT NULL DEFAULT '',
  owner_ref varchar(191) NOT NULL DEFAULT '',
  tab varchar(40) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'open',
  scope varchar(100) NOT NULL DEFAULT '',
  assignee bigint(20) unsigned NOT NULL DEFAULT 0,
  channel varchar(40) NOT NULL DEFAULT '',
  contact varchar(190) NOT NULL DEFAULT '',
  title varchar(190) NOT NULL DEFAULT '',
  excerpt varchar(255) NOT NULL DEFAULT '',
  meta text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_ref (source,owner_ref),
  KEY tab_status (tab,status,updated_at),
  KEY source_scope (source,scope),
  KEY assignee (assignee)
) {$charset};",
		);
	}
}
