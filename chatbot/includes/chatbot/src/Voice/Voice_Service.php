<?php
/**
 * Speech calls with the house rules: the chosen provider, the daily voice limit, the AI spending
 * limits and meter (WPBot Core), and the phrase cache.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Settings\Ui_Texts;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Voice service.
 */
final class Voice_Service {

	/**
	 * Spend meter module and feature (the "Voice" group in AI spending).
	 */
	const MODULE  = 'chatbot';
	const FEATURE = 'voice';

	/**
	 * Transcribe one spoken question.
	 *
	 * @param string $path     Uploaded file.
	 * @param string $mime     MIME type.
	 * @param float  $seconds  Length the browser measured.
	 * @param string $language BCP 47 or ''.
	 * @return array{text:string,provider:string}|WP_Error
	 */
	public static function transcribe( $path, $mime, $seconds, $language ) {
		$provider = self::provider_for( 'stt' );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$max     = (int) Voice_Settings::value( 'max_dictation' );
		$seconds = (float) min( $max + 5, max( 1, (float) $seconds ) );
		if ( ! Voice_Limits::allows( (int) ceil( $seconds ) ) ) {
			return self::limit_error();
		}
		$result = self::metered(
			$provider,
			'stt',
			static function () use ( $provider, $path, $mime, $language ) {
				return $provider->transcribe( $path, $mime, $language );
			},
			static function ( $result ) use ( $seconds ) {
				if ( ! is_array( $result ) ) {
					return null;
				}
				$used = ! empty( $result['seconds'] ) ? (float) $result['seconds'] : $seconds;
				return array( 'audio_seconds' => (int) ceil( $used ) );
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Voice_Limits::add( ! empty( $result['seconds'] ) ? (float) $result['seconds'] : $seconds );
		return array(
			'text'     => (string) $result['text'],
			'provider' => $provider->id(),
		);
	}

	/**
	 * Transcribe a voice message (WPBot Pro's job after a message arrives): metered like every voice
	 * call, but not counted against the visitor's daily minutes, and with no dictation length cap.
	 *
	 * @param string $path     Stored file.
	 * @param string $mime     MIME type.
	 * @param int    $seconds  Length.
	 * @param string $language BCP 47 or ''.
	 * @return array{text:string,provider:string}|WP_Error
	 */
	public static function transcribe_message( $path, $mime, $seconds, $language = '' ) {
		$provider = self::provider_for( 'stt' );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$seconds = max( 1, (int) $seconds );
		$result  = self::metered(
			$provider,
			'stt',
			static function () use ( $provider, $path, $mime, $language ) {
				return $provider->transcribe( $path, $mime, $language );
			},
			static function ( $result ) use ( $seconds ) {
				if ( ! is_array( $result ) ) {
					return null;
				}
				return array( 'audio_seconds' => ! empty( $result['seconds'] ) ? (int) ceil( (float) $result['seconds'] ) : $seconds );
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'text'     => trim( (string) $result['text'] ),
			'provider' => $provider->id(),
		);
	}

	/**
	 * Speak a piece of text.
	 *
	 * @param string $text Text (HTML or markdown is cleaned here).
	 * @return array{audio:string,mime:string,cached:bool}|WP_Error
	 */
	public static function speak( $text ) {
		$text = Speech_Text::clean( $text );
		if ( '' === $text ) {
			return new WP_Error( 'qcld_wpbot_voice_empty', 'Nothing to say.', array( 'status' => 400 ) );
		}
		$text     = mb_substr( $text, 0, Speech_Text::MAX );
		$provider = self::provider_for( 'tts' );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$settings = Voice_Settings::get();
		$opts     = array(
			'voice' => Voice_Settings::voice_for( $provider->id() ),
			'speed' => (float) $settings['speed'],
			'tone'  => (string) $settings['tone'],
		);
		$key      = Tts_Cache::key( $provider->id(), $provider->model( 'tts' ), $opts, $text );
		if ( ! empty( $settings['cache'] ) ) {
			$hit = Tts_Cache::get( $key );
			if ( null !== $hit ) {
				// Stored audio costs nothing, so it does not count against the visitor's minutes.
				return $hit + array( 'cached' => true );
			}
		}
		$seconds = Voice_Limits::seconds_for_text( $text );
		if ( ! Voice_Limits::allows( $seconds ) ) {
			return self::limit_error();
		}
		$result = self::metered(
			$provider,
			'tts',
			static function () use ( $provider, $text, $opts ) {
				return $provider->speak( $text, $opts );
			},
			static function ( $result ) use ( $text ) {
				return is_array( $result ) ? array( 'characters' => mb_strlen( $text ) ) : null;
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Voice_Limits::add( $seconds );
		if ( ! empty( $settings['cache'] ) && Tts_Cache::seen( $key ) ) {
			Tts_Cache::put( $key, $result['audio'], $result['mime'] );
		}
		return array(
			'audio'  => (string) $result['audio'],
			'mime'   => (string) $result['mime'],
			'cached' => false,
		);
	}

	/**
	 * Speak a sample for the admin preview (metered; no visitor minutes, no cache).
	 *
	 * @param Speech_Provider $provider Provider.
	 * @param string          $text     Text.
	 * @param array           $opts     voice, speed, tone.
	 * @return array{audio:string,mime:string}|WP_Error
	 */
	public static function preview( Speech_Provider $provider, $text, array $opts ) {
		return self::metered(
			$provider,
			'tts',
			static function () use ( $provider, $text, $opts ) {
				return $provider->speak( $text, $opts );
			},
			static function ( $result ) use ( $text ) {
				return is_array( $result ) ? array( 'characters' => mb_strlen( $text ) ) : null;
			}
		);
	}

	/**
	 * The server provider for a kind of call, or an error telling the browser to use its own speech.
	 *
	 * @param string $kind stt or tts.
	 * @return Speech_Provider|WP_Error
	 */
	public static function provider_for( $kind ) {
		$id       = Voice_Settings::resolve( $kind );
		$provider = 'browser' === $id ? null : Voice_Settings::provider( $id );
		if ( null === $provider || ! $provider->ready() ) {
			return new WP_Error( 'qcld_wpbot_voice_browser', 'Use the browser speech.', array( 'status' => 409 ) );
		}
		return $provider;
	}

	/**
	 * Run a provider call through WPBot Core's spending limits and meter when it is there.
	 *
	 * @param Speech_Provider $provider Provider.
	 * @param string          $task     stt or tts.
	 * @param callable        $call     The call.
	 * @param callable        $usage    Usage from the result.
	 * @return mixed|WP_Error
	 */
	private static function metered( Speech_Provider $provider, $task, $call, $usage ) {
		if ( ! function_exists( 'qcld_wpbot_core_spend_wrap' ) ) {
			return call_user_func( $call );
		}
		$result = qcld_wpbot_core_spend_wrap(
			self::MODULE,
			self::FEATURE,
			$call,
			array(
				'provider' => $provider->id(),
				'model'    => $provider->model( $task ),
				'task'     => $task,
				'usage'    => $usage,
			)
		);
		if ( is_wp_error( $result ) && 'qcld_wpbot_core_budget_reached' === $result->get_error_code() ) {
			return new WP_Error( 'qcld_wpbot_voice_budget', Ui_Texts::get( 'voice_unavailable' ), array( 'status' => 429 ) );
		}
		return $result;
	}

	/**
	 * Daily limit reached.
	 *
	 * @return WP_Error
	 */
	private static function limit_error() {
		return new WP_Error( 'qcld_wpbot_voice_limit', Ui_Texts::get( 'voice_limit' ), array( 'status' => 429 ) );
	}
}
