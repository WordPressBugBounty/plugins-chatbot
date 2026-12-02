<?php
/**
 * Leave a post out of the chatbot's knowledge base while it stays published.
 *
 * Owner, 30 November 2026: before, a published page could only be kept out by
 * unpublishing it, or with the developer filter qcld_wpbot_core/kb_post_text.
 * Now each post of a type the knowledge base reads has a "Leave out of the
 * chatbot's knowledge base" box in the editor's sidebar (block and classic
 * editor), and the list tables have bulk actions. The choice is the post meta
 * _qcld_wpbot_kb_exclude ('1'); the filter qcld_wpbot_core/kb_post_excluded can
 * change it. A post that is left out is removed from the knowledge base at once
 * and skipped by every sync, by the move of the previous version's knowledge
 * (rag_documents) and by search; when it is included again it is synced again
 * at the end of the request, also while automatic sync is off.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * Per-post "Leave out" option.
 */
final class Kb_Exclude {

	/**
	 * Post meta key: '1' when the post is left out.
	 */
	const META = '_qcld_wpbot_kb_exclude';

	/**
	 * Nonce field and action of the editor box.
	 */
	const NONCE = 'qcld_wpbot_core_kb_exclude_nonce';

	/**
	 * Checkbox field of the editor box.
	 */
	const FIELD = 'qcld_wpbot_core_kb_exclude';

	/**
	 * Bulk action: leave out.
	 */
	const BULK_OUT = 'qcld_wpbot_kb_leave_out';

	/**
	 * Bulk action: include again.
	 */
	const BULK_IN = 'qcld_wpbot_kb_include';

	/**
	 * Query argument the bulk actions add for the notice.
	 */
	const DONE_ARG = 'qcld_wpbot_kb_bulk';

	/**
	 * Values a REST request is about to save, by post id (the save_post sync reads them,
	 * so a post left out in the same request is not stored first and removed after).
	 *
	 * @var array<int,bool>
	 */
	private static $pending = array();

