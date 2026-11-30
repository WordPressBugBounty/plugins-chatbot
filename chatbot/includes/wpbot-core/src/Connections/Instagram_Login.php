<?php
/**
 * Instagram API with Instagram Login ("Business Login for Instagram"): its own
 * OAuth at www.instagram.com, tokens from api.instagram.com and graph.instagram.com,
 * and the instagram_business_* scopes. Separate from Facebook Login (Meta), which
 * keeps the Page-linked path (owner, 27 November 2026; Social plan IGL).
 *
 * Sources (checked 27 November 2026):
 * - https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/business-login
 * - https://developers.facebook.com/documentation/instagram-platform/reference/access_token
 * - https://developers.facebook.com/documentation/instagram-platform/reference/refresh_access_token
 * - https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/get-started
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Connections;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Instagram Login API helpers.
 */
final class Instagram_Login {

	/**
	 * App id in Social_Apps and Own_App_Auth.
	 */
	const APP = 'instagram';

	/**
	 * Graph host for Instagram Login.
	 */
	const HOST = 'https://graph.instagram.com';

	/**
	 * API version in Meta's Instagram Login docs (27 November 2026).
	 */
	const VERSION = 'v27.0';

	/**
	 * Authorization window.
	 */
	const AUTHORIZE = 'https://www.instagram.com/oauth/authorize';

	/**
	 * Code exchange (short-lived token).
	 */
	const TOKEN = 'https://api.instagram.com/oauth/access_token';

	/**
	 * Always asked for: profile, and needed to refresh the token.
	 */
	const BASE_SCOPE = 'instagram_business_basic';

	/**
	 * Scopes to ask for: instagram_business_basic plus what each switched-on module
	 * adds through qcld_wpbot_core/instagram_permissions. Asking for a scope the
	 * Meta app has not added fails on Meta's page with "Invalid Scopes", so modules
	 * add only what the owner turned on.
	 *
	 * @param string $module Module that is signing in ('' when unknown). Modules add their
	 *                       scopes only for their own sign-in, so one module's sign-in never
	 *                       asks for another module's permissions ("Invalid Scopes").
	 * @return string[]
	 */
	public static function permissions( $module = '' ) {
		/**
		 * Instagram Login scopes a module needs (for example Social:
		 * instagram_business_content_publish; Channels: instagram_business_manage_messages).
		 *
		 * @param string[] $scopes Scopes.
		 * @param string   $module Module that is signing in ('' when unknown). Add scopes only
		 *                         when it is yours.
		 */
		$list = (array) apply_filters( 'qcld_wpbot_core/instagram_permissions', array(), sanitize_key( (string) $module ) );
		$list = array_filter(
			array_map( 'strval', $list ),
			static function ( $scope ) {
				return (bool) preg_match( '/^instagram_business_[a-z_]{3,48}$/', $scope );
			}
		);
		return array_values( array_unique( array_merge( array( self::BASE_SCOPE ), $list ) ) );
	}

	/**
	 * The code exchange answers {"data":[{access_token, user_id, permissions}]} in
	 * Meta's docs and a flat object in older answers; both become one flat array.
	 *
	 * @param array $data Decoded body.
	 * @return array
	 */
	public static function unwrap( array $data ) {
		if ( isset( $data['data'][0] ) && is_array( $data['data'][0] ) ) {
			$data = array_merge( $data['data'][0], array_diff_key( $data, array( 'data' => 1 ) ) );
		}
		if ( isset( $data['user_id'] ) ) {
			$data['user_id'] = (string) $data['user_id'];
		}
		if ( isset( $data['permissions'] ) && is_string( $data['permissions'] ) ) {
			$data['permissions'] = array_values( array_filter( array_map( 'trim', explode( ',', $data['permissions'] ) ) ) );
		}
		return $data;
	}

