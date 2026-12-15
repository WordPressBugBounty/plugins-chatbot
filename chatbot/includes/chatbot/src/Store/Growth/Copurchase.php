<?php
/**
 * "Often bought in the same orders" (owner, 13 December 2026): built every night from the site's own
 * completed WooCommerce orders of the last 12 months. Nothing leaves the site.
 *
 * How it runs:
 * - The daily event qcld_wpbot_chat_copurchase_build starts a build (one at a time; a build that
 *   stopped for six hours is started again).
 * - The build reads the completed orders created in a window fixed when it starts (the last 12
 *   months up to that moment), 50 at a time by order id (above the last id read), from the order
 *   table of the active storage (HPOS or posts) and WooCommerce's order item tables, without loading
 *   order objects.
 * - Each run books the next one first (qcld_wpbot_chat_copurchase_batch, a minute later), then reads
 *   pages for at most 20 seconds and while memory stays under 65% of the limit, clearing the runtime
 *   object cache after each page. Large stores and small memory limits are read in small steps.
 * - Counts go into {prefix}qcld_wpbot_chat_copurchase under the build's number (gen). The page is
 *   recorded before its counts are written, so a run cut short can only miss a page, never count one
 *   twice.
 * - At the end, pairs seen in fewer than two orders are dropped, the new build becomes the live one
 *   and the old one is deleted. Readers only ever see a finished build.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Bought-together counts.
 */
final class Copurchase {

	/**
	 * Nightly event.
	 */
	const CRON = 'qcld_wpbot_chat_copurchase_build';

	/**
	 * Next-step event.
	 */
	const BATCH_EVENT = 'qcld_wpbot_chat_copurchase_batch';

	/**
	 * State option (not autoloaded).
	 */
	const STATE = 'qcld_wpbot_chat_copurchase_state';

	/**
	 * Orders per page.
	 */
	const PER_PAGE = 50;

	/**
	 * Seconds per run.
	 */
	const BUDGET = 20;

	/**
	 * Products of one order that are counted (a very large order would add too many pairs).
	 */
	const MAX_ITEMS = 20;

	/**
	 * Orders a pair needs to be kept.
	 */
	const MIN_ORDERS = 2;

	/**
	 * Days of orders read.
	 */
	const DAYS = 365;

	/**
	 * A build that has not moved for this long is started again.
	 */
	const STALE = 21600;

	/**
	 * Share of the memory limit a run may reach before it stops (the next run goes on).
	 */
	const MEMORY = 0.65;

	/**
	 * Ids read in this request (product => ids).
	 *
	 * @var array<int,int[]>
	 */
	private static $cache = array();

	/**
	 * Hooks and the nightly schedule (WooCommerce active).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'start' ) );
		add_action( self::BATCH_EVENT, array( __CLASS__, 'batch' ) );
		if ( function_exists( 'wc_get_orders' ) && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( self::next_night( time(), (float) get_option( 'gmt_offset', 0 ) ), 'daily', self::CRON );
		}
	}

	/**
	 * The next 02:37 in the site's time, as a timestamp (pure).
	 *
	 * @param int   $now    Now.
	 * @param float $offset Site offset from UTC in hours.
	 * @return int
	 */
	public static function next_night( $now, $offset ) {
		$shift = (int) round( (float) $offset * HOUR_IN_SECONDS );
		$local = (int) $now + $shift;
		$night = (int) ( floor( $local / DAY_IN_SECONDS ) * DAY_IN_SECONDS ) + 2 * HOUR_IN_SECONDS + 37 * MINUTE_IN_SECONDS;
		if ( $night <= $local ) {
			$night += DAY_IN_SECONDS;
		}
		return $night - $shift;
	}

