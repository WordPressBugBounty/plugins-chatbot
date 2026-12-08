<?php
/**
 * Saving one language never deletes the others.
 *
 * WPBot's settings screens edit the default language (fields named key[locale]); the
 * Language Center edits the others. A settings form posts only its own language, and
 * its handler replaces the whole option, so without this guard a save of the default
 * language would delete every translation. On update of a guarded option, languages
 * the old value had and the new one lacks are carried over.
 *
 * Guarded: every registered text, plus the per-language options listed below (filter
 * `qcld_wpbot_chat/per_language_options`). The string store's own writes are not
 * guarded (removing a translation there is deliberate).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the other languages when one language is saved.
 */
final class Language_Guard {

	/**
	 * Per-language options that are not registered texts: lists kept in step, intents, agents, and
	 * WPBot Pro's texts (registered only while Pro runs). A value that is not locale => value is
	 * never changed, so options that are not texts are safe here.
	 */
	const OPTIONS = array(
		'qlcd_wp_chatbot_notifications',
		'qlcd_wp_chatbot_notifications_intent',
		'support_query',
		'support_ans',
		'qc_wpbot_menu_order',
		'wpbot_trigger_intent',
		'wpbot_trigger_intent_loggged_in',
		'qlcd_wp_chatbot_dialogflow_project_id',
		'qlcd_wp_chatbot_dialogflow_project_key',
		'qlcd_wp_chatbot_dialogflow_agent_language',
		'qlcd_wp_chatbot_dialogflow_defualt_reply',
		'qlcd_wp_chatbot_dialogflow_cx',
		// WPBot Pro's own texts, stored per language by its Language Center (pro_strings() in
		// botmaster's class-qcld-wpbot-language-center.php). WPBot Free does not register them, so a
		// Free settings save replaced e.g. like_text {en_US, fr_FR} with a plain "Like" (6 December 2026).
		'qlcd_wp_chatbot_wildcard_product',
		'qlcd_wp_chatbot_product_asking',
		'qlcd_wp_chatbot_product_suggest',
		'qlcd_wp_chatbot_product_infinite',
		'qlcd_wp_chatbot_product_success',
		'qlcd_wp_chatbot_product_fail',
		'qlcd_wp_chatbot_featured_products',
		'qlcd_wp_chatbot_sale_products',
		'qlcd_wp_chatbot_viewed_products',
		'qlcd_wp_chatbot_featured_product_welcome',
		'qlcd_wp_chatbot_viewed_product_welcome',
		'qlcd_wp_chatbot_latest_product_welcome',
		'qlcd_wp_chatbot_wildcard_catalog',
		'qlcd_wp_chatbot_add_to_cart',
		'qlcd_wp_chatbot_shopping_cart',
		'qlcd_wp_chatbot_cart_welcome',
		'qlcd_wp_chatbot_cart_link',
		'qlcd_wp_chatbot_checkout_link',
		'qlcd_wp_chatbot_continue_shopping',
		'qlcd_wp_chatbot_cart_title',
		'qlcd_wp_chatbot_cart_quantity',
		'qlcd_wp_chatbot_cart_price',
		'qlcd_wp_chatbot_cart_total',
		'qlcd_wp_chatbot_no_cart_items',
		'qlcd_wp_chatbot_cart_updating',
		'qlcd_wp_chatbot_cart_removing',
		'qlcd_wp_chatbot_load_more',
		'qlcd_wp_chatbot_meta_label',
		'qlcd_wp_chatbot_wildcard_order',
		'qlcd_wp_chatbot_order_welcome',
		'qlcd_wp_chatbot_order_username_asking',
		'qlcd_wp_chatbot_order_username_password',
		'qlcd_wp_chatbot_order_username_not_exist',
		'qlcd_wp_chatbot_order_username_thanks',
		'qlcd_wp_chatbot_order_password_incorrect',
		'qlcd_wp_chatbot_order_not_found',
		'qlcd_wp_chatbot_order_found',
		'qlcd_wp_chatbot_order_email_support',
		'qlcd_wp_chatbot_order_email',
		'qlcd_wp_chatbot_order_id',
		'qlcd_wp_chatbot_wildcard_support',
		'qlcd_wp_chatbot_support_phone',
		'qlcd_wp_send_us_email',
		'qlcd_wp_leave_feedback',
		'qlcd_wp_site_search',
		'qlcd_wp_email_subscription',
		'qlcd_wp_good_bye',
		'qlcd_wp_voice_message',
		'qlcd_open_ticket_label',
		'qlcd_wp_str_category',
		'qlcd_wp_chatbot_whats_label',
		'wpbot_gdpr_text',
		'no_result_attempt_message',
		'qlcd_wp_chatbot_ret_greet',
		'wp_chatbot_exit_intent_msg',
		'wp_chatbot_scroll_open_msg',
		'wp_chatbot_auto_open_msg',
		'wp_chatbot_checkout_msg',
		'qlcd_wp_chatbot_sys_key_catalog',
		'qlcd_wp_chatbot_sys_key_order',
		'qlcd_wp_chatbot_sys_key_product',
		'qlcd_wp_chatbot_like_text',
		'qlcd_wp_chatbot_dislike_text',
		'qlcd_wp_chatbot_report_text',
		'qlcd_wp_chatbot_share_text',
		'qlcd_wp_chatbot_close_lan',
		'qlcd_wp_chatbot_reset_lan',
		'qlcd_wp_chatbot_send_lan',
		'email_transcrips_toolip_text_lan',
		'qcld_btn_n8n_txt',
		'qlcd_wp_chatbot_messenger_label',
		'qlcd_wp_chatbot_order_date',
		'qlcd_wp_chatbot_order_id_text',
		'qlcd_wp_chatbot_order_item',
		'qlcd_wp_chatbot_cart_url',
		'qlcd_wp_chatbot_checkout_url',
	);

