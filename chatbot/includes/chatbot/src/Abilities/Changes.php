<?php
/**
 * Approval queue and change log (chatbot features CB1d, shared with Help Desk).
 *
 * Writes from WordPress Abilities and MCP clients go through here. Each kind of change knows how
 * to apply itself and how to undo itself: applying records the previous value, so the owner can
 * undo it in one click. Changes that publish something visitors see (knowledge the bot answers
 * from) wait for the owner's approval by default.
 *
 * Kinds: add_knowledge, answer_gap; more through the filter qcld_wpbot_chat/change_kinds.
 * Statuses: pending, applied, rejected, undone, failed, done (logged only, nothing to undo),
 * superseded (a newer change of the same type to the same item was applied; result holds superseded_by),
 * and the short-lived applying and undoing.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Abilities;

use QuantumCloud\Chatbot\Sessions\Schema;
use QuantumCloud\Chatbot\Train\Gaps;

defined( 'ABSPATH' ) || exit;

/**
 * Change log.
 */
final class Changes {

	/**
	 * Statuses.
	 */
	const STATUSES = array( 'pending', 'applied', 'rejected', 'undone', 'failed', 'done', 'superseded' );

	/**
	 * Minutes after which a change stuck in "applying" or "undoing" is recovered.
	 */
	const STALE_MINUTES = 10;

	/**
	 * Rows read per query when looking for changes to the same item.
	 */
	const PAGE = 200;

	/**
	 * Group ("newest wins" key) per change id, worked out once per request.
	 *
	 * @var array<int,string>
	 */
	private static $groups = array();

	/**
	 * Changes superseded during this request: id => newer id.
	 *
	 * @var array<int,int>
	 */
	private static $superseded = array();

