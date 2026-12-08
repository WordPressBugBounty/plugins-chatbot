<?php
/**
 * Voice messages (owner, 4 December 2026): a visitor records a message in the chat window; it reaches
 * the owner with a transcript, next to the chat that led to it.
 *
 * The core module keeps the messages (table, private files, routes, transcription, retention and the
 * privacy tools). They are off until WPBot Pro makes them available (Master) through
 * qcld_wpbot_chat/voice_messages_available; Pro adds the Inbox, the summary and the email with the
 * MP3. Events for Pro:
 * - qcld_wpbot_chat/voice_message_received ( $id, $message ): stored.
 * - qcld_wpbot_chat/voice_message_ready ( $id, $message ): transcribed, or 2 minutes passed without a
 *   transcript (fires once per message).
 * - qcld_wpbot_chat/voice_message_deleted ( $id, $message ) and voice_message_audio_deleted.
 *
 * Plan: https://github.com/qcld/botmaster/blob/dev2/docs/voice/voice-messages-plan.md
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Rest\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Voice messages.
 */
final class Messages {

	/**
	 * Scheduled events.
	 */
	const CRON_PROCESS   = 'qcld_wpbot_chat_voice_message_process';
	const CRON_READY     = 'qcld_wpbot_chat_voice_message_ready';
	const CRON_RETENTION = 'qcld_wpbot_chat_voice_messages_retention';

	/**
	 * Seconds after which a message counts as ready without a transcript.
	 */
	const READY_AFTER = 120;

