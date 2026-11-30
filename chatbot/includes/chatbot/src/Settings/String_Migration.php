<?php
/**
 * One-time rewrite of the chatbot's stored texts into the store's shapes, with backups.
 *
 * Runs automatically once per site after an upgrade (version-gated, on admin_init),
 * after saving a backup of every language option. Idempotent: running it again
 * changes nothing. Restore puts a backup back exactly; export/import move the texts
 * between sites as JSON (import accepts registered keys only).
 *
 * Multisite: options are per site, so each site migrates the first time an admin
 * screen loads on it.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * String migration, backup and restore.
 */
final class String_Migration {

	/**
	 * Storage schema version this module writes.
	 */
	const VERSION = 1;

	/**
	 * Option holding the site's schema version.
	 */
	const VERSION_OPTION = 'qcld_wpbot_chat_lang_schema_v';

	/**
	 * Option listing the backups (newest last).
	 */
	const INDEX_OPTION = 'qcld_wpbot_chat_lang_backups';

	/**
	 * Backup option name prefix (+ timestamp and a random suffix).
	 */
	const BACKUP_PREFIX = 'qcld_wpbot_chat_lang_backup_';

	/**
	 * Backups kept.
	 */
	const KEEP = 2;

	/**
	 * Export format name.
	 */
	const FORMAT = 'wpbot-chatbot-texts';

	/**
	 * Language settings saved with the texts (not rewritten, only backed up).
	 */
	const CONFIG_OPTIONS = array(
		'wp_chatbot_language_center_language',
		'wpbotml_languages',
		'wpbotml_Default_language',
		'qcld_multilang_separate_url',
		'wpbotml_url_urls',
		'qc_wpbot_menu_order',
		'qcld_wpbot_menu_items',
		'wpbot_trigger_intent',
		'wpbot_trigger_intent_loggged_in',
		'qlcd_wp_chatbot_notifications',
		'qlcd_wp_chatbot_notifications_intent',
		'support_query',
		'support_ans',
	);