	/**
	 * Kinds of change: label, apply( input ) => array{ result, undo }|WP_Error, undo( undo ) => true|WP_Error, approval.
	 *
	 * @return array<string,array>
	 */
	public static function kinds() {
		$kinds = array(
			'add_knowledge' => array(
				'label'    => __( 'Add knowledge', 'chatbot' ),
				'apply'    => array( __CLASS__, 'apply_add_knowledge' ),
				'undo'     => array( __CLASS__, 'undo_add_knowledge' ),
				'approval' => true,
			),
			'answer_gap'    => array(
				'label'    => __( 'Answer a knowledge gap', 'chatbot' ),
				'apply'    => array( __CLASS__, 'apply_answer_gap' ),
				'undo'     => array( __CLASS__, 'undo_answer_gap' ),
				'approval' => true,
			),
		);
		/**
		 * Kinds of change the approval queue knows (Help Desk adds article changes).
		 *
		 * @param array $kinds kind => label, apply, undo, approval.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/change_kinds', $kinds );
	}

	/**
	 * Propose a change: it waits for approval, or is applied now.
	 *
	 * Nothing is superseded here: a newer change replaces the older waiting ones of the same type
	 * only once it has been applied (see apply()).
	 *
	 * @param string $kind    Kind.
	 * @param array  $input   Input.
	 * @param string $summary One line for the owner.
	 * @param string $via     Where it came from (ability, mcp, admin).
	 * @return array|\WP_Error { status: pending|applied, change_id, result? }
	 */
	public static function propose( $kind, array $input, $summary, $via = 'ability' ) {
		$kinds = self::kinds();
		if ( ! isset( $kinds[ $kind ] ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_kind', __( 'Unknown change.', 'chatbot' ) );
		}
		/**
		 * Whether a change waits for the owner's approval.
		 *
		 * @param bool   $needs Default from the kind.
		 * @param string $kind  Kind.
		 * @param array  $input Input.
		 */
		$needs = (bool) apply_filters( 'qcld_wpbot_chat/change_needs_approval', ! empty( $kinds[ $kind ]['approval'] ), $kind, $input );
		$id    = self::insert( $kind, $input, $summary, $via, 'pending' );
		if ( ! $id ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_save', __( 'The change could not be saved.', 'chatbot' ) );
		}
		if ( $needs ) {
			return array(
				'status'    => 'pending',
				'change_id' => $id,
				'message'   => __( 'Saved for the site owner to approve (ChatBot > Train > Changes).', 'chatbot' ),
			);
		}
		return self::apply( $id );
	}

	/**
	 * Log a change that has nothing to undo (an Action run).
	 *
	 * @param string $kind    Kind.
	 * @param array  $input   Input.
	 * @param string $summary Summary.
	 * @param mixed  $result  Result.
	 * @param string $via     Where it came from.
	 * @return int Change id.
	 */
	public static function log( $kind, array $input, $summary, $result, $via = 'ability' ) {
		$id = self::insert( $kind, $input, $summary, $via, 'done' );
		if ( $id ) {
			self::update(
				$id,
				array(
					'result'  => wp_json_encode( $result ),
					'decided' => current_time( 'mysql', true ),
				)
			);
		}
		return $id;
	}

	/**
	 * Apply a pending change (owner approved, or no approval needed).
	 *
	 * Newest wins, within one type of change for one item: an older change is never applied over a
	 * newer one that is already applied (it is marked superseded instead), and once this change is
	 * applied, the older ones of the same type for the same item still waiting are superseded.
	 *
	 * @param int $id Change id.
	 * @return array|\WP_Error
	 */
	public static function apply( $id ) {
		$change = self::get( $id );
		$kinds  = self::kinds();
		if ( ! $change || 'pending' !== $change['status'] ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_state', __( 'This change is no longer waiting.', 'chatbot' ) );
		}
		if ( ! isset( $kinds[ $change['kind'] ] ) || ! is_callable( $kinds[ $change['kind'] ]['apply'] ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_kind', __( 'Unknown change.', 'chatbot' ) );
		}
		$newer = self::newer_applied( $change );
		if ( $newer ) {
			if ( self::claim( $id, 'pending', 'superseded' ) ) {
				self::mark_superseded( (int) $id, $newer );
			}
			return new \WP_Error(
				'qcld_wpbot_chat_change_superseded',
				/* translators: %s: id of the newer change. */
				sprintf( __( 'A newer change to the same item (#%s) is already applied, so this older one was not applied. It is marked as replaced.', 'chatbot' ), (string) $newer )
			);
		}
		// Claim it first, so two approvals at once apply it only once.
		if ( ! self::claim( $id, 'pending', 'applying' ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_state', __( 'This change is no longer waiting.', 'chatbot' ) );
		}
		$out = call_user_func( $kinds[ $change['kind'] ]['apply'], (array) json_decode( (string) $change['input'], true ) );
		$now = current_time( 'mysql', true );
		if ( is_wp_error( $out ) ) {
			self::update(
				$id,
				array(
					'status'     => 'failed',
					'result'     => wp_json_encode( array( 'error' => $out->get_error_message() ) ),
					'decided_by' => get_current_user_id(),
					'decided'    => $now,
				)
			);
			self::restore_superseded( (int) $id );
			return $out;
		}
		self::update(
			$id,
			array(
				'status'     => 'applied',
				'result'     => wp_json_encode( isset( $out['result'] ) ? $out['result'] : null ),
				'undo_data'  => wp_json_encode( isset( $out['undo'] ) ? $out['undo'] : null ),
				'decided_by' => get_current_user_id(),
				'decided'    => $now,
			)
		);
		// Only now, with this change applied, do the older waiting ones of the same type step aside.
		$replaced = self::supersede_older( (int) $id );
		return array(
			'status'     => 'applied',
			'change_id'  => (int) $id,
			'result'     => isset( $out['result'] ) ? $out['result'] : null,
			'superseded' => $replaced,
		);
	}

	/**
	 * Reject a pending change.
	 *
	 * @param int $id Change id.
	 * @return true|\WP_Error
	 */
	public static function reject( $id ) {
		$change = self::get( $id );
		if ( ! $change || ! self::claim( $id, 'pending', 'rejected' ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_state', __( 'This change is no longer waiting.', 'chatbot' ) );
		}
		self::update(
			$id,
			array(
				'status'     => 'rejected',
				'decided_by' => get_current_user_id(),
				'decided'    => current_time( 'mysql', true ),
			)
		);
		// Changes this one replaced (by an earlier version of the queue) wait again.
		self::restore_superseded( (int) $id );
		return true;
	}

	/**
	 * What a change is about, so newer and older changes to the same thing can be told apart:
	 * the kind's own `target` callable, else "post:<post_id>" or "gap:<gap_id>" from the input; '' when
	 * unknown (then nothing is superseded).
	 *
	 * @param array $change Row (kind, input).
	 * @return string
	 */
	public static function target_key( array $change ) {
		$input = is_array( $change['input'] ) ? $change['input'] : (array) json_decode( (string) $change['input'], true );
		$kinds = self::kinds();
		$kind  = (string) $change['kind'];
		if ( isset( $kinds[ $kind ]['target'] ) && is_callable( $kinds[ $kind ]['target'] ) ) {
			return (string) call_user_func( $kinds[ $kind ]['target'], $input );
		}
		if ( ! empty( $input['post_id'] ) ) {
			return 'post:' . (int) $input['post_id'];
		}
		if ( ! empty( $input['gap_id'] ) ) {
			return 'gap:' . (int) $input['gap_id'];
		}
		return '';
	}

	/**
	 * Mark the older waiting changes of the same type for the same item as superseded by this one.
	 * Runs only for an applied change: a waiting or failed change never replaces anything.
	 *
	 * @param int $id The newer change (applied).
	 * @return int[] Ids marked superseded.
	 */
	public static function supersede_older( $id ) {
		$change = self::get( $id );
		if ( ! $change || 'applied' !== $change['status'] ) {
			return array();
		}
		$group = self::group_key( $change );
		if ( '' === $group ) {
			return array();
		}
		$done   = array();
		$before = (int) $id;
		do {
			$ids = self::ids_where( 'pending', (string) $change['kind'], '<', $before, self::PAGE );
			if ( array() === $ids ) {
				break;
			}
			$groups = self::groups_for( $ids );
			foreach ( $ids as $other ) {
				if ( isset( $groups[ $other ] ) && $groups[ $other ] === $group && self::claim( $other, 'pending', 'superseded' ) ) {
					self::mark_superseded( $other, (int) $id );
					$done[] = $other;
				}
			}
			$before = (int) end( $ids );
			$more   = count( $ids ) === self::PAGE;
		} while ( $more );
		return $done;
	}

	/**
	 * The newest applied change of the same type for the same item that is newer than this one.
	 *
	 * @param array $change Row.
	 * @return int Change id, 0 when none.
	 */
	private static function newer_applied( array $change ) {
		$group = self::group_key( $change );
		if ( '' === $group ) {
			return 0;
		}
		$ids    = self::ids_where( 'applied', (string) $change['kind'], '>', (int) $change['id'], self::PAGE );
		$groups = self::groups_for( $ids );
		foreach ( $ids as $other ) {
			if ( isset( $groups[ $other ] ) && $groups[ $other ] === $group ) {
				return $other;
			}
		}
		return 0;
	}

	/**
	 * The changes this one superseded wait again (it was undone, rejected or failed), unless another
	 * newer change of the same type for the same item is applied: then they point at that one.
	 *
	 * @param int $by The change that superseded them.
	 * @return int[] Ids back to waiting.
	 */
	public static function restore_superseded( $by ) {
		global $wpdb;
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind, input FROM %i WHERE status = %s AND result = %s ORDER BY id DESC', Schema::changes_table(), 'superseded', self::superseded_note( (int) $by ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$restored = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$newer = self::newer_applied( $row );
			if ( $newer && $newer !== (int) $by ) {
				self::mark_superseded( (int) $row['id'], $newer );
				continue;
			}
			if ( self::claim( (int) $row['id'], 'superseded', 'pending' ) ) {
				self::update( (int) $row['id'], array( 'result' => null ) );
				unset( self::$superseded[ (int) $row['id'] ] );
				$restored[] = (int) $row['id'];
			}
		}
		return $restored;
	}

	/**
	 * Approve or reject several waiting changes, newest first, one batch per request (the screen
	 * sends batches of Train_Page::BATCH). Approving the newest change of an item supersedes the
	 * older ones of the same type, so they are never applied in sequence. One failure does not stop
	 * the rest. With filters, only changes of that type and source are touched, also when ids are given.
	 *
	 * @param int[]  $ids     Change ids (ignored with $op 'approve_all').
	 * @param string $op      approve | reject | approve_all (the newest $limit waiting changes that match the filters).
	 * @param array  $filters kind, via ('' = any).
	 * @param int    $limit   Most changes handled in this call (1–100).
	 * @return array{results: array<int,array>, superseded: array<int,int>, remaining: int}
	 *         results per id: status applied|rejected|superseded|skipped|failed, message, undo (bool), by (newer id).
	 *         superseded: other changes replaced during this call, id => newer id.
	 *         remaining: waiting changes that match the filters after this call.
	 */
	public static function bulk( array $ids, $op, array $filters = array(), $limit = 20 ) {
		self::$superseded = array();
		$filters          = self::filters( $filters );
		$limit            = max( 1, min( 100, (int) $limit ) );
		if ( 'approve_all' === $op ) {
			$ids = self::pending_ids( $filters, $limit );
			$op  = 'approve';
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		rsort( $ids );
		$results = array();
		foreach ( array_slice( $ids, $limit ) as $id ) {
			$results[ $id ] = self::result( 'skipped', __( 'Not handled: too many at once. Try again.', 'chatbot' ) );
		}
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$change = self::get( $id );
			if ( ! $change ) {
				$results[ $id ] = self::result( 'skipped', __( 'Not found.', 'chatbot' ) );
				continue;
			}
			if ( ( '' !== $filters['kind'] && $filters['kind'] !== $change['kind'] ) || ( '' !== $filters['via'] && $filters['via'] !== $change['via'] ) ) {
				$results[ $id ] = self::result( 'skipped', __( 'Hidden by the filter, so not changed.', 'chatbot' ) );
				continue;
			}
			if ( 'pending' !== $change['status'] ) {
				$results[ $id ] = self::state_result( $change );
				continue;
			}
			if ( 'reject' === $op ) {
				$out            = self::reject( $id );
				$results[ $id ] = is_wp_error( $out ) ? self::result( 'failed', $out->get_error_message() ) : self::result( 'rejected' );
				continue;
			}
			$out = self::apply( $id );
			if ( is_wp_error( $out ) ) {
				$now            = self::get( $id );
				$results[ $id ] = $now && 'superseded' === $now['status'] ? self::state_result( $now ) : self::result( 'failed', $out->get_error_message() );
				continue;
			}
			$now                    = self::get( $id );
			$results[ $id ]         = self::result( 'applied' );
			$results[ $id ]['undo'] = $now && '' !== (string) $now['undo_data'] && 'null' !== (string) $now['undo_data'];
		}//end foreach
		$superseded = array_diff_key( self::$superseded, $results );
		foreach ( $results as $id => $res ) {
			if ( 'superseded' === $res['status'] && isset( self::$superseded[ $id ] ) ) {
				$results[ $id ]['by'] = self::$superseded[ $id ];
			}
		}
		return array(
			'results'    => $results,
			'superseded' => $superseded,
			'remaining'  => self::count_pending( $filters ),
		);
	}

	/**
	 * One bulk result.
	 *
	 * @param string $status  Status.
	 * @param string $message Message.
	 * @return array
	 */
	private static function result( $status, $message = '' ) {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Bulk result for a change that is no longer waiting.
	 *
	 * @param array $change Row.
	 * @return array
	 */
	private static function state_result( array $change ) {
		if ( 'superseded' === $change['status'] ) {
			$by  = self::superseded_by( $change );
			$out = self::result( 'superseded', __( 'A newer change of the same type to the same item was applied.', 'chatbot' ) );
			if ( $by ) {
				$out['by'] = $by;
			}
			return $out;
		}
		return self::result( 'skipped', __( 'No longer waiting.', 'chatbot' ) );
	}

	/**
	 * The change that superseded this one.
	 *
	 * @param array $change Row (result).
	 * @return int 0 when unknown.
	 */
	public static function superseded_by( array $change ) {
		$result = json_decode( (string) ( isset( $change['result'] ) ? $change['result'] : '' ), true );
		return is_array( $result ) && ! empty( $result['superseded_by'] ) ? (int) $result['superseded_by'] : 0;
	}

	/**
	 * Group of a change for "newest wins": its type and its item; '' when the item is unknown.
	 *
	 * @param array $change Row (id, kind, input).
	 * @return string
	 */
	private static function group_key( array $change ) {
		$id = isset( $change['id'] ) ? (int) $change['id'] : 0;
		if ( $id && isset( self::$groups[ $id ] ) ) {
			return self::$groups[ $id ];
		}
		$target = self::target_key( $change );
		$group  = '' === $target ? '' : (string) $change['kind'] . '|' . $target;
		if ( $id ) {
			self::$groups[ $id ] = $group;
		}
		return $group;
	}

	/**
	 * Groups of several changes, reading each change's input only once per request.
	 *
	 * @param int[] $ids Change ids.
	 * @return array<int,string>
	 */
	private static function groups_for( array $ids ) {
		global $wpdb;
		$missing = array_values( array_diff( array_map( 'intval', $ids ), array_keys( self::$groups ) ) );
		foreach ( array_chunk( $missing, self::PAGE ) as $chunk ) {
			$in   = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, kind, input FROM %i WHERE id IN ($in)", array_merge( array( Schema::changes_table() ), $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Own table; one %d per id.
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				self::group_key( $row );
			}
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( isset( self::$groups[ (int) $id ] ) ) {
				$out[ (int) $id ] = self::$groups[ (int) $id ];
			}
		}
		return $out;
	}

	/**
	 * Ids of one type and status before or after an id, nearest first.
	 *
	 * @param string $status Status.
	 * @param string $kind   Kind.
	 * @param string $dir    '<' older or '>' newer.
	 * @param int    $id     Change id.
	 * @param int    $limit  Most ids.
	 * @return int[]
	 */
	private static function ids_where( $status, $kind, $dir, $id, $limit ) {
		global $wpdb;
		$table = Schema::changes_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table.
		if ( '<' === $dir ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND kind = %s AND id < %d ORDER BY id DESC LIMIT %d', $table, $status, $kind, $id, $limit ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND kind = %s AND id > %d ORDER BY id DESC LIMIT %d', $table, $status, $kind, $id, $limit ) );
		}
		// phpcs:enable
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Filters: kind and via, each '' for any.
	 *
	 * @param array $filters Raw.
	 * @return array{kind:string,via:string}
	 */
	private static function filters( array $filters ) {
		return array(
			'kind' => isset( $filters['kind'] ) ? sanitize_key( (string) $filters['kind'] ) : '',
			'via'  => isset( $filters['via'] ) ? sanitize_key( (string) $filters['via'] ) : '',
		);
	}

	/**
	 * WHERE clause and values for waiting changes matching the filters.
	 *
	 * @param array $filters kind, via.
	 * @return array{0:string,1:array}
	 */
	private static function pending_where( array $filters ) {
		$filters = self::filters( $filters );
		$sql     = 'status = %s';
		$args    = array( 'pending' );
		if ( '' !== $filters['kind'] ) {
			$sql   .= ' AND kind = %s';
			$args[] = $filters['kind'];
		}
		if ( '' !== $filters['via'] ) {
			$sql   .= ' AND via = %s';
			$args[] = $filters['via'];
		}
		return array( $sql, $args );
	}

	/**
	 * Newest waiting changes that match the filters.
	 *
	 * @param array $filters kind, via.
	 * @param int   $limit   Most ids.
	 * @return int[]
	 */
	public static function pending_ids( array $filters, $limit ) {
		global $wpdb;
		list( $where, $args ) = self::pending_where( $filters );
		$ids                  = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE $where ORDER BY id DESC LIMIT %d", array_merge( array( Schema::changes_table() ), $args, array( max( 1, (int) $limit ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; $where holds placeholders only.
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * How many changes wait and match the filters (every page, not only the one shown).
	 *
	 * @param array $filters kind, via ('' = any).
	 * @return int
	 */
	public static function count_pending( array $filters = array() ) {
		global $wpdb;
		list( $where, $args ) = self::pending_where( $filters );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", array_merge( array( Schema::changes_table() ), $args ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; $where holds placeholders only.
	}

	/**
	 * Waiting changes per type and source, for the filters and their counts.
	 *
	 * @return array<int,array{kind:string,via:string,count:int}>
	 */
	public static function pending_groups() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, via, COUNT(*) AS n FROM %i WHERE status = %s GROUP BY kind, via ORDER BY kind, via', Schema::changes_table(), 'pending' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'kind'  => (string) $row['kind'],
				'via'   => (string) $row['via'],
				'count' => (int) $row['n'],
			);
		}
		return $out;
	}

	/**
	 * Changes stuck half way (the request was killed while applying or undoing) are recovered after
	 * STALE_MINUTES: applying goes back to waiting with a note, undoing back to applied.
	 *
	 * @return int Rows recovered.
	 */
	public static function recover_stale() {
		global $wpdb;
		$table  = Schema::changes_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', (int) strtotime( current_time( 'mysql', true ) . ' UTC' ) - self::STALE_MINUTES * MINUTE_IN_SECONDS );
		$note   = wp_json_encode( array( 'error' => __( 'Applying this change stopped before it finished, so it is waiting again. Part of it may already be applied: check the item before you approve it again.', 'chatbot' ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table.
		$applying = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, result = %s WHERE status = %s AND decided < %s', $table, 'pending', $note, 'applying', $cutoff ) );
		$undoing  = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE status = %s AND decided < %s', $table, 'applied', 'undoing', $cutoff ) );
		// phpcs:enable
		return $applying + $undoing;
	}

	/**
	 * Mark a change superseded by a newer one.
	 *
	 * @param int $id Change id.
	 * @param int $by Newer change id.
	 * @return void
	 */
	private static function mark_superseded( $id, $by ) {
		self::update(
			$id,
			array(
				'result'  => self::superseded_note( $by ),
				'decided' => current_time( 'mysql', true ),
			)
		);
		self::$superseded[ (int) $id ] = (int) $by;
	}

	/**
	 * Stored result of a superseded change (matched exactly when restoring).
	 *
	 * @param int $by Newer change id.
	 * @return string
	 */
	private static function superseded_note( $by ) {
		return (string) wp_json_encode( array( 'superseded_by' => (int) $by ) );
	}

	/**
	 * Undo an applied change with its recorded previous value.
	 *
	 * @param int $id Change id.
	 * @return true|\WP_Error
	 */
	public static function undo( $id ) {
		$change = self::get( $id );
		$kinds  = self::kinds();
		if ( ! $change || 'applied' !== $change['status'] || ! isset( $kinds[ $change['kind'] ]['undo'] ) || ! is_callable( $kinds[ $change['kind'] ]['undo'] ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_state', __( 'This change cannot be undone.', 'chatbot' ) );
		}
		if ( ! self::claim( $id, 'applied', 'undoing' ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_change_state', __( 'This change cannot be undone.', 'chatbot' ) );
		}
		$out = call_user_func( $kinds[ $change['kind'] ]['undo'], (array) json_decode( (string) $change['undo_data'], true ) );
		if ( is_wp_error( $out ) ) {
			self::update(
				$id,
				array(
					'status'  => 'applied',
					'decided' => $change['decided'],
				)
			);
			return $out;
		}
		self::update(
			$id,
			array(
				'status'     => 'undone',
				'decided_by' => get_current_user_id(),
				'decided'    => current_time( 'mysql', true ),
			)
		);
		// The older changes this one replaced wait for a decision again.
		self::restore_superseded( (int) $id );
		return true;
	}

	/**
	 * Changes, newest first. Changes stuck half way are recovered first (recover_stale()).
	 *
	 * @param string $status   Status ('' = all).
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @return array{items: array[], total: int}
	 */
	public static function items( $status = '', $page = 1, $per_page = 20 ) {
		global $wpdb;
		self::recover_stale();
		$table    = Schema::changes_table();
		$per_page = max( 1, min( 100, (int) $per_page ) );
		$offset   = ( max( 1, (int) $page ) - 1 ) * $per_page;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table.
		if ( in_array( $status, self::STATUSES, true ) ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $status, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'items' => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Pending changes.
	 *
	 * @return int
	 */
	public static function pending_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Schema::changes_table(), 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * One change.
	 *
	 * @param int $id Change id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::changes_table(), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Apply: add a knowledge entry (stored in the knowledge base, source "train").
	 *
	 * @param array $input title, content.
	 * @return array|\WP_Error
	 */
	public static function apply_add_knowledge( array $input ) {
		$title   = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
		$content = isset( $input['content'] ) ? sanitize_textarea_field( (string) $input['content'] ) : '';
		if ( '' === $title || '' === $content ) {
			return new \WP_Error( 'qcld_wpbot_chat_knowledge', __( 'A title and the text are needed.', 'chatbot' ) );
		}
		if ( ! function_exists( 'qcld_wpbot_core_kb_store' ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_knowledge', __( 'The knowledge base is not available.', 'chatbot' ) );
		}
		$id = 'entry-' . substr( md5( $title . "\n" . $content . microtime() ), 0, 12 );
		qcld_wpbot_core_kb_store(
			Gaps::SOURCE,
			array(
				'id'      => $id,
				'title'   => $title,
				'url'     => '',
				'content' => $content,
			)
		);
		return array(
			'result' => array( 'entry' => $id ),
			'undo'   => array( 'entry' => $id ),
		);
	}

	/**
	 * Undo: remove the knowledge entry.
	 *
	 * @param array $undo entry.
	 * @return true
	 */
	public static function undo_add_knowledge( array $undo ) {
		if ( ! empty( $undo['entry'] ) && function_exists( 'qcld_wpbot_core_kb_remove' ) ) {
			qcld_wpbot_core_kb_remove( Gaps::SOURCE, (string) $undo['entry'] );
		}
		return true;
	}

	/**
	 * Apply: answer a knowledge gap.
	 *
	 * @param array $input gap_id, answer.
	 * @return array|\WP_Error
	 */
	public static function apply_answer_gap( array $input ) {
		$id     = isset( $input['gap_id'] ) ? (int) $input['gap_id'] : 0;
		$before = Gaps::get( $id );
		$done   = Gaps::answer( $id, isset( $input['answer'] ) ? (string) $input['answer'] : '' );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return array(
			'result' => array( 'gap_id' => $id ),
			'undo'   => array(
				'gap_id'  => $id,
				'status'  => $before ? (string) $before['status'] : 'open',
				'answer'  => $before ? (string) $before['answer'] : '',
				// As Gaps::answer() stored it (safe HTML since 0.74.0).
				'applied' => \QuantumCloud\Chatbot\Text\Owner_Text::clean( isset( $input['answer'] ) ? (string) $input['answer'] : '' ),
			),
		);
	}

	/**
	 * Undo: the gap's previous status and answer back, and the answer out of the knowledge base.
	 *
	 * @param array $undo gap_id, status, answer.
	 * @return true|\WP_Error
	 */
	public static function undo_answer_gap( array $undo ) {
		$id      = isset( $undo['gap_id'] ) ? (int) $undo['gap_id'] : 0;
		$current = Gaps::get( $id );
		// Changes applied before 0.74.0 kept the answer as plain text: compare both as cleaned HTML.
		$same = $current && \QuantumCloud\Chatbot\Text\Owner_Text::clean( (string) $current['answer'] ) === \QuantumCloud\Chatbot\Text\Owner_Text::clean( isset( $undo['applied'] ) ? (string) $undo['applied'] : '' );
		if ( isset( $undo['applied'] ) && ( ! $current || 'answered' !== $current['status'] || ! $same ) ) {
			// Someone answered or changed the gap after this change: undoing would overwrite their work.
			return new \WP_Error( 'qcld_wpbot_chat_change_stale', __( 'This question was changed after this answer, so it cannot be undone from here.', 'chatbot' ) );
		}
		Gaps::set_status( $id, isset( $undo['status'] ) ? (string) $undo['status'] : 'open', isset( $undo['answer'] ) ? (string) $undo['answer'] : '' );
		if ( function_exists( 'qcld_wpbot_core_kb_remove' ) ) {
			qcld_wpbot_core_kb_remove( Gaps::SOURCE, (string) $id );
		}
		return true;
	}

	/**
	 * Move a change from one status to another only if it still has the first one (one winner).
	 *
	 * @param int    $id   Change id.
	 * @param string $from Expected status.
	 * @param string $to   New status.
	 * @return bool Whether this call moved it.
	 */
	private static function claim( $id, $from, $to ) {
		global $wpdb;
		if ( 'applying' === $to || 'undoing' === $to ) {
			// When it started, so a change stuck half way can be recovered (recover_stale()).
			return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, decided = %s WHERE id = %d AND status = %s', Schema::changes_table(), $to, current_time( 'mysql', true ), (int) $id, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		}
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE id = %d AND status = %s', Schema::changes_table(), $to, (int) $id, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * Insert a row.
	 *
	 * @param string $kind    Kind.
	 * @param array  $input   Input.
	 * @param string $summary Summary.
	 * @param string $via     Via.
	 * @param string $status  Status.
	 * @return int
	 */
	private static function insert( $kind, array $input, $summary, $via, $status ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			Schema::changes_table(),
			array(
				'kind'    => substr( sanitize_key( $kind ), 0, 60 ),
				'summary' => function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( (string) $summary ), 0, 255 ) : substr( wp_strip_all_tags( (string) $summary ), 0, 255 ),
				'input'   => wp_json_encode( $input ),
				'status'  => $status,
				'via'     => substr( sanitize_key( $via ), 0, 20 ),
				'user_id' => get_current_user_id(),
				'created' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Change id.
	 * @param array $data Columns.
	 * @return void
	 */
	private static function update( $id, array $data ) {
		global $wpdb;
		$wpdb->update( Schema::changes_table(), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}
}