	/**
	 * Swap a short-lived token (1 hour) for a long-lived one (60 days).
	 *
	 * Meta documents this endpoint only with the token and the app secret as query
	 * parameters (GET graph.instagram.com/access_token), so they are sent that way.
	 * The URL is never logged; Social_Http::scrub() removes both from any error text.
	 *
	 * @param array $tokens Short-lived tokens (access_token, user_id, permissions).
	 * @return array|WP_Error Long-lived tokens with expires_at, issued_at, user_id and permissions kept.
	 */
	public static function extend( array $tokens ) {
		$tokens = self::unwrap( $tokens );
		if ( empty( $tokens['access_token'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_no_token', __( 'Instagram did not return an access token.', 'chatbot' ) );
		}
		$query = http_build_query(
			array(
				'grant_type'    => 'ig_exchange_token',
				'client_secret' => Social_Apps::client_secret( self::APP ),
				'access_token'  => (string) $tokens['access_token'],
			),
			'',
			'&'
		);
		$data  = Social_Http::send( 'GET', self::HOST . '/access_token?' . $query );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['access_token'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_no_token', __( 'Instagram did not return a long-lived access token.', 'chatbot' ) );
		}
		$data['user_id']     = isset( $tokens['user_id'] ) ? (string) $tokens['user_id'] : '';
		$data['permissions'] = isset( $tokens['permissions'] ) ? (array) $tokens['permissions'] : array();
		$data['issued_at']   = time();
		return Own_App_Auth::normalise( $data );
	}

	/**
	 * Refresh a long-lived token for another 60 days. Meta refreshes only tokens
	 * that are at least 24 hours old and not expired, and only with
	 * instagram_business_basic granted. Token as a query parameter, as documented
	 * (GET graph.instagram.com/refresh_access_token); never logged.
	 *
	 * @param array $tokens Long-lived tokens.
	 * @param int   $now    Time (tests).
	 * @return array|WP_Error
	 */
	public static function refresh( array $tokens, $now = 0 ) {
		$now = $now ? (int) $now : time();
		if ( empty( $tokens['access_token'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_no_token', __( 'Instagram is not connected.', 'chatbot' ) );
		}
		if ( ! empty( $tokens['expires_at'] ) && (int) $tokens['expires_at'] <= $now ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_expired', __( 'The Instagram connection has expired. Reconnect it.', 'chatbot' ), array( 'status' => 401 ) );
		}
		if ( ! empty( $tokens['issued_at'] ) && $now - (int) $tokens['issued_at'] < DAY_IN_SECONDS ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_too_new', __( 'Instagram refreshes a connection only after 24 hours.', 'chatbot' ) );
		}
		$query = http_build_query(
			array(
				'grant_type'   => 'ig_refresh_token',
				'access_token' => (string) $tokens['access_token'],
			),
			'',
			'&'
		);
		$data  = Social_Http::send( 'GET', self::HOST . '/refresh_access_token?' . $query );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['access_token'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_no_token', __( 'Instagram did not return a refreshed token.', 'chatbot' ) );
		}
		$data['user_id']     = isset( $tokens['user_id'] ) ? (string) $tokens['user_id'] : '';
		$data['permissions'] = isset( $tokens['permissions'] ) ? (array) $tokens['permissions'] : array();
		$data['issued_at']   = $now;
		$data                = Own_App_Auth::normalise( $data );
		if ( ! empty( $data['expires_at'] ) ) {
			$data['expires_at'] = $now + ( (int) $data['expires_at'] - time() );
		}
		return $data;
	}

	/**
	 * Call graph.instagram.com with the token in the Authorization header.
	 *
	 * Unlike Social_Http::send() this keeps everything a module needs for its own
	 * queue and rate limiting: HTTP status, Meta's error code, subcode, type and
	 * message (scrubbed), the response headers and the decoded body.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after the version, starting with "/" (for example "/me").
	 * @param string $token  Access token.
	 * @param array  $fields Query (GET) or form fields (POST).
	 * @return array{ok:bool, status:int, code:int, subcode:int, type:string, message:string, headers:array, body:array}
	 */
	public static function request( $method, $path, $token, array $fields = array() ) {
		$method = 'POST' === strtoupper( (string) $method ) ? 'POST' : 'GET';
		$url    = self::HOST . '/' . self::VERSION . '/' . ltrim( (string) $path, '/' );
		$args   = array(
			'timeout' => Social_Http::TIMEOUT,
			'headers' => array(
				'Authorization' => 'Bearer ' . (string) $token,
				'Accept'        => 'application/json',
			),
		);
		if ( 'POST' === $method ) {
			$args['body'] = $fields;
			$response     = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( array() === $fields ? $url : $url . '?' . http_build_query( $fields, '', '&' ), $args );
		}
		$out = array(
			'ok'      => false,
			'status'  => 0,
			'code'    => 0,
			'subcode' => 0,
			'type'    => '',
			'message' => '',
			'headers' => array(),
			'body'    => array(),
		);
		if ( is_wp_error( $response ) ) {
			$out['message'] = Social_Http::scrub( $response->get_error_message() );
			return $out;
		}
		$out['status']  = (int) wp_remote_retrieve_response_code( $response );
		$headers        = wp_remote_retrieve_headers( $response );
		$out['headers'] = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? (array) $headers->getAll() : ( is_array( $headers ) ? $headers : array() );
		$body           = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$out['body']    = is_array( $body ) ? $body : array();
		$error          = isset( $out['body']['error'] ) && is_array( $out['body']['error'] ) ? $out['body']['error'] : array();
		if ( isset( $out['body']['error_message'] ) ) {
			// The api.instagram.com error shape: {error_type, code, error_message}.
			$error = array(
				'message' => $out['body']['error_message'],
				'type'    => isset( $out['body']['error_type'] ) ? $out['body']['error_type'] : '',
				'code'    => isset( $out['body']['code'] ) ? $out['body']['code'] : 0,
			);
		}
		$out['code']    = isset( $error['code'] ) ? (int) $error['code'] : 0;
		$out['subcode'] = isset( $error['error_subcode'] ) ? (int) $error['error_subcode'] : 0;
		$out['type']    = isset( $error['type'] ) ? sanitize_text_field( (string) $error['type'] ) : '';
		$out['message'] = isset( $error['message'] ) ? Social_Http::scrub( (string) $error['message'] ) : '';
		$out['ok']      = $out['status'] >= 200 && $out['status'] < 300 && array() === $error;
		return $out;
	}

	/**
	 * The signed-in professional account: both ids and the profile.
	 *
	 * @param string $token Access token.
	 * @return array|WP_Error user_id (professional account id; webhooks use it), id (app-scoped), username, name, account_type, profile_picture_url.
	 */
	public static function me( $token ) {
		$result = self::request( 'GET', '/me', $token, array( 'fields' => 'id,user_id,username,name,account_type,profile_picture_url' ) );
		if ( ! $result['ok'] ) {
			return new WP_Error(
				'qcld_wpbot_core_instagram_me',
				'' !== $result['message'] ? $result['message'] : __( 'Instagram did not say who signed in. Try again.', 'chatbot' ),
				array(
					'status' => $result['status'],
					'code'   => $result['code'],
				)
			);
		}
		$me = self::unwrap( $result['body'] );
		if ( empty( $me['user_id'] ) && empty( $me['id'] ) ) {
			return new WP_Error( 'qcld_wpbot_core_instagram_me', __( 'Instagram did not say who signed in. Try again.', 'chatbot' ) );
		}
		return array(
			'user_id'             => (string) ( isset( $me['user_id'] ) ? $me['user_id'] : $me['id'] ),
			'id'                  => isset( $me['id'] ) ? (string) $me['id'] : '',
			'username'            => isset( $me['username'] ) ? sanitize_text_field( (string) $me['username'] ) : '',
			'name'                => isset( $me['name'] ) ? sanitize_text_field( (string) $me['name'] ) : '',
			'account_type'        => isset( $me['account_type'] ) ? sanitize_text_field( (string) $me['account_type'] ) : '',
			'profile_picture_url' => isset( $me['profile_picture_url'] ) ? esc_url_raw( (string) $me['profile_picture_url'] ) : '',
		);
	}

	/**
	 * Plain-language help for a failed Instagram Login, or '' when none applies.
	 * Meta shows "Invalid Scopes" on its own page and never returns to the site,
	 * so this covers the errors that do come back (wrong app id or secret,
	 * redirect URI not listed, a personal account).
	 *
	 * @param string $message Meta's message.
	 * @return string
	 */
	public static function hint( $message ) {
		$message = strtolower( (string) $message );
		if ( false !== strpos( $message, 'invalid scope' ) ) {
			return __( 'Your Meta app does not have these Instagram permissions. If its Instagram use case says "API setup with Facebook Login", connect with Facebook Login instead; otherwise add the permissions to the app.', 'chatbot' );
		}
		if ( false !== strpos( $message, 'redirect' ) ) {
			return __( 'Add the redirect URL shown on this screen to your Meta app: Instagram > API setup with Instagram login > Business login settings > OAuth redirect URIs.', 'chatbot' );
		}
		if ( false !== strpos( $message, 'client' ) || false !== strpos( $message, 'app' ) ) {
			return __( 'Check that you saved the Instagram app ID and secret from Instagram > API setup with Instagram login, not the Meta app ID at the top of the dashboard.', 'chatbot' );
		}
		return '';
	}
}