	/**
	 * Hook the automatic run.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( self::class, 'maybe_run' ), 20 );
	}

	/**
	 * Run once when the stored schema is older than this module's.
	 *
	 * @return bool Whether it ran.
	 */
	public static function maybe_run() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::VERSION ) {
			return false;
		}
		if ( get_transient( 'qcld_wpbot_chat_lang_migrating' ) ) {
			return false;
		}
		set_transient( 'qcld_wpbot_chat_lang_migrating', 1, 5 * MINUTE_IN_SECONDS );
		self::run();
		delete_transient( 'qcld_wpbot_chat_lang_migrating' );
		return true;
	}

	/**
	 * Back up, then store every registered text in the store's shape.
	 *
	 * @return array Keys that changed.
	 */
	public static function run() {
		$from    = (int) get_option( self::VERSION_OPTION, 0 );
		$changed = array();
		self::backup( 'Before the language storage update (schema ' . $from . ' to ' . self::VERSION . ')' );
		foreach ( array_keys( String_Registry::all() ) as $key ) {
			$stored = get_option( $key, null );
			if ( null === $stored || false === $stored ) {
				continue;
			}
			// Keep each value's form: per language stays per language, a single value stays single
			// (old code that reads the option directly keeps working). Only the editor adds languages.
			$per    = String_Store::is_per_language( $stored );
			$shaped = String_Store::shape( $key, String_Store::normalize( $key, $stored ), $per );
			if ( $shaped !== $stored ) {
				update_option( $key, $shaped );
				$changed[] = $key;
			}
		}
		update_option( self::VERSION_OPTION, self::VERSION );
		/**
		 * The chatbot's stored texts were rewritten.
		 *
		 * @param string[] $changed Keys that changed.
		 * @param int      $from    Previous schema version.
		 */
		do_action( 'qcld_wpbot_chat/strings_migrated', $changed, $from );
		return $changed;
	}

	/**
	 * Save every language option as one backup. Keeps the newest KEEP backups.
	 *
	 * @param string $label What the backup is for.
	 * @return string Backup id (option name).
	 */
	public static function backup( $label = '' ) {
		$options = array();
		foreach ( self::keys() as $key ) {
			$options[ $key ] = get_option( $key, null );
		}
		$time  = time();
		$index = self::index();
		$id    = self::BACKUP_PREFIX . $time . '_' . substr( md5( uniqid( '', true ) ), 0, 8 );
		update_option(
			$id,
			array(
				'created' => $time,
				'label'   => (string) $label,
				'schema'  => (int) get_option( self::VERSION_OPTION, 0 ),
				'options' => $options,
			),
			false
		);
		$index[] = $id;
		$excess  = count( $index ) - self::KEEP;
		for ( $i = 0; $i < $excess; $i++ ) {
			delete_option( array_shift( $index ) );
		}
		update_option( self::INDEX_OPTION, $index, false );
		return $id;
	}

	/**
	 * Backups, newest first: id, created, label, schema.
	 *
	 * @return array[]
	 */
	public static function backups() {
		$out = array();
		foreach ( array_reverse( self::index() ) as $id ) {
			$backup = get_option( $id, null );
			if ( is_array( $backup ) ) {
				$out[] = array(
					'id'      => $id,
					'created' => isset( $backup['created'] ) ? (int) $backup['created'] : 0,
					'label'   => isset( $backup['label'] ) ? (string) $backup['label'] : '',
					'schema'  => isset( $backup['schema'] ) ? (int) $backup['schema'] : 0,
				);
			}
		}
		return $out;
	}

	/**
	 * Put a backup back exactly (options missing at backup time are deleted). The
	 * current state is backed up first, so a restore can be undone.
	 *
	 * @param string $id Backup id.
	 * @return bool
	 */
	public static function restore( $id ) {
		if ( ! in_array( $id, self::index(), true ) ) {
			return false;
		}
		$backup = get_option( $id, null );
		if ( ! is_array( $backup ) || ! isset( $backup['options'] ) || ! is_array( $backup['options'] ) ) {
			return false;
		}
		self::backup( 'Before restoring the backup of ' . gmdate( 'Y-m-d H:i', isset( $backup['created'] ) ? (int) $backup['created'] : 0 ) . ' UTC' );
		Language_Guard::bypass(
			static function () use ( $backup ) {
				foreach ( $backup['options'] as $key => $value ) {
					if ( ! in_array( $key, self::keys(), true ) ) {
						continue;
					}
					if ( null === $value ) {
						delete_option( $key );
					} else {
						update_option( $key, $value );
					}
				}
			}
		);
		update_option( self::VERSION_OPTION, isset( $backup['schema'] ) ? (int) $backup['schema'] : 0 );
		/**
		 * A backup of the chatbot's texts was restored.
		 *
		 * @param string $id Backup id.
		 */
		do_action( 'qcld_wpbot_chat/strings_restored', $id );
		return true;
	}

	/**
	 * Every registered text as an export array (encode with wp_json_encode()).
	 *
	 * @return array
	 */
	public static function export() {
		$strings = array();
		foreach ( array_keys( String_Registry::all() ) as $key ) {
			$map = String_Store::read( $key );
			if ( $map ) {
				$strings[ $key ] = $map;
			}
		}
		return array(
			'format'    => self::FORMAT,
			'version'   => self::VERSION,
			'default'   => Locale::site_default(),
			'languages' => Locale::languages(),
			'strings'   => $strings,
		);
	}

	/**
	 * Import an export. Registered keys and valid locales only; other entries are
	 * reported and skipped. Backs up first.
	 *
	 * @param array|string $data      Export array or its JSON.
	 * @param bool         $overwrite Replace texts that already have a value (else fill empty ones only).
	 * @return array imported (count), skipped (list of reasons), error ('' when fine).
	 */
	public static function import( $data, $overwrite = true ) {
		$result = array(
			'imported' => 0,
			'skipped'  => array(),
			'error'    => '',
		);
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
		if ( ! is_array( $data ) || ! isset( $data['format'] ) || self::FORMAT !== $data['format'] || ! isset( $data['strings'] ) || ! is_array( $data['strings'] ) ) {
			$result['error'] = 'This is not a WPBot chatbot texts export.';
			return $result;
		}
		if ( isset( $data['version'] ) && (int) $data['version'] > self::VERSION ) {
			$result['error'] = 'This export comes from a newer WPBot version. Update WPBot first.';
			return $result;
		}
		self::backup( 'Before importing texts' );
		foreach ( $data['strings'] as $key => $map ) {
			if ( ! String_Registry::has( $key ) ) {
				$result['skipped'][] = sprintf( 'Unknown text %s', substr( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ), 0, 80 ) );
				continue;
			}
			if ( ! is_array( $map ) ) {
				$result['skipped'][] = sprintf( 'Text %s has no languages', $key );
				continue;
			}
			$current = String_Store::read( $key );
			$touched = false;
			foreach ( $map as $locale => $value ) {
				$locale = (string) $locale;
				if ( ! Locale::is_tag( $locale ) ) {
					$result['skipped'][] = sprintf( 'Text %1$s: language %2$s is not valid', $key, substr( Locale::sanitize( $locale ), 0, 20 ) );
					continue;
				}
				if ( ! is_string( $value ) && ! is_array( $value ) ) {
					continue;
				}
				if ( ! $overwrite && isset( $current[ $locale ] ) && ! String_Store::is_empty( $current[ $locale ] ) ) {
					continue;
				}
				$current[ $locale ] = $value;
				$touched            = true;
			}
			if ( $touched ) {
				String_Store::write( $key, $current );
				++$result['imported'];
			}
		}//end foreach
		return $result;
	}

	/**
	 * Option keys a backup holds: registered texts and the language settings.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_values( array_unique( array_merge( array_keys( String_Registry::all() ), self::CONFIG_OPTIONS ) ) );
	}

	/**
	 * Backup ids, oldest first.
	 *
	 * @return string[]
	 */
	private static function index() {
		$index = get_option( self::INDEX_OPTION, array() );
		return is_array( $index ) ? array_values( array_filter( $index, 'is_string' ) ) : array();
	}
}
