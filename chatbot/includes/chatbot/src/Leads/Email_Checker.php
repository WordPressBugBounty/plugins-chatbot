<?php
/**
 * Email checking service (lead capture plan, layer 4; Professional and Master through
 * qcld_wpbot_chat/lead_feature 'checker'). ZeroBounce first; other services plug in through the
 * qcld_wpbot_chat/email_checkers filter.
 *
 * The API key is stored with autoload off (option qcld_wpbot_lead_checker), shown masked to its last
 * 4 characters, never sent to the browser and never logged. Results are cached 30 days per address.
 * The privacy notice must name the service: every checked address is sent to it.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Email checking service.
 */
final class Email_Checker {

	const OPTION = 'qcld_wpbot_lead_checker';

	/**
	 * Services: id => { label, check( email, key ) => array{status,reason}|WP_Error }.
	 *
	 * @return array<string,array>
	 */
	public static function services() {
		/**
		 * Email checking services for chat leads.
		 *
		 * @param array $services id => label, check (callable: email, key => { status: valid|invalid|risky|unknown, reason }).
		 */
		return (array) apply_filters(
			'qcld_wpbot_chat/email_checkers',
			array(
				'zerobounce' => array(
					'label' => 'ZeroBounce',
					'check' => array( __CLASS__, 'zerobounce' ),
				),
			)
		);
	}

	/**
	 * Stored settings: service and key.
	 *
	 * @return array{service:string,key:string}
	 */
	public static function settings() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'service' => isset( $stored['service'] ) ? sanitize_key( (string) $stored['service'] ) : 'zerobounce',
			'key'     => isset( $stored['key'] ) ? (string) $stored['key'] : '',
		);
	}

	/**
	 * Save the settings. A masked key posted back keeps the stored one.
	 *
	 * @param string $service Service id.
	 * @param string $key     Key as typed ('' clears it; the mask keeps it).
	 * @return void
	 */
	public static function save( $service, $key ) {
		$current = self::settings();
		$key     = trim( (string) $key );
		if ( '' !== $key && self::mask( $current['key'] ) === $key ) {
			$key = $current['key'];
		}
		$service = isset( self::services()[ $service ] ) ? $service : 'zerobounce';
		update_option(
			self::OPTION,
			array(
				'service' => $service,
				'key'     => preg_replace( '/[^A-Za-z0-9_\-]/', '', $key ),
			),
			false
		);
	}

	/**
	 * A key masked to its last 4 characters (pure).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function mask( $key ) {
		$key = (string) $key;
		return '' === $key ? '' : str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Whether the service runs: the host allows it and a key is set.
	 *
	 * @return bool
	 */
	public static function active() {
		$s = self::settings();
		return '' !== $s['key'] && Lead_Settings::feature( 'checker' ) && isset( self::services()[ $s['service'] ] );
	}

	/**
	 * Check an address with the service: valid, invalid, risky or '' (not checked / failed). Cached
	 * 30 days per address; a failure never blocks the visitor.
	 *
	 * @param string $email Address.
	 * @return array{status:string,reason:string}
	 */
	public static function check( $email ) {
		$none = array(
			'status' => '',
			'reason' => '',
		);
		if ( ! self::active() ) {
			return $none;
		}
		$email  = strtolower( trim( (string) $email ) );
		$cache  = 'qcld_wpbot_ck_' . md5( $email );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			return $cached;
		}
		$s   = self::settings();
		$out = call_user_func( self::services()[ $s['service'] ]['check'], $email, $s['key'] );
		if ( is_wp_error( $out ) || ! is_array( $out ) || empty( $out['status'] ) || ! in_array( $out['status'], array( 'valid', 'invalid', 'risky' ), true ) ) {
			return $none;
		}
		$out = array(
			'status' => (string) $out['status'],
			'reason' => isset( $out['reason'] ) ? sanitize_key( (string) $out['reason'] ) : '',
		);
		set_transient( $cache, $out, 30 * DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * ZeroBounce: confirmed → valid; invalid, spam trap, abuse and do-not-mail → invalid; catch-all and
	 * unknown → risky.
	 *
	 * @param string $email Address.
	 * @param string $key   API key.
	 * @return array|\WP_Error
	 */
	public static function zerobounce( $email, $key ) {
		$response = wp_remote_get(
			add_query_arg(
				array(
					'api_key'    => rawurlencode( $key ),
					'email'      => rawurlencode( $email ),
					'ip_address' => '',
				),
				'https://api.zerobounce.net/v2/validate'
			),
			array( 'timeout' => 6 )
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'qcld_wpbot_checker', 'ZeroBounce did not answer.' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return self::map_zerobounce( is_array( $data ) && isset( $data['status'] ) ? (string) $data['status'] : '' );
	}

	/**
	 * ZeroBounce status → ours (pure).
	 *
	 * @param string $status ZeroBounce status.
	 * @return array{status:string,reason:string}
	 */
	public static function map_zerobounce( $status ) {
		$status = strtolower( (string) $status );
		if ( 'valid' === $status ) {
			return array(
				'status' => 'valid',
				'reason' => 'checker',
			);
		}
		if ( in_array( $status, array( 'invalid', 'spamtrap', 'abuse', 'do_not_mail' ), true ) ) {
			return array(
				'status' => 'invalid',
				'reason' => 'checker_' . str_replace( '_', '', $status ),
			);
		}
		if ( in_array( $status, array( 'catch-all', 'unknown' ), true ) ) {
			return array(
				'status' => 'risky',
				'reason' => 'catch_all' === str_replace( '-', '_', $status ) ? 'catch_all' : 'unknown',
			);
		}
		return array(
			'status' => '',
			'reason' => '',
		);
	}
}
