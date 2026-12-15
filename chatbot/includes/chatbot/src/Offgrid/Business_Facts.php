<?php
/**
 * Business facts card (Off-grid round 1, owner approved 7 December 2026): hours, holidays, address,
 * phone, email, shipping, returns and payment methods. Read from WordPress and WooCommerce on install
 * (store address, shipping zones, payment methods, the returns or refund page, the old opening
 * hours), edited on AI / Settings › Business facts, and used for exact answers to the most frequent
 * questions ("When are you open?", "Where are you?", "Do you ship to…?").
 *
 * Exact answers run in Off-grid mode and as the AI's backup (Offgrid_Step), before the knowledge
 * base. In WPBot Free.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Business facts.
 */
final class Business_Facts {

	/**
	 * Option: the facts (field => text) and `hours_table` (day => [ [ open, close ], … ]).
	 */
	const OPTION = 'qcld_wpbot_business_facts';

	/**
	 * AI Settings section id.
	 */
	const SECTION = 'facts';

	/**
	 * Days, Monday first.
	 */
	const DAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	/**
	 * Hook the card and the answers.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/ai_settings_sections', array( __CLASS__, 'section' ) );
		add_action( 'qcld_wpbot_chat/ai_settings_section', array( __CLASS__, 'render' ) );
		add_action( 'qcld_wpbot_chat/ai_settings_save', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'qcld_wpbot_chat/first_install', array( __CLASS__, 'collect' ) );
	}

	/**
	 * The fields: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function fields() {
		return array(
			'hours'    => __( 'Opening hours', 'chatbot' ),
			'holidays' => __( 'Holidays and closures', 'chatbot' ),
			'address'  => __( 'Address', 'chatbot' ),
			'phone'    => __( 'Phone', 'chatbot' ),
			'email'    => __( 'Email', 'chatbot' ),
			'shipping' => __( 'Shipping and delivery', 'chatbot' ),
			'returns'  => __( 'Returns and refunds', 'chatbot' ),
			'payments' => __( 'Payment methods', 'chatbot' ),
		);
	}

	/**
	 * The saved facts (every field, '' when empty).
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( array_keys( self::fields() ) as $id ) {
			$out[ $id ] = isset( $saved[ $id ] ) ? (string) $saved[ $id ] : '';
		}
		$out['hours_table'] = isset( $saved['hours_table'] ) && is_array( $saved['hours_table'] ) ? self::clean_table( $saved['hours_table'] ) : array();
		return $out;
	}

	/**
	 * Clean posted or stored facts.
	 *
	 * @param array $in Facts.
	 * @return array
	 */
	public static function clean( array $in ) {
		$out = array();
		foreach ( array_keys( self::fields() ) as $id ) {
			$value      = isset( $in[ $id ] ) ? sanitize_textarea_field( (string) $in[ $id ] ) : '';
			$out[ $id ] = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 600 ) : substr( $value, 0, 600 );
		}
		$out['hours_table'] = isset( $in['hours_table'] ) && is_array( $in['hours_table'] ) ? self::clean_table( $in['hours_table'] ) : array();
		return $out;
	}

	/**
	 * Clean a weekly hours table: day => list of [ 'HH:MM', 'HH:MM' ].
	 *
	 * @param array $table Table.
	 * @return array
	 */
	public static function clean_table( array $table ) {
		$out = array();
		foreach ( self::DAYS as $day ) {
			$slots = isset( $table[ $day ] ) && is_array( $table[ $day ] ) ? $table[ $day ] : array();
			foreach ( $slots as $slot ) {
				if ( is_array( $slot ) && isset( $slot[0], $slot[1] ) && preg_match( '/^\d{1,2}:\d{2}$/', (string) $slot[0] ) && preg_match( '/^\d{1,2}:\d{2}$/', (string) $slot[1] ) ) {
					$out[ $day ][] = array( (string) $slot[0], (string) $slot[1] );
				}
			}
		}
		return $out;
	}

	/**
	 * Read the facts from WordPress and WooCommerce (no AI). Fields the owner filled in are kept.
	 *
	 * @return array The facts.
	 */
	public static function collect() {
		$facts  = self::get();
		$found  = array(
			'address'  => self::store_address(),
			'email'    => (string) get_option( 'admin_email', '' ),
			'shipping' => self::shipping(),
			'returns'  => self::returns(),
			'payments' => self::payments(),
		);
		$legacy = get_option( 'wpwbot_hours' );
		$legacy = is_string( $legacy ) ? maybe_unserialize( $legacy ) : $legacy;
		if ( empty( $facts['hours_table'] ) && is_array( $legacy ) ) {
			$facts['hours_table'] = self::clean_table( $legacy );
		}
		if ( '' === $facts['hours'] && $facts['hours_table'] ) {
			$found['hours'] = self::hours_text( $facts['hours_table'] );
		}

		/**
		 * Business facts read from the site (Pro adds holidays from Growth/Holidays).
		 *
		 * @param array $found Field => text.
		 */
		$found = (array) apply_filters( 'qcld_wpbot_chat/business_facts_found', $found );
		foreach ( $found as $id => $value ) {
			if ( isset( $facts[ $id ] ) && '' === $facts[ $id ] && is_string( $value ) ) {
				$facts[ $id ] = $value;
			}
		}
		$facts = self::clean( $facts );
		update_option( self::OPTION, $facts, false );
		return $facts;
	}

	/**
	 * The WooCommerce store address on one line ('' without WooCommerce).
	 *
	 * @return string
	 */
	public static function store_address() {
		$parts = array();
		foreach ( array( 'woocommerce_store_address', 'woocommerce_store_address_2', 'woocommerce_store_postcode', 'woocommerce_store_city' ) as $option ) {
			$value = trim( (string) get_option( $option, '' ) );
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Shipping zones by name ("We ship to: …").
	 *
	 * @return string
	 */
	public static function shipping() {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return '';
		}
		$names = array();
		foreach ( (array) \WC_Shipping_Zones::get_zones() as $zone ) {
			if ( ! empty( $zone['zone_name'] ) ) {
				$names[] = (string) $zone['zone_name'];
			}
		}
		/* translators: %s: shipping zones, comma separated. */
		return $names ? sprintf( __( 'We ship to: %s.', 'chatbot' ), implode( ', ', $names ) ) : '';
	}

	/**
	 * The returns or refund policy page ("See our returns policy: …").
	 *
	 * @return string
	 */
	public static function returns() {
		foreach ( array( 'refund-policy', 'refund_returns', 'returns', 'return-policy', 'refunds' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				/* translators: %s: page address. */
				return sprintf( __( 'See our returns policy: %s', 'chatbot' ), get_permalink( $page ) );
			}
		}
		return '';
	}

	/**
	 * The store's payment methods that are on.
	 *
	 * @return string
	 */
	public static function payments() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! method_exists( WC(), 'payment_gateways' ) ) {
			return '';
		}
		$titles = array();
		foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( isset( $gateway->enabled ) && 'yes' === $gateway->enabled && ! empty( $gateway->title ) ) {
				$titles[] = wp_strip_all_tags( (string) $gateway->title );
			}
		}
		/* translators: %s: payment methods, comma separated. */
		return $titles ? sprintf( __( 'We accept: %s.', 'chatbot' ), implode( ', ', $titles ) ) : '';
	}

	/**
	 * A weekly hours table as text ("Monday: 9:00–17:00").
	 *
	 * @param array $table Table.
	 * @return string
	 */
	public static function hours_text( array $table ) {
		$lines = array();
		foreach ( self::DAYS as $day ) {
			if ( empty( $table[ $day ] ) ) {
				continue;
			}
			$slots   = array_map(
				static function ( $slot ) {
					return $slot[0] . '–' . $slot[1];
				},
				$table[ $day ]
			);
			$lines[] = self::day_label( $day ) . ': ' . implode( ', ', $slots );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A day's name in the site's language.
	 *
	 * @param string $day Day (monday…).
	 * @return string
	 */
	public static function day_label( $day ) {
		$index = array_search( $day, self::DAYS, true );
		global $wp_locale;
		if ( false !== $index && $wp_locale && method_exists( $wp_locale, 'get_weekday' ) ) {
			return (string) $wp_locale->get_weekday( ( $index + 1 ) % 7 );
		}
		return ucfirst( (string) $day );
	}

	/**
	 * Which fact a question asks for ('' for none). Words for the most frequent questions.
	 *
	 * @param string $question Question.
	 * @return string Field id.
	 */
	public static function intent( $question ) {
		$text  = ' ' . strtolower( (string) preg_replace( '/[^\p{L}\p{N} ]+/u', ' ', (string) $question ) ) . ' ';
		$rules = array(
			'hours'    => array( ' open ', ' opening ', ' hours ', ' close ', ' closing ', ' closed ', ' when are you ' ),
			'holidays' => array( ' holiday', ' christmas ', ' easter ', ' vacation ' ),
			'address'  => array( ' address ', ' where are you ', ' located ', ' location ', ' directions ', ' find you ' ),
			'phone'    => array( ' phone ', ' call you ', ' telephone ', ' number ' ),
			'email'    => array( ' email ', ' e mail ', ' mail you ' ),
			'shipping' => array( ' ship ', ' shipping ', ' deliver', ' delivery ' ),
			'returns'  => array( ' return', ' refund', ' exchange ' ),
			'payments' => array( ' pay ', ' payment', ' credit card', ' paypal ', ' cash ' ),
		);

		/**
		 * Words that make a question ask for a business fact (field => phrases with spaces around).
		 *
		 * @param array $rules Rules.
		 */
		$rules = (array) apply_filters( 'qcld_wpbot_chat/business_fact_words', $rules );
		foreach ( $rules as $id => $words ) {
			foreach ( (array) $words as $word ) {
				if ( false !== strpos( $text, (string) $word ) ) {
					return (string) $id;
				}
			}
		}
		return '';
	}

	/**
	 * The exact answer to a question about a business fact, or null.
	 *
	 * @param string $question Question.
	 * @return array|null { html, text, field }.
	 */
	public static function answer( $question ) {
		$field = self::intent( $question );
		if ( '' === $field ) {
			return null;
		}
		$facts = self::get();
		$value = isset( $facts[ $field ] ) ? trim( $facts[ $field ] ) : '';
		if ( 'hours' === $field && '' === $value && $facts['hours_table'] ) {
			$value = self::hours_text( $facts['hours_table'] );
		}
		if ( '' === $value ) {
			return null;
		}
		$html = '<div class="wpb-offgrid-fact"><p>' . nl2br( esc_html( $value ) ) . '</p>';
		if ( 'hours' === $field && '' !== trim( $facts['holidays'] ) ) {
			$html .= '<p>' . nl2br( esc_html( $facts['holidays'] ) ) . '</p>';
		}
		$html .= '</div>';
		return array(
			'html'  => make_clickable( $html ),
			'text'  => $value,
			'field' => $field,
		);
	}

	/**
	 * The section on AI / Settings.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function section( $sections ) {
		$sections[ self::SECTION ] = array( __( 'Business facts', 'chatbot' ), 'dashicons-store', __( 'Exact answers to the questions visitors ask most: when you are open, where you are, how to reach you, shipping, returns and payment. Read from your site; check them and fill in what is missing.', 'chatbot' ) );
		return $sections;
	}

	/**
	 * The card's fields.
	 *
	 * @param string $section Section.
	 * @return void
	 */
	public static function render( $section ) {
		if ( self::SECTION !== $section ) {
			return;
		}
		$facts = self::get();
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Business facts', 'chatbot' ) . '</h2><p class="qcwp-help">' . esc_html__( 'The chatbot gives these exactly as written, also in Off-grid mode. Leave a field empty and the chatbot looks in your pages instead.', 'chatbot' ) . '</p>';
		foreach ( self::fields() as $id => $label ) {
			$value = $facts[ $id ];
			if ( 'hours' === $id && '' === $value && $facts['hours_table'] ) {
				$value = self::hours_text( $facts['hours_table'] );
			}
			echo '<p><label class="qcwp-label" for="qcwp-fact-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '<textarea class="qcwp-input" rows="' . ( in_array( $id, array( 'hours', 'holidays', 'shipping', 'returns' ), true ) ? '3' : '1' ) . '" id="qcwp-fact-' . esc_attr( $id ) . '" name="facts[' . esc_attr( $id ) . ']">' . esc_textarea( $value ) . '</textarea></p>';
		}
		echo '<p class="qcwp-help">' . esc_html__( 'Opening hours also decide what the chatbot says when someone asks for a person while you are closed. Set the hours for each day under ChatBot › Settings › Opening hours.', 'chatbot' ) . '</p>';
		echo '<p><label class="qcwp-check" for="qcwp-facts-read"><input type="checkbox" id="qcwp-facts-read" name="facts_read" value="1"><span>' . esc_html__( 'Read the empty fields from my site again', 'chatbot' ) . '</span></label></p>';
		echo '</div>';
	}

	/**
	 * Save the card.
	 *
	 * @param string $section Section.
	 * @param array  $post    Posted values (unslashed).
	 * @return void
	 */
	public static function save( $section, $post ) {
		if ( self::SECTION !== $section || ! is_array( $post ) ) {
			return;
		}
		$facts                 = self::get();
		$posted                = isset( $post['facts'] ) && is_array( $post['facts'] ) ? $post['facts'] : array();
		$posted['hours_table'] = $facts['hours_table'];
		update_option( self::OPTION, self::clean( $posted ), false );
		if ( ! empty( $post['facts_read'] ) ) {
			self::collect();
		}
	}
}
