<?php
/**
 * The Global Inbox item list (owner decision D4: one WPBot › Inbox with a Conversations tab and a
 * Comments & reviews tab, built on the Live Chat Inbox).
 *
 * Core only indexes. Each module keeps its own records (live conversations, channel threads,
 * Social comments and reviews) and is the only writer of its items:
 *
 * - A module registers a source: its tab, the capability that may see it, a visibility callback,
 *   an "available" callback (for example Master only), an "exists" callback for the daily
 *   reconcile and a URL callback that opens the record.
 * - It writes with upsert() and removes with remove_by_owner() when a record is deleted, purged
 *   by retention or erased by a privacy request, and with remove_source() on uninstall.
 * - The list and the counts are filtered in SQL by what the viewer may see, source by source:
 *   everything, items in their scopes (for example their departments or Social accounts),
 *   optionally only the unassigned ones there, plus items assigned to them. Counts come from one
 *   grouped query, so the badge never counts an item the list would hide.
 * - Sources that are not registered or not available are hidden, with their rows kept.
 * - A daily reconcile asks each source which of its records still exist and drops the rest.
 *
 * Privacy: title, excerpt and contact are copies of personal data (a visitor's or commenter's name
 * and words). The owner module calls remove_by_owner() from its privacy eraser; Core keeps no
 * other copy.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Inbox;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Inbox items.
 */
final class Inbox {

	/**
	 * Statuses. Live chat: waiting, active, done. Social: open, drafted, done.
	 */
	const STATUSES = array( 'open', 'drafted', 'waiting', 'active', 'done' );

	/**
	 * Statuses that need someone (the badge).
	 */
	const NEEDS = array( 'open', 'waiting' );

	/**
	 * Daily reconcile event.
	 */
	const RECONCILE = 'qcld_wpbot_core_inbox_reconcile';

	/**
	 * Records checked per reconcile call.
	 */
	const BATCH = 200;

