<?php
/**
 * A messaging channel that customers talk to the bot on (WhatsApp, Telegram, Messenger, Instagram).
 *
 * Not to be confused with Live\Channel, where agents answer live chats (Slack, Telegram, Teams).
 * Adapters register on the filter qcld_wpbot_chat/channels (Registry). WPBot Pro's channels
 * engine receives the webhook, queues the work and sends through its outbox; an adapter only knows
 * its platform: how to check a call, read it, draw a reply and send it.
 *
 * Accounts are arrays: { id, channel, remote_id, name, secret, token, settings }. Secrets are given
 * decrypted for the call and never stored by the adapter.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Customer channel adapter.
 */
interface Customer_Channel {

	/**
	 * Id: telegram, whatsapp, messenger, instagram, sms.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Name shown to the owner.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * What the channel can show and its limits.
	 *
	 * @return array { buttons: int (most choices per message), button_label: int (characters),
	 *               links: bool, cards: bool, media: bool, typing: bool, streaming: bool,
	 *               text_max: int (characters per message), window_hours: int (0 = none),
	 *               per_chat_per_second: float, per_second: int }
	 */
	public function capabilities();

	/**
	 * Check that a webhook call comes from the platform.
	 *
	 * @param array  $headers Lower-case header name => value.
	 * @param string $body    Raw body.
	 * @param array  $account Account.
	 * @return true|\WP_Error 401 or 403 when it doesn't.
	 */
	public function verify( array $headers, $body, array $account );

	/**
	 * Items of a webhook call, each as a channel event (docs/chatbot-features/channel-event.md
	 * fields) plus: value (button data), is_group, mentioned (bool), callback_id, locale.
	 *
	 * @param array $payload Decoded body.
	 * @param array $account Account.
	 * @return array[]
	 */
	public function read( array $payload, array $account );

	/**
	 * Draw reply parts (Parts) as the platform's messages.
	 *
	 * @param array[] $parts   Parts.
	 * @param array   $target  { thread_id, reply_to (remote message id), is_group }.
	 * @param array   $account Account.
	 * @return array[] Outbound messages: { method, body } in sending order.
	 */
	public function render( array $parts, array $target, array $account );

	/**
	 * Send one outbound message.
	 *
	 * @param array $message { method, body }.
	 * @param array $account Account.
	 * @return array { ok: bool, remote_id: string, error: string, retry: bool (a definite failure that
	 *               may work later), unclear: bool (the platform may have received it: never resent),
	 *               retry_after: int seconds }
	 */
	public function send( array $message, array $account );

	/**
	 * Connection health for the Overview.
	 *
	 * @param array $account Account.
	 * @return array { state: ok|warning|error, checks: [ { id, ok, text } ] }
	 */
	public function health( array $account );
}