	/**
	 * Depth of the string store's own writes (not guarded).
	 *
	 * @var int
	 */
	private static $bypass = 0;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_update_option', array( self::class, 'filter' ), 5, 3 );
	}

	/**
	 * Run a write without the guard.
	 *
	 * @param callable $write Write.
	 * @return mixed Its result.
	 */
	public static function bypass( callable $write ) {
		++self::$bypass;
		try {
			return $write();
		} finally {
			--self::$bypass;
		}
	}

	/**
	 * Option names the guard covers.
	 *
	 * @return string[]
	 */
	public static function options() {
		/**
		 * Options stored per language (locale => value) that a one-language save must not shrink.
		 *
		 * @param string[] $options Option names.
		 */
		return array_values( array_unique( array_merge( array_keys( String_Registry::all() ), (array) apply_filters( 'qcld_wpbot_chat/per_language_options', self::OPTIONS ) ) ) );
	}

	/**
	 * Filter pre_update_option: add back the languages a save left out.
	 *
	 * @param mixed  $value     New value.
	 * @param string $option    Option.
	 * @param mixed  $old_value Old value.
	 * @return mixed
	 */
	public static function filter( $value, $option, $old_value ) {
		if ( self::$bypass > 0 || $value === $old_value || ! in_array( $option, self::options(), true ) ) {
			return $value;
		}
		return self::merge( $value, $old_value );
	}

	/**
	 * The new value plus the old value's languages it lacks, in the new value's form.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public static function merge( $value, $old_value ) {
		list( $old ) = self::decode( $old_value );
		if ( ! self::is_map( $old ) ) {
			return $value;
		}
		list( $new, $depth ) = self::decode( $value );
		$default             = Locale::site_default();
		if ( ! self::is_map( $new ) ) {
			if ( null === $new || false === $new ) {
				return $value;
			}
			// A form without languages saved a plain value: it is the default language's.
			$new = array( $default => $new );
		}
		$added = false;
		foreach ( $old as $locale => $entry ) {
			if ( ! array_key_exists( $locale, $new ) ) {
				$new[ $locale ] = $entry;
				$added          = true;
			}
		}
		if ( ! $added ) {
			return $value;
		}
		return self::encode( $new, $depth );
	}

	/**
	 * Whether a value is locale => value.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_map( $value ) {
		if ( ! is_array( $value ) || array() === $value ) {
			return false;
		}
		$offered = Locale::languages();
		foreach ( array_keys( $value ) as $key ) {
			// A language the site offers, a WordPress locale, or ll_CC (so keys such as "url" or "id" are not languages).
			if ( ! is_string( $key ) || ( ! in_array( $key, $offered, true ) && ! Wp_Locales::has( $key ) && ! preg_match( '/^[a-z]{2,3}_[A-Z]{2}(_[a-z0-9]+)?$/', $key ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Undo serialize() (also twice), remembering how often.
	 *
	 * @param mixed $value Value.
	 * @return array value, depth.
	 */
	private static function decode( $value ) {
		$depth = 0;
		while ( $depth < 3 && is_string( $value ) && ( function_exists( 'is_serialized' ) ? is_serialized( $value ) : (bool) preg_match( '/^[aOs]:\d+:/', $value ) ) ) {
			$decoded = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- legacy storage, no objects allowed.
			if ( false === $decoded && 'b:0;' !== trim( $value ) ) {
				break;
			}
			$value = $decoded;
			++$depth;
		}
		return array( $value, $depth );
	}

	/**
	 * Serialize again as often as the new value was.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Times.
	 * @return mixed
	 */
	private static function encode( $value, $depth ) {
		for ( $i = 0; $i < $depth; $i++ ) {
			$value = serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the form the saving screen used.
		}
		return $value;
	}
}
