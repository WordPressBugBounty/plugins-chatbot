<?php
/**
 * Start menu items that do something in the chat (owner, 15 December 2026: "Create start menu
 * directly to show an image, download pdf, play video or music from and off youtube"; "add to both
 * free and pro"). Every edition: WPBot Free, WoowBot and WPBot Pro.
 *
 * "Create a menu item" in the start menu builder makes one of nine types:
 * - video (YouTube or a video file from the Media Library), audio (YouTube or an audio file), image
 *   (one picture or a small gallery), download (a file from the Media Library, with its size);
 * - message (text and buttons), ask the AI (a question sent as the visitor's), products (a category,
 *   featured, on sale, latest or picked products; only while a store is active), form (one of the
 *   site's conversational forms or AI Actions), link (a page, an email address or a phone number).
 * Every item can have text under it, up to four start menu buttons after it, and can be limited to
 * some pages. An item is an ordinary start menu button: the builder keeps its order, group, icon,
 * hiding and per-language label like any other.
 *
 * In the chat a tap shows the item as a bot message. Players load only on a tap of their play button
 * (youtube-nocookie.com, or the file with preload="none"), so pages stay fast, and the front script
 * and its data load with the chat window, after the first touch (Lazy Loader). Plays and downloads
 * are recorded as `menu_media` events; WPBot Pro's Start Menu report counts them (owner: Pro only).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Rest\Routes;
use QuantumCloud\Chatbot\Settings\Options;
use QuantumCloud\Chatbot\Visitor\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Created start menu items.
 */
final class Menu_Custom {

	/**
	 * Option: the items (not autoloaded).
	 */
	const OPTION = 'qcld_wpbot_menu_custom';

	/**
	 * Item types, in the builder's order.
	 */
	const TYPES = array( 'video', 'audio', 'image', 'download', 'message', 'ai', 'products', 'form', 'link' );

	/**
	 * Types shown as a bot message by the front script (the visitor's tap shows as their choice).
	 */
	const CARDS = array( 'video', 'audio', 'image', 'download', 'message', 'products' );

	/**
	 * Most items.
	 */
	const MAX = 60;