	/**
	 * Pair counts of orders (pure): each order counts once per pair, in both directions.
	 *
	 * @param array<int,int[]> $orders Product ids of each order.
	 * @param int              $max    Products counted per order.
	 * @return array<int,array<int,int>> product => [ other product => orders ].
	 */
	public static function pairs( array $orders, $max = self::MAX_ITEMS ) {
		$out = array();
		foreach ( $orders as $ids ) {
			$ids = array_slice( array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) ), 0, (int) $max );
			$n   = count( $ids );
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = 0; $j < $n; $j++ ) {
					if ( $i !== $j ) {
						$a               = $ids[ $i ];
						$b               = $ids[ $j ];
						$out[ $a ][ $b ] = ( isset( $out[ $a ][ $b ] ) ? $out[ $a ][ $b ] : 0 ) + 1;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The state: live (build readers use), building (0 = none), after (last order id read), from and
	 * to (the build's fixed creation-time window), started, moved, orders (read in this build), built
	 * (when the live build finished), live_orders.
	 *
	 * @return array
	 */
	public static function state() {
		$saved = get_option( self::STATE, array() );
		return array_merge(
			array(
				'live'        => 0,
				'building'    => 0,
				'after'       => 0,
				'from'        => 0,
				'to'          => 0,
				'started'     => 0,
				'moved'       => 0,
				'orders'      => 0,
				'built'       => 0,
				'live_orders' => 0,
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Saves the state.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function save_state( array $state ) {
		update_option( self::STATE, $state, false );
	}

	/**
	 * Whether a build is running and has moved recently (pure).
	 *
	 * @param array $state State.
	 * @param int   $now   Now.
	 * @return bool
	 */
	public static function running( array $state, $now ) {
		return ! empty( $state['building'] ) && (int) $state['moved'] > (int) $now - self::STALE;
	}

	/**
	 * Whether the feature can build (WooCommerce orders, the switch on).
	 *
	 * @return bool
	 */
	public static function can_build() {
		return function_exists( 'wc_get_orders' ) && Growth_Settings::on( 'related' );
	}

	/**
	 * Starts a build (the nightly event). Does nothing while one is running. The build reads the
	 * orders created between now minus 12 months and now, fixed here, so orders that come in or
	 * change during a long build never shift what is read.
	 *
	 * @return void
	 */
	public static function start() {
		global $wpdb;
		$state = self::state();
		if ( ! self::can_build() || self::running( $state, time() ) ) {
			return;
		}
		Schema::maybe_install();
		$table = Schema::copurchase();
		// Rows of an earlier build that never finished.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE gen <> %d", (int) $state['live'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::save_state( self::begin( $state, time() ) );
		self::batch();
	}

	/**
	 * The state of a new build (pure).
	 *
	 * @param array $state Current state.
	 * @param int   $now   Now.
	 * @return array
	 */
	public static function begin( array $state, $now ) {
		$state['building'] = max( (int) $state['live'], (int) $state['building'] ) + 1;
		$state['after']    = 0;
		$state['from']     = (int) $now - self::DAYS * DAY_IN_SECONDS;
		$state['to']       = (int) $now;
		$state['started']  = (int) $now;
		$state['moved']    = (int) $now;
		$state['orders']   = 0;
		return $state;
	}

	/**
	 * Reads orders in pages for up to BUDGET seconds and while memory stays under MEMORY of the
	 * limit, then leaves the rest to the next run (booked first), or finishes.
	 *
	 * @return void
	 */
	public static function batch() {
		$state = self::state();
		if ( empty( $state['building'] ) || ! self::can_build() ) {
			return;
		}
		// Booked before the heavy work: a run stopped by the time or memory limit is picked up a
		// minute later.
		if ( function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::BATCH_EVENT ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::BATCH_EVENT );
		}
		$deadline = microtime( true ) + self::BUDGET;
		$limit    = self::bytes( (string) ini_get( 'memory_limit' ) );
		do {
			$orders = self::orders( (int) $state['after'], (int) $state['from'], (int) $state['to'] );
			// Recorded first: a run cut short misses this page rather than counting it twice.
			$state['after']   = $orders ? max( array_keys( $orders ) ) : (int) $state['after'];
			$state['moved']   = time();
			$state['orders'] += count( $orders );
			self::save_state( $state );
			self::write( (int) $state['building'], self::pairs( $orders ) );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			if ( count( $orders ) < self::PER_PAGE ) {
				self::finish();
				return;
			}
		} while ( microtime( true ) < $deadline && self::memory_ok( memory_get_usage( true ), $limit ) );
	}

	/**
	 * A php.ini size ("128M", "1G", "-1") in bytes; 0 = no limit (pure).
	 *
	 * @param string $value Value.
	 * @return int
	 */
	public static function bytes( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value || '-1' === $value ) {
			return 0;
		}
		$n    = (int) $value;
		$unit = substr( $value, -1 );
		$mult = array(
			'k' => 1024,
			'm' => 1048576,
			'g' => 1073741824,
		);
		return isset( $mult[ $unit ] ) ? $n * $mult[ $unit ] : $n;
	}

	/**
	 * Whether a run may read another page (pure): under MEMORY of the limit (no limit: always).
	 *
	 * @param int $used  Bytes used.
	 * @param int $limit Limit in bytes (0 = none).
	 * @return bool
	 */
	public static function memory_ok( $used, $limit ) {
		return (int) $limit <= 0 || (int) $used < (int) $limit * self::MEMORY;
	}

	/**
	 * Whether WooCommerce keeps orders in its own tables (HPOS).
	 *
	 * @return bool
	 */
	public static function hpos() {
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';
		return class_exists( $util ) && method_exists( $util, 'custom_orders_table_usage_is_enabled' ) && $util::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Where completed orders are listed (pure): HPOS's wc_orders, or the posts table.
	 *
	 * @param bool   $hpos   HPOS on.
	 * @param string $prefix Table prefix.
	 * @param string $posts  Posts table.
	 * @return array{table: string, id: string, type: string, status: string, date: string}
	 */
	public static function source( $hpos, $prefix, $posts ) {
		if ( $hpos ) {
			return array(
				'table'  => $prefix . 'wc_orders',
				'id'     => 'id',
				'type'   => 'type',
				'status' => 'status',
				'date'   => 'date_created_gmt',
			);
		}
		return array(
			'table'  => $posts,
			'id'     => 'ID',
			'type'   => 'post_type',
			'status' => 'post_status',
			'date'   => 'post_date_gmt',
		);
	}

	/**
	 * Product ids of the next page of completed orders: ids above $after, created between $from and
	 * $to, lowest id first. No order objects are loaded: ids come from the order table of the active
	 * storage and items from WooCommerce's order item tables (used by both storages). Variations
	 * count as their product.
	 *
	 * @param int $after Last order id read.
	 * @param int $from  Oldest creation time.
	 * @param int $to    Newest creation time.
	 * @return array<int,int[]> Order id => product ids (orders without products too).
	 */
	public static function orders( $after, $from, $to ) {
		global $wpdb;
		$src = self::source( self::hpos(), $wpdb->prefix, isset( $wpdb->posts ) ? $wpdb->posts : $wpdb->prefix . 'posts' );
		$sql = "SELECT {$src['id']} FROM {$src['table']} WHERE {$src['id']} > %d AND {$src['type']} = 'shop_order' AND {$src['status']} = 'wc-completed' AND {$src['date']} >= %s AND {$src['date']} <= %s ORDER BY {$src['id']} ASC LIMIT %d";
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, (int) $after, gmdate( 'Y-m-d H:i:s', (int) $from ), gmdate( 'Y-m-d H:i:s', (int) $to ), self::PER_PAGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table and column names come from source().
		$ids = array_values( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array() ) ) );
		if ( ! $ids ) {
			return array();
		}
		$items = $wpdb->prefix . 'woocommerce_order_items';
		$meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$in    = implode( ',', $ids );
		$rows  = $wpdb->get_results( "SELECT i.order_id, m.meta_value AS product_id FROM {$items} i INNER JOIN {$meta} m ON m.order_item_id = i.order_item_id AND m.meta_key = '_product_id' WHERE i.order_item_type = 'line_item' AND i.order_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer ids only.
		return self::group( $ids, is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Product ids per order, every order kept (pure).
	 *
	 * @param int[]   $ids  Order ids.
	 * @param array[] $rows order_id, product_id.
	 * @return array<int,int[]>
	 */
	public static function group( array $ids, array $rows ) {
		$out = array_fill_keys( array_map( 'intval', $ids ), array() );
		foreach ( $rows as $r ) {
			$order = (int) $r['order_id'];
			if ( isset( $out[ $order ] ) && (int) $r['product_id'] > 0 ) {
				$out[ $order ][] = (int) $r['product_id'];
			}
		}
		return $out;
	}

	/**
	 * Rows to write (pure): [ gen, product, related, orders ].
	 *
	 * @param int                       $gen   Build.
	 * @param array<int,array<int,int>> $pairs pairs().
	 * @return array[]
	 */
	public static function rows( $gen, array $pairs ) {
		$rows = array();
		foreach ( $pairs as $a => $others ) {
			foreach ( $others as $b => $n ) {
				$rows[] = array( (int) $gen, (int) $a, (int) $b, (int) $n );
			}
		}
		return $rows;
	}

	/**
	 * Adds counts to a build.
	 *
	 * @param int                       $gen   Build.
	 * @param array<int,array<int,int>> $pairs pairs().
	 * @return void
	 */
	private static function write( $gen, array $pairs ) {
		global $wpdb;
		$table = Schema::copurchase();
		foreach ( array_chunk( self::rows( $gen, $pairs ), 400 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $row ) {
				$values[] = '(%d, %d, %d, %d)';
				$args     = array_merge( $args, $row );
			}
			$sql = "INSERT INTO {$table} (gen, product_id, related_id, orders) VALUES " . implode( ', ', $values ) . ' ON DUPLICATE KEY UPDATE orders = orders + VALUES(orders)';
			$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- One "(%d, %d, %d, %d)" per row, all prepared here.
		}
	}

	/**
	 * Ends a build: drops rare pairs, makes it live and deletes the old one.
	 *
	 * @return void
	 */
	private static function finish() {
		global $wpdb;
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::BATCH_EVENT );
		}
		$state = self::state();
		$gen   = (int) $state['building'];
		if ( ! $gen ) {
			return;
		}
		$table = Schema::copurchase();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE gen = %d AND orders < %d", $gen, self::MIN_ORDERS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$state['live']        = $gen;
		$state['building']    = 0;
		$state['built']       = time();
		$state['live_orders'] = (int) $state['orders'];
		self::save_state( $state );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE gen <> %d", $gen ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::$cache = array();
	}

	/**
	 * Products most often bought with a product (live build), most orders first.
	 *
	 * @param int $id    Product.
	 * @param int $limit Most ids.
	 * @return int[]
	 */
	public static function related( $id, $limit = 6 ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id < 1 || ! Schema::installed() ) {
			return array();
		}
		if ( ! isset( self::$cache[ $id ] ) ) {
			$state = self::state();
			if ( empty( $state['live'] ) ) {
				return array();
			}
			$table              = Schema::copurchase();
			$ids                = $wpdb->get_col( $wpdb->prepare( "SELECT related_id FROM {$table} WHERE gen = %d AND product_id = %d ORDER BY orders DESC, related_id ASC LIMIT %d", (int) $state['live'], $id, 12 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::$cache[ $id ] = array_map( 'intval', is_array( $ids ) ? $ids : array() );
		}
		return array_slice( self::$cache[ $id ], 0, max( 1, (int) $limit ) );
	}

	/**
	 * Asks for a build now (the admin's "Rebuild now"): the nightly event runs once at once.
	 *
	 * @return void
	 */
	public static function build_soon() {
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	/**
	 * Forgets the ids read in this request (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$cache = array();
	}
}
