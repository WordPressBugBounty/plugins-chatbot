<?php
/**
 * Voice messages table ({prefix}qcld_wpbot_chat_voice_messages): one row per message, with the
 * visitor's details, the page, the length, the transcript and summary, and when the audio was deleted.
 *
 * The audio itself is a file in the private folder (Message_Files); the row keeps its random name.
 * Rows stay after the audio is deleted by retention (owner's answer 5: keep the transcript).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Voice messages store.
 */
final class Message_Store {

	/**
	 * Schema version and its option.
	 */
	const VERSION   = 1;
	const DB_OPTION = 'qcld_wpbot_chat_voice_messages_db';

	/**
	 * Statuses: new (unread), read, done.
	 */
	const STATUSES = array( 'new', 'read', 'done' );

	/**
	 * Columns a caller may write.
	 */
	const FIELDS = array( 'status', 'source', 'session_id', 'visitor_key', 'name', 'email', 'page_url', 'seconds', 'bytes', 'file', 'mime', 'transcript', 'summary', 'tag', 'meta', 'created_at', 'ready_at', 'audio_deleted_at' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'qcld_wpbot_chat_voice_messages';
	}

	/**
	 * Create or update the table when the schema changed.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		self::install();
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uid char(32) NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'new',
  source varchar(20) NOT NULL DEFAULT 'chat',
  session_id varchar(64) NOT NULL DEFAULT '',
  visitor_key char(32) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  page_url varchar(500) NOT NULL DEFAULT '',
  seconds smallint(5) unsigned NOT NULL DEFAULT 0,
  bytes int(10) unsigned NOT NULL DEFAULT 0,
  file varchar(40) NOT NULL DEFAULT '',
  mime varchar(20) NOT NULL DEFAULT 'audio/mpeg',
  transcript text NULL,
  summary text NULL,
  tag varchar(60) NOT NULL DEFAULT '',
  meta longtext NULL,
  created_at datetime NOT NULL,
  ready_at datetime NULL,
  audio_deleted_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uid (uid),
  KEY status (status),
  KEY email (email),
  KEY created_at (created_at)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::VERSION, false );
	}

	/**
	 * Add a message.
	 *
	 * @param array $fields Columns (FIELDS).
	 * @return int Row id (0 on failure).
	 */
	public static function insert( array $fields ) {
		global $wpdb;
		$row               = self::clean( $fields );
		$row['uid']        = bin2hex( random_bytes( 16 ) );
		$row['created_at'] = isset( $row['created_at'] ) ? $row['created_at'] : gmdate( 'Y-m-d H:i:s' );
		$row['status']     = isset( $row['status'] ) ? $row['status'] : 'new';
		if ( false === $wpdb->insert( self::table(), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * One message.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated).
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/**
	 * One message by its public id.
	 *
	 * @param string $uid 32 hex characters.
	 * @return array|null
	 */
	public static function get_by_uid( $uid ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $uid ) ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE uid = %s", (string) $uid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated).
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/**
	 * Change a message.
	 *
	 * @param int   $id     Row id.
	 * @param array $fields Columns (FIELDS).
	 * @return bool
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;
		$row = self::clean( $fields );
		if ( ! $row ) {
			return false;
		}
		return false !== $wpdb->update( self::table(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * Delete a message and its audio.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$message = self::get( $id );
		if ( ! $message ) {
			return false;
		}
		if ( '' !== $message['file'] ) {
			Message_Files::delete( $message['file'] );
		}
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated).
		/**
		 * A voice message was deleted (by an admin, a privacy request or uninstall); WPBot Pro removes
		 * its Inbox item.
		 *
		 * @param int   $id      Row id.
		 * @param array $message The message as it was.
		 */
		do_action( 'qcld_wpbot_chat/voice_message_deleted', (int) $id, $message );
		return true;
	}

	/**
	 * A page of messages, newest first.
	 *
	 * @param array $args status (string or list; '' = all), email, per_page, page.
	 * @return array{items:array,total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table  = self::table();
		$where  = array( '1=1' );
		$values = array();
		$status = isset( $args['status'] ) ? array_values( array_intersect( (array) $args['status'], self::STATUSES ) ) : array();
		if ( $status ) {
			$where[] = 'status IN (' . implode( ', ', array_fill( 0, count( $status ), '%s' ) ) . ')';
			$values  = array_merge( $values, $status );
		}
		if ( ! empty( $args['email'] ) ) {
			$where[]  = 'email = %s';
			$values[] = (string) $args['email'];
		}
		$per   = isset( $args['per_page'] ) ? max( 1, min( 200, (int) $args['per_page'] ) ) : 25;
		$page  = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$sql   = implode( ' AND ', $where );
		$count = "SELECT COUNT(*) FROM {$table} WHERE {$sql}";
		$list  = "SELECT * FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Own table; placeholders built above.
		$total = (int) $wpdb->get_var( $values ? $wpdb->prepare( $count, $values ) : $count );
		$rows  = $wpdb->get_results( $wpdb->prepare( $list, array_merge( $values, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => array_map( array( __CLASS__, 'shape' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Messages whose audio is older than a number of days and still stored. Counted from when the
	 * message was ready here (ready_at), so recordings imported from the old add-on keep their audio
	 * for the full period after the import.
	 *
	 * @param int $days  Days.
	 * @param int $limit Most rows.
	 * @return array[]
	 */
	public static function audio_older_than( $days, $limit = 100 ) {
		global $wpdb;
		$table  = self::table();
		$before = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE audio_deleted_at IS NULL AND file <> '' AND COALESCE(ready_at, created_at) < %s ORDER BY id ASC LIMIT %d", $before, max( 1, (int) $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated).
		return array_map( array( __CLASS__, 'shape' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Delete the audio of a message and keep the rest (retention).
	 *
	 * @param array $message Message.
	 * @return void
	 */
	public static function drop_audio( array $message ) {
		if ( '' !== $message['file'] ) {
			Message_Files::delete( $message['file'] );
		}
		self::update(
			(int) $message['id'],
			array(
				'file'             => '',
				'audio_deleted_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Number of unread messages.
	 *
	 * @return int
	 */
	public static function unread() {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'new'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, fixed query.
	}

	/**
	 * Typed values of a row.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	public static function shape( array $row ) {
		$meta = isset( $row['meta'] ) && is_string( $row['meta'] ) && '' !== $row['meta'] ? json_decode( $row['meta'], true ) : array();
		return array(
			'id'               => (int) $row['id'],
			'uid'              => (string) $row['uid'],
			'status'           => (string) $row['status'],
			'source'           => (string) $row['source'],
			'session_id'       => (string) $row['session_id'],
			'visitor_key'      => (string) $row['visitor_key'],
			'name'             => (string) $row['name'],
			'email'            => (string) $row['email'],
			'page_url'         => (string) $row['page_url'],
			'seconds'          => (int) $row['seconds'],
			'bytes'            => (int) $row['bytes'],
			'file'             => (string) $row['file'],
			'mime'             => (string) $row['mime'],
			'transcript'       => (string) $row['transcript'],
			'summary'          => (string) $row['summary'],
			'tag'              => (string) $row['tag'],
			'meta'             => is_array( $meta ) ? $meta : array(),
			'created_at'       => (string) $row['created_at'],
			'ready_at'         => (string) $row['ready_at'],
			'audio_deleted_at' => (string) $row['audio_deleted_at'],
		);
	}

	/**
	 * Only known columns, with clean values.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	private static function clean( array $fields ) {
		$row = array();
		foreach ( self::FIELDS as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}
			$value = $fields[ $key ];
			switch ( $key ) {
				case 'status':
					$row[ $key ] = in_array( $value, self::STATUSES, true ) ? $value : 'new';
					break;
				case 'seconds':
				case 'bytes':
					$row[ $key ] = max( 0, (int) $value );
					break;
				case 'meta':
					$row[ $key ] = (string) wp_json_encode( is_array( $value ) ? $value : array() );
					break;
				case 'email':
					$row[ $key ] = sanitize_email( (string) $value );
					break;
				case 'page_url':
					$row[ $key ] = substr( esc_url_raw( (string) $value ), 0, 500 );
					break;
				case 'transcript':
				case 'summary':
					$row[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'file':
					$row[ $key ] = '' === $value || Message_Files::valid_name( $value ) ? (string) $value : '';
					break;
				case 'created_at':
				case 'ready_at':
				case 'audio_deleted_at':
					$row[ $key ] = null === $value || '' === $value ? null : gmdate( 'Y-m-d H:i:s', strtotime( (string) $value ) );
					break;
				default:
					$max         = 'name' === $key ? 190 : ( 'tag' === $key ? 60 : 64 );
					$row[ $key ] = substr( sanitize_text_field( (string) $value ), 0, $max );
			}//end switch
		}//end foreach
		return $row;
	}
}
