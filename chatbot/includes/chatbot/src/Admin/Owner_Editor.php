<?php
/**
 * The visual editor for texts the owner writes for visitors (support ticket 6515, 4 December 2026):
 * WordPress's own editor with a small toolbar (bold, italic, link, lists), no media. What the
 * owner sees is what the chat shows; it saves safe HTML (Text\Owner_Text).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

use QuantumCloud\Chatbot\Text\Owner_Text;

defined( 'ABSPATH' ) || exit;

/**
 * Visual editor field.
 */
final class Owner_Editor {

	/**
	 * The editor's settings for wp_editor() (also used by wp.editor.initialize() in scripts).
	 *
	 * @param string $name Field name.
	 * @param int    $rows Rows.
	 * @return array
	 */
	public static function settings( $name = '', $rows = 8 ) {
		$settings = array(
			'wpautop'       => false,
			'media_buttons' => false,
			'teeny'         => false,
			'textarea_rows' => max( 3, (int) $rows ),
			'tinymce'       => array(
				'toolbar1'      => 'bold,italic,link,unlink,bullist,numlist,undo,redo',
				'toolbar2'      => '',
				'block_formats' => 'Paragraph=p',
				'paste_as_text' => false,
			),
			'quicktags'     => array( 'buttons' => 'strong,em,link,ul,ol,li' ),
		);
		if ( '' !== $name ) {
			$settings['textarea_name'] = $name;
		}
		return $settings;
	}

	/**
	 * The editor's HTML. Saved Markdown (from before the editor) opens converted.
	 *
	 * @param array $args id (letters, digits and underscores), name, value, rows.
	 * @return string
	 */
	public static function field( array $args ) {
		$id    = strtolower( (string) preg_replace( '/[^A-Za-z0-9_]/', '_', isset( $args['id'] ) ? (string) $args['id'] : 'qcwp_owner_text' ) );
		$value = Owner_Text::html( isset( $args['value'] ) ? (string) $args['value'] : '' );
		$name  = isset( $args['name'] ) ? (string) $args['name'] : $id;
		$rows  = isset( $args['rows'] ) ? (int) $args['rows'] : 8;
		if ( ! function_exists( 'wp_editor' ) ) {
			return '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . esc_attr( (string) $rows ) . '">' . esc_textarea( $value ) . '</textarea>';
		}
		ob_start();
		echo '<div class="qcwp-owner-editor">';
		wp_editor( $value, $id, self::settings( $name, $rows ) );
		echo '</div>';
		return (string) ob_get_clean();
	}
}
