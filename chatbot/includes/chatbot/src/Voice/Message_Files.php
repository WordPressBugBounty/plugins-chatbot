<?php
/**
 * Private storage of voice messages: uploads/wpbot-voice/messages/{32 random hex}.mp3.
 *
 * The folder has deny rules (Apache .htaccess, IIS web.config) and an empty index.php. On nginx the
 * rules do not apply, so the names are random (128 bits) and never shown to visitors; the audio is
 * only played through the admin-only REST route (Message_Routes::audio).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Voice message files.
 */
final class Message_Files {

	/**
	 * Sub-folder of the voice folder.
	 */
	const SUB = 'messages';

	/**
	 * File extensions by type (imported recordings from the old add-on are WAV).
	 */
	const EXT = array(
		'audio/mpeg' => 'mp3',
		'audio/wav'  => 'wav',
	);

	/**
	 * The folder ('' when uploads are not available).
	 *
	 * @return string
	 */
	public static function dir() {
		$base = Tts_Cache::dir();
		return '' !== $base ? $base . '/' . self::SUB : '';
	}

	/**
	 * A new random file name for a type.
	 *
	 * @param string $mime audio/mpeg or audio/wav.
	 * @return string
	 */
	public static function new_name( $mime = 'audio/mpeg' ) {
		$ext = isset( self::EXT[ $mime ] ) ? self::EXT[ $mime ] : 'mp3';
		return bin2hex( random_bytes( 16 ) ) . '.' . $ext;
	}

	/**
	 * Whether a stored name is one of ours (no paths, no other files).
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function valid_name( $name ) {
		return (bool) preg_match( '/^[a-f0-9]{32}\.(mp3|wav)$/', (string) $name );
	}

	/**
	 * Full path of a stored file ('' when the name is not ours).
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public static function path( $name ) {
		$dir = self::dir();
		return '' !== $dir && self::valid_name( $name ) ? $dir . '/' . $name : '';
	}

	/**
	 * Store an uploaded or local file under a new random name.
	 *
	 * @param string $source Path of the upload (or of an old recording when importing).
	 * @param string $mime   audio/mpeg or audio/wav.
	 * @param bool   $move   Move instead of copy (imports).
	 * @return string The stored name, or '' on failure.
	 */
	public static function store( $source, $mime = 'audio/mpeg', $move = false ) {
		if ( ! self::ensure_dir() || ! is_readable( (string) $source ) ) {
			return '';
		}
		$name = self::new_name( $mime );
		$path = self::path( $name );
		if ( '' === $path ) {
			return '';
		}
		$ok = $move ? @rename( (string) $source, $path ) : copy( (string) $source, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Moves an imported recording into the private folder; checked below.
		if ( ! $ok && $move ) {
			$ok = copy( (string) $source, $path );
			if ( $ok ) {
				wp_delete_file( (string) $source );
			}
		}
		return $ok ? $name : '';
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function delete( $name ) {
		$path = self::path( $name );
		if ( '' === $path || ! is_file( $path ) ) {
			return false;
		}
		wp_delete_file( $path );
		return ! file_exists( $path );
	}

	/**
	 * Create the folder with its deny rules and an empty index.php.
	 *
	 * @return bool
	 */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( '' === $dir ) {
			return false;
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "# WPBot voice messages: private.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $body ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				file_put_contents( $dir . '/' . $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Folder guard.
			}
		}
		return true;
	}

	/**
	 * Delete every file and the folder (uninstall).
	 *
	 * @return void
	 */
	public static function delete_all() {
		$dir = self::dir();
		if ( '' === $dir || ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) && ! is_link( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty folder.
	}
}
