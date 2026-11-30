<?php
/**
 * Instagram Login records, owned by WPBot Core and shared by modules (Social,
 * Channels): one record per Instagram professional account, so the owner signs
 * in once and one token serves every module. Modules point at a record
 * (attach/detach) and never copy the token.
 *
 * Shared-use rules (Social build-brief A3): Core and Social never subscribe the
 * account to webhooks (Channels does); detaching one module never revokes the
 * token while another module still uses the record.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Connections;

use QuantumCloud\WPBotCore\Crypto\Secret_Box;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Instagram Login records.
 */
final class Instagram_Logins {

	/**
	 * Option (autoload off). Tokens inside are encrypted with Secret_Box.
	 */
	const OPTION = 'qcld_wpbot_core_instagram_logins';

	/**
	 * Daily refresh event.
	 */
	const EVENT = 'qcld_wpbot_core_instagram_refresh';

	/**
	 * Setup value on every record (Channels keeps one messaging path per account
	 * when the same account is also connected through Facebook Login).
	 */
	const SETUP = 'instagram_login';

	/**
	 * Refresh tokens this close to expiry (Meta: at least 24 hours old, not expired).
	 */
	const REFRESH_WITHIN = 15 * DAY_IN_SECONDS;

	/**
	 * Hooks: the daily refresher.
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( self::EVENT, array( __CLASS__, 'refresh_due' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	/**
	 * Schedule the refresher while any record exists; stop it when none do.
	 *
	 * @return void
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::EVENT );
		if ( array() === self::load() ) {
			if ( $next ) {
				wp_clear_scheduled_hook( self::EVENT );
			}
			return;
		}
		if ( ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT );
		}
	}

	/**
	 * Create or update the record for a finished login. Reads /me for both ids.
	 *
	 * @param array  $tokens Long-lived tokens (access_token, expires_at, issued_at, permissions).
	 *                       Importers pass the permissions they vouch for in `permissions`.
	 * @param string $module Optional module that uses the record, attached in the same write
	 *                       (no moment where the record has no user).
	 * @return string|WP_Error Login id (the professional account id, user_id).
	 */
	public static function save_from_tokens( array $tokens, $module = '' ) {
		if ( empty( $tokens['access_token'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_no_token', __( 'Instagram did not return an access token.', 'chatbot' ) );
		}
		if ( ! Secret_Box::is_available() ) {
			return new WP_Error( 'qcld_wpbot_core_no_encryption', __( 'This server cannot encrypt tokens (PHP sodium is missing), so WPBot will not store them. Ask your host to enable the sodium extension.', 'chatbot' ), array( 'status' => 500 ) );
		}
		$me = Instagram_Login::me( (string) $tokens['access_token'] );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$id      = self::clean_id( $me['user_id'] );
		$all     = self::load();
		$current = isset( $all[ $id ] ) ? $all[ $id ] : array( 'users' => array() );
		$granted = isset( $tokens['permissions'] ) ? array_map( 'strval', (array) $tokens['permissions'] ) : array();
		$users   = isset( $current['users'] ) ? array_values( (array) $current['users'] ) : array();
		$module  = sanitize_key( (string) $module );
		if ( '' !== $module ) {
			$users = array_values( array_unique( array_merge( $users, array( $module ) ) ) );
		}

		$all[ $id ] = array(
			'login_id'            => $id,
			'user_id'             => $id,
			'app_scoped_id'       => self::clean_id( $me['id'] ),
			'username'            => $me['username'],
			'name'                => $me['name'],
			'account_type'        => $me['account_type'],
			'profile_picture_url' => $me['profile_picture_url'],
			'setup'               => self::SETUP,
			'token'               => Secret_Box::encrypt( (string) $tokens['access_token'] ),
			'expires_at'          => isset( $tokens['expires_at'] ) ? (int) $tokens['expires_at'] : 0,
			'issued_at'           => isset( $tokens['issued_at'] ) ? (int) $tokens['issued_at'] : time(),
			// No list from Meta (older answers): keep what the record had.
			'scopes'              => array() !== $granted ? array_values( array_unique( $granted ) ) : ( isset( $current['scopes'] ) ? (array) $current['scopes'] : array() ),
			'users'               => $users,
			'connected_at'        => isset( $current['connected_at'] ) ? (int) $current['connected_at'] : time(),
		);
		update_option( self::OPTION, $all, false );
		Connection_Status::set( Instagram_Login::APP, $id, 'ok' );
		self::schedule();
		return $id;
	}

	/**
	 * Import a long-lived Instagram Login token a module already holds (for example
	 * accounts carried over from an older add-on). Validated through /me; the expiry
	 * is unknown (expires_at 0), so the daily refresher renews it once it is a day old
	 * and learns the real expiry. Only instagram_business_* permissions are kept.
	 *
	 * @param string   $token  Long-lived token.
	 * @param string[] $scopes Permissions the caller vouches for.
	 * @param string   $module Module that uses the record (attached in the same write).
	 * @return string|WP_Error Login id.
	 */
	public static function import_token( $token, array $scopes, $module ) {
		$scopes = array_values(
			array_filter(
				array_map( 'strval', $scopes ),
				static function ( $scope ) {
					return 0 === strpos( $scope, 'instagram_business_' );
				}
			)
		);
		return self::save_from_tokens(
			array(
				'access_token' => (string) $token,
				'permissions'  => $scopes,
				'expires_at'   => 0,
			),
			$module
		);
	}

	/**
	 * A record without its token.
	 *
	 * @param string $login_id Login id.
	 * @return array|null
	 */
	public static function get( $login_id ) {
		$all = self::load();
		$id  = self::clean_id( $login_id );
		if ( ! isset( $all[ $id ] ) ) {
			return null;
		}
		$record = $all[ $id ];
		unset( $record['token'] );
		return $record;
	}

	/**
	 * Every record, without tokens.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::load() ) as $id ) {
			$out[ $id ] = self::get( $id );
		}
		return $out;
	}

	/**
	 * Find a record by either id: the professional account id (user_id, the one
	 * webhooks send in entry.id) or the app-scoped id.
	 *
	 * @param string $remote_id Id.
	 * @return array|null Record without its token.
	 */
	public static function find_by_remote_id( $remote_id ) {
		$remote_id = self::clean_id( $remote_id );
		if ( '' === $remote_id ) {
			return null;
		}
		foreach ( self::load() as $id => $record ) {
			if ( (string) $id === $remote_id || ( isset( $record['app_scoped_id'] ) && $record['app_scoped_id'] === $remote_id ) ) {
				return self::get( $id );
			}
		}
		return null;
	}

	/**
	 * Whether the record's token was granted a scope.
	 *
	 * @param string $login_id Login id.
	 * @param string $scope    Scope.
	 * @return bool
	 */
	public static function has_scope( $login_id, $scope ) {
		$record = self::get( $login_id );
		return $record && in_array( (string) $scope, (array) $record['scopes'], true );
	}

	/**
	 * The decrypted token, for server-side calls only (never sent to the browser,
	 * never logged). '' when there is no record or it cannot be decrypted.
	 *
	 * @param string $login_id Login id.
	 * @return string
	 */
	public static function token( $login_id ) {
		$all = self::load();
		$id  = self::clean_id( $login_id );
		if ( empty( $all[ $id ]['token'] ) ) {
			return '';
		}
		$plain = Secret_Box::decrypt( (string) $all[ $id ]['token'] );
		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * A module starts using a record.
	 *
	 * @param string $login_id Login id.
	 * @param string $module   Module id (for example "social", "channels").
	 * @return bool
	 */
	public static function attach( $login_id, $module ) {
		$all    = self::load();
		$id     = self::clean_id( $login_id );
		$module = sanitize_key( $module );
		if ( ! isset( $all[ $id ] ) || '' === $module ) {
			return false;
		}
		$all[ $id ]['users'] = array_values( array_unique( array_merge( (array) $all[ $id ]['users'], array( $module ) ) ) );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * A module stops using a record. The record (and its token) goes only when no
	 * module uses it any more; the token is never revoked on Meta's side.
	 *
	 * @param string $login_id Login id.
	 * @param string $module   Module id.
	 * @return bool Whether the record was removed.
	 */
	public static function detach( $login_id, $module ) {
		$all    = self::load();
		$id     = self::clean_id( $login_id );
		$module = sanitize_key( $module );
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		$all[ $id ]['users'] = array_values( array_diff( (array) $all[ $id ]['users'], array( $module ) ) );
		if ( array() !== $all[ $id ]['users'] ) {
			update_option( self::OPTION, $all, false );
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
		Connection_Status::forget( Instagram_Login::APP, $id );
		self::schedule();
		return true;
	}

	/**
	 * Scopes for asking a signed-in account again: what the token already has plus
	 * what switched-on modules want now (for example Channels adding
	 * instagram_business_manage_messages without a second account).
	 *
	 * @param string $login_id Login id ('' for a first login).
	 * @param string $module   Module that is signing in (passed to the permissions filter).
	 * @return string[]
	 */
	public static function scopes_for_login( $login_id = '', $module = '' ) {
		$record = '' !== (string) $login_id ? self::get( $login_id ) : null;
		$have   = $record ? (array) $record['scopes'] : array();
		// Scopes already granted stay (the app has them), so asking again never drops one.
		return array_values( array_unique( array_merge( Instagram_Login::permissions( $module ), array_map( 'strval', $have ) ) ) );
	}

	/**
	 * Consent URL to sign in (first time or again with more scopes).
	 *
	 * @param string $module     Module id; travels in the state as "owner".
	 * @param string $return_url Admin URL to come back to.
	 * @param string $capability Capability the callback checks.
	 * @param string $login_id   Existing record when asking again.
	 * @return string|WP_Error
	 */
	public static function auth_url( $module, $return_url, $capability, $login_id = '' ) {
		return ( new Own_App_Auth() )->auth_url( Instagram_Login::APP, self::scopes_for_login( $login_id, $module ), $return_url, $capability, $module );
	}

	/**
	 * Daily: refresh tokens older than 24 hours that expire within 15 days.
	 * A failure marks the connection and fires connection_status_changed, so
	 * every module using the record pauses.
	 *
	 * @param int $now Time (tests).
	 * @return array<string,string> Login id => result (refreshed, expired, error, skipped).
	 */
	public static function refresh_due( $now = 0 ) {
		$now = $now ? (int) $now : time();
		$out = array();
		foreach ( self::load() as $id => $record ) {
			$expires = isset( $record['expires_at'] ) ? (int) $record['expires_at'] : 0;
			$issued  = isset( $record['issued_at'] ) ? (int) $record['issued_at'] : 0;
			if ( $expires && $expires <= $now ) {
				Connection_Status::set( Instagram_Login::APP, (string) $id, 'expired', __( 'The Instagram connection has expired. Reconnect it.', 'chatbot' ) );
				$out[ $id ] = 'expired';
				continue;
			}
			if ( ( $expires && $expires - $now > self::REFRESH_WITHIN ) || $now - $issued < DAY_IN_SECONDS ) {
				$out[ $id ] = 'skipped';
				continue;
			}
			$result = Instagram_Login::refresh(
				array(
					'access_token' => self::token( (string) $id ),
					'expires_at'   => $expires,
					'issued_at'    => $issued,
					'user_id'      => (string) $id,
				),
				$now
			);
			if ( is_wp_error( $result ) ) {
				$data   = (array) $result->get_error_data();
				$status = isset( $data['status'] ) && in_array( (int) $data['status'], array( 400, 401, 403 ), true ) ? 'expired' : 'error';
				Connection_Status::set( Instagram_Login::APP, (string) $id, $status, $result->get_error_message() );
				$out[ $id ] = $status;
				continue;
			}
			$all = self::load();
			if ( isset( $all[ $id ] ) ) {
				$all[ $id ]['token']      = Secret_Box::encrypt( (string) $result['access_token'] );
				$all[ $id ]['expires_at'] = (int) $result['expires_at'];
				$all[ $id ]['issued_at']  = (int) $result['issued_at'];
				update_option( self::OPTION, $all, false );
			}
			Connection_Status::set( Instagram_Login::APP, (string) $id, 'ok' );
			$out[ $id ] = 'refreshed';
		}
		return $out;
	}

	/**
	 * Stored records.
	 *
	 * @return array<string,array>
	 */
	private static function load() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Numeric Instagram ids only.
	 *
	 * @param mixed $id Id.
	 * @return string
	 */
	private static function clean_id( $id ) {
		return (string) preg_replace( '/[^0-9]/', '', (string) $id );
	}
}
