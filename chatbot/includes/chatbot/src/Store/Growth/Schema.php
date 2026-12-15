<?php
/**
 * Tables of the WooCommerce chat features:
 *
 * - {prefix}qcld_wpbot_chat_stock_alerts: back-in-stock requests. Same name and columns as in WPBot
 *   Pro before 0.79, which created it, so sites that had it keep every request (dbDelta leaves an
 *   identical table as it is).
 * - {prefix}qcld_wpbot_chat_copurchase: how many completed orders of the last 12 months had two
 *   products together, built every night (Copurchase). Only pairs found in two or more orders stay.
 *
 * The version is kept in its own option, qcld_wpbot_chat_store_growth_db: WPBot Pro's
 * qcld_wpbot_chat_growth_db stays with WPBot Pro's own retention table, so neither one marks the
 * other's tables as made. The qcld_wpbot_chat_ prefix puts both under the module's uninstall.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Growth schema.
 */
final class Schema {

	/**
	 * Schema version.
	 */
	const VERSION = 1;

	/**
	 * Version option.
	 */
	const OPTION = 'qcld_wpbot_chat_store_growth_db';

	/**
	 * Back-in-stock table.
	 *
	 * @return string
	 */
	public static function alerts() {
		global $wpdb;
		return $wpdb->prefix . 'qcld_wpbot_chat_stock_alerts';
	}

	/**
	 * Bought-together table.
	 *
	 * @return string
	 */
	public static function copurchase() {
		global $wpdb;
		return $wpdb->prefix . 'qcld_wpbot_chat_copurchase';
	}

	/**
	 * Whether the tables are installed.
	 *
	 * @return bool
	 */
	public static function installed() {
		return (int) get_option( self::OPTION, 0 ) >= self::VERSION;
	}

	/**
	 * Installs when needed (safe to run twice).
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( ! self::installed() ) {
			self::install();
		}
	}

	/**
	 * The CREATE statements (pure).
	 *
	 * @param string $alerts     Alerts table.
	 * @param string $copurchase Bought-together table.
	 * @param string $charset    Charset and collation.
	 * @return string[]
	 */
	public static function sql( $alerts, $copurchase, $charset ) {
		return array(
			"CREATE TABLE {$alerts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  store varchar(20) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  email_hash char(64) NOT NULL DEFAULT '',
  visitor_key varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'waiting',
  locale varchar(20) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  notified_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY product_email (product_id, email_hash),
  KEY status_product (status, product_id),
  KEY email_hash (email_hash)
) {$charset};",
			"CREATE TABLE {$copurchase} (
  gen int(10) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  related_id bigint(20) unsigned NOT NULL DEFAULT 0,
  orders int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (gen, product_id, related_id),
  KEY gen_product_orders (gen, product_id, orders)
) {$charset};",
		);
	}

	/**
	 * Creates the tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::sql( self::alerts(), self::copurchase(), $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}
		update_option( self::OPTION, self::VERSION, false );
	}
}
