<?php
/**
 * A small formatting toolbar over a textarea (support ticket 6515, 3 December 2026: "increase the
 * size of the 'unsure' boxes and allow visual coding/formatting to be added in").
 *
 * Bold, Link, List and New paragraph write Markdown into the text, so what is stored and shown in
 * the chat stays the same safe Markdown (rendered by the chat with safe mode on).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Markdown toolbar.
 */
final class Md_Toolbar {

	/**
	 * Whether the script was printed on this page.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * A textarea with the toolbar above it.
	 *
	 * @param array $args id, name (optional), value, rows (default 8), class, maxlength, placeholder.
	 * @return string HTML.
	 */
	public static function field( array $args ) {
		$id    = isset( $args['id'] ) ? (string) $args['id'] : '';
		$rows  = isset( $args['rows'] ) ? max( 2, (int) $args['rows'] ) : 8;
		$attrs = ' id="' . esc_attr( $id ) . '" rows="' . esc_attr( (string) $rows ) . '" data-qcwp-md="1"';
		if ( ! empty( $args['name'] ) ) {
			$attrs .= ' name="' . esc_attr( (string) $args['name'] ) . '"';
		}
		if ( ! empty( $args['class'] ) ) {
			$attrs .= ' class="' . esc_attr( (string) $args['class'] ) . '"';
		}
		if ( ! empty( $args['maxlength'] ) ) {
			$attrs .= ' maxlength="' . esc_attr( (string) (int) $args['maxlength'] ) . '"';
		}
		if ( isset( $args['placeholder'] ) && '' !== $args['placeholder'] ) {
			$attrs .= ' placeholder="' . esc_attr( (string) $args['placeholder'] ) . '"';
		}
		$buttons = array(
			'bold' => array( __( 'Bold', 'chatbot' ), '<strong>B</strong>' ),
			'link' => array( __( 'Link', 'chatbot' ), esc_html__( 'Link', 'chatbot' ) ),
			'list' => array( __( 'List', 'chatbot' ), esc_html__( 'List', 'chatbot' ) ),
			'para' => array( __( 'New paragraph', 'chatbot' ), esc_html__( 'Paragraph', 'chatbot' ) ),
		);
		$html    = '<div class="qcwp-md-bar" role="toolbar" aria-controls="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Formatting', 'chatbot' ) . '" style="display:flex;gap:4px;margin:4px 0">';
		foreach ( $buttons as $act => $button ) {
			$html .= '<button type="button" class="button button-small qcwp-md-btn" data-md="' . esc_attr( $act ) . '" data-for="' . esc_attr( $id ) . '" title="' . esc_attr( $button[0] ) . '" aria-label="' . esc_attr( $button[0] ) . '">' . $button[1] . '</button>';
		}
		$html .= '</div><textarea' . $attrs . '>' . esc_textarea( isset( $args['value'] ) ? (string) $args['value'] : '' ) . '</textarea>';
		return $html . self::script();
	}

	/**
	 * The toolbar's script, once per page.
	 *
	 * @return string
	 */
	public static function script() {
		if ( self::$printed ) {
			return '';
		}
		self::$printed = true;
		$ask           = wp_json_encode( __( 'Link address (https://...)', 'chatbot' ) );
		$text          = wp_json_encode( __( 'link text', 'chatbot' ) );
		$bold          = wp_json_encode( __( 'bold text', 'chatbot' ) );
		$item          = wp_json_encode( __( 'item', 'chatbot' ) );
		return '<script>(function(){if(window.qcwpMdBar){return;}window.qcwpMdBar=1;'
			. 'function put(t,before,after,fallback){var s=t.selectionStart,e=t.selectionEnd,sel=t.value.slice(s,e)||fallback;t.value=t.value.slice(0,s)+before+sel+after+t.value.slice(e);t.focus();t.setSelectionRange(s+before.length,s+before.length+sel.length);t.dispatchEvent(new Event("input",{bubbles:true}));}'
			. 'document.addEventListener("click",function(ev){var b=ev.target.closest?ev.target.closest(".qcwp-md-btn"):null;if(!b){return;}ev.preventDefault();var t=document.getElementById(b.getAttribute("data-for"));if(!t){return;}var a=b.getAttribute("data-md");'
			. 'if("bold"===a){put(t,"**","**",' . $bold . ');}'
			. 'else if("link"===a){var u=window.prompt(' . $ask . ',"https://");if(!u||!/^(https?:\/\/|mailto:|tel:)/i.test(u)){return;}put(t,"[","]("+u.replace(/[()\s]/g,encodeURIComponent)+")",' . $text . ');}'
			. 'else if("list"===a){var v=t.value,s=t.selectionStart,e=t.selectionEnd,ls=v.lastIndexOf("\\n",s-1)+1,le=v.indexOf("\\n",e);if(le<0){le=v.length;}var block=v.slice(ls,le)||' . $item . ',lines=block.split("\\n").map(function(l){return /^\\s*[-*]\\s/.test(l)?l:"- "+l;}).join("\\n"),head=v.slice(0,ls),pre=""!==head.trim()&&!/\\n\\s*\\n$/.test(head)?"\\n":"";t.value=head+pre+lines+v.slice(le);t.focus();t.dispatchEvent(new Event("input",{bubbles:true}));}'
			. 'else if("para"===a){put(t,"\n\n","","");}'
			. '});})();</script>';
	}
}