	/**
	 * Registered sources.
	 *
	 * @var array<string,array>
	 */
	private static $sources = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hook() {
		Inbox_Schema::hook();
		add_action( self::RECONCILE, array( __CLASS__, 'reconcile' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	/**
	 * Tabs of WPBot › Inbox.
	 *
	 * @return array<string,string> Tab id => label.
	 */
	public static function tabs() {
		/**
		 * Tabs of the Global Inbox.
		 *
		 * @param array<string,string> $tabs Tab id => label.
		 */
		return (array) apply_filters(
			'qcld_wpbot_core/inbox_tabs',
			array(
				'conversations' => __( 'Conversations', 'chatbot' ),
				'comments'      => __( 'Comments & reviews', 'chatbot' ),
			)
		);
	}

	/**
	 * Register a source.
	 *
	 * Settings: tab (required; one of tabs()), label, capability (who may see the source; default
	 * manage_options), visibility (fn( int $user_id ) returning { all, scopes[], unassigned_only,
	 * unassigned, assigned } or false; default all; unassigned: every item nobody is assigned to), available (fn(): bool; default always), exists
	 * (fn( string[] $refs ) returning the refs that still exist) and url (fn( array $item )
	 * returning the admin URL that opens the record).
	 *
	 * @param string $id   Source id, for example live_chat, channel, social_comment, review.
	 * @param array  $args Settings (above).
	 * @return bool
	 */
	public static function register_source( $id, array $args ) {
		$id  = sanitize_key( (string) $id );
		$tab = isset( $args['tab'] ) ? sanitize_key( (string) $args['tab'] ) : '';
		if ( '' === $id || '' === $tab ) {
			return false;
		}
		self::$sources[ $id ] = array(
			'id'         => $id,
			'tab'        => $tab,
			'label'      => isset( $args['label'] ) ? (string) $args['label'] : $id,
			'capability' => ! empty( $args['capability'] ) ? (string) $args['capability'] : 'manage_options',
			'visibility' => isset( $args['visibility'] ) && is_callable( $args['visibility'] ) ? $args['visibility'] : null,
			'available'  => isset( $args['available'] ) && is_callable( $args['available'] ) ? $args['available'] : null,
			'exists'     => isset( $args['exists'] ) && is_callable( $args['exists'] ) ? $args['exists'] : null,
			'url'        => isset( $args['url'] ) && is_callable( $args['url'] ) ? $args['url'] : null,
		);
		return true;
	}

	/**
	 * Registered sources.
	 *
	 * @return array<string,array>
	 */
	public static function sources() {
		return self::$sources;
	}

	/**
	 * Forget every source (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$sources = array();
	}

	/**
	 * Whether a source is registered and available now.
	 *
	 * @param string $id Source.
	 * @return bool
	 */
	public static function available( $id ) {
		if ( ! isset( self::$sources[ $id ] ) ) {
			return false;
		}
		$check = self::$sources[ $id ]['available'];
		return null === $check || (bool) call_user_func( $check );
	}

	/**
	 * Add or update the item of a record. Only the module that owns the record calls this.
	 *
	 * @param string $source Source id (registered).
	 * @param string $ref    The record's id in the module.
	 * @param array  $fields status, title, excerpt, contact, channel, scope, assignee,
	 *                       at (Unix time of the last activity), meta (array). Missing fields keep
	 *                       their stored value on update.
	 * @return int|WP_Error Item id.
	 */
	public static function upsert( $source, $ref, array $fields ) {
		global $wpdb;
		$source = sanitize_key( (string) $source );
		$ref    = self::clean_ref( $ref );
		if ( ! isset( self::$sources[ $source ] ) || '' === $ref ) {
			return new WP_Error( 'qcld_wpbot_core_inbox_source', 'Register the inbox source before writing its items.' );
		}
		$table = Inbox_Schema::table();
		$now   = gmdate( 'Y-m-d H:i:s', isset( $fields['at'] ) && (int) $fields['at'] > 0 ? (int) $fields['at'] : time() );
		$row   = array(
			'tab'        => self::$sources[ $source ]['tab'],
			'updated_at' => $now,
		);
		if ( isset( $fields['status'] ) ) {
			$row['status'] = in_array( $fields['status'], self::STATUSES, true ) ? $fields['status'] : 'open';
		}
		foreach ( array(
			'title'   => 190,
			'excerpt' => 255,
			'contact' => 190,
			'channel' => 40,
			'scope'   => 100,
		) as $key => $max ) {
			if ( isset( $fields[ $key ] ) ) {
				$row[ $key ] = self::cut( 'channel' === $key ? sanitize_key( (string) $fields[ $key ] ) : sanitize_text_field( (string) $fields[ $key ] ), $max );
			}
		}
		if ( isset( $fields['assignee'] ) ) {
			$row['assignee'] = max( 0, (int) $fields['assignee'] );
		}
		if ( isset( $fields['meta'] ) && is_array( $fields['meta'] ) ) {
			$row['meta'] = (string) wp_json_encode( $fields['meta'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated); the module writes on each change.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source = %s AND owner_ref = %s", $source, $ref ) );
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return $id;
		}
		$row = array_merge(
			array(
				'source'     => $source,
				'owner_ref'  => $ref,
				'status'     => 'open',
				'created_at' => $now,
			),
			$row
		);
		if ( false !== $wpdb->insert( $table, $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return (int) $wpdb->insert_id;
		}
		// Another write for the same record got in between (the unique key refused this one): update it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table (name only interpolated).
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source = %s AND owner_ref = %s", $source, $ref ) );
		if ( ! $id ) {
			return new WP_Error( 'qcld_wpbot_core_inbox_write', 'The inbox item was not saved.' );
		}
		unset( $row['source'], $row['owner_ref'], $row['created_at'] );
		if ( ! isset( $fields['status'] ) ) {
			// Only the insert default: keep the status the other write set.
			unset( $row['status'] );
		}
		$wpdb->update( $table, $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $id;
	}

	/**
	 * Remove the items of records (deleted, purged by retention, erased by a privacy request).
	 *
	 * @param string          $source Source id.
	 * @param string|string[] $refs   Record ids.
	 * @return int Rows removed.
	 */
	public static function remove_by_owner( $source, $refs ) {
		global $wpdb;
		$refs = array_values( array_filter( array_map( array( __CLASS__, 'clean_ref' ), (array) $refs ), 'strlen' ) );
		if ( ! $refs ) {
			return 0;
		}
		$table = Inbox_Schema::table();
		$holes = implode( ',', array_fill( 0, count( $refs ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Own table; placeholders built above.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE source = %s AND owner_ref IN ({$holes})", array_merge( array( sanitize_key( (string) $source ) ), $refs ) ) );
	}

	/**
	 * Remove every item of a source (the module's uninstall).
	 *
	 * @param string $source Source id.
	 * @return int Rows removed.
	 */
	public static function remove_source( $source ) {
		global $wpdb;
		$table = Inbox_Schema::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE source = %s", sanitize_key( (string) $source ) ) );
	}

	/**
	 * The WHERE part for what a person may see: one clause per visible source.
	 *
	 * @param int $user_id User.
	 * @return array{0:string,1:array}|null SQL with placeholders and its values; null when nothing.
	 */
	public static function where( $user_id ) {
		$user_id = (int) $user_id;
		$parts   = array();
		$values  = array();
		foreach ( self::$sources as $id => $source ) {
			if ( ! self::available( $id ) || ! user_can( $user_id, $source['capability'] ) ) {
				continue;
			}
			$seen = null === $source['visibility'] ? array( 'all' => true ) : call_user_func( $source['visibility'], $user_id );
			if ( ! is_array( $seen ) || ! $seen ) {
				continue;
			}
			if ( ! empty( $seen['all'] ) ) {
				$parts[]  = '(source = %s)';
				$values[] = $id;
				continue;
			}
			$or     = array();
			$or_val = array();
			$scopes = isset( $seen['scopes'] ) ? array_values( array_filter( array_map( 'strval', (array) $seen['scopes'] ), 'strlen' ) ) : array();
			if ( $scopes ) {
				$or[]   = '(scope IN (' . implode( ',', array_fill( 0, count( $scopes ), '%s' ) ) . ')' . ( ! empty( $seen['unassigned_only'] ) ? ' AND assignee = 0' : '' ) . ')';
				$or_val = array_merge( $or_val, $scopes );
			}
			if ( ! empty( $seen['unassigned'] ) ) {
				$or[] = '(assignee = 0)';
			}
			if ( ! empty( $seen['assigned'] ) && $user_id > 0 ) {
				$or[]     = '(assignee = %d)';
				$or_val[] = $user_id;
			}
			if ( ! $or ) {
				continue;
			}
			$parts[] = '(source = %s AND (' . implode( ' OR ', $or ) . '))';
			$values  = array_merge( $values, array( $id ), $or_val );
		}//end foreach
		if ( ! $parts ) {
			return null;
		}
		return array( '(' . implode( ' OR ', $parts ) . ')', $values );
	}

	/**
	 * Items a person may see, newest activity first.
	 *
	 * @param array $args tab, status (string|string[]), source, channel, user_id (default current), page, per_page.
	 * @return array{items:array[], total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$user  = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
		$where = self::where( $user );
		if ( null === $where ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		list( $sql, $values ) = $where;
		if ( ! empty( $args['tab'] ) ) {
			$sql     .= ' AND tab = %s';
			$values[] = sanitize_key( (string) $args['tab'] );
		}
		if ( ! empty( $args['source'] ) ) {
			$sql     .= ' AND source = %s';
			$values[] = sanitize_key( (string) $args['source'] );
		}
		if ( isset( $args['channel'] ) && '' !== (string) $args['channel'] ) {
			$sql     .= ' AND channel = %s';
			$values[] = sanitize_key( (string) $args['channel'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$statuses = array_values( array_intersect( (array) $args['status'], self::STATUSES ) );
			if ( ! $statuses ) {
				return array(
					'items' => array(),
					'total' => 0,
				);
			}
			$sql   .= ' AND status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values = array_merge( $values, $statuses );
		}
		$per   = isset( $args['per_page'] ) ? max( 1, min( 100, (int) $args['per_page'] ) ) : 25;
		$page  = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$table = Inbox_Schema::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the WHERE part is built from placeholders only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $values ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $values, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = self::shape( $row );
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Counts per tab for a person, in one grouped query.
	 *
	 * @param int $user_id User (default current).
	 * @return array<string,array{needs:int,open:int}> Tab => counts (needs: open or waiting; open: not done).
	 */
	public static function counts( $user_id = null ) {
		global $wpdb;
		$out = array();
		foreach ( array_keys( self::tabs() ) as $tab ) {
			$out[ $tab ] = array(
				'needs' => 0,
				'open'  => 0,
			);
		}
		$where = self::where( null === $user_id ? get_current_user_id() : (int) $user_id );
		if ( null === $where ) {
			return $out;
		}
		list( $sql, $values ) = $where;
		$table                = Inbox_Schema::table();
		$needs                = "'" . implode( "','", self::NEEDS ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the WHERE part is built from placeholders only, the status list is a constant.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tab, SUM(CASE WHEN status IN ({$needs}) THEN 1 ELSE 0 END) AS needs, SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) AS open_count FROM {$table} WHERE {$sql} GROUP BY tab", $values ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['tab'] ] = array(
				'needs' => (int) $row['needs'],
				'open'  => (int) $row['open_count'],
			);
		}
		return $out;
	}

	/**
	 * Counts per channel on one tab for a person, in one grouped query (for channel filters).
	 *
	 * @param string        $tab      Tab.
	 * @param string[]|null $statuses Only these statuses (null: every status).
	 * @param int|null      $user_id  User (default current).
	 * @return array<string,int> Channel => count ('' for items without a channel), largest first.
	 */
	public static function channel_counts( $tab, $statuses = null, $user_id = null ) {
		global $wpdb;
		$where = self::where( null === $user_id ? get_current_user_id() : (int) $user_id );
		if ( null === $where ) {
			return array();
		}
		list( $sql, $values ) = $where;
		$sql                 .= ' AND tab = %s';
		$values[]             = sanitize_key( (string) $tab );
		if ( null !== $statuses ) {
			$statuses = array_values( array_intersect( (array) $statuses, self::STATUSES ) );
			if ( ! $statuses ) {
				return array();
			}
			$sql   .= ' AND status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values = array_merge( $values, $statuses );
		}
		$table = Inbox_Schema::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the WHERE part is built from placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT channel, COUNT(*) AS n FROM {$table} WHERE {$sql} GROUP BY channel ORDER BY n DESC, channel ASC", $values ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['channel'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * The address that opens an item's record ('' when the source gives none).
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function url( array $item ) {
		$source = isset( $item['source'], self::$sources[ $item['source'] ] ) ? self::$sources[ $item['source'] ] : null;
		return $source && $source['url'] ? (string) call_user_func( $source['url'], $item ) : '';
	}

	/**
	 * Schedule the daily reconcile.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::RECONCILE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::RECONCILE );
		}
	}

	/**
	 * Drop items whose record is gone. Each registered source with an "exists" callback is asked
	 * in batches. Sources that are not registered keep their rows (hidden) until the module's
	 * uninstall removes them.
	 *
	 * @return int Rows removed.
	 */
	public static function reconcile() {
		global $wpdb;
		$table   = Inbox_Schema::table();
		$removed = 0;
		foreach ( self::$sources as $id => $source ) {
			if ( null === $source['exists'] ) {
				continue;
			}
			$last = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; daily.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, owner_ref FROM {$table} WHERE source = %s AND id > %d ORDER BY id ASC LIMIT %d", $id, $last, self::BATCH ), ARRAY_A );
				if ( ! $rows ) {
					break;
				}
				$refs  = array_map( 'strval', wp_list_pluck( $rows, 'owner_ref' ) );
				$alive = array_map( 'strval', (array) call_user_func( $source['exists'], $refs ) );
				$gone  = array_values( array_diff( $refs, $alive ) );
				if ( $gone ) {
					$removed += self::remove_by_owner( $id, $gone );
				}
				$last = (int) end( $rows )['id'];
				$full = count( $rows ) === self::BATCH;
			} while ( $full );
		}//end foreach
		return $removed;
	}

	/**
	 * A row as an item.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	public static function shape( array $row ) {
		$meta = isset( $row['meta'] ) ? json_decode( (string) $row['meta'], true ) : array();
		return array(
			'id'         => (int) $row['id'],
			'source'     => (string) $row['source'],
			'owner_ref'  => (string) $row['owner_ref'],
			'tab'        => (string) $row['tab'],
			'status'     => (string) $row['status'],
			'scope'      => (string) $row['scope'],
			'assignee'   => (int) $row['assignee'],
			'channel'    => (string) $row['channel'],
			'contact'    => (string) $row['contact'],
			'title'      => (string) $row['title'],
			'excerpt'    => (string) $row['excerpt'],
			'meta'       => is_array( $meta ) ? $meta : array(),
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
		);
	}

	/**
	 * A record id: printable, at most 191 characters.
	 *
	 * @param mixed $ref Ref.
	 * @return string
	 */
	private static function clean_ref( $ref ) {
		return self::cut( (string) preg_replace( '/[^\x21-\x7E]/', '', (string) $ref ), 191 );
	}

	/**
	 * Cut to a length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
