<?php
/**
 * Customer channel adapters, registered on qcld_wpbot_chat/channels.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Channel registry.
 */
final class Registry {

	/**
	 * Adapters by id.
	 *
	 * @return Customer_Channel[]
	 */
	public static function all() {
		/**
		 * Customer messaging channels (WPBot Pro registers WhatsApp, Telegram, Messenger, Instagram).
		 *
		 * @param Customer_Channel[] $channels Adapters.
		 */
		$list = apply_filters( 'qcld_wpbot_chat/channels', array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $channel ) {
			if ( $channel instanceof Customer_Channel && '' !== sanitize_key( $channel->id() ) ) {
				$out[ sanitize_key( $channel->id() ) ] = $channel;
			}
		}
		return $out;
	}

	/**
	 * One adapter.
	 *
	 * @param string $id Id.
	 * @return Customer_Channel|null
	 */
	public static function get( $id ) {
		$all = self::all();
		$id  = sanitize_key( (string) $id );
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}
}
