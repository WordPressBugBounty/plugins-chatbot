<?php
/**
 * Audio for text that is spoken again and again (the greeting, start menu answers, saved answers).
 *
 * Only text heard twice is stored, so one-off replies (which can hold a visitor's own details) never
 * touch the disk. Files live in uploads/wpbot-voice/ under a hash of provider, model, voice, speed,
 * tone and text; the folder is capped and cleaned daily.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Speech cache.
 */
final class Tts_Cache {

	const DIR = 'wpbot-voice';

	/**
	 * Most bytes kept (50 MB).
	 */
	const CAP = 52428800;

	/**
	 * Daily clean-up hook.
	 */
	const CRON = 'qcld_wpbot_chat_voice_cache_clean';

	/**
	 * Cache key for a request.
	 *
	 * @param string $provider Provider id.
	 * @param string $model    Model.
	 * @param array  $opts     voice, speed, tone.
	 * @param string $text     Text.
	 * @return string
	 */
	public static function key( $provider, $model, array $opts, $text ) {
		$voice = isset( $opts['voice'] ) ? (string) $opts['voice'] : '';
		$speed = isset( $opts['speed'] ) ? (string) $opts['speed'] : '1';
		$tone  = isset( $opts['tone'] ) ? (string) $opts['tone'] : '';
		return sha1( implode( "\n", array( $provider, $model, $voice, $speed, $tone, (string) $text ) ) );
	}

	/**
	 * Stored audio for a key.
	 *
	 * @param string $key Key.
	 * @return array{audio:string,mime:string}|null
	 */
	public static function get( $key ) {
		foreach ( array(
			'mp3' => 'audio/mpeg',
			'wav' => 'audio/wav',
		) as $ext => $mime ) {
			$file = self::path( $key, $ext );
			if ( '' !== $file && is_readable( $file ) ) {
				$audio = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local cache file.
				if ( is_string( $audio ) && '' !== $audio ) {
					return array(
						'audio' => $audio,
						'mime'  => $mime,
					);
				}
			}
		}
		return null;
	}

	/**
	 * Note that a text was asked for; true when it was asked for before (store it now).
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function seen( $key ) {
		$transient = 'qcld_voice_seen_' . substr( $key, 0, 32 );
		$before    = (bool) get_transient( $transient );
		set_transient( $transient, 1, 7 * DAY_IN_SECONDS );
		return $before;
	}

	/**
	 * Store audio.
	 *
	 * @param string $key   Key.
	 * @param string $audio Bytes.
	 * @param string $mime  MIME type.
	 * @return bool
	 */
	public static function put( $key, $audio, $mime ) {
		$file = self::path( $key, 'audio/wav' === $mime ? 'wav' : 'mp3' );
		if ( '' === $file || ! self::ensure_dir() ) {
			return false;
		}
		return false !== file_put_contents( $file, (string) $audio ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache file in uploads.
	}

	/**
	 * Delete the oldest files until the folder is under the cap; with $all, delete every file.
	 *
	 * @param bool $all Empty the folder.
	 * @return int Files deleted.
	 */
	public static function clean( $all = false ) {
		$dir = self::dir();
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return 0;
		}
		$files = array();
		$total = 0;
		foreach ( (array) glob( $dir . '/*.{mp3,wav}', GLOB_BRACE ) as $file ) {
			$size           = (int) filesize( $file );
			$files[ $file ] = (int) filemtime( $file );
			$total         += $size;
		}
		asort( $files );
		$deleted = 0;
		foreach ( array_keys( $files ) as $file ) {
			if ( ! $all && $total <= self::CAP ) {
				break;
			}
			$total -= (int) filesize( $file );
			wp_delete_file( $file );
			++$deleted;
		}
		return $deleted;
	}

	/**
	 * The cache folder ('' when uploads are not available).
	 *
	 * @return string
	 */
	public static function dir() {
		$uploads = wp_upload_dir( null, false );
		return is_array( $uploads ) && ! empty( $uploads['basedir'] ) ? untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::DIR : '';
	}

	/**
	 * File for a key.
	 *
	 * @param string $key Key.
	 * @param string $ext mp3 or wav.
	 * @return string
	 */
	private static function path( $key, $ext ) {
		$dir = self::dir();
		return '' !== $dir && preg_match( '/^[a-f0-9]{40}$/', (string) $key ) ? $dir . '/' . $key . '.' . $ext : '';
	}

	/**
	 * Create the folder with an empty index.php.
	 *
	 * @return bool
	 */
	private static function ensure_dir() {
		$dir = self::dir();
		if ( '' === $dir ) {
			return false;
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Folder guard.
		}
		return true;
	}
}