	/**
	 * Hook the editor box, the meta and the bulk actions.
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ) );
		add_action( 'save_post', array( __CLASS__, 'after_save' ), 30, 2 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'add_bulk_actions' ) );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
		add_filter( 'removable_query_args', array( __CLASS__, 'removable_args' ) );
	}

	/**
	 * Whether a post is left out of the knowledge base.
	 *
	 * @param \WP_Post|object|int $post Post or post id.
	 * @return bool
	 */
	public static function is_excluded( $post ) {
		if ( ! is_object( $post ) ) {
			$post = get_post( (int) $post );
		}
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return false;
		}
		$excluded = isset( self::$pending[ (int) $post->ID ] ) ? self::$pending[ (int) $post->ID ] : self::is_flagged( (int) $post->ID );
		/**
		 * Whether a post is left out of the chatbot's knowledge base. Default: the post's
		 * "Leave out of the chatbot's knowledge base" box (meta _qcld_wpbot_kb_exclude).
		 * Changing the answer for a post already stored takes effect at its next sync.
		 *
		 * @param bool     $excluded Left out.
		 * @param \WP_Post $post     Post.
		 */
		return (bool) apply_filters( 'qcld_wpbot_core/kb_post_excluded', $excluded, $post );
	}

	/**
	 * Leave a post out, or include it again. The knowledge base follows through the
	 * post meta hooks (see on_meta()).
	 *
	 * @param int  $post_id Post id.
	 * @param bool $exclude True to leave out, false to include.
	 * @return bool Whether the post exists.
	 */
	public static function set( $post_id, $exclude ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return false;
		}
		if ( $exclude ) {
			update_post_meta( $post_id, self::META, '1' );
		} else {
			delete_post_meta( $post_id, self::META );
		}
		return true;
	}

	/**
	 * The flag changed: remove the post from the knowledge base at once when it is left out,
	 * sync it again at the end of the request when it is included again (both also while
	 * automatic sync is off: this is the owner's explicit choice for this post).
	 *
	 * @param int|int[] $meta_id   Meta id(s).
	 * @param int       $object_id Post id.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function on_meta( $meta_id, $object_id, $meta_key ) {
		if ( self::META !== $meta_key ) {
			return;
		}
		unset( self::$pending[ (int) $object_id ] );
		$post = get_post( (int) $object_id );
		if ( ! $post || empty( $post->post_type ) ) {
			return;
		}
		if ( self::is_excluded( $post ) ) {
			self::remove( $post );
		} else {
			Kb_Sources::include_later( (int) $post->ID );
		}
	}

	/**
	 * After a post was saved (late, after the knowledge base sync): a post that is left out has
	 * no item, also when its box was already ticked (the meta did not change, so on_meta() did
	 * not run) or while automatic sync is off.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 * @return bool Whether an item was removed.
	 */
	public static function after_save( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return false;
		}
		$post = is_object( $post ) ? $post : get_post( (int) $post_id );
		if ( ! is_object( $post ) || empty( $post->post_type ) || ! self::is_excluded( $post ) ) {
			return false;
		}
		return self::remove( $post );
	}

	/**
	 * A REST request (block editor, apps) is about to save a post with the flag in its meta:
	 * remember the new value, so the save_post sync that runs before the meta is written
	 * already follows it.
	 *
	 * @param \stdClass|\WP_Error $prepared Post prepared for saving.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public static function rest_pending( $prepared, $request ) {
		if ( ! is_object( $prepared ) || empty( $prepared->ID ) || ! is_object( $request ) || ! method_exists( $request, 'get_param' ) ) {
			return $prepared;
		}
		$meta = $request->get_param( 'meta' );
		if ( is_array( $meta ) && array_key_exists( self::META, $meta ) && self::can_change( (int) $prepared->ID ) ) {
			self::$pending[ (int) $prepared->ID ] = '1' === self::sanitize( $meta[ self::META ] );
		}
		return $prepared;
	}

	/**
	 * Whether a stored knowledge item is a post that is left out (source type "post:<type>",
	 * numeric id). Other sources are never left out here.
	 *
	 * @param string $source_type Source type.
	 * @param string $source_id   Source id.
	 * @return bool
	 */
	public static function is_left_out_item( $source_type, $source_id ) {
		if ( 0 !== strpos( (string) $source_type, 'post:' ) || ! ctype_digit( (string) $source_id ) ) {
			return false;
		}
		return self::is_excluded( (int) $source_id );
	}

	/**
	 * The ids among $ids that are left out (posts and their meta are read in two queries).
	 *
	 * @param int[] $ids Post ids.
	 * @return int[]
	 */
	public static function excluded_ids( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, true );
		} elseif ( function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $ids );
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( self::is_excluded( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * How a post stands: 'box' (its box is ticked), 'rule' (left out by the
	 * qcld_wpbot_core/kb_post_excluded filter while its box is not ticked) or '' (included).
	 * The editor box and the list tables' post state both read this.
	 *
	 * @param \WP_Post|object|int $post Post or post id.
	 * @return string
	 */
	public static function state( $post ) {
		$id = is_object( $post ) ? ( isset( $post->ID ) ? (int) $post->ID : 0 ) : (int) $post;
		if ( $id <= 0 ) {
			return '';
		}
		if ( self::is_excluded( $post ) ) {
			return self::is_flagged( $id ) ? 'box' : 'rule';
		}
		return '';
	}

	/**
	 * Capability needed to leave a post out or include it again (checked with the post id).
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function capability( $post_id = 0 ) {
		/**
		 * Capability needed to change a post's "Leave out of the chatbot's knowledge base" box,
		 * checked with current_user_can( $capability, $post_id ). Default: edit_post.
		 *
		 * @param string $capability Capability.
		 * @param int    $post_id    Post id.
		 */
		$cap = (string) apply_filters( 'qcld_wpbot_core/kb_exclude_capability', 'edit_post', (int) $post_id );
		return '' !== $cap ? $cap : 'edit_post';
	}

	/**
	 * Whether the current user may leave the post out or include it again.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function can_change( $post_id ) {
		return (bool) current_user_can( self::capability( (int) $post_id ), (int) $post_id );
	}

	/**
	 * Posts whose box is ticked, for a "Left out" list (hosts and modules). Posts left out only by
	 * the qcld_wpbot_core/kb_post_excluded filter are not listed.
	 *
	 * @param array $args post_type (string or list; default every type the knowledge base reads),
	 *                    per_page (default 50, at most 200), page (default 1).
	 * @return array[] Each: id, title, post_type, status, url, edit_link ('' when the user may not edit it).
	 */
	public static function excluded_posts( array $args = array() ) {
		$types = Kb_Sources::post_types();
		if ( isset( $args['post_type'] ) ) {
			$types = array_values( array_intersect( array_map( 'sanitize_key', (array) $args['post_type'] ), $types ) );
		}
		if ( array() === $types ) {
			return array();
		}
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 200, (int) $args['per_page'] ) ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$ids      = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'any',
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few posts carry the flag.
				'meta_value'       => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
				'posts_per_page'   => $per_page,
				'offset'           => ( $page - 1 ) * $per_page,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		$out      = array();
		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			$edit  = function_exists( 'get_edit_post_link' ) && self::can_change( (int) $post->ID ) ? (string) get_edit_post_link( (int) $post->ID, 'raw' ) : '';
			$out[] = array(
				'id'        => (int) $post->ID,
				'title'     => (string) get_the_title( $post ),
				'post_type' => (string) $post->post_type,
				'status'    => (string) $post->post_status,
				'url'       => (string) get_permalink( $post ),
				'edit_link' => $edit,
			);
		}
		return $out;
	}

	/**
	 * Remove a post's knowledge item, if it has one.
	 *
	 * @param \WP_Post|object $post Post.
	 * @return bool Whether an item was removed.
	 */
	public static function remove( $post ) {
		$source = 'post:' . $post->post_type;
		if ( Kb_Store::remove( $source, (string) $post->ID ) ) {
			Kb_Sources::removed( $source, (string) $post->ID );
			return true;
		}
		return false;
	}

	/**
	 * Register the meta for the post types the knowledge base reads (REST: the block editor and apps).
	 *
	 * @return void
	 */
	public static function register_meta() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}
		foreach ( Kb_Sources::post_types() as $type ) {
			add_filter( 'rest_pre_insert_' . $type, array( __CLASS__, 'rest_pending' ), 10, 2 );
			register_post_meta(
				$type,
				self::META,
				array(
					'type'              => 'boolean',
					'single'            => true,
					'default'           => false,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize' ),
					'auth_callback'     => array( __CLASS__, 'can_edit' ),
					'description'       => __( 'Leave out of the chatbot\'s knowledge base', 'chatbot' ),
				)
			);
		}
	}

	/**
	 * Stored value: '1' or ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize( $value ) {
		return ( true === $value || 1 === $value || in_array( (string) $value, array( '1', 'true', 'yes', 'on' ), true ) ) ? '1' : '';
	}

	/**
	 * Meta auth callback: the user may change the post's box (can_change()).
	 *
	 * @param bool   $allowed  Allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post id.
	 * @return bool
	 */
	public static function can_edit( $allowed = false, $meta_key = '', $post_id = 0 ) {
		return self::can_change( (int) $post_id );
	}

	/**
	 * Add the editor box (sidebar; the block editor shows it under "Meta Boxes").
	 *
	 * @return void
	 */
	public static function add_box() {
		$types = Kb_Sources::post_types();
		if ( array() === $types ) {
			return;
		}
		add_meta_box( 'qcld-wpbot-kb-exclude', __( 'Chatbot knowledge base', 'chatbot' ), array( __CLASS__, 'render_box' ), $types, 'side', 'low' );
	}

	/**
	 * Print the editor box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function render_box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$state   = self::state( $post );
		$checked = 'box' === $state;
		?>
		<p style="margin:0;">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::FIELD ); ?>" value="1" <?php checked( $checked ); ?> />
				<?php esc_html_e( 'Leave out of the chatbot\'s knowledge base', 'chatbot' ); ?>
			</label>
		</p>
		<p class="description" style="margin:6px 0 0;"><?php esc_html_e( 'It stays published; the chatbot does not use it to answer.', 'chatbot' ); ?></p>
		<?php if ( 'rule' === $state ) : ?>
			<p class="description" style="margin:6px 0 0;"><?php esc_html_e( 'A rule on this site leaves it out of the chatbot\'s knowledge base.', 'chatbot' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save the editor box (classic editor, and the block editor's meta box request).
	 *
	 * @param int $post_id Post id.
	 * @return bool Whether the box was saved.
	 */
	public static function on_save( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is checked here.
		if ( ! isset( $_POST[ self::NONCE ] ) ) {
			return false;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return false;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return false;
		}
		if ( ! self::can_change( (int) $post_id ) ) {
			return false;
		}
		$exclude = isset( $_POST[ self::FIELD ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( self::is_flagged( (int) $post_id ) === $exclude ) {
			// Unchanged: no meta hook runs. A ticked box still removes an item stored since (after_save() also does).
			if ( $exclude ) {
				$post = get_post( (int) $post_id );
				if ( $post ) {
					self::remove( $post );
				}
			}
			return true;
		}
		self::set( (int) $post_id, $exclude );
		return true;
	}

	/**
	 * Whether the post's own box is ticked (the meta only, without the filter).
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function is_flagged( $post_id ) {
		return '1' === (string) get_post_meta( (int) $post_id, self::META, true );
	}

	/**
	 * Add the bulk actions to the list tables of the post types the knowledge base reads.
	 *
	 * @return void
	 */
	public static function add_bulk_actions() {
		foreach ( Kb_Sources::post_types() as $type ) {
			add_filter( 'bulk_actions-edit-' . $type, array( __CLASS__, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		}
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions                   = (array) $actions;
		$actions[ self::BULK_OUT ] = __( 'Leave out of the chatbot\'s knowledge base', 'chatbot' );
		$actions[ self::BULK_IN ]  = __( 'Include in the chatbot\'s knowledge base', 'chatbot' );
		return $actions;
	}

	/**
	 * Run a bulk action (WordPress checked the list's nonce before).
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Post ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::BULK_OUT !== $action && self::BULK_IN !== $action ) {
			return $redirect;
		}
		$exclude = self::BULK_OUT === $action;
		$done    = 0;
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 && self::can_change( $id ) ) {
				if ( self::is_flagged( $id ) !== $exclude ) {
					self::set( $id, $exclude );
				} elseif ( $exclude ) {
					$post = get_post( $id );
					if ( $post ) {
						self::remove( $post );
					}
				}
				++$done;
			}
		}
		return add_query_arg( self::DONE_ARG, ( $exclude ? 'out' : 'in' ) . '-' . $done, $redirect );
	}

	/**
	 * Notice after a bulk action (WordPress list screen, not a WPBot page).
	 *
	 * @return void
	 */
	public static function bulk_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$done = isset( $_GET[ self::DONE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::DONE_ARG ] ) ) : '';
		if ( 1 !== preg_match( '/^(out|in)-(\d+)$/', $done, $match ) ) {
			return;
		}
		$count = (int) $match[2];
		if ( 'out' === $match[1] ) {
			/* translators: %d: number of posts. */
			$message = sprintf( _n( '%d item is left out of the chatbot\'s knowledge base.', '%d items are left out of the chatbot\'s knowledge base.', $count, 'chatbot' ), $count );
		} else {
			/* translators: %d: number of posts. */
			$message = sprintf( _n( '%d item is included in the chatbot\'s knowledge base again.', '%d items are included in the chatbot\'s knowledge base again.', $count, 'chatbot' ), $count );
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * "Left out of the chatbot's knowledge base" beside the title in the list tables (state()).
	 *
	 * @param string[] $states States.
	 * @param \WP_Post $post   Post.
	 * @return string[]
	 */
	public static function post_states( $states, $post ) {
		$states = (array) $states;
		if ( is_object( $post ) && isset( $post->post_type ) && in_array( $post->post_type, Kb_Sources::post_types(), true ) && '' !== self::state( $post ) ) {
			$states['qcld_wpbot_kb_exclude'] = __( 'Left out of the chatbot\'s knowledge base', 'chatbot' );
		}
		return $states;
	}

	/**
	 * Remove the bulk notice argument from the address after showing it.
	 *
	 * @param string[] $args Arguments.
	 * @return string[]
	 */
	public static function removable_args( $args ) {
		$args   = (array) $args;
		$args[] = self::DONE_ARG;
		return $args;
	}
}