	/**
	 * Messages whose audio is deleted per retention run.
	 */
	const BATCH = 200;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( Message_Routes::class, 'register' ) );
		add_action( self::CRON_PROCESS, array( __CLASS__, 'process' ) );
		add_action( self::CRON_READY, array( __CLASS__, 'ready' ) );
		add_action( self::CRON_RETENTION, array( __CLASS__, 'retention' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * Whether voice messages can be used on this site (WPBot Pro, Master).
	 *
	 * @return bool
	 */
	public static function available() {
		/**
		 * Whether voice messages are available (WPBot Pro answers true for the Master edition).
		 *
		 * @param bool $available Default false.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/voice_messages_available', false );
	}

	/**
	 * Whether visitors can leave voice messages now (available and switched on).
	 *
	 * @return bool
	 */
	public static function on() {
		return self::available() && ! empty( Message_Settings::value( 'enabled' ) );
	}

	/**
	 * Who may listen to and manage voice messages.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Capability that may listen to voice messages.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/voice_messages_capability', 'manage_options' );
	}

	/**
	 * Store a new message from a checked upload.
	 *
	 * @param string $tmp  Uploaded file.
	 * @param array  $data name, email, session_id, visitor_key, page_url, seconds, meta, source.
	 * @return int Row id (0 on failure).
	 */
	public static function receive( $tmp, array $data ) {
		Message_Store::maybe_install();
		$name = Message_Files::store( $tmp, 'audio/mpeg' );
		if ( '' === $name ) {
			return 0;
		}
		$id = Message_Store::insert(
			array_merge(
				$data,
				array(
					'file'  => $name,
					'mime'  => 'audio/mpeg',
					'bytes' => (int) filesize( Message_Files::path( $name ) ),
				)
			)
		);
		if ( ! $id ) {
			Message_Files::delete( $name );
			return 0;
		}
		/**
		 * A voice message was stored.
		 *
		 * @param int   $id      Row id.
		 * @param array $message The message.
		 */
		do_action( 'qcld_wpbot_chat/voice_message_received', $id, Message_Store::get( $id ) );
		self::queue( $id );
		return $id;
	}

	/**
	 * Transcribe the message once the visitor has their answer, with a scheduled fallback.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function queue( $id ) {
		wp_schedule_single_event( time() + self::READY_AFTER, self::CRON_READY, array( (int) $id ) );
		if ( function_exists( 'fastcgi_finish_request' ) && ! defined( 'QCLD_WPBOT_CHAT_TESTS' ) ) {
			// After the response is sent (PHP-FPM): the visitor does not wait for the transcript.
			add_action(
				'shutdown',
				static function () use ( $id ) {
					fastcgi_finish_request();
					Messages::process( $id );
				},
				100
			);
			return;
		}
		wp_schedule_single_event( time(), self::CRON_PROCESS, array( (int) $id ) );
	}

	/**
	 * Transcribe a message (when switched on and a provider can listen), then mark it ready.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function process( $id ) {
		$message = Message_Store::get( (int) $id );
		if ( ! $message || '' !== $message['ready_at'] ) {
			return;
		}
		if ( '' === $message['transcript'] && ! empty( Message_Settings::value( 'transcribe' ) ) && '' !== $message['file'] ) {
			$result = Voice_Service::transcribe_message( Message_Files::path( $message['file'] ), $message['mime'], $message['seconds'], (string) Voice_Settings::value( 'language' ) );
			if ( is_wp_error( $result ) ) {
				if ( 'qcld_wpbot_voice_browser' !== $result->get_error_code() && function_exists( 'qcld_wpbot_core_log_error' ) ) {
					qcld_wpbot_core_log_error(
						'ai',
						'Voice message transcript: ' . $result->get_error_message(),
						array(
							'module' => 'chatbot',
							'code'   => $result->get_error_code(),
						)
					);
				}
			} elseif ( '' !== $result['text'] ) {
				$meta                        = $message['meta'];
				$meta['transcript_provider'] = $result['provider'];
				Message_Store::update(
					(int) $id,
					array(
						'transcript' => $result['text'],
						'meta'       => $meta,
					)
				);
			}//end if
		}//end if
		self::ready( $id );
	}

	/**
	 * Mark a message ready (once) and tell WPBot Pro.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function ready( $id ) {
		$message = Message_Store::get( (int) $id );
		if ( ! $message || '' !== $message['ready_at'] ) {
			return;
		}
		Message_Store::update( (int) $id, array( 'ready_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		wp_clear_scheduled_hook( self::CRON_READY, array( (int) $id ) );
		/**
		 * A voice message is ready: transcribed, or 2 minutes passed without a transcript. WPBot Pro
		 * adds the summary, the Inbox item and the email.
		 *
		 * @param int   $id      Row id.
		 * @param array $message The message.
		 */
		do_action( 'qcld_wpbot_chat/voice_message_ready', (int) $id, Message_Store::get( (int) $id ) );
	}

	/**
	 * Daily retention event, once voice messages are in use.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( (int) get_option( Message_Store::DB_OPTION, 0 ) > 0 && ! wp_next_scheduled( self::CRON_RETENTION ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_RETENTION );
		}
	}

	/**
	 * Delete audio older than the retention period; the transcript and details stay (answer 5).
	 *
	 * @return int Messages whose audio was deleted.
	 */
	public static function retention() {
		$days = (int) Message_Settings::value( 'retention_days' );
		if ( $days <= 0 || (int) get_option( Message_Store::DB_OPTION, 0 ) <= 0 ) {
			return 0;
		}
		$done = 0;
		foreach ( Message_Store::audio_older_than( $days, self::BATCH ) as $message ) {
			Message_Store::drop_audio( $message );
			/**
			 * A voice message's audio was deleted by retention.
			 *
			 * @param int $id Row id.
			 */
			do_action( 'qcld_wpbot_chat/voice_message_audio_deleted', (int) $message['id'] );
			++$done;
		}
		return $done;
	}

	/**
	 * The admin-only address of a message's audio.
	 *
	 * @param array $message  Message.
	 * @param bool  $download As a download (attachment) instead of for the player.
	 * @return string '' when the audio was deleted.
	 */
	public static function audio_url( array $message, $download = false ) {
		if ( '' === (string) $message['file'] ) {
			return '';
		}
		$args = array( '_wpnonce' => wp_create_nonce( 'wp_rest' ) );
		if ( $download ) {
			$args['download'] = 1;
		}
		return add_query_arg( $args, rest_url( Routes::NS . '/voice/message/' . $message['uid'] . '/audio' ) );
	}

	/**
	 * A download name for a message: voice-message-2026-12-04-1015.mp3.
	 *
	 * @param array $message Message.
	 * @return string
	 */
	public static function download_name( array $message ) {
		$time = strtotime( (string) $message['created_at'] . ' UTC' );
		$ext  = isset( Message_Files::EXT[ $message['mime'] ] ) ? Message_Files::EXT[ $message['mime'] ] : 'mp3';
		return 'voice-message-' . wp_date( 'Y-m-d-Hi', $time ? $time : time() ) . '.' . $ext;
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters['qcld-wpbot-voice-messages'] = array(
			'exporter_friendly_name' => __( 'WPBot voice messages', 'chatbot' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers['qcld-wpbot-voice-messages'] = array(
			'eraser_friendly_name' => __( 'WPBot voice messages', 'chatbot' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export a person's voice messages (details, transcript, summary; the audio stays on the site).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$out = array(
			'data' => array(),
			'done' => true,
		);
		if ( (int) get_option( Message_Store::DB_OPTION, 0 ) <= 0 || '' === sanitize_email( (string) $email ) ) {
			return $out;
		}
		$found = Message_Store::query(
			array(
				'email'    => sanitize_email( (string) $email ),
				'per_page' => 50,
				'page'     => (int) $page,
			)
		);
		foreach ( $found['items'] as $message ) {
			$out['data'][] = array(
				'group_id'    => 'qcld-wpbot-voice-messages',
				'group_label' => __( 'Voice messages', 'chatbot' ),
				'item_id'     => 'voice-message-' . $message['id'],
				'data'        => array(
					array(
						'name'  => __( 'Sent', 'chatbot' ),
						'value' => $message['created_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Name', 'chatbot' ),
						'value' => $message['name'],
					),
					array(
						'name'  => __( 'Page', 'chatbot' ),
						'value' => $message['page_url'],
					),
					array(
						'name'  => __( 'Length (seconds)', 'chatbot' ),
						'value' => (string) $message['seconds'],
					),
					array(
						'name'  => __( 'Transcript', 'chatbot' ),
						'value' => $message['transcript'],
					),
					array(
						'name'  => __( 'Summary', 'chatbot' ),
						'value' => $message['summary'],
					),
				),
			);
		}//end foreach
		$out['done'] = count( $found['items'] ) < 50;
		return $out;
	}

	/**
	 * Erase a person's voice messages (rows and audio).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$out = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( (int) get_option( Message_Store::DB_OPTION, 0 ) <= 0 || '' === sanitize_email( (string) $email ) ) {
			return $out;
		}
		$found = Message_Store::query(
			array(
				'email'    => sanitize_email( (string) $email ),
				'per_page' => 100,
			)
		);
		foreach ( $found['items'] as $message ) {
			if ( Message_Store::delete( $message['id'] ) ) {
				$out['items_removed'] = true;
			}
		}
		$out['done'] = $found['total'] <= 100;
		return $out;
	}
}
