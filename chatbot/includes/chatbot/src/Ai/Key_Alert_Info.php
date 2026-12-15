<?php
/**
 * The chatbot's part of WPBot Core's key alert email (Notifications\Key_Alerts, filter
 * qcld_wpbot_core/key_alert): whether the failing key is the main or the backup provider, who
 * answers visitors meanwhile, and the link to AI / Settings → Providers (owner, 12 December 2026).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Key alert details for the chatbot.
 */
final class Key_Alert_Info {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_core/key_alert', array( __CLASS__, 'describe' ), 10, 4 );
	}

	/**
	 * Describe the chatbot's key.
	 *
	 * @param array  $info     role, name, url, lines.
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Cause, or '' when the key works again.
	 * @return array
	 */
	public static function describe( $info, $module, $provider, $cause ) {
		if ( 'chatbot' !== $module || ! is_array( $info ) ) {
			return $info;
		}
		$main         = Provider_Settings::answering_provider();
		$backup       = Routing::backup();
		$info['name'] = __( 'The chatbot', 'chatbot' );
		$info['url']  = admin_url( 'admin.php?page=wpbot_openAi&section=providers' );
		$info['role'] = $provider === $main ? 'primary' : ( $provider === $backup ? 'backup' : '' );
		if ( '' === (string) $cause ) {
			return $info;
		}
		$lines = isset( $info['lines'] ) ? (array) $info['lines'] : array();
		if ( 'primary' === $info['role'] ) {
			$lines[] = '' !== $backup
				/* translators: %s: AI provider name */
				? sprintf( __( 'Your backup provider, %s, answers visitors until this is fixed. If it fails too, visitors see your message for when the AI cannot answer.', 'chatbot' ), self::label( $backup ) )
				: __( 'No backup provider is set, so visitors see your message for when the AI cannot answer. Add a backup provider in AI / Settings → Providers so this cannot happen again.', 'chatbot' );
		} elseif ( 'backup' === $info['role'] ) {
			/* translators: %s: AI provider name */
			$lines[] = sprintf( __( 'The main provider, %s, still answers. The backup is used only when the main provider fails, so fix it before you need it.', 'chatbot' ), self::label( $main ) );
		}
		$info['lines'] = $lines;
		return $info;
	}

	/**
	 * A provider's name.
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	private static function label( $provider ) {
		$providers  = '\QuantumCloud\WPBotCore\AI\Providers';
		$definition = class_exists( $providers ) && method_exists( $providers, 'get' ) ? $providers::get( $provider ) : null;
		return $definition && ! empty( $definition['label'] ) ? (string) $definition['label'] : ucfirst( (string) $provider );
	}
}
