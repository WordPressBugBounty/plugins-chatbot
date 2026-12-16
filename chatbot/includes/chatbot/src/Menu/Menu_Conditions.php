<?php
/**
 * Page conditions for the Context Aware start menu in every edition (owner, 15 December 2026: "in
 * free make the context awareness free also. not a pro feature anymore").
 *
 * Page rules (Menu_Rules) never matched without an evaluator; WPBot Pro brings the full conditions
 * library (cart, campaign, segment and more). This class is the evaluator every edition has: the
 * page's type, post type and address, the language, and whether the visitor is logged in and their
 * role. It runs first (priority 5); WPBot Pro's library, on the same filters at priority 10, replaces
 * it with its own wider list.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Basic page conditions.
 */
final class Menu_Conditions {

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/menu_rule_types', array( __CLASS__, 'types' ), 5 );
		add_filter( 'qcld_wpbot_chat/menu_rule_matches', array( __CLASS__, 'matches' ), 5, 3 );
		add_filter( 'qcld_wpbot_chat/menu_rule_context', array( __CLASS__, 'context' ), 5 );
		add_filter( 'qcld_wpbot_chat/menu_rule_preview_context', array( __CLASS__, 'preview_context' ), 5 );
	}

	/**
	 * Condition types for the page rules editor: id => label, group, ops, value.
	 *
	 * @param array $types Earlier types.
	 * @return array
	 */
	public static function types( $types = array() ) {
		$is   = array( 'is', 'is_not' );
		$text = array( 'is', 'is_not', 'contains', 'not_contains' );
		return array_merge(
			(array) $types,
			array(
				'page_type' => array(
					'label' => __( 'Page type', 'chatbot' ),
					'group' => 'page',
					'ops'   => $is,
					'value' => array( 'home', 'shop', 'product', 'category', 'cart', 'checkout', 'account', 'post', 'page', 'other' ),
				),
				'post_type' => array(
					'label' => __( 'Post type', 'chatbot' ),
					'group' => 'page',
					'ops'   => $is,
					'value' => 'text',
				),
				'url'       => array(
					'label' => __( 'Page address', 'chatbot' ),
					'group' => 'page',
					'ops'   => $text,
					'value' => 'text',
				),
				'language'  => array(
					'label' => __( 'Language', 'chatbot' ),
					'group' => 'visitor',
					'ops'   => $is,
					'value' => 'text',
				),
				'role'      => array(
					'label' => __( 'User role', 'chatbot' ),
					'group' => 'visitor',
					'ops'   => $is,
					'value' => 'text',
				),
				'logged_in' => array(
					'label' => __( 'Logged in', 'chatbot' ),
					'group' => 'visitor',
					'ops'   => array( 'is' ),
					'value' => 'yesno',
				),
			)
		);
	}

	/**
	 * Filter: whether a rule set matches (an earlier evaluator's answer is kept).
	 *
	 * @param bool  $matches    Default.
	 * @param array $conditions Rule set.
	 * @param array $context    Context.
	 * @return bool
	 */
	public static function matches( $matches, $conditions, $context ) {
		if ( $matches ) {
			return true;
		}
		return self::evaluate( (array) $conditions, (array) $context );
	}

	/**
	 * Whether a rule set matches a context (pure).
	 *
	 * @param array $set     Rule set (match, rules) or a list of rules (all must match).
	 * @param array $context Context.
	 * @return bool
	 */
	public static function evaluate( array $set, array $context ) {
		$rules = isset( $set['rules'] ) ? (array) $set['rules'] : ( isset( $set['type'] ) ? array( $set ) : $set );
		$any   = isset( $set['match'] ) && 'any' === $set['match'];
		if ( ! $rules ) {
			return true;
		}
		foreach ( $rules as $rule ) {
			$ok = is_array( $rule ) && isset( $rule['rules'] ) ? self::evaluate( $rule, $context ) : self::rule( (array) $rule, $context );
			if ( $any && $ok ) {
				return true;
			}
			if ( ! $any && ! $ok ) {
				return false;
			}
		}
		return ! $any;
	}

	/**
	 * Whether one rule matches (pure). Unknown condition types never match.
	 *
	 * @param array $rule    type, op, value.
	 * @param array $context Context.
	 * @return bool
	 */
	public static function rule( array $rule, array $context ) {
		$type  = isset( $rule['type'] ) ? (string) $rule['type'] : '';
		$types = self::types();
		if ( ! isset( $types[ $type ] ) ) {
			return false;
		}
		$op   = isset( $rule['op'] ) ? (string) $rule['op'] : 'is';
		$want = isset( $rule['value'] ) ? $rule['value'] : '';
		$have = isset( $context[ $type ] ) ? $context[ $type ] : null;
		if ( 'yesno' === $types[ $type ]['value'] ) {
			return in_array( strtolower( (string) $want ), array( '1', 'yes', 'true' ), true ) === (bool) $have;
		}
		$have = strtolower( (string) $have );
		$want = strtolower( trim( (string) $want ) );
		switch ( $op ) {
			case 'is_not':
				return $have !== $want;
			case 'contains':
				return '' !== $want && false !== strpos( $have, $want );
			case 'not_contains':
				return '' === $want || false === strpos( $have, $want );
			default:
				return $have === $want;
		}
	}

	/**
	 * Filter: the context of the page being shown (keys already given are kept).
	 *
	 * @param array $context url, title, object_id.
	 * @return array
	 */
	public static function context( $context ) {
		$context = (array) $context;
		$user    = function_exists( 'is_user_logged_in' ) && is_user_logged_in() ? wp_get_current_user() : null;
		$base    = array(
			'page_type' => self::page_type(),
			'post_type' => function_exists( 'get_post_type' ) && did_action( 'wp' ) ? (string) get_post_type() : '',
			'url'       => '',
			'language'  => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
			'logged_in' => (bool) $user,
			'role'      => $user && ! empty( $user->roles ) ? (string) reset( $user->roles ) : 'guest',
		);
		return array_merge( $base, $context );
	}

	/**
	 * Filter: the context the settings preview describes.
	 *
	 * @param array $context page_type, url, title, logged_in.
	 * @return array
	 */
	public static function preview_context( $context ) {
		$context              = (array) $context;
		$context['logged_in'] = ! empty( $context['logged_in'] );
		if ( empty( $context['role'] ) ) {
			$context['role'] = $context['logged_in'] ? 'subscriber' : 'guest';
		}
		if ( empty( $context['language'] ) ) {
			$context['language'] = get_locale();
		}
		return $context;
	}

	/**
	 * The current page's type (on page render), the same for WooCommerce and Easy Digital Downloads.
	 *
	 * @return string home, shop, product, category, cart, checkout, account, post, page or other.
	 */
	public static function page_type() {
		if ( ! did_action( 'wp' ) ) {
			return 'other';
		}
		$checks = array(
			'checkout' => ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() ),
			'cart'     => function_exists( 'is_cart' ) && is_cart(),
			'account'  => function_exists( 'is_account_page' ) && is_account_page(),
			'product'  => is_singular( array( 'product', 'download' ) ),
			'category' => is_tax( array( 'product_cat', 'product_tag', 'download_category', 'download_tag' ) ),
			'shop'     => ( function_exists( 'is_shop' ) && is_shop() ) || is_post_type_archive( array( 'product', 'download' ) ),
			'home'     => is_front_page(),
			'post'     => is_singular( 'post' ),
			'page'     => is_page(),
		);
		foreach ( $checks as $type => $yes ) {
			if ( $yes ) {
				return $type;
			}
		}
		return 'other';
	}
}
