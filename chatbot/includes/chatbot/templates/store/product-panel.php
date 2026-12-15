<?php
/**
 * The product details panel (chat shopping, Free part). It slides out from under the chat window;
 * assets/store/product-panel.js fills and runs it and the window's stylesheet places and dresses it.
 *
 * @package QuantumCloud\Chatbot
 *
 * @var array  $labels Panel texts.
 * @var string $close  Close label.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wp-chatbot-product-container" data-labels="<?php echo esc_attr( (string) wp_json_encode( $labels ) ); ?>">
	<div class="wp-chatbot-product-details" role="dialog" aria-labelledby="wp-chatbot-product-title">
		<div class="qcw-pp-head">
			<div id="wp-chatbot-product-title" class="wp-chatbot-product-title"></div>
			<a class="wpbot-pp-page" href="#" target="_blank" rel="noopener" hidden><?php echo esc_html( $labels['page'] ); ?> <span aria-hidden="true">&#8599;</span></a>
			<a class="wp-chatbot-product-close" role="button" tabindex="0" title="<?php echo esc_attr( $close ); ?>" aria-label="<?php echo esc_attr( $close ); ?>"><span class="wp-chatbot-screen-reader-text"><?php echo esc_html( $close ); ?></span></a>
		</div>
		<div class="wpbot-pp-body">
			<div class="wp-chatbot-product-image-col">
				<div id="wp-chatbot-product-image"></div>
			</div>
			<div class="wp-chatbot-product-info-col">
				<div class="wp-chatbot-product-reload"></div>
				<div class="wpbot-pp-price-row">
					<div id="wp-chatbot-product-price" class="wp-chatbot-product-price"></div>
					<span class="wpbot-pp-stock" hidden></span>
				</div>
				<div id="wp-chatbot-product-description" class="wp-chatbot-product-description"></div>
				<button type="button" class="wpbot-pp-more" aria-expanded="false" aria-controls="wp-chatbot-product-description" hidden><?php echo esc_html( $labels['more'] ); ?></button>
				<div id="wp-chatbot-product-variable" class="wp-chatbot-product-variable"></div>
				<div id="wp-chatbot-product-quantity" class="wp-chatbot-product-quantity"></div>
				<div class="wpbot-pp-extras" aria-live="polite" hidden></div>
			</div>
		</div>
		<div class="wpbot-pp-foot">
			<div class="wpbot-pp-msg" role="status" aria-live="polite"></div>
			<div id="wp-chatbot-product-cart-button" class="wp-chatbot-product-cart-button"></div>
		</div>
	</div>
</div>
