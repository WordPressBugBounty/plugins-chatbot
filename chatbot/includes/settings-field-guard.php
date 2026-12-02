<?php
/**
 * The ChatBot settings save only touches options whose field was on the submitted form (lead capture
 * plan, bug 1). The save handler blanked every option it knows when its field was missing, which reset
 * 130+ options that have no field on WPBot Free's screen (including disable_wp_chatbot and everything
 * WPBot Pro saved) — a Pro to Free downgrade lost them. The settings page now posts the list of its own
 * field names; a form without that list is saved as before.
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_free_field_names' ) ) {
	/**
	 * Field names in a form's HTML (pure): the part before any "[", lower case, unique.
	 *
	 * @param string $html Form HTML.
	 * @return string[]
	 */
	function qcld_wpbot_free_field_names( $html ) {
		preg_match_all( '/\bname\s*=\s*["\']([A-Za-z0-9_\-]+)/', (string) $html, $m );
		$names = array();
		foreach ( $m[1] as $name ) {
			$name = strtolower( $name );
			if ( '' !== $name && '_wpnonce' !== $name && '_wp_http_referer' !== $name ) {
				$names[ $name ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * The settings page HTML with a hidden list of its own field names added before the form's end.
	 *
	 * @param string $html Settings page HTML.
	 * @return string
	 */
	function qcld_wpbot_free_with_field_list( $html ) {
		$html  = (string) $html;
		$names = qcld_wpbot_free_field_names( $html );
		$at    = stripos( $html, '</form>' );
		if ( ! $names || false === $at ) {
			return $html;
		}
		$field = '<input type="hidden" name="qcld_wpbot_form_fields" value="' . esc_attr( implode( ',', $names ) ) . '">';
		return substr( $html, 0, $at ) . $field . substr( $html, $at );
	}

	/**
	 * Set (or read) the field list of the form being saved. Null = no list: save every option as before.
	 *
	 * @param string|null|false $names_csv Comma-separated names, null for none; false to only read.
	 * @return array|null Field set (name => true) or null.
	 */
	function qcld_wpbot_free_form_fields( $names_csv = false ) {
		static $set = null;
		if ( false !== $names_csv ) {
			$set = null;
			if ( is_string( $names_csv ) && '' !== trim( $names_csv ) ) {
				$set = array();
				foreach ( explode( ',', strtolower( $names_csv ) ) as $name ) {
					$name = trim( $name );
					if ( '' !== $name ) {
						$set[ $name ] = true;
					}
				}
			}
		}
		return $set;
	}

	/**
	 * Whether the save may write this option (pure given the field set).
	 *
	 * @param string     $key Option name.
	 * @param array|null $set Field set, or null for no list.
	 * @return bool
	 */
	function qcld_wpbot_free_may_save( $key, $set ) {
		return null === $set || isset( $set[ strtolower( (string) $key ) ] );
	}

	/**
	 * Update an option, but only when its field was on the submitted form.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value.
	 * @return bool Whether it was saved.
	 */
	function qcld_wpbot_free_save_option( $key, $value ) {
		if ( ! qcld_wpbot_free_may_save( $key, qcld_wpbot_free_form_fields() ) ) {
			return false;
		}
		return update_option( $key, $value );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_leads_page_owns_email_ask' ) ) {
	/**
	 * Whether ChatBot → Leads & visitor details (the chatbot module's Leads_Page) shows and saves the
	 * greeting's email question (enable_asking_for_email / ask_email_wp_greetings) — lead capture plan,
	 * step 3. Then the ChatBot settings form leaves the option out (and never saves it); with an older
	 * module the field stays on the form.
	 *
	 * @return bool
	 */
	function qcld_wpbot_free_leads_page_owns_email_ask() {
		return method_exists( '\QuantumCloud\Chatbot\Admin\Leads_Page', 'save_host_fields' );
	}
}