	/**
	 * Most images in a gallery, buttons after an item, pages an item is limited to.
	 */
	const MAX_IMAGES  = 8;
	const MAX_BUTTONS = 4;
	const MAX_PAGES   = 30;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'qcld_wpbot_chat/start_menu_builder_items', array( __CLASS__, 'print_builder' ), 20 );
		add_filter( 'qcld_wpbot_chat/menu_item_available', array( __CLASS__, 'item_available' ), 10, 2 );
		add_filter( 'qcld_wpbot_chat/event_types', array( __CLASS__, 'event_types' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 32 );
	}

	/**
	 * The stored items, id => item.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$items  = is_array( $stored ) && isset( $stored['items'] ) && is_array( $stored['items'] ) ? $stored['items'] : array();
		$out    = array();
		foreach ( $items as $id => $item ) {
			if ( is_array( $item ) && self::valid_id( $id ) && isset( $item['type'] ) && in_array( $item['type'], self::TYPES, true ) ) {
				$out[ (string) $id ] = $item;
			}
		}
		return $out;
	}

	/**
	 * One item, or null.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ (string) $id ] ) ? $all[ (string) $id ] : null;
	}

	/**
	 * Whether a string is an item id.
	 *
	 * @param mixed $id Id.
	 * @return bool
	 */
	public static function valid_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^m[a-f0-9]{8}$/', $id );
	}

	/**
	 * Store an item (new or changed). Returns the stored item or an error.
	 *
	 * @param array $raw Item as sent by the builder.
	 * @return array|\WP_Error
	 */
	public static function save( array $raw ) {
		$all  = self::all();
		$id   = isset( $raw['id'] ) && self::valid_id( $raw['id'] ) && isset( $all[ $raw['id'] ] ) ? (string) $raw['id'] : '';
		$item = self::clean( $raw );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( '' === $id ) {
			if ( count( $all ) >= self::MAX ) {
				return new \WP_Error( 'qcld_menu_custom_full', __( 'You have created the most menu items there can be. Delete one first.', 'chatbot' ) );
			}
			do {
				$id = 'm' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 );
			} while ( isset( $all[ $id ] ) );
		}
		$item['id'] = $id;
		$all[ $id ] = $item;
		update_option(
			self::OPTION,
			array(
				'v'     => 1,
				'items' => $all,
			),
			false
		);
		return $item;
	}

	/**
	 * Delete an item (its buttons in saved menus stop showing).
	 *
	 * @param string $id Id.
	 * @return bool Whether it existed.
	 */
	public static function delete( $id ) {
		$all = self::all();
		if ( ! isset( $all[ (string) $id ] ) ) {
			return false;
		}
		unset( $all[ (string) $id ] );
		update_option(
			self::OPTION,
			array(
				'v'     => 1,
				'items' => $all,
			),
			false
		);
		return true;
	}

	/**
	 * A clean item from the builder's fields (pure apart from attachment and term lookups).
	 *
	 * @param array $raw Fields.
	 * @return array|\WP_Error
	 */
	public static function clean( array $raw ) {
		$type = isset( $raw['type'] ) ? sanitize_key( (string) $raw['type'] ) : '';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new \WP_Error( 'qcld_menu_custom_type', __( 'Choose what the item does.', 'chatbot' ) );
		}
		$label = self::cut( sanitize_text_field( isset( $raw['label'] ) ? (string) $raw['label'] : '' ), 80 );
		if ( '' === $label ) {
			return new \WP_Error( 'qcld_menu_custom_label', __( 'Give the button a label.', 'chatbot' ) );
		}
		$item  = array(
			'type'    => $type,
			'label'   => $label,
			'icon'    => self::cut( sanitize_text_field( isset( $raw['icon'] ) ? (string) $raw['icon'] : '' ), 4 ),
			'text'    => self::cut( wp_kses( isset( $raw['text'] ) ? (string) $raw['text'] : '', self::text_tags() ), 1000 ),
			'buttons' => self::ids_list( isset( $raw['buttons'] ) ? $raw['buttons'] : array(), self::MAX_BUTTONS, '/^[A-Za-z0-9_:\-]{1,64}$/' ),
			'pages'   => array_slice( array_values( array_unique( array_map( 'absint', self::as_list( isset( $raw['pages'] ) ? $raw['pages'] : array() ) ) ) ), 0, self::MAX_PAGES ),
		);
		$check = self::clean_type( $type, $raw );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return array_merge( $item, $check );
	}

	/**
	 * The fields of one type.
	 *
	 * @param string $type Type.
	 * @param array  $raw  Fields.
	 * @return array|\WP_Error
	 */
	private static function clean_type( $type, array $raw ) {
		switch ( $type ) {
			case 'video':
			case 'audio':
				$source = isset( $raw['source'] ) && 'file' === $raw['source'] ? 'file' : 'youtube';
				$out    = array( 'source' => $source );
				if ( 'youtube' === $source ) {
					$out['youtube'] = self::youtube_id( isset( $raw['youtube'] ) ? (string) $raw['youtube'] : '' );
					if ( '' === $out['youtube'] ) {
						return new \WP_Error( 'qcld_menu_custom_youtube', __( 'Paste a YouTube link (youtube.com/watch?v=… or youtu.be/…).', 'chatbot' ) );
					}
				} else {
					$out['file'] = self::attachment( isset( $raw['file'] ) ? $raw['file'] : 0, $type );
					if ( ! $out['file'] ) {
						/* translators: %s: video or audio */
						return new \WP_Error( 'qcld_menu_custom_file', 'video' === $type ? __( 'Choose a video file from the Media Library.', 'chatbot' ) : __( 'Choose an audio file from the Media Library.', 'chatbot' ) );
					}
				}
				if ( 'video' === $type ) {
					$out['muted'] = ! empty( $raw['muted'] );
				}
				return $out;
			case 'image':
				$images = array();
				foreach ( array_slice( self::as_list( isset( $raw['images'] ) ? $raw['images'] : array() ), 0, self::MAX_IMAGES ) as $id ) {
					$id = self::attachment( $id, 'image' );
					if ( $id && ! in_array( $id, $images, true ) ) {
						$images[] = $id;
					}
				}
				if ( ! $images ) {
					return new \WP_Error( 'qcld_menu_custom_images', __( 'Choose at least one image.', 'chatbot' ) );
				}
				return array( 'images' => $images );
			case 'download':
				$file = self::attachment( isset( $raw['file'] ) ? $raw['file'] : 0, '' );
				if ( ! $file ) {
					return new \WP_Error( 'qcld_menu_custom_download', __( 'Choose the file to download from the Media Library.', 'chatbot' ) );
				}
				return array( 'file' => $file );
			case 'message':
				$text = isset( $raw['text'] ) ? trim( wp_strip_all_tags( (string) $raw['text'] ) ) : '';
				if ( '' === $text ) {
					return new \WP_Error( 'qcld_menu_custom_text', __( 'Write the message.', 'chatbot' ) );
				}
				return array();
			case 'ai':
				$question = self::cut( sanitize_text_field( isset( $raw['question'] ) ? (string) $raw['question'] : '' ), 300 );
				if ( '' === $question ) {
					return new \WP_Error( 'qcld_menu_custom_question', __( 'Write the question the AI answers.', 'chatbot' ) );
				}
				return array( 'question' => $question );
			case 'products':
				$by    = isset( $raw['by'] ) ? sanitize_key( (string) $raw['by'] ) : 'latest';
				$by    = in_array( $by, array( 'category', 'featured', 'sale', 'latest', 'ids' ), true ) ? $by : 'latest';
				$out   = array(
					'by'    => $by,
					'limit' => min( 12, max( 1, isset( $raw['limit'] ) ? (int) $raw['limit'] : 6 ) ),
				);
				$terms = array_values( array_filter( array_map( 'absint', self::as_list( isset( $raw['category'] ) ? $raw['category'] : array() ) ) ) );
				if ( 'category' === $by ) {
					if ( ! $terms ) {
						return new \WP_Error( 'qcld_menu_custom_category', __( 'Choose a product category.', 'chatbot' ) );
					}
					$out['category'] = $terms[0];
				}
				if ( 'ids' === $by ) {
					$out['ids'] = array_slice( array_values( array_unique( array_filter( array_map( 'absint', self::as_list( isset( $raw['ids'] ) ? $raw['ids'] : array() ) ) ) ) ), 0, 12 );
					if ( ! $out['ids'] ) {
						return new \WP_Error( 'qcld_menu_custom_ids', __( 'Enter the product IDs to show.', 'chatbot' ) );
					}
				}
				return $out;
			case 'form':
				$form = self::form_attrs( isset( $raw['form'] ) ? $raw['form'] : array() );
				if ( ! $form ) {
					return new \WP_Error( 'qcld_menu_custom_form', __( 'Choose a form.', 'chatbot' ) );
				}
				return array( 'form' => $form );
			case 'link':
				$kind  = isset( $raw['kind'] ) && in_array( $raw['kind'], array( 'url', 'email', 'phone' ), true ) ? (string) $raw['kind'] : 'url';
				$value = isset( $raw['value'] ) ? trim( (string) $raw['value'] ) : '';
				if ( 'email' === $kind ) {
					$value = sanitize_email( $value );
				} elseif ( 'phone' === $kind ) {
					$value = preg_replace( '/[^0-9+()\-. ]/', '', $value );
				} else {
					$value = esc_url_raw( $value, array( 'http', 'https' ) );
				}
				if ( '' === trim( (string) $value ) ) {
					return new \WP_Error( 'qcld_menu_custom_link', __( 'Enter the page address, email address or phone number.', 'chatbot' ) );
				}
				return array(
					'kind'    => $kind,
					'value'   => (string) $value,
					'new_tab' => ! empty( $raw['new_tab'] ),
				);
		}//end switch
		return array();
	}

	/**
	 * A YouTube video id from a link or an id (pure).
	 *
	 * @param string $text Link or id.
	 * @return string 11 characters, or ''.
	 */
	public static function youtube_id( $text ) {
		$text = trim( (string) $text );
		if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $text ) ) {
			return $text;
		}
		if ( preg_match( '~^(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/|youtube-nocookie\.com/embed/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~i', $text, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * An attachment id of the right kind, or 0.
	 *
	 * @param mixed  $id   Id.
	 * @param string $kind image, video, audio, or '' for any file.
	 * @return int
	 */
	private static function attachment( $id, $kind ) {
		$id = absint( $id );
		if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
			return 0;
		}
		$mime = (string) get_post_mime_type( $id );
		return '' === $kind || 0 === strpos( $mime, $kind . '/' ) ? $id : 0;
	}

	/**
	 * The attributes of a form button picked in the builder (one of the site's existing form
	 * buttons), or an empty array (pure).
	 *
	 * @param mixed $raw class, data-form, data-wildcart, data-ai-form.
	 * @return array
	 */
	public static function form_attrs( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		if ( ! empty( $raw['data-ai-form'] ) || ( isset( $raw['data-ai-form'] ) && '0' === (string) $raw['data-ai-form'] ) ) {
			$index = (string) $raw['data-ai-form'];
			return ctype_digit( $index ) ? array(
				'class'         => 'qcld-chatbot-wildcard qcld-chatbot-ai-form',
				'data-wildcart' => 'ai_form',
				'data-ai-form'  => $index,
			) : array();
		}
		if ( isset( $raw['data-form'] ) && preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', (string) $raw['data-form'] ) ) {
			return array(
				'class'     => 'qcld-chatbot-wildcard qcld-chatbot-form',
				'data-form' => (string) $raw['data-form'],
			);
		}
		return array();
	}

	/**
	 * The start menu button's attributes for an item (the builder's span and the chat's).
	 *
	 * @param array $item Item.
	 * @return array
	 */
	public static function attrs( array $item ) {
		$id = isset( $item['id'] ) ? (string) $item['id'] : '';
		if ( 'form' === $item['type'] && ! empty( $item['form'] ) ) {
			$attrs = (array) $item['form'];
		} elseif ( in_array( $item['type'], self::CARDS, true ) ) {
			// The chat's wildcard handler shows the tap as the visitor's choice; data-wildcart "made"
			// is no wildcard it acts on, so the front script runs the item.
			$attrs = array(
				'class'         => 'qcld-chatbot-wildcard qcld-chatbot-made',
				'data-wildcart' => 'made',
			);
		} else {
			$attrs = array( 'class' => 'qcld-chatbot-made' );
		}
		$attrs['data-made'] = $id;
		if ( '' !== (string) $item['icon'] ) {
			$attrs['data-qcld-icon'] = (string) $item['icon'];
		}
		return $attrs;
	}

	/**
	 * Hide created items that were deleted, need a store that is gone, or are limited to other pages.
	 *
	 * @param bool  $on   Default.
	 * @param array $item Start menu item.
	 * @return bool
	 */
	public static function item_available( $on, $item ) {
		$made = isset( $item['attrs']['data-made'] ) ? (string) $item['attrs']['data-made'] : '';
		if ( ! $on || '' === $made ) {
			return $on;
		}
		$custom = self::get( $made );
		if ( null === $custom ) {
			return false;
		}
		if ( 'products' === $custom['type'] && ! self::store_active() ) {
			return false;
		}
		return self::on_page( $custom, self::page_id() );
	}

	/**
	 * Whether an item shows on a page (pure): items without pages show everywhere; -1 = unknown page.
	 *
	 * @param array $item Item.
	 * @param int   $page Page id (0 = the front page, -1 = not known).
	 * @return bool
	 */
	public static function on_page( array $item, $page ) {
		$pages = isset( $item['pages'] ) ? array_map( 'intval', (array) $item['pages'] ) : array();
		if ( ! $pages || $page < 0 ) {
			return true;
		}
		return in_array( (int) $page, $pages, true );
	}

	/**
	 * The page being shown: its id, 0 on the front page (blog list included), -1 when not known (a
	 * chat request without page context).
	 *
	 * @return int
	 */
	private static function page_id() {
		if ( ! did_action( 'wp' ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return -1;
		}
		if ( is_front_page() ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return $id > 0 ? $id : -2;
	}

	/**
	 * Whether a store the chat sells from is active.
	 *
	 * @return bool
	 */
	public static function store_active() {
		$on = Options::woocommerce_active() || function_exists( 'EDD' );
		/**
		 * Whether "Show products" items can show.
		 *
		 * @param bool $on A store is active.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/menu_custom_store', $on );
	}

	/**
	 * The event type for plays and downloads.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function event_types( $types ) {
		$types               = (array) $types;
		$types['menu_media'] = array(
			'object' => 'page',
			'value'  => '',
			'label'  => 'Start menu video or music played, or file downloaded (object: the page; data: item, act)',
		);
		return $types;
	}

	/* ---------- the chat ---------- */

	/**
	 * What the front script needs for each item: id => data. Unsafe values never leave the server.
	 *
	 * @return array
	 */
	public static function front_data() {
		$out = array();
		foreach ( self::all() as $id => $item ) {
			$data = array(
				'type'    => $item['type'],
				'label'   => $item['label'],
				'text'    => (string) $item['text'],
				'buttons' => '' !== implode( '', (array) $item['buttons'] ) ? Menu_Items::render_ids( (array) $item['buttons'] ) : '',
			);
			switch ( $item['type'] ) {
				case 'video':
				case 'audio':
					$data['source'] = $item['source'];
					if ( 'youtube' === $item['source'] ) {
						$data['youtube'] = $item['youtube'];
					} else {
						$data['url']  = (string) wp_get_attachment_url( (int) $item['file'] );
						$data['mime'] = (string) get_post_mime_type( (int) $item['file'] );
						$meta         = wp_get_attachment_metadata( (int) $item['file'] );
						$data['time'] = is_array( $meta ) && ! empty( $meta['length_formatted'] ) ? (string) $meta['length_formatted'] : '';
						if ( 'video' === $item['type'] ) {
							$poster         = (int) get_post_thumbnail_id( (int) $item['file'] );
							$data['poster'] = $poster ? (string) wp_get_attachment_image_url( $poster, 'medium_large' ) : '';
						} else {
							$data['title'] = get_the_title( (int) $item['file'] );
						}
					}
					if ( 'video' === $item['type'] ) {
						$data['muted'] = ! empty( $item['muted'] );
					}
					break;
				case 'image':
					$data['images'] = array();
					foreach ( (array) $item['images'] as $image ) {
						$src = wp_get_attachment_image_src( (int) $image, 'medium_large' );
						if ( $src ) {
							$data['images'][] = array(
								'src'  => (string) $src[0],
								'w'    => (int) $src[1],
								'h'    => (int) $src[2],
								'full' => (string) wp_get_attachment_url( (int) $image ),
								'alt'  => (string) get_post_meta( (int) $image, '_wp_attachment_image_alt', true ),
							);
						}
					}
					break;
				case 'download':
					$path         = get_attached_file( (int) $item['file'] );
					$data['url']  = (string) wp_get_attachment_url( (int) $item['file'] );
					$data['name'] = $path ? wp_basename( $path ) : get_the_title( (int) $item['file'] );
					$data['size'] = $path && is_readable( $path ) ? size_format( (int) filesize( $path ), 1 ) : '';
					$data['ext']  = strtoupper( (string) pathinfo( (string) $data['name'], PATHINFO_EXTENSION ) );
					break;
				case 'ai':
					$data['question'] = $item['question'];
					break;
				case 'link':
					$data['kind']   = $item['kind'];
					$data['value']  = $item['value'];
					$data['newTab'] = ! empty( $item['new_tab'] );
					break;
			}//end switch
			$out[ $id ] = $data;
		}//end foreach
		return $out;
	}

	/**
	 * The front script and its data, with the chat (the Lazy Loader holds them until the first touch).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( is_admin() || ! self::all() ) {
			return;
		}
		$file = defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php';
		wp_enqueue_style( 'qcld-menu-custom', plugins_url( 'assets/menu/menu-custom.css', $file ), array(), QCLD_WPBOT_CHAT_VERSION );
		wp_enqueue_script( 'qcld-menu-custom', plugins_url( 'assets/menu/menu-custom.js', $file ), array(), QCLD_WPBOT_CHAT_VERSION, true );
		wp_add_inline_script( 'qcld-menu-custom', 'window.qcldMenuCustom=' . wp_json_encode( self::script_data() ) . ';', 'before' );
	}

	/**
	 * The front script's data.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'items'  => self::front_data(),
			'rest'   => esc_url_raw( rest_url( Routes::NS . '/menu/custom/' ) ),
			'page'   => max( 0, self::page_id() ),
			'opener' => self::opener_items(),
			'i18n'   => array(
				'play'     => __( 'Play', 'chatbot' ),
				'download' => __( 'Download', 'chatbot' ),
				'open'     => __( 'Open', 'chatbot' ),
				'image'    => __( 'Image', 'chatbot' ),
				'next'     => __( 'Next image', 'chatbot' ),
				'prev'     => __( 'Previous image', 'chatbot' ),
				'loading'  => __( 'Loading…', 'chatbot' ),
				'none'     => __( 'No products to show right now.', 'chatbot' ),
			),
		);
	}

	/**
	 * Every available start menu item a page button can open (data-wpbot-item): its id, key and
	 * label => the button's HTML. Built from the same items the chat shows.
	 *
	 * @return array{ html: string[], names: array<string,string> }
	 */
	public static function opener_items() {
		$locale = Options::locale();
		$html   = array();
		$names  = array();
		foreach ( Menu_Items::items() as $item ) {
			if ( ! Menu_Items::available( $item ) ) {
				continue;
			}
			$label = Menu_Items::label( $item, $locale );
			$id    = (string) $item['id'];
			if ( '' === $label || '' === $id ) {
				continue;
			}
			$html[ $id ] = Menu_Items::render_ids( array( $id ), $locale, array( 'data-qcld-menu' => '1' ) );
			$keys        = array( $id, strtolower( $label ) );
			if ( ! empty( $item['builtin'] ) ) {
				$keys[] = (string) $item['builtin'];
			}
			if ( ! empty( $item['attrs']['data-made'] ) ) {
				$keys[] = (string) $item['attrs']['data-made'];
			}
			if ( ! empty( $item['attrs']['data-qcld-key'] ) ) {
				$keys[] = (string) $item['attrs']['data-qcld-key'];
			}
			foreach ( $keys as $key ) {
				$key = strtolower( trim( (string) $key ) );
				if ( '' !== $key && ! isset( $names[ $key ] ) ) {
					$names[ $key ] = $id;
				}
			}
		}//end foreach
		/**
		 * Start menu items a page button can open (data-wpbot-item = id, label, built-in id or key).
		 *
		 * @param array $opener { html: id => button HTML, names: key => id }.
		 */
		return (array) apply_filters(
			'qcld_wpbot_chat/menu_opener_items',
			array(
				'html'  => $html,
				'names' => $names,
			)
		);
	}

	/* ---------- REST ---------- */

	/**
	 * Routes.
	 *
	 * @return void
	 */
	public static function routes() {
		$id = '(?P<id>m[a-f0-9]{8})';
		register_rest_route(
			Routes::NS,
			'/menu/custom',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
		register_rest_route(
			Routes::NS,
			'/menu/custom/' . $id,
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'rest_delete' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
		register_rest_route(
			Routes::NS,
			'/menu/custom/' . $id . '/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_products' ),
				'permission_callback' => array( __CLASS__, 'visitor_allowed' ),
			)
		);
		register_rest_route(
			Routes::NS,
			'/menu/custom/' . $id . '/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_event' ),
				'permission_callback' => array( __CLASS__, 'visitor_allowed' ),
				'args'                => array(
					'act'  => array(
						'type' => 'string',
						'enum' => array( 'play', 'download' ),
					),
					'page' => array( 'type' => 'integer' ),
				),
			)
		);
	}

	/**
	 * Whether the current user may change the start menu.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		$capability = function_exists( 'qcld_wpbot_get_menu_capability' ) ? qcld_wpbot_get_menu_capability( 'wpbot_settings' ) : 'manage_options';
		return current_user_can( $capability ) || current_user_can( 'manage_options' );
	}

	/**
	 * Visitor routes: rate limited.
	 *
	 * @return bool|\WP_Error
	 */
	public static function visitor_allowed() {
		if ( ! Limiter::hit( 'menu_media' ) ) {
			return new \WP_Error( 'qcld_rate_limited', __( 'Too many requests. Please wait a moment.', 'chatbot' ), array( 'status' => 429 ) );
		}
		return true;
	}

	/**
	 * Save an item.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_save( $request ) {
		$raw  = (array) $request->get_json_params();
		$item = self::save( isset( $raw['item'] ) && is_array( $raw['item'] ) ? $raw['item'] : $raw );
		if ( is_wp_error( $item ) ) {
			$item->add_data( array( 'status' => 400 ) );
			return $item;
		}
		return rest_ensure_response( self::admin_item( $item ) );
	}

	/**
	 * Delete an item.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_delete( $request ) {
		return rest_ensure_response( array( 'deleted' => self::delete( (string) $request['id'] ) ) );
	}

	/**
	 * The products of a "Show products" item, as the chat's product list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_products( $request ) {
		$item = self::get( (string) $request['id'] );
		if ( null === $item || 'products' !== $item['type'] || ! self::store_active() || ! class_exists( '\QuantumCloud\Chatbot\Store\Store_Service' ) ) {
			return new \WP_Error( 'qcld_menu_custom_missing', __( 'This item is not available.', 'chatbot' ), array( 'status' => 404 ) );
		}
		$args  = array(
			'list'     => $item['by'],
			'limit'    => (int) $item['limit'],
			'category' => isset( $item['category'] ) ? (int) $item['category'] : 0,
			'ids'      => isset( $item['ids'] ) ? (array) $item['ids'] : array(),
		);
		$found = \QuantumCloud\Chatbot\Store\Store_Service::products( $args );
		$html  = $found['items'] ? \QuantumCloud\Chatbot\Store\Legacy_Renderer::lists( $found['items'], (int) $found['total'], 0, 'product', '' ) : '';
		return rest_ensure_response( array( 'html' => $html ) );
	}

	/**
	 * Record a play or a download.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_event( $request ) {
		$id  = (string) $request['id'];
		$act = (string) $request['act'];
		if ( null === self::get( $id ) || ! in_array( $act, array( 'play', 'download' ), true ) ) {
			return rest_ensure_response( array( 'ok' => false ) );
		}
		Events::emit(
			'menu_media',
			array(
				'object_type' => 'page',
				'object_id'   => max( 0, (int) $request['page'] ),
				'data'        => array(
					'item' => self::menu_item_id( $id ),
					'made' => $id,
					'act'  => $act,
				),
			)
		);
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * The start menu item id of a created item (the Start Menu report's rows), or ''.
	 *
	 * @param string $made Created item id.
	 * @return string
	 */
	public static function menu_item_id( $made ) {
		foreach ( Menu_Items::items() as $item ) {
			if ( isset( $item['attrs']['data-made'] ) && (string) $item['attrs']['data-made'] === (string) $made ) {
				return (string) $item['id'];
			}
		}
		return '';
	}

	/* ---------- the builder ---------- */

	/**
	 * An item as the builder shows it: the stored fields plus its button's attributes and previews.
	 *
	 * @param array $item Item.
	 * @return array
	 */
	public static function admin_item( array $item ) {
		$item['attrs']    = self::attrs( $item );
		$item['previews'] = array();
		$ids              = 'image' === $item['type'] ? (array) $item['images'] : ( ! empty( $item['file'] ) ? array( (int) $item['file'] ) : array() );
		foreach ( $ids as $id ) {
			$item['previews'][] = array(
				'id'    => (int) $id,
				'name'  => wp_basename( (string) get_attached_file( (int) $id ) ),
				'thumb' => (string) wp_get_attachment_image_url( (int) $id, 'thumbnail' ),
			);
		}
		return $item;
	}

	/**
	 * The created items in the builder's "Available menu items" list, the "Create a menu item"
	 * button, the dialog's script and its data (action qcld_wpbot_chat/start_menu_builder_items).
	 *
	 * @param string $language Language of the list.
	 * @return void
	 */
	public static function print_builder( $language = '' ) {
		static $assets = false;
		unset( $language );
		// Created items have one label; the builder renames them per language.
		if ( ! self::can_edit() ) {
			return;
		}
		foreach ( self::all() as $item ) {
			$attrs          = self::attrs( $item );
			$attrs['class'] = trim( $attrs['class'] . ' qc_draggable_item' );
			$html           = '';
			foreach ( $attrs as $name => $value ) {
				$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
			echo '<li class="qcld-mc-row"><span' . $html . '>' . esc_html( $item['label'] ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				. '<button type="button" class="button-link qcld-mc-edit" data-made="' . esc_attr( $item['id'] ) . '">' . esc_html__( 'Edit', 'chatbot' ) . '</button></li>';
		}
		echo '<li class="qcld-mc-create-row"><button type="button" class="button qcld-mc-create">' . esc_html__( 'Create a menu item', 'chatbot' ) . '</button></li>';
		if ( $assets ) {
			return;
		}
		$assets = true;
		$file   = defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php';
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'qcld-menu-custom-admin', plugins_url( 'assets/menu/menu-custom-admin.css', $file ), array(), QCLD_WPBOT_CHAT_VERSION );
		wp_enqueue_script( 'qcld-menu-custom-admin', plugins_url( 'assets/menu/menu-custom-admin.js', $file ), array( 'jquery' ), QCLD_WPBOT_CHAT_VERSION, true );
		wp_add_inline_script( 'qcld-menu-custom-admin', 'window.qcldMenuCustomAdmin=' . wp_json_encode( self::admin_data() ) . ';', 'before' );
	}

	/**
	 * The builder dialog's data.
	 *
	 * @return array
	 */
	public static function admin_data() {
		$items = array();
		foreach ( self::all() as $id => $item ) {
			$items[ $id ] = self::admin_item( $item );
		}
		$menu   = array();
		$locale = Options::locale();
		foreach ( Menu_Items::items() as $item ) {
			$label = Menu_Items::label( $item, $locale );
			if ( '' !== $label && Menu_Items::available( $item ) ) {
				$menu[] = array(
					'id'    => (string) $item['id'],
					'label' => $label,
				);
			}
		}
		$categories = array();
		if ( self::store_active() && taxonomy_exists( 'product_cat' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'number'     => 300,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$categories[] = array(
					'id'   => (int) $term->term_id,
					'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		$pages = array( array( 'id' => 0, 'title' => __( 'Front page', 'chatbot' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		foreach ( get_posts(
			array(
				'post_type'      => array( 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 300, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- The page picker, admin only.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		) as $page ) {
			$pages[] = array(
				'id'    => (int) $page,
				'title' => html_entity_decode( get_the_title( $page ), ENT_QUOTES, 'UTF-8' ) . ( 'product' === get_post_type( $page ) ? ' (' . __( 'product', 'chatbot' ) . ')' : '' ),
			);
		}
		return array(
			'rest'       => esc_url_raw( rest_url( Routes::NS . '/menu/custom' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'items'      => $items,
			'menu'       => $menu,
			'store'      => self::store_active(),
			'categories' => $categories,
			'pages'      => $pages,
			'i18n'       => self::admin_strings(),
		);
	}

	/**
	 * The dialog's texts.
	 *
	 * @return array
	 */
	private static function admin_strings() {
		return array(
			'create'      => __( 'Create a menu item', 'chatbot' ),
			'edit'        => __( 'Edit the menu item', 'chatbot' ),
			'editShort'   => __( 'Edit', 'chatbot' ),
			'label'       => __( 'Button label', 'chatbot' ),
			'icon'        => __( 'Icon (an emoji, optional)', 'chatbot' ),
			'does'        => __( 'What it does', 'chatbot' ),
			'types'       => array(
				'video'    => array( __( 'Play a video', 'chatbot' ), __( 'YouTube, or a video file from your Media Library', 'chatbot' ) ),
				'audio'    => array( __( 'Play music or audio', 'chatbot' ), __( 'YouTube, or an MP3 from your Media Library', 'chatbot' ) ),
				'image'    => array( __( 'Show an image', 'chatbot' ), __( 'One picture or a small gallery, with a caption', 'chatbot' ) ),
				'download' => array( __( 'Download a file', 'chatbot' ), __( 'A PDF, brochure or price list from your Media Library', 'chatbot' ) ),
				'message'  => array( __( 'Send a message', 'chatbot' ), __( 'Text and buttons', 'chatbot' ) ),
				'ai'       => array( __( 'Ask the AI', 'chatbot' ), __( 'A question the AI answers', 'chatbot' ) ),
				'products' => array( __( 'Show products', 'chatbot' ), __( 'A category, featured, on sale or picked products', 'chatbot' ) ),
				'form'     => array( __( 'Open a form', 'chatbot' ), __( 'A conversational form or AI Action', 'chatbot' ) ),
				'link'     => array( __( 'Open a link', 'chatbot' ), __( 'A page, email or phone', 'chatbot' ) ),
			),
			'youtube'     => __( 'From YouTube', 'chatbot' ),
			'file'        => __( 'A file from your site', 'chatbot' ),
			'ytLink'      => __( 'YouTube link', 'chatbot' ),
			'choose'      => __( 'Choose from the Media Library', 'chatbot' ),
			'chooseMany'  => __( 'Choose images', 'chatbot' ),
			'muted'       => __( 'Start muted', 'chatbot' ),
			'textUnder'   => __( 'Text under it (optional)', 'chatbot' ),
			'message'     => __( 'Message', 'chatbot' ),
			'question'    => __( 'The question', 'chatbot' ),
			'buttons'     => __( 'Buttons after it (up to four start menu items)', 'chatbot' ),
			'pages'       => __( 'Show only on these pages (none: every page)', 'chatbot' ),
			'products'    => __( 'Which products', 'chatbot' ),
			'by'          => array(
				'category' => __( 'A category', 'chatbot' ),
				'featured' => __( 'Featured', 'chatbot' ),
				'sale'     => __( 'On sale', 'chatbot' ),
				'latest'   => __( 'Newest', 'chatbot' ),
				'ids'      => __( 'Picked products (IDs)', 'chatbot' ),
			),
			'category'    => __( 'Category', 'chatbot' ),
			'ids'         => __( 'Product IDs, separated by commas', 'chatbot' ),
			'limit'       => __( 'How many (1 to 12)', 'chatbot' ),
			'noStore'     => __( 'Needs WooCommerce or Easy Digital Downloads.', 'chatbot' ),
			'form'        => __( 'Form', 'chatbot' ),
			'noForms'     => __( 'No conversational forms or AI Actions yet.', 'chatbot' ),
			'linkKind'    => array(
				'url'   => __( 'A page or website', 'chatbot' ),
				'email' => __( 'An email address', 'chatbot' ),
				'phone' => __( 'A phone number', 'chatbot' ),
			),
			'linkValue'   => __( 'Address, email or phone number', 'chatbot' ),
			'newTab'      => __( 'Open in a new tab', 'chatbot' ),
			'save'        => __( 'Save and add to the menu', 'chatbot' ),
			'saveEdit'    => __( 'Save', 'chatbot' ),
			'cancel'      => __( 'Cancel', 'chatbot' ),
			'delete'      => __( 'Delete', 'chatbot' ),
			'confirmDel'  => __( 'Delete this menu item? It disappears from every start menu.', 'chatbot' ),
			'saved'       => __( 'Saved. It is in the Active menu now: save the settings to keep the menu order.', 'chatbot' ),
			'error'       => __( 'Could not save. Please try again.', 'chatbot' ),
			'remove'      => __( 'Remove', 'chatbot' ),
			'searchPages' => __( 'Search pages', 'chatbot' ),
		);
	}

	/* ---------- helpers ---------- */

	/**
	 * Tags allowed in an item's text.
	 *
	 * @return array
	 */
	private static function text_tags() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'b'      => array(),
			'strong' => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'p'      => array(),
		);
	}

	/**
	 * A list from an array or a comma separated string.
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	private static function as_list( $value ) {
		if ( is_array( $value ) ) {
			return array_values( $value );
		}
		$value = trim( (string) $value );
		return '' === $value ? array() : array_map( 'trim', explode( ',', $value ) );
	}

	/**
	 * Unique strings matching a pattern, at most $max.
	 *
	 * @param mixed  $value   List.
	 * @param int    $max     Most.
	 * @param string $pattern Pattern.
	 * @return string[]
	 */
	private static function ids_list( $value, $max, $pattern ) {
		$out = array();
		foreach ( self::as_list( $value ) as $id ) {
			$id = (string) $id;
			if ( preg_match( $pattern, $id ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return array_slice( $out, 0, $max );
	}

	/**
	 * Cut a string to a length (multibyte safe).
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		$text = (string) $text;
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
