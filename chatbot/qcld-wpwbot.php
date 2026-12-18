<?php
/**
 * Plugin Name: AI ChatBot - WPBot
 * Plugin URI: https://www.wpbot.pro/
 * Description: ChatBot is a native WordPress ChatBot plugin to provide live chat support and lead generation
 * Donate link: https://www.wpbot.pro/
 * Version: 9.9.6
 * @author    QuantumCloud
 * Author: ChatBot for WordPress - WPBot
 * Author URI: https://www.wpbot.pro/
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * Text Domain: chatbot
 * Domain Path: /languages
 * License: GPL2
 */



if (!defined('ABSPATH')) exit; // Exit if accessed directly.

// WPBot Free and WoowBot Free are one code base (WoowBot plan 4.3): WoowBot Free is this file built
// as qcld-woowbot.php. Either one steps aside while a Pro plugin of either brand (qcld-wpwbot.php) is
// active, as WPBot Free always has; WoowBot Free also steps aside for WPBot Free, and the one loaded
// second steps aside for the one already running. Running both would declare the same classes twice.
if ( ! function_exists( 'is_plugin_active' ) ) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$qcld_free_brand  = ( 'qcld-woowbot.php' === basename( __FILE__ ) ) ? 'woowbot' : 'wpbot';
$qcld_free_yields = '';
if ( defined( 'QCLD_WPBOT_FREE_FILE' ) ) {
    $qcld_free_yields = plugin_basename( QCLD_WPBOT_FREE_FILE );
}
$active_plugins = (array) get_option( 'active_plugins', array() );
if ( is_multisite() ) {
    $active_plugins = array_merge( $active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
}
$current_plugin = plugin_basename( __FILE__ );
foreach ( $active_plugins as $plugin ) {
    if ( '' === $qcld_free_yields && $plugin !== $current_plugin && basename( $plugin ) === 'qcld-wpwbot.php' ) {
        $qcld_free_yields = $plugin;
    }
}
// Also step aside in the request that activates a Pro plugin (or, for WoowBot Free, WPBot Free).
if ( '' === $qcld_free_yields && isset( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, to stay out of the way.
    $qcld_free_activating = array();
    if ( 'activate' === $_REQUEST['action'] && isset( $_REQUEST['plugin'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $qcld_free_activating = array( sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    } elseif ( 'activate-selected' === $_REQUEST['action'] && isset( $_POST['checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
        $qcld_free_activating = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['checked'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
    }
    foreach ( $qcld_free_activating as $plugin ) {
        if ( '' === $qcld_free_yields && $plugin !== $current_plugin && basename( $plugin ) === 'qcld-wpwbot.php' ) {
            $qcld_free_yields = $plugin;
        }
    }
}
if ( '' !== $qcld_free_yields ) {
    // Another brand (WoowBot plan 4.6): only one may be active. Activation is refused with a message,
    // and a site that has both active is told which one runs.
    $qcld_other_brand = ( 0 === strpos( $qcld_free_yields, 'woowbot' ) ) ? 'woowbot' : 'wpbot';
    if ( $qcld_other_brand !== $qcld_free_brand ) {
        $qcld_free_names = array( 'woowbot' => 'WoowBot', 'wpbot' => 'WPBot' );
        $qcld_free_text  = sprintf(
            /* translators: 1: this plugin (WoowBot or WPBot), 2: the plugin that is active. */
            __( '%1$s Free cannot run while %2$s is active: they share their settings and code, so only one brand may be active. Deactivate %2$s first if you want to switch; all your settings are kept.', 'chatbot' ),
            $qcld_free_names[ $qcld_free_brand ],
            $qcld_free_names[ $qcld_other_brand ]
        );
        register_activation_hook(
            __FILE__,
            static function () use ( $qcld_free_text ) {
                wp_die( esc_html( $qcld_free_text ), esc_html__( 'Plugin not activated', 'chatbot' ), array( 'back_link' => true ) );
            }
        );
        add_action(
            'admin_notices',
            static function () use ( $qcld_free_text ) {
                if ( current_user_can( 'activate_plugins' ) ) {
                    echo '<div class="notice notice-warning"><p>' . esc_html( $qcld_free_text ) . '</p></div>';
                }
            }
        );
    }
    return;
}
// Admin speed: the options WPBot reads on every admin page come with one query, before anything reads them;
// add-ons ask it which screen this is, so their files load only where they are used (owner, 14 December 2026).
require_once __DIR__ . '/includes/class-qcld-wpbot-admin-speed.php';
QCLD_WPBot_Admin_Speed::prime();
define( 'QCLD_WPBOT_FREE_FILE', __FILE__ );
if ( ! defined( 'QCLD_WPBOT_BRAND' ) ) {
    define( 'QCLD_WPBOT_BRAND', $qcld_free_brand );
}
// WoowBot Free: AI Studio, Woo Insights, WooCommerce required, settings from WoowBot 6.x (woowbot/).
if ( 'woowbot' === QCLD_WPBOT_BRAND && file_exists( __DIR__ . '/woowbot/woowbot.php' ) ) {
    require_once __DIR__ . '/woowbot/woowbot.php';
}

if ( ! defined( 'QCLD_wpCHATBOT_VERSION' ) ) {
    define('QCLD_wpCHATBOT_VERSION', '9.9.6');
}
if ( ! defined( 'QCLD_wpCHATBOT_REQUIRED_wpCOMMERCE_VERSION' ) ) {
    define('QCLD_wpCHATBOT_REQUIRED_wpCOMMERCE_VERSION', 2.2);
}
if ( ! defined( 'QCLD_wpCHATBOT_PLUGIN_DIR_PATH' ) ) {
    define('QCLD_wpCHATBOT_PLUGIN_DIR_PATH', plugin_dir_path(__FILE__));
}
if ( ! defined( 'QCLD_wpCHATBOT_PLUGIN_URL' ) ) {
    define('QCLD_wpCHATBOT_PLUGIN_URL', plugin_dir_url(__FILE__));
}
if ( ! defined( 'QCLD_wpCHATBOT_IMG_URL' ) ) {
    define('QCLD_wpCHATBOT_IMG_URL', QCLD_wpCHATBOT_PLUGIN_URL . "images/");
}
if ( ! defined( 'QCLD_wpCHATBOT_IMG_ABSOLUTE_PATH' ) ) {
    define('QCLD_wpCHATBOT_IMG_ABSOLUTE_PATH', plugin_dir_path(__FILE__) . "images");
}
if ( ! defined( 'QCLD_wpCHATBOT_INDEX_TABLE' ) ) {
    define('QCLD_wpCHATBOT_INDEX_TABLE', 'wpwbot_index');
}



//define('QCLD_wpCHATBOT_CACHE_TABLE', 'wpwbot_cache');

if ( ! defined( 'QCLD_wpCHATBOT_GC_DIRNAME' ) ) {
    $gcdirpath = __DIR__.'/../../wpbot-dfv2-client';
    define('QCLD_wpCHATBOT_GC_DIRNAME', $gcdirpath);
}
if ( ! defined( 'QCLD_wpCHATBOT_GC_ROOT' ) ) {
    $wpcontentpath = __DIR__.'/../../';
    define('QCLD_wpCHATBOT_GC_ROOT', $wpcontentpath);
}

// AI spend helpers: every direct AI call goes through the spend meter (WPBot Core limits).
require_once __DIR__ . '/includes/ai-spend/ai-spend.php';
// The logo in every WPBot admin header (qcld_wpbot_brand_logo_url), same as WPBot Pro.
require_once __DIR__ . '/includes/wpbot-brand.php';
require_once __DIR__ . '/includes/settings-field-guard.php';
// Reply texts, mail display names and the relevant pages list (session review, 30 November 2026).
require_once __DIR__ . '/includes/chat-text-helpers.php';
// Error log: errors in any file of this plugin are WPBot's (also when another WPBot plugin's WPBot Core copy runs).
add_filter(
	'qcld_wpbot_core/error_paths',
	static function ( $paths ) {
		$paths[] = __DIR__;
		return $paths;
	}
);
require_once("qcld-wpwbot-search.php");
// Off-grid mode: the legacy AI endpoints answer before any provider code runs.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-offgrid-gate.php';
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/class-qcld-bot-rag.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/openai/qcld-bot-openai.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/openrouter/qcld-bot-openrouter.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/mistral/qcld-bot-mistral.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/gemini/qcld-bot-gemini.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/grok/qcld-bot-grok.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/claude/qcld-bot-claude.php");
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/integration/deepseek/qcld-bot-deekseekai.php");
if ( is_admin() ) {
    // What WPBot Pro adds: one catalogue for the menu meter, the Plugins page and every Pro teaser.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-free-pro-catalogue.php';
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-free-social-pro-preview.php';
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-free-settings-pro-tab.php';
    require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."class-qc-free-plugin-upgrade-notice.php");
    // Other plugins' admin notices stay off WPBot's own screens.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-admin-notice-guard.php';
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-menu-order.php';
    // AI / Settings on WPBot > Permissions (roles other than administrators), same as WPBot Pro.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-qcld-wpbot-ai-settings-access.php';
    // AI / Settings > Providers: features that keep API keys of their own (AI Writer, SEO & AI Search, Social).
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-qcld-wpbot-module-keys-notice.php';
    // Search settings and pages (band button, Ctrl+K / Cmd+K on WPBot pages), same as WPBot Pro.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-qcld-wpbot-settings-search.php';
    // WPBot Core's shared checkboxes on the ChatBot screens opened from the ChatBot tabs.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/ui-controls.php';
    // Help (a section per feature) and Get Support in the WPBot menu, above Upgrade to Pro.
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/class-wpbot-free-help.php';
    QCLD_WPBot_Admin_Notice_Guard::init( QCLD_wpCHATBOT_PLUGIN_DIR_PATH );
    require_once("class-plugin-deactivate-feedback.php");
    require_once("qc-support-promo-page/class-qc-support-promo-page.php");
}
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."/functions.php");
// Features page switches for AI Writer, SEO & AI Search, AI Marketing, Site Insight and Asset Cache
// (Off-grid round 1): a module that is switched off is not loaded at all.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-module-switches.php';
// WPBot Core on its own, so the chatbot keeps it in packages without AI Writer, SEO, Social or AI Marketing.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-core.php';
// WPBot Asset Cache (Settings > Performance): synced core module and the WPBot Free adapter.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-asset-optimizer.php';
// Chatbot core module (conversation engine, REST, sessions, launcher); after the early exit above, so it never runs next to WPBot Pro.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-chatbot.php';
// Live chat in WPBot Free (22 November 2026): the switch-on strip and what WPBot Pro adds.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-live-chat.php';
// Help Center (synced core module, PHP 7.4+): off until switched on from the Features page.
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-help-center.php' ) ) {
    require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-help-center.php';
}
// Visitors see a friendly message, not the provider's raw error, when an AI provider fails.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-ai-friendly-errors.php';
// WPBot's admin notices show only on WPBot pages (owner, 13 December 2026).
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-notice-scope.php';
QCLD_WPBot_Notice_Scope::init( QCLD_wpCHATBOT_PLUGIN_DIR_PATH );
// Fine-grained notification emails (AI / Settings → Notifications): the same files as WPBot Pro, so the
// choices carry over on upgrade; the list is trimmed to what WPBot Free sends (owner, 24 November 2026).
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-notification-catalog.php';
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-notification-settings.php';
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-notification-gate.php';
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-notifications.php';
QCLD_WPBot_Notification_Settings::hook();
// One sender for every WPBot email (lead capture plan, step 3): From, From name and Reply-To in Notifications.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-email-sender.php';
QCLD_WPBot_Email_Sender::hook();
QCLD_WPBot_Notification_Gate::hook();
register_deactivation_hook( __FILE__, array( 'QCLD_WPBot_Notification_Gate', 'unschedule' ) );
// AI provider keys: settings screens show a mask, never the saved key.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-api-key-fields.php';
// Admin theme (shared QuantumCloud module): Light, Dark, Match device or Classic, per user.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-admin-theme-host.php';
// WPBot Core's admin design: links, palette and page heads for WPBot Free.
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-design.php';
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-ai-answer-scope.php';
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-ai-bridge-host.php';
require_once('qcld_df_api.php');
require_once('includes/class-wpbot-gc-download.php');
require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/class-common-function.php");
require_once('includes/class-response-list.php');
require_once('qc-rating-feature/qc-rating-class.php');
// if ( is_admin() ) {
//     require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . '/inc/parsedown.php' );
//     require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . '/inc/qcld-floating-openai-style-filter.php' );
//     require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . '/inc/qcld_openai_floating_content.php' );
// }

// Built-in Chat Sessions & Analytics module.
// Defers to the Pro addon automatically when it's active.
require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/chat-sessions/wpbot-chat-sessions.php' );


// Automator is removed: its data is deleted once after the update (owner, 2 December 2026).
require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-qcld-wpbot-automator-cleanup.php';
QCLD_WPBot_Automator_Cleanup::hook();
/**
 * Whether this request is a plain front-end page view (not admin, AJAX, REST, cron, CLI or a form POST).
 */
if ( ! function_exists( 'qcld_wpbot_is_front_page_view' ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
function qcld_wpbot_is_front_page_view() {
    if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
        return false;
    }
    if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
        return false;
    }
    $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    return false === strpos( $uri, '/' . rest_get_url_prefix() . '/' ) && ! isset( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
}
// The old WPBot AI SEO & Marketing module (Content Generator + SEO Analyzer) is retired:
// AI Writer replaces the Content Generator and SEO & AI Search the SEO Analyzer. It loads
// only when AI Writer is not bundled (includes/ai-writer, PHP 7.4+).
if ( ! qcld_wpbot_is_front_page_view() && ! file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/ai-writer/ai-writer.php' ) && file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/ai-wpbot-seo-marketing/ai-wpbot-seo-marketing.php' ) ) {
    require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/ai-wpbot-seo-marketing/ai-wpbot-seo-marketing.php' );
}
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-insights.php' ) ) {
    require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-insights.php' );
}
// SEO & AI Search (synced WPBot Core + core module, PHP 7.4+). Replaces the old SEO Analyzer.
// Also loads on the front end: head tags, schema, redirects, the 404 log and llms.txt.
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-seo-ai-search.php' ) ) {
    require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-seo-ai-search.php' );
}
// AI Writer (synced core module on WPBot Core, PHP 7.4+). Replaces the old AI Content Generator.
// Also loads on the front end: structured data and the download box of published articles.
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-ai-writer.php' ) ) {
    require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-ai-writer.php' );
}
// WPBot Social (synced core module on WPBot Core, PHP 7.4+): schedule and publish posts to
// Facebook, Instagram, Threads, Google Business Profile and Telegram. Admin screens, REST
// and cron; nothing is printed on the front end.
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-social.php' ) ) {
    require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-social.php' );
}
/**
 * Main Class.
 */

if ( ! class_exists( 'qcld_wb_Chatbot_free', false ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
class qcld_wb_Chatbot_free
{
    private $id = 'wpbot';
    private static $instance;
	public $mysql_version = '';
    public $promotion;
    public $response_list;
    
    /**
     *  Get Instance creates a singleton class that's cached to stop duplicate instances
     */
    public static function qcld_wb_chatbot_get_instance()
    {
        if (!self::$instance) {
            self::$instance = new self();
            self::$instance->qcld_wb_chatbot_init();
        }
        return self::$instance;
    }
    /**
     *  Construct empty on purpose
     */
    private function __construct()
    {
    }
    /**
     *  Init behaves like, and replaces, construct
     */
    public function qcld_wb_chatbot_init()
    {
        // Check if wpCommerce is active, and is required wpCommerce version.
        /*if (!class_exists('wpCommerce') || version_compare(get_option('wpcommerce_db_version'), QCLD_wpCHATBOT_REQUIRED_wpCOMMERCE_VERSION, '<')) {
            add_action('admin_notices', array($this, 'wpcommerce_inactive_notice_for_wp_chatbot'));
            return;
        }*/
        add_action('admin_menu', array($this, 'qcld_wb_chatbot_admin_menu'));
        add_action( 'admin_menu', array( $this, 'title_for_hidden_pages' ), PHP_INT_MAX );
        add_filter('parent_file', array($this, 'set_parent_menu_active'));
        add_filter('submenu_file', array($this, 'set_submenu_active'));
        // The chatbot module's pages (Train, Features) live in the ChatBot menu, not the WordPress menu.
        add_filter( 'qcld_wpbot_chat/wp_menu_items', '__return_false' );
        add_action( 'qcld_wpbot_chat/admin_page_header', array( $this, 'render_unified_header' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_module_page_styles' ) );
        // AI Settings (chatbot module, round R2): the header and the knowledge base screens. The AI setup
        // wizard is the chatbot module's own (Admin\Ai_Wizard, owner, 4 December 2026).
        add_action( 'qcld_wpbot_chat/ai_settings_header', array( $this, 'ai_settings_header' ) );
        add_action( 'qcld_wpbot_chat/ai_settings_knowledge', array( $this, 'ai_settings_knowledge' ) );
        add_action( 'qcld_wpbot_chat/ai_settings_known', array( $this, 'ai_settings_known' ) );
        
        if ((!empty($_GET["page"])) && in_array($_GET["page"], array("wpbot", "wpbot-panel"), true)) {
            add_action('admin_init', array($this, 'qcld_wb_chatbot_save_options'));
        }

        $wpbot_admin_pages = array(
            'wpbot',
            'wpbot-panel',
            'wbcs-botsessions-page',
            'simple-text-response',
            'email-subscription',
            'wpbot_support_page',
            'wpbot_help_page',
            'wpbot_openAi',
            'wpbot_ai_actions',
        );

        if (is_admin() && !empty($_GET["page"]) && in_array($_GET["page"], $wpbot_admin_pages, true)) {
            add_action('admin_enqueue_scripts', array($this, 'qcld_wb_chatbot_admin_scripts'));
            if (get_option('wp_chatbot_index_count') <= 0 && get_option('qlcd_wp_chatbot_search_option') == 'advanced') {
                add_action('admin_notices', array($this, 'admin_notice_reindex'));
            }
        }

		//loading frontend scripts
		add_action('wp', array($this, 'qcld_wpchatbot_init_fnc'));
		add_action('init', array($this, 'qcld_wpchatbot_init2_fnc'));
		
		
    }
	
	
	
	public function qcld_wpchatbot_init_fnc(){
		if (!is_admin() && get_option('disable_wp_chatbot') != 1 && qcld_wpbot_free_may_load()) {
            add_action('wp_enqueue_scripts', array($this, 'qcld_wb_chatbot_frontend_scripts'));
        }
	}
	public function qcld_register_ai_form_cpt() {
		$args = array(
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => 'wpbot', // under WPBot menu
			'label'  => 'AI Form Entries',
			'supports' => array('title', 'custom-fields')
		);
		register_post_type('wpbot_form_entry', $args);
	}
	public function qcld_wpchatbot_init2_fnc(){
		$this->qcld_register_ai_form_cpt();
        global $wpdb;
		if( is_admin() ){

            $content = $wpdb->db_server_info();
			if ( empty( $content ) ) {
				return;
			}

            $mysql_server_info = $content;

            // Check for the MariaDB.
            $is_mariadb = false;
			if ( ! empty( $mysql_server_info ) && strpos( strtolower( $mysql_server_info ), 'maria' ) !== false ) {
				$is_mariadb = true;
			}
			
			preg_match_all('/\d+\.\d+/', $content, $matches);
            
            if( !empty( $matches ) && isset( $matches[0] ) && !empty( $matches[0] ) && is_array( $matches[0] ) && ! $is_mariadb ){
                $versions = $matches[0];
                $notice = true;
                foreach( $versions as $version ){
                    if (version_compare($version, '5.5', '>')) {
                        $this->mysql_version = $version;
                        $notice = false;
                    }else{
                        $this->mysql_version = $version;
                    }
                }

                if( $notice ){
                    add_action('admin_notices', array($this, 'mysql_version_notice') );
                }

            }
			
        }
	}
	
	public function mysql_version_notice(){
        $class="notice notice-error is-dismissible qc-notice-error";
        $message = "Your server's MySQL version is **".$this->mysql_version."**. MySQL version 5.6+ is required for Simple Text Responses to work. Please contact your hosting support to upgrade the MySQL to the latest version.";
        printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) ); 
    }
	
    /**
     * Add a submenu item to the wpCommerce menu
     */
    public function qcld_wb_chatbot_admin_menu()
    {
       /* add_submenu_page('wpcommerce',
            __('wpwBot Pro', 'chatbot'),
            __('wpwBot Pro', 'chatbot'),
            'manage_wpcommerce',
            $this->id,
            array($this, 'qcld_wb_chatbot_admin_page'));*/
		if( get_option( 'qc_bot_str_allow_author_editor' ) == 1 ){
			$capability =	'publish_posts';
		}else{
			$capability =	'manage_options';
		}
        // AI / Settings is the WPBot menu's first page. Who may open it is set on WPBot > Permissions
        // (QCLD_WPBot_AI_Settings_Access, same as WPBot Pro); without the grid, administrators only.
        $ai_settings_capability = class_exists( 'QCLD_WPBot_AI_Settings_Access' ) ? QCLD_WPBot_AI_Settings_Access::menu_capability() : 'manage_options';
        // The menu reads just "WPBot" (owner, 10 December 2026: "change WPBot - growth dashboard to just WPBot in WP menu").
        add_menu_page( esc_html( 'WPBot' ), esc_html( 'WPBot' ), $ai_settings_capability, 'wpbot_openAi', 'wpbot_openAi_setting_func', 'dashicons-format-status', 6 );
        $ai_settings_hook = add_submenu_page( 'wpbot_openAi', esc_html__( 'AI / Settings', 'chatbot' ), esc_html__( 'AI / Settings', 'chatbot' ), $ai_settings_capability, 'wpbot_openAi', 'wpbot_openAi_setting_func' );
        if ( $ai_settings_hook && class_exists( 'QCLD_WPBot_AI_Settings_Access' ) ) {
            add_action( 'load-' . $ai_settings_hook, array( 'QCLD_WPBot_AI_Settings_Access', 'load_page' ) );
        }
		// Open Train questions and changes waiting for approval show as a count on "ChatBot".
		$chatbot_label = esc_html( 'ChatBot' );
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Admin\\Admin_Pages' ) ) {
			$chatbot_label .= \QuantumCloud\Chatbot\Admin\Admin_Pages::badge( \QuantumCloud\Chatbot\Admin\Admin_Pages::train_count() );
		}
		add_submenu_page( 'wpbot_openAi', esc_html('ChatBot'), $chatbot_label, 'manage_options', 'wpbot-panel', array($this, 'qcld_wb_chatbot_admin_page_settings') );
		add_submenu_page( '', esc_html('ChatBot'), esc_html('ChatBot'), 'manage_options', 'wpbot', array($this, 'qcld_wb_chatbot_admin_page_settings') );

        $content_gen_callback = function_exists( 'qcld_wpbot_ai_seo_content_generator_page' )
            ? 'qcld_wpbot_ai_seo_content_generator_page'
            : array( $this, 'qcld_wb_chatbot_content_generator_page' );

        add_submenu_page(
            'wpbot_openAi',
            esc_html__( 'AI Content Generator', 'chatbot' ),
            esc_html__( 'AI Content Generator', 'chatbot' ),
            'manage_options',
            'wpbot-ai-content-generator',
            $content_gen_callback
        );
        
		// The following items have moved into General Settings as top Tabs:
		// Registered with parent '' so individual pages work cleanly via direct URL & capability check,
		// without cluttering the WordPress sidebar submenu.
		if ( function_exists( 'qc_wpbot_cs_tabbed_wrapper' ) ) {
			add_submenu_page( '', esc_html('Chat Sessions'), esc_html('Chat Sessions'), $capability, 'wbcs-botsessions-page', array( $this, 'qcld_wb_chatbot_chat_sessions_page' ) );
		}

		add_submenu_page( '', esc_html('AI Actions'), esc_html('AI Actions'), 'manage_options', 'wpbot_ai_actions', array( $this, 'qcld_wb_chatbot_ai_actions_page' ) );

		$hook = add_submenu_page( '', esc_html('Simple Text Responses'), esc_html('Simple Text Responses'), $capability, 'simple-text-response', array($this, 'qcld_wb_chatbot_admin_str') );
        add_action( "load-$hook", [ $this, 'screen_option' ] );

        add_submenu_page( '', esc_html('User Data'), esc_html('User Data'), 'manage_options', 'email-subscription', array($this, 'qcld_wb_chatbot_admin_page1') );
		
		add_submenu_page( '', esc_html('Get Support'), esc_html('Get Support'), 'manage_options', 'wpbot_support_page', array( $this, 'qcld_wb_chatbot_support_page' ) );
		
		add_submenu_page( '', esc_html('Help and Debugging'), esc_html('Help and Debugging'), 'manage_options', 'wpbot_help_page', array( $this, 'qcld_wb_chatbot_help_page' ) );
    }

    /**
	 * Title for pages registered without a sidebar entry (parent ''). WordPress only finds titles
	 * of pages in the sidebar, so the admin header passed null to strip_tags() on these pages.
	 *
	 * @return void
	 */
	public function title_for_hidden_pages() {
		global $title, $submenu;
		if ( ! empty( $title ) || empty( $_GET['page'] ) || empty( $submenu[''] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( (array) $submenu[''] as $item ) {
			if ( isset( $item[2], $item[3] ) && $page === $item[2] ) {
				$title = wp_strip_all_tags( (string) $item[3] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin header reads it.
				return;
			}
		}
	}

    public function qcld_wb_chatbot_content_generator_page() {
        if ( function_exists( 'qcld_wpbot_ai_seo_content_generator_page' ) ) {
            qcld_wpbot_ai_seo_content_generator_page();
            return;
        }
        $this->qcld_wb_chatbot_render_ai_app_page(
            array(
                'wrap_class' => 'qcld-wpbot-ai-content-generator-page',
                'icon'       => 'dashicons-edit-page',
                'title'      => __( 'AI Content Generator', 'chatbot' ),
                'text'       => __( 'Write SEO-ready blog posts with AI and publish them to WordPress in one click.', 'chatbot' ),
            )
        );
    }


    /**
     * Shared page shell for the WPBot AI app pages (WPBot header, hero and React mount point).
     *
     * @param array $args wrap_class, icon, title, text.
     */
    private function qcld_wb_chatbot_render_ai_app_page( $args ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'chatbot' ) );
        }

        ?>
        <div class="wrap qcld-main-wrapper <?php echo esc_attr( $args['wrap_class'] ); ?>">
            <div class="qcld-wp-chatbot-wrap-header-aisection">
                <div class="qcld-wp-chatbot-wrap-header">
                    <div class="qcld-wp-chatbot-wrap-header-logo">
                        <a href="#" class="qcld-wp-chatbot-wrap-site__logo"><img src="<?php echo esc_url( qcld_wpbot_brand_logo_url() ); ?>" alt="WPBot"> <?php esc_html_e( 'WPBot Control Panel', 'chatbot' ); ?></a>
                        <p><strong><?php esc_html_e( 'Core Version:', 'chatbot' ); ?></strong> v<?php echo esc_html( QCLD_wpCHATBOT_VERSION ); ?></p>
                    </div>
                    <ul class="qcld-wp-chatbot-wrap-version-wrapper">
                    </ul>
                </div>
            </div>

            <div class="qcld_aime-studio">
                <div class="qcld_aime-hero">
                    <div class="qcld_aime-hero__main">
                        <span class="qcld_aime-hero__icon"><span class="dashicons <?php echo esc_attr( $args['icon'] ); ?>"></span></span>
                        <div>
                            <span class="qcld_aime-hero__eyebrow"><?php esc_html_e( 'WPBot AI', 'chatbot' ); ?></span>
                            <h2 class="qcld_aime-hero__title"><?php echo esc_html( $args['title'] ); ?></h2>
                            <p class="qcld_aime-hero__text"><?php echo esc_html( $args['text'] ); ?></p>
                        </div>
                    </div>
                    <div class="qcld_aime-hero__actions">
                        <a class="qcld_aime-hero__btn qcld_aime-hero__btn--ghost" href="<?php echo esc_url( 'https://www.wpbot.pro/help/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'chatbot' ); ?></a>
                        <a class="qcld_aime-hero__btn" href="<?php echo esc_url( admin_url( 'admin.php?page=wpbot_openAi' ) ); ?>"><?php esc_html_e( 'AI Settings', 'chatbot' ); ?></a>
                    </div>
                </div>
                <div id="qcld_aime-app" class="qcld_aime-dashboard-wrap"></div>
            </div>
        </div>
        <?php
    }
	
	function screen_option(){
        if( isset($_POST['wp_screen_options']) && !empty($_POST['wp_screen_options'])){
            $per_page_str = (int)$_POST['wp_screen_options']["value"];

        }else{
            $per_page_str = 20;
        }
        $option = 'per_page';
		$args   = [
			'label'   => 'Response',
			'default' => $per_page_str,
			'option'  => 'responses_per_page'
		];
		
		$this->response_list = new Response_list();
    }
	
	/**
	 * The header on AI Settings (no ChatBot menu: AI Settings has its own).
	 *
	 * @return void
	 */
	public function ai_settings_header() {
		$this->render_unified_header( 'wpbot_openAi', false );
	}

	/**
	 * The knowledge base screens in AI Settings > Knowledge Base.
	 *
	 * @return void
	 */
	public function ai_settings_knowledge() {
		require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/templates/rag.php';
	}

	/**
	 * The knowledge base content table in AI Settings > What the chatbot knows.
	 *
	 * @return void
	 */
	public function ai_settings_known() {
		$GLOBALS['qcld_wpbot_rag_view'] = 'known'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read by the template below.
		require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/templates/rag.php';
	}

	/**
	 * Slugs of the chatbot module's pages (Train, Features).
	 *
	 * @return string[]
	 */
	private function module_page_slugs() {
		return class_exists( '\\QuantumCloud\\Chatbot\\Admin\\Admin_Pages' ) ? \QuantumCloud\Chatbot\Admin\Admin_Pages::slugs() : array();
	}

	/**
	 * The WPBot header styles on the chatbot module's pages.
	 *
	 * @return void
	 */
	public function enqueue_module_page_styles() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page || ! in_array( $page, $this->module_page_slugs(), true ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'qlcd-wp-chatbot-admin-style', QCLD_wpCHATBOT_PLUGIN_URL . 'css/admin-style.css', array(), QCLD_wpCHATBOT_VERSION, 'screen' );
	}

	/**
	 * Keep WPBot menu highlighted when navigating through unified tab pages.
	 *
	 * @param string $parent_file The parent file slug.
	 * @return string
	 */
	public function set_parent_menu_active( $parent_file ) {
		global $plugin_page;
		$tabs_pages = array(
			'wpbot',
			'wpbot-panel',
			'wbcs-botsessions-page',
			'wpbot_ai_actions',
			'simple-text-response',
			'email-subscription',
			'wpbot_support_page',
			'wpbot_help_page',
			'wpbot_openAi',
			'wpbot-marketing',
			'wpbot-ai-content-generator',
		);
		$tabs_pages = array_merge( $tabs_pages, $this->module_page_slugs() );
		if ( in_array( $plugin_page, $tabs_pages, true ) ) {
			return 'wpbot_openAi';
		}
		return $parent_file;
	}

	/**
	 * Keep General Settings submenu highlighted when on any of the unified tab pages.
	 *
	 * @param string $submenu_file The submenu file slug.
	 * @return string
	 */
	public function set_submenu_active( $submenu_file ) {
		global $plugin_page;
		$tabs_pages = array(
			'wpbot',
			'wpbot-panel',
			'wbcs-botsessions-page',
			'wpbot_ai_actions',
			'simple-text-response',
			'email-subscription',
			'wpbot_support_page',
			'wpbot_help_page',
		);
		$tabs_pages = array_merge( $tabs_pages, $this->module_page_slugs() );
		if ( in_array( $plugin_page, $tabs_pages, true ) ) {
			return 'wpbot-panel';
		}
		return $submenu_file;
	}

	/**
	 * Configuration of unified tabs shown on top of WPBot pages.
	 *
	 * @return array
	 */
	public function get_unified_tabs() {
		if ( get_option( 'qc_bot_str_allow_author_editor' ) == 1 ) {
			$capability = 'publish_posts';
		} else {
			$capability = 'manage_options';
		}

		$tabs = array(
			'wpbot-panel' => array(
				'title'      => __( 'ChatBot Settings', 'chatbot' ),
				'url'        => admin_url( 'admin.php?page=wpbot-panel' ),
				'icon'       => 'dashicons-admin-generic',
				'capability' => 'manage_options',
			),
		);

		if ( function_exists( 'qc_wpbot_cs_tabbed_wrapper' ) ) {
			$tabs['wbcs-botsessions-page'] = array(
				'title'      => __( 'Chat Sessions', 'chatbot' ),
				'url'        => admin_url( 'admin.php?page=wbcs-botsessions-page' ),
				'icon'       => 'dashicons-format-chat',
				'capability' => $capability,
			);
		}
		$tabs['wpbot_ai_actions'] = array(
			'title'      => __( 'AI Actions', 'chatbot' ),
			'url'        => admin_url( 'admin.php?page=wpbot_ai_actions' ),
			'icon'       => 'dashicons-format-chat',
			'capability' => $capability,
		);
		// The chatbot module's pages (Train, Features) come right after AI Actions.
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Admin\\Admin_Pages' ) ) {
			foreach ( \QuantumCloud\Chatbot\Admin\Admin_Pages::pages() as $module_page ) {
				$tabs[ $module_page['slug'] ] = array(
					'title'      => $module_page['title'],
					'url'        => admin_url( 'admin.php?page=' . $module_page['slug'] ),
					'icon'       => $module_page['icon'],
					'capability' => $module_page['capability'],
					'count'      => $module_page['count'],
				);
			}
		}
		$tabs['simple-text-response'] = array(
			'title'      => __( 'Simple Text Responses', 'chatbot' ),
			'url'        => admin_url( 'admin.php?page=simple-text-response' ),
			'icon'       => 'dashicons-format-chat',
			'capability' => $capability,
		);

		// User Data is left out while no visitor details are collected or stored (same as WPBot Pro);
		// the page still opens by its address.
		if ( qcld_wpbot_user_data_in_use() ) {
			$tabs['email-subscription'] = array(
				'title'      => __( 'User Data', 'chatbot' ),
				'url'        => admin_url( 'admin.php?page=email-subscription' ),
				'icon'       => 'dashicons-admin-users',
				'capability' => 'manage_options',
			);
		}

		// Get Support and Help and Debugging are not ChatBot tabs (owner, 7 December 2026; WPBot Pro has
		// neither): Help and Get Support are in the WPBot menu, and both pages still open by their address.

		return $tabs;
	}

	/**
	 * Render unified top header and navigation tabs.
	 *
	 * @param string $active_slug The slug of the currently active tab.
	 * @return void
	 */
	public function render_unified_header( $active_slug = '', $show_tabs = true ) {
		static $rendered = false;
		if ( $rendered ) {
			return;
		}
		$rendered = true;

		if ( empty( $active_slug ) && isset( $_GET['page'] ) ) {
			$active_slug = sanitize_text_field( wp_unslash( $_GET['page'] ) );
		}
		if ( $active_slug === 'wpbot' ) {
			$active_slug = 'wpbot-panel';
		}

		$tabs        = $this->get_unified_tabs();
		$logo_url    = qcld_wpbot_brand_logo_url();
		$brand_title = 'WPBot - Growth Suite';
		$version     = defined( 'QCLD_wpCHATBOT_VERSION' ) ? QCLD_wpCHATBOT_VERSION : '1.0';

		// WPBot Core's design: the band holds the brand and links; the ChatBot tabs become section tabs.
		if ( QCLD_WPBot_Free_Design::on() ) {
			$items = array();
			if ( $show_tabs ) {
				foreach ( $tabs as $tab_key => $tab ) {
					if ( ! empty( $tab['capability'] ) && ! current_user_can( $tab['capability'] ) ) {
						continue;
					}
					$items[] = array(
						'id'    => $tab_key,
						'label' => $tab['title'],
						'url'   => $tab['url'],
						'badge' => ! empty( $tab['count'] ) ? (int) $tab['count'] : '',
					);
				}
			}
			$is_ai_settings = 'wpbot_openAi' === $active_slug;
			// A page that is not a ChatBot tab (Help) keeps its own title.
			$is_other = ! $is_ai_settings && ! isset( $tabs[ $active_slug ] );
			QCLD_WPBot_Free_Design::head(
				$is_ai_settings ? __( 'AI / Settings', 'chatbot' ) : ( $is_other ? get_admin_page_title() : __( 'ChatBot', 'chatbot' ) ),
				'', // ChatBot and AI / Settings: no description; the chatbot's status line sits beside the title (owner, 17 and 18 December 2026).
				array(
					'items'   => $items,
					'current' => $active_slug,
					'label'   => __( 'ChatBot', 'chatbot' ),
				)
			);
			echo '<hr class="wp-header-end qcld-wpbot-header-end">';
			if ( ! has_action( 'admin_footer', 'qcld_wpbot_one_header_end' ) ) {
				add_action( 'admin_footer', 'qcld_wpbot_one_header_end' );
			}
			return;
		}
		?>
		<div class="qcld-wpbot-unified-header-container">
			<?php if ( $show_tabs && ! empty( $active_slug ) && $active_slug !== 'wpbot-panel' ) : ?>
				<div class="qcld-wpbot-back-bar">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbot-panel' ) ); ?>" class="qcld-wpbot-btn-back">
						<span class="dashicons dashicons-arrow-left-alt2"></span>
						<span><?php esc_html_e( 'Back to ChatBot Settings', 'chatbot' ); ?></span>
					</a>
				</div>
			<?php endif; ?>
			<div class="qcld-wpbot-unified-topbar">
				<div class="qcld-wpbot-brand-wrap">
					<?php // The WPBot logo sits on a white tile, as in WPBot Pro. ?>
					<div class="qcld-wpbot-brand-icon is-wpbot-logo">
						<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $brand_title ); ?>">
					</div>
					<div class="qcld-wpbot-brand-info">
						<div class="qcld-wpbot-brand-title-row">
							<h1 class="qcld-wpbot-brand-title"><?php echo esc_html( $brand_title ); ?></h1>
							<span class="qcld-wpbot-badge-free"><?php esc_html_e( 'FREE', 'chatbot' ); ?></span>
							<span class="qcld-wpbot-badge-ver">v<?php echo esc_html( $version ); ?></span>
						</div>
						<p class="qcld-wpbot-brand-desc"><?php esc_html_e( 'Unified Control Panel & Management Hub', 'chatbot' ); ?></p>
					</div>
				</div>
				<div class="qcld-wpbot-header-actions">
					<?php do_action( 'qcld_admin_theme_switch' ); ?>
					<a href="https://www.wpbot.pro/help/" target="_blank" class="qcld-wpbot-action-btn" title="<?php esc_attr_e( 'Documentation', 'chatbot' ); ?>">
						<span class="dashicons dashicons-book"></span>
						<span><?php esc_html_e( 'Docs', 'chatbot' ); ?></span>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbot-help' ) ); ?>" class="qcld-wpbot-action-btn qcld-wpbot-btn-help" title="<?php esc_attr_e( 'Help', 'chatbot' ); ?>">
						<span class="dashicons dashicons-editor-help"></span>
						<span><?php esc_html_e( 'Help', 'chatbot' ); ?></span>
					</a>
					<a href="https://www.wpbot.pro/" target="_blank" class="qcld-wpbot-action-btn qcld-wpbot-btn-upgrade" title="<?php esc_attr_e( 'Upgrade to Pro', 'chatbot' ); ?>">
						<span class="dashicons dashicons-star-filled"></span>
						<span><?php esc_html_e( 'Upgrade To Pro', 'chatbot' ); ?></span>
					</a>
				</div>
			</div>

			<?php if ( $show_tabs ) : ?>
			<nav class="qcld-wpbot-tabs-nav" aria-label="<?php esc_attr_e( 'WPBot Navigation Tabs', 'chatbot' ); ?>">
				<ul class="qcld-wpbot-tabs-list">
					<?php foreach ( $tabs as $tab_key => $tab ) : 
						if ( ! empty( $tab['capability'] ) && ! current_user_can( $tab['capability'] ) ) {
							continue;
						}
						$is_active = ( $active_slug === $tab_key );
					?>
						<li class="qcld-wpbot-tab-item <?php echo $is_active ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( $tab['url'] ); ?>" class="qcld-wpbot-tab-link <?php echo $is_active ? 'is-active' : ''; ?>">
								<span class="qcld-wpbot-tab-icon dashicons <?php echo esc_attr( $tab['icon'] ); ?>"></span>
								<span class="qcld-wpbot-tab-label"><?php echo esc_html( $tab['title'] ); ?></span>
								<?php if ( ! empty( $tab['count'] ) ) : ?>
									<span class="qcld-wpbot-tab-count" style="display:inline-block;min-width:18px;padding:1px 6px;border-radius:999px;background:#d63638;color:#fff;font-size:11px;font-weight:700;line-height:16px;text-align:center"><?php echo esc_html( number_format_i18n( (int) $tab['count'] ) ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>
			<?php endif; ?>
		</div>
		<?php // WordPress moves admin notices below this marker, under the header (else next to the title). ?>
		<hr class="wp-header-end qcld-wpbot-header-end">
		<?php
		// A screen that prints its own marker (WPBot Core's shell) keeps it: WordPress copies each notice
		// after every marker, so two markers showed every notice twice.
		if ( ! has_action( 'admin_footer', 'qcld_wpbot_one_header_end' ) ) {
			add_action( 'admin_footer', 'qcld_wpbot_one_header_end' );
		}
	}

	public function qcld_wb_chatbot_chat_sessions_page() {
		$this->render_unified_header( 'wbcs-botsessions-page' );
		if ( function_exists( 'qc_wpbot_cs_tabbed_wrapper' ) ) {
			qc_wpbot_cs_tabbed_wrapper();
		}
	}

	public function qcld_wb_chatbot_ai_actions_page() {
		$this->render_unified_header( 'wpbot_ai_actions' );
		if ( function_exists( 'wpbot_Ai_actions_func' ) ) {
			wpbot_Ai_actions_func();
		}
	}

	public function qcld_wb_chatbot_support_page() {
		$this->render_unified_header( 'wpbot_support_page' );
		if ( function_exists( 'qcpromo_wpbot_free_support_page_callback_func' ) ) {
			qcpromo_wpbot_free_support_page_callback_func();
		}
	}

	public function qcld_wb_chatbot_help_page() {
		$this->render_unified_header( 'wpbot_help_page' );
		if ( function_exists( 'wpbot_help_page_callback_func' ) ) {
			wpbot_help_page_callback_func();
		}
	}

	public function qcld_wb_chatbot_admin_str(){
		$this->render_unified_header( 'simple-text-response' );
        require_once("includes/simple_text_response.php");
    }

        

    /**
     * Include admin scripts
     */
    public function qcld_wb_chatbot_admin_scripts($hook)
    {
        global $wpcommerce, $wp_scripts;
        $suffix = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';

        $wpbot_script_pages = array(
            'wpbot',
            'wpbot-panel',
            'wbcs-botsessions-page',
            'simple-text-response',
            'email-subscription',
            'wpbot_support_page',
            'wpbot_help_page',
            'wpbot-help',
            'wpbot_openAi',
            'wpbot_ai_actions',
        );
        if ( ( ! empty( $_GET['page'] ) && in_array( $_GET['page'], $wpbot_script_pages, true ) ) || ( $hook == 'widgets.php' ) ) {
            
            wp_enqueue_script('jquery');
            //wp_enqueue_style('wpcommerce_admin_styles', $wpcommerce->plugin_url() . '/assets/css/admin.css');
     
            wp_register_style('qlcd-wp-chatbot-admin-style', plugins_url(basename(plugin_dir_path(__FILE__)) . '/css/admin-style.css', basename(__FILE__)), '', QCLD_wpCHATBOT_VERSION, 'screen');
            wp_enqueue_style('qlcd-wp-chatbot-admin-style');
            wp_register_style('qlcd-wp-chatbot-tabs-style', plugins_url(basename(plugin_dir_path(__FILE__)) . '/css/wp-chatbot-tabs.css', basename(__FILE__)), '', QCLD_wpCHATBOT_VERSION . '.' . (int) filemtime( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'css/wp-chatbot-tabs.css' ), 'screen');
            wp_enqueue_style('qlcd-wp-chatbot-tabs-style');
            wp_register_style('jquery.fontpicker.min.css', QCLD_wpCHATBOT_PLUGIN_URL . 'css/fontpicker.min.css', '', QCLD_wpCHATBOT_VERSION, 'screen');
            wp_enqueue_style('jquery.fontpicker.min.css');

           
            //wp_register_style('qlcd-openai-bootstap',  plugins_url(basename(plugin_dir_path(__FILE__)) . '/openai/css/openai-admin-style.css', basename(__FILE__)), array(), true);
            //wp_enqueue_style('qlcd-openai-bootstap');
          
           

            wp_enqueue_script('jquery');
			wp_enqueue_script( 'jquery-ui-draggable' );
            wp_enqueue_script( 'jquery-ui-droppable' );
            wp_enqueue_script('jquery-ui-core');
            wp_enqueue_style( 'wp-color-picker');
            wp_enqueue_script( 'wp-color-picker');
            wp_enqueue_script( 'jquery-ui-sortable');
            wp_register_script('qcld-wp-fontpicker', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/fontpicker.js', basename(__FILE__)), array(), true);
            wp_enqueue_script('qcld-wp-fontpicker');
            wp_register_script('qcld-wp-chatbot-cbpFWTabs', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/cbpFWTabs.js', basename(__FILE__)), array(), QCLD_wpCHATBOT_VERSION, true);
            wp_enqueue_script('qcld-wp-chatbot-cbpFWTabs');
            wp_register_script('qcld-wp-chatbot-modernizr-custom', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/modernizr.custom.js', basename(__FILE__)), array(), true);
            wp_enqueue_script('qcld-wp-chatbot-modernizr-custom');
            // SECURITY (stored XSS, defence in depth): the bundled Bootstrap 3.3.7 affix data-API
            // parses a data-target value as HTML. The Chat Sessions report renders visitor-written
            // transcripts, so do not load Bootstrap JS there; it is not used on that page.
            if ( empty( $_GET['page'] ) || 'wbcs-botsessions-page' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                wp_register_script('qcld-wp-chatbot-bootstrap-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/bootstrap.js', basename(__FILE__)), array('jquery'), true);
                wp_enqueue_script('qcld-wp-chatbot-bootstrap-js');
            }

            // wp_register_script('qcld-wp-openai-setting-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/openai_settings.js', basename(__FILE__)), array('jquery'), true);
            // wp_enqueue_script('qcld-wp-openai-setting-js');

            wp_localize_script( 'qcld-wp-openai-setting-js', 'openai_ajax', array(
                'url' => admin_url( 'admin-ajax.php' ),
            ) );

            wp_register_style('qcld-wp-chatbot-bootstrap-css', plugins_url(basename(plugin_dir_path(__FILE__)) . '/css/bootstrap.min.css', basename(__FILE__)), '', QCLD_wpCHATBOT_VERSION, 'screen');
            wp_enqueue_style('qcld-wp-chatbot-bootstrap-css');
            //jquery time picker
            wp_register_script('qcld-wp-chatbot-timepicker-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/jquery.timepicker.js', basename(__FILE__)), array('jquery'), true);
            wp_enqueue_script('qcld-wp-chatbot-timepicker-js');
            wp_register_style('qcld-wp-chatbot-timepicker-css', plugins_url(basename(plugin_dir_path(__FILE__)) . '/css/jquery.timepicker.css', basename(__FILE__)), '', QCLD_wpCHATBOT_VERSION, 'screen');
            wp_enqueue_style('qcld-wp-chatbot-timepicker-css');
			wp_register_script('qcld-wp-chatbot-sweetalrt', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/sweetalrt.js', basename(__FILE__)), array(), true);
			wp_enqueue_script('qcld-wp-chatbot-sweetalrt');
            wp_register_script('qcld-wp-chatbot-admin-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/qcld-wp-chatbot-admin.js', basename(__FILE__)), array('jquery', 'jquery-ui-core','jquery-ui-sortable','jquery-ui-droppable','wp-color-picker','qcld-wp-chatbot-timepicker-js'), QCLD_wpCHATBOT_VERSION . '.' . (int) @filemtime( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'js/qcld-wp-chatbot-admin.js' ), true);
            wp_enqueue_script('qcld-wp-chatbot-admin-js');
            if ( in_array( $_GET['page'], array( 'wpbot', 'wpbot-panel' ), true ) ) {
                // ChatBot Settings: grouped left menu, Greeting & visitor details, Behaviour and the
                // Items builder (Start Menu reorganization, owner M1: WPBot Free gets it too).
                wp_enqueue_style( 'qcld-wpbot-settings-menu', QCLD_wpCHATBOT_PLUGIN_URL . 'css/admin-settings-menu.css', array( 'qlcd-wp-chatbot-admin-style' ), QCLD_wpCHATBOT_VERSION . '.' . (int) filemtime( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'css/admin-settings-menu.css' ), 'screen' );
                wp_enqueue_script( 'qcld-wpbot-menu-builder', QCLD_wpCHATBOT_PLUGIN_URL . 'js/qcld-menu-builder.js', array( 'qcld-wp-chatbot-admin-js' ), QCLD_wpCHATBOT_VERSION, true );
                wp_localize_script(
                    'qcld-wpbot-menu-builder',
                    'qcldMenuBuilder',
                    array(
                        'top'          => 99,
                        'simple'       => true,
                        'editTitle'    => __( 'Edit the selected item', 'chatbot' ),
                        'selectHint'   => __( 'Select an item in the Active menu to edit it.', 'chatbot' ),
                        'label'        => __( 'Label', 'chatbot' ),
                        'builtinNote'  => __( 'Built-in button: change its label in Change Language.', 'chatbot' ),
                        'icon'         => __( 'Icon (an emoji, optional)', 'chatbot' ),
                        'group'        => __( 'Group (optional)', 'chatbot' ),
                        'hide'         => __( 'Hide in the chat (kept here)', 'chatbot' ),
                        'up'           => __( 'Move up', 'chatbot' ),
                        'down'         => __( 'Move down', 'chatbot' ),
                        'remove'       => __( 'Remove', 'chatbot' ),
                        'removeItem'   => __( 'Remove from the menu', 'chatbot' ),
                        'search'       => __( 'Search items to add', 'chatbot' ),
                        'add'          => __( 'Add', 'chatbot' ),
                        'previewTitle' => __( 'Preview in the chat', 'chatbot' ),
                        /* translators: 1: buttons shown first, 2: buttons behind "More options" */
                        'previewHelp'  => __( '%1$s buttons show in the chat. Hidden and switched-off items are left out.', 'chatbot' ),
                        'more'         => __( 'More options', 'chatbot' ),
                        'offNote'      => __( 'Switched off: this feature is turned off in its settings, so the chat leaves it out.', 'chatbot' ),
                    )
                );
            }
            wp_localize_script('qcld-wp-chatbot-admin-js', 'qcld_gemini_admin_data',
                array('ajax_url' => admin_url('admin-ajax.php'),'ajax_nonce' => wp_create_nonce('wp_chatbot'),'image_path' => QCLD_wpCHATBOT_IMG_URL));
            // WordPress  Media library
            wp_enqueue_media();



        }

    }


	/**
	 * Primary Conversational Form Builder rows, queried once per request.
	 */
	public function qcld_get_formbuilder_primary_forms(){
        global $wpdb;
        static $results = null;
        if ( null === $results ) {
            $results = $wpdb->get_results($wpdb->prepare("SELECT * FROM ". $wpdb->prefix."wfb_forms WHERE type=%s", 'primary')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        }
        return $results;
    }
	public function qcld_get_formbuilder_forms(){
        global $wpdb;
        $forms = array();
        if(class_exists('Qcformbuilder_Forms_Admin')){
            $results = $this->qcld_get_formbuilder_primary_forms();
            if(!empty($results)){
                foreach($results as $result){
                    $form = maybe_unserialize($result->config);
                    $forms[] = trim($form['name']);
                }
                return $forms;
            }else{
                return array();   
            }
        }else{
            return array();
        }
    }
    public function qcld_wb_chatbot_admin_page1() {
		$this->render_unified_header( 'email-subscription' );
		require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/admin/templates/email_subscription.php';
	}
    public function qcld_wpbot_simple_response_intent(){
        global $wpdb;
        $table = $wpdb->prefix.'wpbot_response';
        $results = $wpdb->get_results("SELECT `intent` FROM `{$table}` WHERE 1 and `intent` !=''"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $response = array();
        if(!empty($results)){
            foreach($results as $result){
                $response[] = $result->intent;
            }
        }
        return $response;
    }
    public function qcld_get_formbuilder_form_commands(){
        global $wpdb;
        $command = array();
        if(class_exists('Qcformbuilder_Forms_Admin')){
            $results = $this->qcld_get_formbuilder_primary_forms();
            
            if(!empty($results)){
                foreach($results as $result){
                    $form = maybe_unserialize($result->config);
                    
                    if(isset($form['command'])){
                        $command[] = array_map('trim', explode(',', strtolower($form['command'])));
                    } 
                    
                }
                return $command;
            }else{
                return array();   
            }
        }else{
            return array();
        }
    }
	public function qcld_get_formbuilder_form_ids(){
        global $wpdb;
        $forms = array();
        if(class_exists('Qcformbuilder_Forms_Admin')){
            $results = $this->qcld_get_formbuilder_primary_forms();
            
            if(!empty($results)){
                foreach($results as $result){
                    $form = maybe_unserialize($result->config);
                    $forms[] = trim($form['ID']);
                }
                return $forms;
            }else{
                return array();   
            }
        }else{
            return array();
        }
    }
    
    public function qcld_wb_chatbot_frontend_scripts()
    {
        global $wpcommerce, $wp_scripts, $wpdb, $current_user;
		
		$display_name = '';
        $display_email = '';
        $user_image = get_option('wp_custom_client_icon');
        $user_id = 0;
        $user_image = get_option('wp_custom_client_icon');
		if ( is_user_logged_in() ) { 
            $display_name = $current_user->display_name;
            $display_email = $current_user->user_email;
            $user_image = esc_url( get_avatar_url( $current_user->ID ) );
            $user_id = $current_user->ID;
		}
		
		$conversation_form_ids = array();
		$conversation_form_names = array();
		
		if(class_exists('Qcformbuilder_Forms_Admin')){
			$results = $this->qcld_get_formbuilder_primary_forms();
			if(!empty($results)){

				foreach($results as $result){
                    $form = maybe_unserialize($result->config);
					$conversation_form_ids[] = $form['ID'];
					$conversation_form_names[] = $form['name'];
				}

			}
		}
        $wp_chatbot_obj = array(
            'wp_chatbot_position_x' => get_option('wp_chatbot_position_x'), 
            'wp_chatbot_position_y' => get_option('wp_chatbot_position_y'),
            'disable_icon_animation' => get_option('disable_wp_chatbot_icon_animation'),
            'disable_featured_product' => get_option('disable_wp_chatbot_featured_product'),
            'disable_product_search' => get_option('disable_wp_chatbot_product_search'),
            'disable_catalog' => get_option('disable_wp_chatbot_catalog'),
            'disable_order_status' => get_option('disable_wp_chatbot_order_status'),
            'disable_sale_product' => get_option('disable_wp_chatbot_sale_product'),
            'open_product_detail' => get_option('wp_chatbot_open_product_detail'),
            'order_user' => get_option('qlcd_wp_chatbot_order_user'),
            'ajax_url' => admin_url('admin-ajax.php'),
            'image_path' => QCLD_wpCHATBOT_IMG_URL,
            'yes' => str_replace('\\', '',get_option('qlcd_wp_chatbot_yes')),
            'no' => str_replace('\\', '',get_option('qlcd_wp_chatbot_no')),
            'or' => str_replace('\\', '',get_option('qlcd_wp_chatbot_or')),
            'host' => str_replace('\\', '',get_option('qlcd_wp_chatbot_host')),
            'agent' => str_replace(['\\','<','>'], '',esc_html(qcld_wpbot_free_plain_text(get_option('qlcd_wp_chatbot_agent')))),
            'agent_image' => get_option('wp_chatbot_agent_image'),
            // The agent image chosen in Icons & Themes (it used to depend on the chat icon's custom path option).
            'agent_image_path' => esc_url( $this->qcld_wb_chatbot_agent_icon() ),
            'shopper_demo_name' => str_replace('\\', '', qcld_wpbot_free_plain_text(get_option('qlcd_wp_chatbot_shopper_demo_name'))),
            'agent_join' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_agent_join'))),
            'welcome' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_welcome'))),
            'welcome_back' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_welcome_back'))),
            'hi_there' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_hi_there'))),
            'hello' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_hello'))),
            'asking_name' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_asking_name'))),
            'i_am' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_i_am'))),
            'name_greeting' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_name_greeting'))),
            'wildcard_msg' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_wildcard_msg'))),
            'empty_filter_msg' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_empty_filter_msg'))),
            'did_you_mean' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_did_you_mean'))),
            'is_typing' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_is_typing'))),
            'send_a_msg' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_send_a_msg'))),

            'viewed_products' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_viewed_products'))),

            'shopping_cart' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_shopping_cart'))),
            'cart_updating' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_cart_updating'))),
            'cart_removing' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_cart_removing'))),
			'imgurl' => QCLD_wpCHATBOT_IMG_URL,
            'sys_key_help' => get_option('qlcd_wp_chatbot_sys_key_help'),
            'sys_key_product' => get_option('qlcd_wp_chatbot_sys_key_product'),
            'sys_key_catalog' => get_option('qlcd_wp_chatbot_sys_key_catalog'),
            'sys_key_order' => get_option('qlcd_wp_chatbot_sys_key_order'),
            'sys_key_support' => get_option('qlcd_wp_chatbot_sys_key_support'),
            'sys_key_reset' => get_option('qlcd_wp_chatbot_sys_key_reset'),
            'sys_key_email' => get_option('qlcd_wp_chatbot_sys_key_email'),
            // Live chat's trigger word, only while live chat is on (otherwise the word goes to the bot).
            'sys_key_livechat' => ( class_exists( '\\QuantumCloud\\Chatbot\\Live\\Admin' ) && method_exists( '\\QuantumCloud\\Chatbot\\Live\\Admin', 'trigger_word' ) && \QuantumCloud\Chatbot\Live\Settings::on() ) ? \QuantumCloud\Chatbot\Live\Admin::trigger_word() : '',
            'help_welcome' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_help_welcome'))),
            'back_to_start' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_back_to_start'))),
            'help_msg' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_help_msg'))),
            'reset' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_reset'))),
            'wildcard_product' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_wildcard_product'))),
            'wildcard_catalog' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_wildcard_catalog'))),
            'featured_products' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_featured_products'))),
            'sale_products' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_sale_products'))),
            'wildcard_order' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_wildcard_order'))),
            'wildcard_support' => get_option('qlcd_wp_chatbot_wildcard_support'),
            'product_asking' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_product_asking'))),
            'product_suggest' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_product_suggest'))),
            'product_infinite' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_product_infinite'))),
            'product_success' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_product_success'))),
            'product_fail' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_product_fail'))),
            'support_welcome' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_support_welcome'))),
            'support_email' => get_option('qlcd_wp_chatbot_support_email'),
            'support_option_again' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_support_option_again'))),
            'asking_email' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_asking_email'))),
            'asking_msg' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_asking_msg'))),
            /* translators: %s: the visitor's email address. */
            'reply_to_note' => __( "We'll reply to %s.", 'chatbot' ),
            'no_result' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_no_result'))),
            'support_phone' => get_option('qlcd_wp_chatbot_support_phone'),
            'asking_phone' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_asking_phone'))),
            'thank_for_phone' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_thank_for_phone'))),
            'support_query' => ((gettype(get_option('support_query')) == 'string') ? $this->qcld_wb_chatbot_str_replace(maybe_unserialize( get_option('support_query'))) : $this->qcld_wb_chatbot_str_replace(( get_option('support_query')))),
            // FAQ answers as written in the editor: paragraphs, line breaks and lists (support ticket 6515).
            'support_ans' => qcld_wpbot_free_owner_html( (gettype(get_option('support_ans')) == 'string') ? $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('support_ans'))) : $this->qcld_wb_chatbot_str_replace((get_option('support_ans'))) ),
            'notification_interval' => get_option('qlcd_wp_chatbot_notification_interval'),
            'notifications' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_notifications'))),
            'order_welcome' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_order_welcome'))),
            'order_username_asking' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_order_username_asking'))),
            'order_username_password' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_order_username_password'))),
            'order_user' => get_option('qlcd_wp_chatbot_order_user'),
            'order_login' => is_user_logged_in(),
            'is_chat_session_active' => qcld_wpbot_is_active_chat_history(),
            'order_nonce' => wp_create_nonce("wpwbot-order-nonce"),
            'order_email_support' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_order_email_support'))),
            'email_fail' => str_replace('\\', '', get_option('qlcd_wp_chatbot_email_fail')),
            'invalid_email' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_invalid_email'))),
            'stop_words' => str_replace('\\', '', get_option('qlcd_wp_chatbot_stop_words')),
            'currency_symbol' => '',
            // Chat shopping (WoowBot plan D3): on when WooCommerce is active and the chatbot module's store runs.
            'woocommerce' => qcld_wpbot_free_chat_shopping(),
            'enable_messenger' => get_option('enable_wp_chatbot_messenger'),
            'messenger_label' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_messenger_label'))),
            'fb_page_id' => get_option('qlcd_wp_chatbot_fb_page_id'),
            'enable_skype' => get_option('enable_wp_chatbot_skype'),
            'enable_whats' => get_option('enable_wp_chatbot_whats'),
            'whats_label' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_whats_label'))),
            'whats_num' => get_option('qlcd_wp_chatbot_whats_num'),
            'ret_greet' => get_option('qlcd_wp_chatbot_ret_greet'),
            'enable_exit_intent' => get_option('enable_wp_chatbot_exit_intent'),
            'exit_intent_msg' => str_replace('\\', '', get_option('wp_chatbot_exit_intent_msg')),
            'exit_intent_once' => get_option('wp_chatbot_exit_intent_once'),
            'enable_scroll_open' => get_option('enable_wp_chatbot_scroll_open'),
            'scroll_open_msg' => str_replace('\\', '', get_option('wp_chatbot_scroll_open_msg')),
            'scroll_open_percent' => get_option('wp_chatbot_scroll_percent'),
            'scroll_open_once' => get_option('wp_chatbot_scroll_once'),
            'enable_auto_open' => get_option('enable_wp_chatbot_auto_open'),
            'auto_open_msg' => str_replace('\\', '', get_option('wp_chatbot_auto_open_msg')),
            'auto_open_time' => get_option('wp_chatbot_auto_open_time'),
            'auto_open_once' => get_option('wp_chatbot_auto_open_once'),
            'proactive_bg_color' => get_option('wp_chatbot_proactive_bg_color'),
            'disable_feedback' => get_option('disable_wp_chatbot_feedback'),
            'disable_faq' => get_option('disable_wp_chatbot_faq'),
            'feedback_label' => $this->qcld_wb_chatbot_str_replace(maybe_unserialize(get_option('qlcd_wp_chatbot_feedback_label'))),
            'enable_meta_title' =>get_option('enable_wp_chatbot_meta_title'),
            'meta_label' =>str_replace('\\', '', get_option('qlcd_wp_chatbot_meta_label')),
            'phone_number' => get_option('qlcd_wp_chatbot_phone'),
            'disable_site_search' => get_option('disable_wp_chatbot_site_search'),
            'search_keyword' => get_option('qlcd_wp_chatbot_asking_search_keyword'),
            'ajax_nonce'=> wp_create_nonce('qcsecretbotnonceval123qc'),
            'session_nonce'=> wp_create_nonce('wp_chatbot'),
			'site_search' => get_option('qlcd_wp_site_search'),
            'open_links_newtab' => get_option('open_links_new_window'),
            'call_gen' => get_option('disable_wp_chatbot_call_gen'),
            'call_sup' => get_option('disable_wp_chatbot_call_sup'),
            'enable_ret_sound' => get_option('enable_wp_chatbot_ret_sound'),
            'found_result_message' => get_option('qlcd_wp_chatbot_found_result'),
            'enable_ret_user_show' => get_option('enable_wp_chatbot_ret_user_show'),
            'enable_inactive_time_show' => get_option('enable_wp_chatbot_inactive_time_show'),
            'ret_inactive_user_once' => get_option('wp_chatbot_inactive_once'),
            'mobile_full_screen' => '1',
      		'chatbot_content' => get_option( 'chatbot_content_max_height' ),
			'chatbot_content_responsive' => get_option( 'chatbot_content_max_height_responsive' ),      
            'botpreloadingtime' => (get_option('wpbot_preloading_time')?get_option('wpbot_preloading_time'):800),
            'inactive_time' => get_option('wp_chatbot_inactive_time'),
            'checkout_msg' => str_replace('\\', '', get_option('wp_chatbot_checkout_msg')),
            'ai_df_enable' => get_option('enable_wp_chatbot_dailogflow'),
            'ai_df_token' => '', // Security (S5, as in WPBot Pro): the DialogFlow token is no longer printed into every page; v1 was switched off by Google in 2019.
            'df_defualt_reply' => str_replace('\\', '', get_option('qlcd_wp_chatbot_dialogflow_defualt_reply')),
			'df_agent_lan' => get_option('qlcd_wp_chatbot_dialogflow_agent_language'),
            'openai_enabled' => get_option('ai_enabled'),
            'is_stream_enabled' => ( get_option('is_stream_enabled', '1') == '1' ? '1' : '0' ),
            // Round R2: extra instructions go into the AI's system text on the server; never into the page or the visitor's question.
            'qcld_openai_append_content' => '',
            'openrouter_enabled' => (get_option('qcld_openrouter_enabled')=='1'? get_option('qcld_openrouter_enabled') : '0'),
            'mistral_enabled' => (get_option('qcld_mistral_enabled')=='1'? '1' : '0'),
            'deepseek_enabled' => (get_option('qcld_deepseekai_enabled')=='1'? '1' : '0'),
            'ollama_enabled' => (get_option('qcld_ollama_enabled')=='1'? '1' : '0'), // Round 6: Free's widget asks Ollama too.
            'gemini_enabled' => (get_option('qcld_gemini_enabled')=='1'? get_option('qcld_gemini_enabled') : '0'),
            'claude_enabled' => (get_option('qcld_claude_enabled')=='1'? get_option('qcld_claude_enabled') : '0'),
            'grok_enabled' => (get_option('qcld_grok_enabled')=='1'? get_option('qcld_grok_enabled') : '0'),
            'qcld_gemini_prepend_content' => '',
            'qcld_gemini_append_content' => '',
            'qcld_openrouter_append_content' => '',
            'qcld_openrouter_prepend_content' => '',
            'qcld_mistral_append_content' => '',
            'qcld_mistral_prepend_content' => '',
			'start_menu'    => qcld_wpbot_free_start_menu(),
			'conversation_form_ids' => $conversation_form_ids,
			'conversation_form_names' => $conversation_form_names,
            'simple_response_intent' => $this->qcld_wpbot_simple_response_intent(),
            'forms' => $this->qcld_get_formbuilder_forms(),
            'form_ids'  =>$this->qcld_get_formbuilder_form_ids(),
            'form_commands' => $this->qcld_get_formbuilder_form_commands(),
			'df_api_version' => (get_option('wp_chatbot_df_api')==''?'v1':get_option('wp_chatbot_df_api')),
			'v2_client_url'=> esc_url(get_site_url().'/?action=qcld_dfv2_api'),
			'show_menu_after_greetings'=> (get_option('show_menu_after_greetings')!=''?get_option('show_menu_after_greetings'):0),
            'disable_back_to_start'=> (get_option('disable_back_to_start_menu')!=''?get_option('disable_back_to_start_menu'):0),
            'current_user_id'  => $user_id,
            'display_name'     => esc_html( $display_name ),
            'display_email'    => is_email( $display_email ) ? sanitize_email( $display_email ) : '', // The logged-in user's own address, so the chat never asks for it.
            'skip_wp_greetings' => get_option('skip_wp_greetings'),
            'skip_greetings_and_menu' => get_option('skip_wp_greetings_donot_show_menu'),
            'skip_wp_greetings_trigger_intent' => get_option('skip_wp_greetings_trigger_intent'),
            'intent_for_non_logged_in_user' => get_option('qlcd_wp_chatbot_intent_for_non_logged_in_user'),
            'intent_for_logged_in_user' => get_option('qlcd_wp_chatbot_intent_for_logged_in_user'),
            'ask_email_wp_greetings' => get_option('enable_asking_for_email'),
            'skip_chat_reactions_menu' => get_option('skip_chat_reactions_menu', '1'), // On unless the owner turned it off (bug 6: the screen showed it ticked).
            'qlcd_wp_chatbot_like_text' => get_option('qlcd_wp_chatbot_like_text'),
            'qlcd_wp_chatbot_dislike_text' => get_option('qlcd_wp_chatbot_dislike_text'),
            'enable_chat_report_menu' => get_option('enable_chat_report_menu'),
            'qlcd_wp_chatbot_report_text' => get_option('qlcd_wp_chatbot_report_text'),
            'enable_chat_share_menu' => get_option('enable_chat_share_menu'),
            'qlcd_wp_chatbot_share_text' => get_option('qlcd_wp_chatbot_share_text'),
			'icon_video' => get_option('wp_chatbot_icon_video', ''),
			'icon_video_delay' => absint(get_option('wp_chatbot_icon_video_delay', 0)),
            'current_product_id' => is_singular('product') ? get_the_ID() : 0,
			
        );  
        // Context Aware page rules (every edition since chat module 0.95.0): the greeting of a matching
        // rule replaces the line above the start menu on that page, as in WPBot Pro.
        if ( class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Rules' ) && '' !== \QuantumCloud\Chatbot\Menu\Menu_Rules::greeting() ) {
            $wp_chatbot_obj['wildcard_msg'] = array( \QuantumCloud\Chatbot\Menu\Menu_Rules::greeting() );
        }
        $user_font = get_option('wp_chatbot_user_font') != '' ? get_option('wp_chatbot_user_font') : '';
        if($user_font != '' ){
            $parts = explode(':', $user_font);
            // Create an object
            $user_font_family = new stdClass();
            // Assign values
            $user_font_family->fontfamily = $parts[0];
            $user_font_family->fontWeight = isset($parts[1]) ? $parts[1] : '400'; // default weight
            $user_font_family->fontStyle  = 'normal';
            if(get_option('enable_wp_chatbot_custom_color')==1){  
                $user_enqueue_font = 'https://fonts.googleapis.com/css2?family='. $user_font_family->fontfamily;
                wp_enqueue_style( 'qcld-chatbot-user-google-fonts', $user_enqueue_font, false );
                wp_enqueue_style( 'qcld-chatbot-user-google-fonts');
            }
        }

        $bot_font = get_option('wp_chatbot_bot_font') != '' ? get_option('wp_chatbot_bot_font') : '';
        if($bot_font != '' ){
              $parts = explode(':', $bot_font);
            // Create an object
            $bot_font_family = new stdClass();
            // Assign values
            $bot_font_family->fontFamily = $parts[0];
            $bot_font_family->fontWeight = isset($parts[1]) ? $parts[1] : '400'; // default weight
            $bot_font_family->fontStyle  = 'normal';
            


            if(get_option('enable_wp_chatbot_custom_color')==1){  
                $bot_enqueue_font = 'https://fonts.googleapis.com/css2?family='.$bot_font_family->fontFamily;
                wp_enqueue_style( 'qcld-chatbot-bot-google-fonts', $bot_enqueue_font, false );
                wp_enqueue_style( 'qcld-chatbot-bot-google-fonts');
            }
        }

        

        wp_enqueue_style( 'dashicons' );
        wp_register_script('qcld-wp-chatbot-slimscroll-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/jquery.slimscroll.min.js', basename(__FILE__)), array('jquery'), QCLD_wpCHATBOT_VERSION, true);
        wp_enqueue_script('qcld-wp-chatbot-slimscroll-js');
        wp_register_script('qcld-wp-chatbot-jquery-cookie', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/jquery.cookie.js', basename(__FILE__)), array('jquery'), QCLD_wpCHATBOT_VERSION, true);
        wp_enqueue_script('qcld-wp-chatbot-jquery-cookie');
        wp_register_script('qcld-wp-chatbot-magnify-popup', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/jquery.magnific-popup.min.js', basename(__FILE__)), array('jquery'), QCLD_wpCHATBOT_VERSION, true);
        wp_enqueue_script('qcld-wp-chatbot-magnify-popup');
        // The "Weave" loader shown while the bot waits for the AI (replaces the typing GIF).
        wp_register_script('qcld-weave-loader', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/qcld-weave-loader.js', basename(__FILE__)), array(), QCLD_wpCHATBOT_VERSION . '.' . (int) filemtime( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'js/qcld-weave-loader.js' ), true);
        wp_localize_script(
            'qcld-weave-loader',
            'qcldWeaveConfig',
            array(
                /** Loader while the bot waits: "weave" (default) or "classic" (the old typing GIF). */
                'style' => 'classic' === apply_filters( 'qcld_wpbot_loader_style', 'weave' ) ? 'classic' : 'weave',
                /** Colour of the loader's glass spheres ('' = the blue of the WPBot logo). */
                'color' => sanitize_hex_color( (string) apply_filters( 'qcld_wpbot_loader_color', '' ) ) ?: '',
                /** Pace of the loader's motion (1.5 by default; 1 is the original pace). */
                'speed' => max( 0.25, min( 4, (float) apply_filters( 'qcld_wpbot_loader_speed', 1.5 ) ) ),
            )
        );
        wp_enqueue_script('qcld-weave-loader');
        wp_enqueue_style('qcld-weave-loader', plugins_url(basename(plugin_dir_path(__FILE__)) . '/css/qcld-weave-loader.css', basename(__FILE__)), array(), QCLD_wpCHATBOT_VERSION . '.' . (int) filemtime( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'css/qcld-weave-loader.css' ));
        wp_register_script('qcld-wp-chatbot-plugin', plugins_url(basename(plugin_dir_path(__FILE__)) . '/' . qcld_wpbot_min_asset('js/qcld-wp-chatbot-plugin.js'), basename(__FILE__)), array('jquery', 'qcld-wp-chatbot-jquery-cookie','qcld-wp-chatbot-magnify-popup', 'qcld-weave-loader'), qcld_wpbot_asset_ver('js/qcld-wp-chatbot-plugin.js'), true);
        wp_enqueue_script('qcld-wp-chatbot-plugin');

        $saved_ai_forms = get_option('wpbot_ai_forms', array());
        $ai_form_titles = array();
        // An AI Action button's form title by its key (data-ai-form), so a renamed button still starts the
        // right form (session review, 30 November 2026).
        $ai_form_title_by_key = array();
        if (is_array($saved_ai_forms)) {
            foreach ($saved_ai_forms as $ai_form_key => $form) {
                if (is_array($form) && !empty($form['title'])) {
                    $ai_form_titles[] = trim(strtolower($form['title']));
                    $ai_form_title_by_key[ (string) $ai_form_key ] = trim(strtolower($form['title']));
                }
            }
        }

        $nonce = wp_create_nonce('wp_chatbot');
        // Pass data to JS
        wp_localize_script('qcld-wp-chatbot-plugin', 'qcld_chatbot_obj', [
            'ajax_url'        => admin_url('admin-ajax.php'),
            'nonce'           => $nonce,
            'stream_endpoint' => admin_url('admin-ajax.php?action=qcld_stream_openai'),
            'ai_form_titles'  => $ai_form_titles,
            'ai_form_title_by_key' => (object) $ai_form_title_by_key,
            'ai_error_text'   => class_exists( 'Qcld_WPBot_AI_Friendly_Errors' ) ? Qcld_WPBot_AI_Friendly_Errors::friendly_text() : '',
        ]);

        // Chat shopping (WoowBot plan D3): the store buttons, categories and cart summary in the conversation.
        if ( qcld_wpbot_free_chat_shopping() ) {
            wp_register_script( 'qcld-wpbot-free-shopping', plugins_url( basename( plugin_dir_path( __FILE__ ) ) . '/' . qcld_wpbot_min_asset( 'js/qcld-wpbot-free-shopping.js' ), basename( __FILE__ ) ), array( 'jquery', 'qcld-wp-chatbot-plugin' ), qcld_wpbot_asset_ver( 'js/qcld-wpbot-free-shopping.js' ), true );
            wp_localize_script( 'qcld-wpbot-free-shopping', 'qcldFreeShopping', qcld_wpbot_free_shopping_config() );
            wp_enqueue_script( 'qcld-wpbot-free-shopping' );
        }

        wp_register_script('qcld-wp-chatbot-front-js', plugins_url(basename(plugin_dir_path(__FILE__)) . '/' . qcld_wpbot_min_asset('js/qcld-wp-chatbot-front.js'), basename(__FILE__)), array('jquery', 'qcld-wp-chatbot-jquery-cookie', 'qcld-weave-loader'), qcld_wpbot_asset_ver('js/qcld-wp-chatbot-front.js'), true);
        wp_enqueue_script('qcld-wp-chatbot-front-js');
        // Texts WPBot Pro saved per language: one language's value (owner, 4 December 2026).
        $wp_chatbot_obj = qcld_wpbot_free_locale_settings( $wp_chatbot_obj );
        wp_localize_script('qcld-wp-chatbot-front-js', 'wp_chatbot_obj', $wp_chatbot_obj);
        // Live chat in the chat window (chatbot module, 22 November 2026): loads only while live chat is on.
        if ( method_exists( '\\QuantumCloud\\Chatbot\\Live\\Widget', 'enqueue' ) ) {
            \QuantumCloud\Chatbot\Live\Widget::enqueue(
                array(
                    'deps'         => array( 'jquery', 'qcld-wp-chatbot-plugin' ),
                    'agent_image'  => isset( $wp_chatbot_obj['agent_image_path'] ) ? $wp_chatbot_obj['agent_image_path'] : '',
                    'client_image' => $user_image,
                    'bot'          => isset( $wp_chatbot_obj['agent'] ) ? $wp_chatbot_obj['agent'] : '',
                )
            );
        }
        //wp_register_script('qcld-wp-chatbot-frontend', plugins_url(basename(plugin_dir_path(__FILE__)) . '/js/qcld-wp-chatbot-frontend.js', basename(__FILE__)), array('jquery','qcld-wp-chatbot-jquery-cookie'), QCLD_wpCHATBOT_VERSION, true);
        //wp_enqueue_script('qcld-wp-chatbot-frontend');
        //wp_localize_script('qcld-wp-chatbot-frontend', 'wp_chatbot_obj', $wp_chatbot_obj);
        wp_localize_script('qcld-wp-chatbot-frontend', 'wp_chatbot_obj', $wp_chatbot_obj);

        if ( ! function_exists( 'wp_register_style' ) || ! function_exists( 'wp_enqueue_style' ) || ! function_exists( 'plugins_url' ) || ! function_exists( 'plugin_dir_path' ) || ! function_exists( 'get_option' ) || ! function_exists( 'sanitize_hex_color' ) || ! function_exists( 'wp_add_inline_style' ) ) {
            // Return early if critical WordPress functions are not available.
            // This indicates the code needs to be hooked into an appropriate action.
            return;
        }

        wp_register_style('qcld-wp-chatbot-common-style', plugins_url(basename(plugin_dir_path(__FILE__)) . '/' . qcld_wpbot_min_asset('css/common-style.css'), basename(__FILE__)), '', qcld_wpbot_asset_ver('css/common-style.css'), 'screen');
        wp_enqueue_style('qcld-wp-chatbot-common-style');
		
		$floating_icon_bg_color = get_option('wp_chatbot_floatingiconbg_color');
        $floating_icon_bg_color = sanitize_hex_color($floating_icon_bg_color); // ensures it's a valid hex color like #ffffff

        if ( ! empty($floating_icon_bg_color) ) {
            $inline_floating_icon_styles = "
                .wp-chatbot-ball {
                    background: {$floating_icon_bg_color} !important;
                }
                .wp-chatbot-ball:hover, 
                .wp-chatbot-ball:focus {
                    background: {$floating_icon_bg_color} !important;
                }";

            wp_add_inline_style( 'qcld-wp-chatbot-common-style', $inline_floating_icon_styles );
        }

        wp_register_style('qcld-wp-chatbot-magnific-popup', plugins_url(basename(plugin_dir_path(__FILE__)) . '/' . qcld_wpbot_min_asset('css/magnific-popup.css'), basename(__FILE__)), '', QCLD_wpCHATBOT_VERSION, 'screen');
        wp_enqueue_style('qcld-wp-chatbot-magnific-popup');
        
        // The old chat window templates are retired; the chatbot module's window has its own styles.
        
        $inline_chat_custom_styles = ''; // Initialize a new variable for general chat custom styles.
        if(get_option('enable_wp_chatbot_custom_color')==1){ 
            // Sanitize all color options before using them in CSS to prevent invalid values.
            $text_color                 = sanitize_hex_color( get_option('wp_chatbot_text_color') );
            $link_color                 = sanitize_hex_color( get_option('wp_chatbot_link_color') );
            $link_hover_color           = sanitize_hex_color( get_option('wp_chatbot_link_hover_color') );
            $bot_msg_text_color         = sanitize_hex_color( get_option('wp_chatbot_bot_msg_text_color') );
            $bot_msg_bg_color           = sanitize_hex_color( get_option('wp_chatbot_bot_msg_bg_color') );
            $buttons_text_color         = sanitize_hex_color( get_option('wp_chatbot_buttons_text_color') );
            $buttons_bg_color           = sanitize_hex_color( get_option('wp_chatbot_buttons_bg_color') );
            $buttons_text_color_hover   = sanitize_hex_color( get_option('wp_chatbot_buttons_text_color_hover') );
            $buttons_bg_color_hover     = sanitize_hex_color( get_option('wp_chatbot_buttons_bg_color_hover') );
            $user_msg_text_color        = sanitize_hex_color( get_option('wp_chatbot_user_msg_text_color') );
            $wp_chatbot_text_color        = sanitize_hex_color( get_option('wp_chatbot_text_color') );
            $user_msg_bg_color          = sanitize_hex_color( get_option('wp_chatbot_user_msg_bg_color') );
            $header_background_color    = sanitize_hex_color( get_option('wp_chatbot_header_background_color') );
            $chatbot_content_max_height    = sanitize_text_field( get_option('chatbot_content_max_height') );
            $chatbot_content_max_height_responsive    = sanitize_text_field( get_option('chatbot_content_max_height_responsive') );

                      
            $inline_chat_custom_styles .= "
                #wp-chatbot-chat-container, .wp-chatbot-product-description, .wp-chatbot-product-description p,.wp-chatbot-product-quantity label, .wp-chatbot-product-variable label {
                    color: ". $text_color ." !important;
                }
                #wp-chatbot-chat-container a {
                    color: ". $link_color ." !important;
                }

                #wp-chatbot-chat-container a p{
                    color: ". $link_color ." !important;
                }
                #wp-chatbot-chat-container a p span{
                    color: ". $link_color ." !important;
                }
                #wp-chatbot-chat-container a:hover {
                    color: ". $link_hover_color ." !important;
                }
                
                ul.wp-chatbot-messages-container > li.wp-chatbot-msg .wp-chatbot-paragraph,
                .wp-chatbot-agent-profile .wp-chatbot-bubble {
                    color: ". $bot_msg_text_color ." !important;
                    background-color: ". $bot_msg_bg_color ." !important;
                    word-break: break-word;
                }
                span.qcld-chatbot-product-category, span.qcld-chatbot-support-items, span.qcld-chatbot-wildcard, span.qcld-chatbot-suggest-email, span.qcld-chatbot-reset-btn, #woo-chatbot-loadmore, .wp-chatbot-shortcode-template-container span.qcld-chatbot-product-category, .wp-chatbot-shortcode-template-container span.qcld-chatbot-support-items, .wp-chatbot-shortcode-template-container span.qcld-chatbot-wildcard, .wp-chatbot-shortcode-template-container span.wp-chatbot-card-button, .wp-chatbot-shortcode-template-container span.qcld-chatbot-suggest-email, span.qcld-chatbot-suggest-phone, .wp-chatbot-shortcode-template-container span.qcld-chatbot-reset-btn, .wp-chatbot-shortcode-template-container #wp-chatbot-loadmore, .wp-chatbot-ball-cart-items, .wpbd_subscription, .qcld-chatbot-site-search, .qcld_subscribe_confirm, .qcld-chat-common, .qcld-chatbot-custom-intent {
                    color: ". $buttons_text_color ." !important;
                    background-color: ". $buttons_bg_color ." !important;
                background-image: none !important;
                }

                span.qcld-chatbot-product-category:hover, span.qcld-chatbot-support-items:hover, span.qcld-chatbot-wildcard:hover, span.qcld-chatbot-suggest-email:hover, span.qcld-chatbot-reset-btn:hover, #woo-chatbot-loadmore:hover, .wp-chatbot-shortcode-template-container:hover span.qcld-chatbot-product-category:hover, .wp-chatbot-shortcode-template-container:hover span.qcld-chatbot-support-items:hover, .wp-chatbot-shortcode-template-container:hover span.qcld-chatbot-wildcard:hover, .wp-chatbot-shortcode-template-container:hover span.wp-chatbot-card-button:hover, .wp-chatbot-shortcode-template-container:hover span.qcld-chatbot-suggest-email:hover, span.qcld-chatbot-suggest-phone:hover, .wp-chatbot-shortcode-template-container:hover span.qcld-chatbot-reset-btn:hover, .wp-chatbot-shortcode-template-container:hover #wp-chatbot-loadmore:hover, .wp-chatbot-ball-cart-items:hover, .wpbd_subscription:hover, .qcld-chatbot-site-search:hover, .qcld_subscribe_confirm:hover, .qcld-chat-common:hover, .qcld-chatbot-custom-intent:hover {
                    color: ". $buttons_text_color_hover ." !important;
                    background-color: ". $buttons_bg_color_hover ." !important;
                background-image: none !important;
                }

                li.wp-chat-user-msg .wp-chatbot-paragraph {
                    color: ". $user_msg_text_color ." !important;
                    background: ". $user_msg_bg_color ." !important;
                } 

                ul.wp-chatbot-messages-container li:first-child.wp-chatbot-msg .wp-chatbot-paragraph  {
                    color: ". $wp_chatbot_text_color ." !important;  
                }

                ul.wp-chatbot-messages-container > li.wp-chatbot-msg > .wp-chatbot-paragraph:before,
                .wp-chatbot-bubble:before {
                    border-right: 10px solid ". $bot_msg_bg_color ." !important;

                }
                ul.wp-chatbot-messages-container > li.wp-chat-user-msg > .wp-chatbot-paragraph:before {
                    border-left: 10px solid ". $user_msg_bg_color ." !important;
                }
                #wp-chatbot-chat-container .wp-chatbot-header{
                    background: ". $header_background_color ." !important;
                }
                .wp-chatbot-container ul.wp-chatbot-messages-container > li.wp-chatbot-msg .chat-container, .wp-chatbot-container .wp-chatbot-agent-profile .wp-chatbot-bubble {
                    color:  ". $bot_msg_text_color ." !important;
                    background: ". $bot_msg_bg_color ." !important;
                }
            ";
            // Apply the accumulated general chat custom styles.
            // This ensures these styles are added if the custom color option is enabled.
            wp_add_inline_style( 'qcld-wp-chatbot-common-style', $inline_chat_custom_styles );
        }
      $custom_colors ="";
       if((get_option('enable_wp_chatbot_custom_color')==1) && $user_font != ''){    
        $custom_colors .="


        #wp-chatbot-messages-container > li.wp-chatbot-msg > .wp-chatbot-paragraph,
                #wp-chatbot-messages-container > li.wp-chatbot-msg > span{
                    font-family: ".$bot_font_family->fontFamily.";
                    font-weight: ".$bot_font_family->fontWeight.";
                    font-style: ".$bot_font_family->fontStyle.";
                    font-size: ". get_option('wp_chatbot_font_size'). "px;
                }

                ul.wp-chatbot-messages-container > li.wp-chatbot-msg .wp-chatbot-paragraph, .wp-chatbot-agent-profile .wp-chatbot-bubble {
                    font-family: ".$bot_font_family->fontFamily.";
                    font-weight: ".$bot_font_family->fontWeight.";
                    font-style: ".$bot_font_family->fontStyle.";
                    font-size: ". get_option('wp_chatbot_font_size'). "px;
                }

                ul#wp-chatbot-messages-container .wp-chatbot-textanimation span {
                    font-family: ".$bot_font_family->fontFamily.";
                    font-weight: ".$bot_font_family->fontWeight.";
                    font-style: ".$bot_font_family->fontStyle.";
                    font-size: ". get_option('wp_chatbot_font_size'). "px;
                }


                

                ";
        }
        if ( get_option('enable_wp_chatbot_custom_color') == 1 && ! empty($bot_font) ) {

            // Sanitize each CSS-related value
            $font_family  = isset( $user_font_family->fontfamily ) ? esc_attr( $user_font_family->fontfamily ) : 'inherit';
            $font_weight  = isset( $user_font_family->fontWeight ) ? esc_attr( $user_font_family->fontWeight ) : 'normal';
            $font_style   = isset( $user_font_family->fontStyle )  ? esc_attr( $user_font_family->fontStyle )  : 'normal';
            $font_size    = get_option( 'wp_chatbot_font_size' );
            $font_size    = esc_attr( trim( $font_size ) );

            // Optional: ensure font size includes units.
            if ( ! preg_match( '/(px|em|rem|%)$/', $font_size ) ) {
                $font_size .= 'px'; // fallback to px if unit missing.
            }

            $custom_colors  .= "
                #wp-chatbot-messages-container > li.wp-chat-user-msg > .wp-chatbot-paragraph {
                    font-family: {$font_family};
                    font-weight: {$font_weight};
                    font-style: {$font_style};
                    font-size: {$font_size};
                }
            ";
           
        }

        if(get_option('wp_chatbot_custom_css')!=""){
            
            wp_add_inline_style( 'qcld-wp-chatbot-common-style', get_option('wp_chatbot_custom_css') );
        }




        if ( ( get_option( 'chatbot_content_max_height' ) != '' ) ) {
			$chatbot_h_vh = absint( get_option( 'chatbot_content_max_height' ) );
			if ( $chatbot_h_vh <= 0 ) {
				$chatbot_h_vh = 80;
			}
			if ( $chatbot_h_vh > 100 ) {
				$chatbot_h_vh = 100;
			}
			// Expand adds a modest bump based on admin height (never above 100vh).
			$chatbot_h_expanded_vh = min( 100, $chatbot_h_vh + 8 );

			$chatbot_h_mobile_vh = absint( get_option( 'chatbot_content_max_height_responsive' ) );
			if ( $chatbot_h_mobile_vh <= 0 ) {
				$chatbot_h_mobile_vh = 90;
			}
			if ( $chatbot_h_mobile_vh > 100 ) {
				$chatbot_h_mobile_vh = 100;
			}
			
			$custom_colors .= ' .slimScrollDiv{
				height: calc(' . $chatbot_h_vh . 'vh - 270px) !important;
				max-height: calc(' . $chatbot_h_vh . 'vh - 270px) !important;
			}';
       

			$custom_colors .= 'div#wp-chatbot-board-container{
				height: calc(' . $chatbot_h_vh . 'vh - 100px) !important;
				max-height: calc(' . $chatbot_h_vh . 'vh - 100px) !important;
			}';

			$custom_colors .= '.wp-chatbot-content{
				height: calc(' . $chatbot_h_vh . 'vh - 270px) !important;
				max-height: calc(' . $chatbot_h_vh . 'vh - 270px) !important;
			}';

			// Desktop expand: width toggle also grows height from admin base + bump.
			$custom_colors .= '
				div#wp-chatbot-board-container.wp-chatbot-expanded,
				.wp-chatbot-board-container.wp-chatbot-expanded {
					height: calc(' . $chatbot_h_expanded_vh . 'vh - 100px) !important;
					max-height: calc(' . $chatbot_h_expanded_vh . 'vh - 100px) !important;
				}
				div#wp-chatbot-board-container.wp-chatbot-expanded .slimScrollDiv,
				div#wp-chatbot-board-container.wp-chatbot-expanded .wp-chatbot-content,
				div#wp-chatbot-board-container.wp-chatbot-expanded .wp-chatbot-ball-inner,
				.wp-chatbot-board-container.wp-chatbot-expanded .slimScrollDiv,
				.wp-chatbot-board-container.wp-chatbot-expanded .wp-chatbot-content,
				.wp-chatbot-board-container.wp-chatbot-expanded .wp-chatbot-ball-inner {
					height: calc(' . $chatbot_h_expanded_vh . 'vh - 270px) !important;
					max-height: calc(' . $chatbot_h_expanded_vh . 'vh - 270px) !important;
				}
			';

            

            $custom_colors .= '
                @media screen and (max-width: 480px) {
                div#wp-chatbot-board-container{
                    height: calc(' . $chatbot_h_mobile_vh . 'vh - 0px) !important;
                    max-height: calc(' . $chatbot_h_mobile_vh . 'vh - 0px) !important;
                }
                    
            .slimScrollDiv{
                    height: calc(' . $chatbot_h_mobile_vh . 'vh - 170px) !important;
                    max-height: calc(' . $chatbot_h_mobile_vh . 'vh - 170px) !important;
                }           

            .wp-chatbot-content{
                    height: calc(' . $chatbot_h_mobile_vh . 'vh - 170px) !important;
                    max-height: calc(' . $chatbot_h_mobile_vh . 'vh - 170px) !important;
                }
                }
            ';


		  }
         wp_add_inline_style( 'qcld-wp-chatbot-common-style', $custom_colors );
    }
    public function qcld_wb_chatbot_str_replace($messages=array()){
        $allowed_html = array(
            'a' => array(
                'href' => array(),
                'title' => array()
            ),
            'div' => array(
                'class' => array()
            ),
            'span' => array(
                'class' => array()
            ), 
            'img' => array(
                'src' => array()
            ), 
            'h3' => array(),
            'h4' => array(),
            'h5' => array(),
            'h6' => array(),
            'b' => array(),
            'br' => array(),
            'em' => array(),
            'ul' => array(),
            'li' => array(),
            'strong' => array(),
        );
        // A text WPBot Pro saved per language: this language's value (or list).
        $messages = qcld_wpbot_free_locale_text( $messages );
        $refined_mesgses=array();
        if(!empty($messages) && is_array($messages)){
            foreach ($messages as $message){
                $from = array('&lt;', '&gt;');
                $to = array('<', '>');
                if(!is_array($message)){
                    $message = str_replace($from, $to, $message);
                    $msg = wp_kses( ($message), $allowed_html);
                    $refined_msg=str_replace('\\', '', $msg);
                    array_push($refined_mesgses,$refined_msg);
                }
            }
        }else{
            $from = array('&lt;', '&gt;');
            $to = array('<', '>');
            
            $message = str_replace($from, $to, $messages);
            if(!empty($messages )){
                $msg = wp_kses( $messages, $allowed_html);
            }else{
                $msg = '';
            }
            $refined_msg=str_replace('\\', '', $msg);
            array_push($refined_mesgses,$refined_msg);
        
        }
        return $refined_mesgses;
    
    }
    //getting exact agent icon path
    public  function qcld_wb_chatbot_agent_icon(){
        // Always return an image that exists: a saved address that no longer works
        // (WPBot Pro's folder, a deleted upload, an old icon name) falls back to the default agent.
        $default = QCLD_wpCHATBOT_IMG_URL . 'agent-0.png';
        $image   = (string) get_option( 'wp_chatbot_agent_image' );
        if ( 'custom-agent.png' === $image && '' !== (string) get_option( 'wp_chatbot_custom_agent_path' ) ) {
            return qcld_wpbot_free_image_url( get_option( 'wp_chatbot_custom_agent_path' ), $default );
        }
        if ( '' === $image ) {
            return $default;
        }
        return qcld_wpbot_free_image_url( QCLD_wpCHATBOT_IMG_URL . basename( $image ), $default );
    }
    /**
     * Render the admin page
     */
	 
    public function qcld_wb_chatbot_admin_page()
    {
        $this->qcld_wb_chatbot_admin_page_settings();
    }
	
	public function qcld_wb_chatbot_admin_page_settings()
    {
        global $wpcommerce;
        $current_page = ( isset( $_GET['page'] ) && $_GET['page'] === 'wpbot' ) ? 'wpbot' : 'wpbot-panel';
        $action = 'admin.php?page=' . $current_page;
        $this->render_unified_header( 'wpbot-panel' );
        ob_start();
        require_once("admin_ui.php");
        echo qcld_wpbot_free_with_field_list( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The settings page's own HTML, plus one escaped hidden field.
    }

    public function qcld_wb_chatbot_dynamic_multi_option($options, $option_name, $option_text)
    {
        ?>

<h4 class="qc-opt-title">
  <?php echo esc_html($option_text); ?>
</h4>
<div class="wp-chatbot-lng-items">
  <?php
            if (is_array($options) && count($options) > 0) {
                foreach ($options as $key => $value) {
                    ?>
  <div class="row" class="wp-chatbot-lng-item">
  <div class="col-xs-11">
    <input type="text"
                                   class="form-control qc-opt-dcs-font"
                                   name="<?php echo esc_attr( $option_name ); ?>[]"
                                   value="<?php echo esc_attr(str_replace('\\', '', $value)); ?>">
  </div>
  <div class="col-xs-1">
    <button type="button" class="btn btn-danger btn-sm wp-chatbot-lng-item-remove"> <span class="glyphicon glyphicon-remove"></span> </button>
  </div>
</div>
<?php
                }
            } else { ?>
<div class="row" class="wp-chatbot-lng-item">
<div class="col-xs-11">
  <input type="text"
                               class="form-control qc-opt-dcs-font"
                               name="<?php echo esc_attr( $option_name ); ?>[]"
                               value="<?php echo esc_attr($option_text); ?>">
</div>
<div class="col-xs-1"> <span class="wp-chatbot-lng-item-remove">
  <?php esc_html_e('X', 'chatbot'); ?>
  </span> </div>
</div>
<?php } ?>
</div>
<div class="row">
  <div class="col-sm-1 col-sm-offset-11">
    <button type="button" class="btn btn-success btn-sm wp-chatbot-lng-item-add"> <span class="glyphicon glyphicon-plus"></span> </button>
  </div>
</div>
<?php
    }
 
    function qcld_wb_chatbot_save_options()
    {
        //global $wpcommerce;
        if (isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'wp_chatbot') && current_user_can('manage_options')) {
            // Only options whose field was on this form are saved (lead capture plan, bug 1): options with no
            // field here (WPBot Pro's, or another screen's) are no longer reset to empty.
            qcld_wpbot_free_form_fields( isset( $_POST['qcld_wpbot_form_fields'] ) ? sanitize_text_field( wp_unslash( $_POST['qcld_wpbot_form_fields'] ) ) : null );
            // Check if the form is submitted or not.
            $submit = sanitize_text_field(wp_unslash($_POST['submit']));
            if (isset($submit)) {
                //wpwboticon position settings.
                if (isset($_POST["wp_chatbot_position_x"])) {
                    $wp_chatbot_position_x = intval(sanitize_text_field(wp_unslash($_POST["wp_chatbot_position_x"])));
                    qcld_wpbot_free_save_option('wp_chatbot_position_x', $wp_chatbot_position_x);
                }
                if (isset($_POST["wp_chatbot_position_y"])) {
                    $wp_chatbot_position_y = intval(sanitize_text_field(wp_unslash($_POST["wp_chatbot_position_y"])));
                    qcld_wpbot_free_save_option('wp_chatbot_position_y', $wp_chatbot_position_y);
                }
                //product search options
				if(isset($_POST['qlcd_wp_chatbot_search_option'])){
					$qlcd_wp_chatbot_search_option = sanitize_text_field(wp_unslash($_POST['qlcd_wp_chatbot_search_option']));
					qcld_wpbot_free_save_option('qlcd_wp_chatbot_search_option', $qlcd_wp_chatbot_search_option);
				}
                if(isset( $_POST["disable_floating_button"])){
                    $disable_floating_button = sanitize_text_field(wp_unslash($_POST["disable_floating_button"]));
                }else{ $disable_floating_button='';}
                qcld_wpbot_free_save_option('disable_floating_button', wp_unslash($disable_floating_button));

                if(isset( $_POST["wpbot_enable_on_search"])){
                    $wpbot_enable_on_search = sanitize_text_field(wp_unslash($_POST["wpbot_enable_on_search"]));
                }else{ $wpbot_enable_on_search='';}
                qcld_wpbot_free_save_option('wpbot_enable_on_search', wp_unslash($wpbot_enable_on_search));

                if(isset( $_POST["skip_wp_greetings_donot_show_menu"])){
                    $skip_wp_greetings_donot_show_menu = sanitize_text_field(wp_unslash($_POST["skip_wp_greetings_donot_show_menu"]));
                }else{ $skip_wp_greetings_donot_show_menu='';}
                qcld_wpbot_free_save_option('skip_wp_greetings_donot_show_menu', wp_unslash($skip_wp_greetings_donot_show_menu));

                if(isset( $_POST["skip_wp_greetings"])){
                    $skip_wp_greetings = sanitize_text_field(wp_unslash($_POST["skip_wp_greetings"]));
                }else{ $skip_wp_greetings='';}
                qcld_wpbot_free_save_option('skip_wp_greetings', wp_unslash($skip_wp_greetings));

                if ( qcld_wpbot_free_leads_page_owns_email_ask() ) {
                    // Lead capture plan, step 3: ChatBot → Leads & visitor details saves the email question; not on this form.
                    $ask_email_wp_greetings  = null;
                    $enable_asking_for_email = null;
                } elseif( $skip_wp_greetings == '1' || $skip_wp_greetings_donot_show_menu == '1' ){
                    $ask_email_wp_greetings = '';
                    $enable_asking_for_email = '';
                } else {
                    if (isset( $_POST["ask_email_wp_greetings"])) {
                        $ask_email_wp_greetings = sanitize_text_field(wp_unslash($_POST["ask_email_wp_greetings"]));
                    } else {
                        $ask_email_wp_greetings = '';
                    }
                    if (isset( $_POST["enable_asking_for_email"])) {
                        $enable_asking_for_email = sanitize_text_field(wp_unslash($_POST["enable_asking_for_email"]));
                    } else {
                        $enable_asking_for_email = '';
                    }
                }
                if ( null !== $enable_asking_for_email ) {
                    qcld_wpbot_free_save_option('ask_email_wp_greetings', wp_unslash($ask_email_wp_greetings));
                    qcld_wpbot_free_save_option('enable_asking_for_email', wp_unslash($enable_asking_for_email));
                }
                //Enable /disable wpwbot
               if(isset( $_POST["disable_wp_chatbot"])){
                   $disable_wp_chatbot = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot"]));
               }else{ $disable_wp_chatbot='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot', wp_unslash($disable_wp_chatbot));
				
				// Moved to AI / Settings → Notifications (lead capture plan, step 3): saved only when posted.
				if(isset( $_POST["qlcd_wp_chatbot_admin_email"])){
                   $qlcd_wp_chatbot_admin_email = sanitize_email(wp_unslash($_POST["qlcd_wp_chatbot_admin_email"]));
                   qcld_wpbot_free_save_option('qlcd_wp_chatbot_admin_email', wp_unslash($qlcd_wp_chatbot_admin_email));
               }


                if(isset( $_POST["open_links_new_window"])){
                    $open_links_new_window = sanitize_text_field(wp_unslash($_POST["open_links_new_window"]));
                }else{ $open_links_new_window='';}
                 qcld_wpbot_free_save_option('open_links_new_window', wp_unslash($open_links_new_window));
				
				
				// Moved to AI / Settings → Notifications (lead capture plan, step 3): saved only when posted.
				if(isset( $_POST["qlcd_wp_chatbot_from_email"])){
                   $qlcd_wp_chatbot_from_email = sanitize_email(wp_unslash($_POST["qlcd_wp_chatbot_from_email"]));
                   qcld_wpbot_free_save_option('qlcd_wp_chatbot_from_email', wp_unslash($qlcd_wp_chatbot_from_email));
               }
				
                if(isset( $_POST["disable_wp_chatbot_on_mobile"])) {
                    $disable_wp_chatbot_on_mobile = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_on_mobile"]));
                }else{ $disable_wp_chatbot_on_mobile='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_on_mobile', wp_unslash($disable_wp_chatbot_on_mobile));
                if(isset( $_POST["disable_wp_chatbot_product_search"])) {
                $disable_wp_chatbot_product_search = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_product_search"]));
                }else{ $disable_wp_chatbot_product_search='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_product_search', wp_unslash($disable_wp_chatbot_product_search));
                if(isset( $_POST["disable_wp_chatbot_catalog"])) {
                $disable_wp_chatbot_catalog= sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_catalog"]));
                }else{ $disable_wp_chatbot_catalog='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_catalog', wp_unslash($disable_wp_chatbot_catalog));
                if(isset( $_POST["disable_wp_chatbot_order_status"])) {
                    $disable_wp_chatbot_order_status = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_order_status"]));
                }else{ $disable_wp_chatbot_order_status='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_order_status', wp_unslash($disable_wp_chatbot_order_status));
                if(isset( $_POST["disable_wp_chatbot_notification"])) {
                    $disable_wp_chatbot_notification = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_notification"]));
                }else{ $disable_wp_chatbot_notification='1';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_notification', wp_unslash($disable_wp_chatbot_notification));

                if(isset( $_POST["enable_wp_chatbot_rtl"])) {
                    $enable_wp_chatbot_rtl = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_rtl"]));
                }else{ $enable_wp_chatbot_rtl='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_rtl', wp_unslash($enable_wp_chatbot_rtl));

                if(isset( $_POST["chatbot_content_max_height"])) {
                    $chatbot_content_max_height = sanitize_text_field(wp_unslash($_POST["chatbot_content_max_height"]));
                }else{ $chatbot_content_max_height='';}
                qcld_wpbot_free_save_option('chatbot_content_max_height', wp_unslash($chatbot_content_max_height));


                if(isset( $_POST["chatbot_content_max_height_responsive"])) {
                    $chatbot_content_max_height_responsive = sanitize_text_field(wp_unslash($_POST["chatbot_content_max_height_responsive"]));
                }else{ $chatbot_content_max_height_responsive='';}
                qcld_wpbot_free_save_option('chatbot_content_max_height_responsive', wp_unslash($chatbot_content_max_height_responsive));

	
				if(isset( $_POST["show_menu_after_greetings"])) {
                    $show_menu_after_greetings = sanitize_text_field(wp_unslash($_POST["show_menu_after_greetings"]));
                }else{ $show_menu_after_greetings='';}
                qcld_wpbot_free_save_option('show_menu_after_greetings', wp_unslash($show_menu_after_greetings));

                if(isset( $_POST["disable_back_to_start_menu"])) {
                    $disable_back_to_start_menu = sanitize_text_field(wp_unslash($_POST["disable_back_to_start_menu"]));
                }else{ $disable_back_to_start_menu='';}
                qcld_wpbot_free_save_option('disable_back_to_start_menu', wp_unslash($disable_back_to_start_menu));

                if(isset( $_POST["enable_chat_session"])) {
                    $enable_chat_session = sanitize_text_field(wp_unslash($_POST["enable_chat_session"]));
                }else{ $enable_chat_session='';}
                qcld_wpbot_free_save_option('enable_chat_session', wp_unslash($enable_chat_session));
                

               if(isset( $_POST["enable_wp_chatbot_mobile_full_screen"])) {
                    $enable_wp_chatbot_mobile_full_screen = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_mobile_full_screen"]));
                }else{ $enable_wp_chatbot_mobile_full_screen='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_mobile_full_screen', wp_unslash($enable_wp_chatbot_mobile_full_screen));
                
                if(isset( $_POST["wpbot_preloading_time"])) {
                    $wpbot_preloading_time = sanitize_text_field(wp_unslash($_POST["wpbot_preloading_time"]));
                }else{ $wpbot_preloading_time='800';}
                qcld_wpbot_free_save_option('wpbot_preloading_time', wp_unslash($wpbot_preloading_time));

                if(isset( $_POST["disable_wp_chatbot_icon_animation"])) {
                    $disable_wp_chatbot_icon_animation = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_icon_animation"]));
                }else{ $disable_wp_chatbot_icon_animation='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_icon_animation', wp_unslash($disable_wp_chatbot_icon_animation));
                //Enable /disable Cart Item Number
                if(isset( $_POST["disable_wp_chatbot_cart_item_number"])) {
                    $disable_wp_chatbot_cart_item_number = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_cart_item_number"]));
                }else{ $disable_wp_chatbot_cart_item_number='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_cart_item_number', wp_unslash($disable_wp_chatbot_cart_item_number));
                //Enable /disable featured products button.
                if(isset( $_POST["disable_wp_chatbot_featured_product"])) {
                    $disable_wp_chatbot_featured_product = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_featured_product"]));
                }else{ $disable_wp_chatbot_featured_product='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_featured_product', wp_unslash($disable_wp_chatbot_featured_product));
                //Enable /disable sale products button
                if(isset( $_POST["disable_wp_chatbot_sale_product"])) {
                    $disable_wp_chatbot_sale_product = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_sale_product"]));
                }else{ $disable_wp_chatbot_sale_product='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_sale_product', wp_unslash($disable_wp_chatbot_sale_product));
                //Enable Product details page.
                if(isset( $_POST["wp_chatbot_open_product_detail"])) {
                    $wp_chatbot_open_product_detail = sanitize_text_field(wp_unslash($_POST["wp_chatbot_open_product_detail"]));
                }else{ $wp_chatbot_open_product_detail='';}
                qcld_wpbot_free_save_option('wp_chatbot_open_product_detail', wp_unslash($wp_chatbot_open_product_detail));
                //product order and order by
				if(isset($_POST['qlcd_wp_chatbot_product_orderby'])){
					$qlcd_wp_chatbot_product_orderby = sanitize_text_field(wp_unslash($_POST['qlcd_wp_chatbot_product_orderby']));
					qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_orderby', sanitize_text_field($qlcd_wp_chatbot_product_orderby));
				}
				if(isset($_POST['qlcd_wp_chatbot_product_order'])){
					$qlcd_wp_chatbot_product_order = sanitize_text_field(wp_unslash($_POST['qlcd_wp_chatbot_product_order']));
					qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_order', sanitize_text_field($qlcd_wp_chatbot_product_order));
				}
                
				
                //Product per page settings.
                if (isset($_POST["qlcd_wp_chatbot_ppp"])) {
                    $qlcd_wp_chatbot_ppp = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_ppp"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_ppp', intval($qlcd_wp_chatbot_ppp));
                }
                if(isset( $_POST["wp_chatbot_exclude_stock_out_product"])) {
                $wp_chatbot_exclude_stock_out_product = sanitize_text_field(wp_unslash($_POST['wp_chatbot_exclude_stock_out_product']));
                }else{ $wp_chatbot_exclude_stock_out_product='';}
                qcld_wpbot_free_save_option('wp_chatbot_exclude_stock_out_product', wp_unslash($wp_chatbot_exclude_stock_out_product));
                if(isset( $_POST["wp_chatbot_show_parent_category"])) {
                    $wp_chatbot_show_parent_category = sanitize_text_field(wp_unslash($_POST['wp_chatbot_show_parent_category']));
                }else{ $wp_chatbot_show_parent_category='';}
                qcld_wpbot_free_save_option('wp_chatbot_show_parent_category', wp_unslash($wp_chatbot_show_parent_category));
                if(isset( $_POST["wp_chatbot_show_sub_category"])) {
                    $wp_chatbot_show_sub_category = sanitize_text_field(wp_unslash($_POST['wp_chatbot_show_sub_category']));
                }else{ $wp_chatbot_show_sub_category='';}
                qcld_wpbot_free_save_option('wp_chatbot_show_sub_category', wp_unslash($wp_chatbot_show_sub_category));
                if (isset($_POST["qlcd_wp_chatbot_order_user"])) {
                    $qlcd_wp_chatbot_order_user = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_order_user"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_user', sanitize_text_field($qlcd_wp_chatbot_order_user));
                }
				
				if(isset( $_POST["qc_wpbot_menu_order"]) && !empty($_POST["qc_wpbot_menu_order"])) {
                    $qc_wpbot_menu_order = wp_kses_post(wp_unslash($_POST["qc_wpbot_menu_order"]));
                }else{ $qc_wpbot_menu_order='';}
                qcld_wpbot_free_save_option('qc_wpbot_menu_order', ($qc_wpbot_menu_order));
				
                //wpwBot Load control
				if(isset($_POST["wp_chatbot_show_home_page"])){
					$wp_chatbot_show_home_page = sanitize_key((wp_unslash($_POST["wp_chatbot_show_home_page"])));
					qcld_wpbot_free_save_option('wp_chatbot_show_home_page', $wp_chatbot_show_home_page);
				}
               
				
				if(isset($_POST["wp_chatbot_show_posts"])){
					$wp_chatbot_show_posts = sanitize_key((wp_unslash($_POST["wp_chatbot_show_posts"])));
					qcld_wpbot_free_save_option('wp_chatbot_show_posts', $wp_chatbot_show_posts);
				}
                
				
				if(isset($_POST["wp_chatbot_show_pages"])){
					$wp_chatbot_show_pages = sanitize_key((wp_unslash($_POST["wp_chatbot_show_pages"])));
					qcld_wpbot_free_save_option('wp_chatbot_show_pages', $wp_chatbot_show_pages);
				}
                
                if(isset( $_POST["wp_chatbot_show_pages_list"])) {
                    $wp_chatbot_show_pages_list = wp_parse_id_list(wp_unslash($_POST["wp_chatbot_show_pages_list"]));
                    qcld_wpbot_free_save_option('wp_chatbot_show_pages_list', maybe_serialize(sanitize_array($wp_chatbot_show_pages_list)));
                }else{
                    $wp_chatbot_show_pages_list='';
                    qcld_wpbot_free_save_option('wp_chatbot_show_pages_list', maybe_serialize(sanitize_array($wp_chatbot_show_pages_list)));
                }
                if(isset( $_POST["wp_chatbot_exclude_post_list"])) {
                    $wp_chatbot_exclude_post_list = wp_unslash($_POST["wp_chatbot_exclude_post_list"]);
                    qcld_wpbot_free_save_option('wp_chatbot_exclude_post_list', maybe_serialize(sanitize_array($wp_chatbot_exclude_post_list)));
                }else{ 
                    $wp_chatbot_exclude_post_list='';
                    qcld_wpbot_free_save_option('wp_chatbot_exclude_post_list', maybe_serialize(sanitize_array($wp_chatbot_exclude_post_list)));
                }

				if(isset($_POST["wp_chatbot_show_wpcommerce"])){
					$wp_chatbot_show_wpcommerce = sanitize_key((wp_unslash($_POST["wp_chatbot_show_wpcommerce"])));
					qcld_wpbot_free_save_option('wp_chatbot_show_wpcommerce', $wp_chatbot_show_wpcommerce);
				}
                
				
                //Stop Words Settings
                if (isset($_POST["qlcd_wp_chatbot_stop_words_name"])) {
                    $qlcd_wp_chatbot_stop_words_name = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_stop_words_name"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_stop_words_name', $qlcd_wp_chatbot_stop_words_name);
                }
                if (isset($_POST["qlcd_wp_chatbot_stop_words"])) {
                    $qlcd_wp_chatbot_stop_words = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_stop_words"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_stop_words', $qlcd_wp_chatbot_stop_words);
                }
                //wpwbot icon settings.
                $wp_chatbot_icon = isset( $_POST['wp_chatbot_icon'] ) ? sanitize_text_field(wp_unslash($_POST['wp_chatbot_icon'])) : 'icon-3.png';
                qcld_wpbot_free_save_option('wp_chatbot_icon', $wp_chatbot_icon);
				
				$wp_chatbot_floatingiconbg_color = isset( $_POST['wp_chatbot_floatingiconbg_color'] ) ? sanitize_text_field(wp_unslash($_POST['wp_chatbot_floatingiconbg_color'])) : '#fff';
                qcld_wpbot_free_save_option('wp_chatbot_floatingiconbg_color', $wp_chatbot_floatingiconbg_color);

                // Custom icon video / YouTube link: the option is removed from the screen (owner, 18 November
                // 2026); saving the other settings keeps a stored value as it is.
				if ( isset( $_POST['wp_chatbot_icon_youtube_url'] ) || isset( $_POST['wp_chatbot_icon_video'] ) ) {
					$wp_chatbot_icon_youtube_url = isset( $_POST['wp_chatbot_icon_youtube_url'] ) ? esc_url_raw( $_POST['wp_chatbot_icon_youtube_url'] ) : '';
					$wp_chatbot_icon_video_upload = isset( $_POST['wp_chatbot_icon_video'] ) ? esc_url_raw( $_POST['wp_chatbot_icon_video'] ) : '';
					// YouTube URL takes priority; fall back to uploaded video
					$wp_chatbot_icon_video = ( $wp_chatbot_icon_youtube_url !== '' ) ? $wp_chatbot_icon_youtube_url : $wp_chatbot_icon_video_upload;
					qcld_wpbot_free_save_option( 'wp_chatbot_icon_video', $wp_chatbot_icon_video );
					$wp_chatbot_icon_video_delay = isset( $_POST['wp_chatbot_icon_video_delay'] ) ? absint( $_POST['wp_chatbot_icon_video_delay'] ) : 0;
					qcld_wpbot_free_save_option( 'wp_chatbot_icon_video_delay', $wp_chatbot_icon_video_delay );
				}
				
                // upload custom wpwbot icon path
                 $wp_chatbot_custom_icon_path = sanitize_text_field(wp_unslash($_POST['wp_chatbot_custom_icon_path']));
                 qcld_wpbot_free_save_option('wp_chatbot_custom_icon_path', $wp_chatbot_custom_icon_path);
                 //Agent image
                //wpwbot icon settings.
                $wp_chatbot_icon = (isset($_POST['wp_chatbot_agent_image']) ? sanitize_text_field(wp_unslash($_POST['wp_chatbot_agent_image'])) : 'agent-13.png');
                 qcld_wpbot_free_save_option('wp_chatbot_agent_image', $wp_chatbot_icon);
                // upload custom wpwbot icon
				if(isset($_POST['wp_chatbot_custom_agent_path'])){
					$wp_chatbot_custom_agent_path = sanitize_text_field(wp_unslash($_POST['wp_chatbot_custom_agent_path']));
					qcld_wpbot_free_save_option('wp_chatbot_custom_agent_path', $wp_chatbot_custom_agent_path);
				}
                
                //Theming
                $qcld_wb_chatbot_theme = (isset($_POST['qcld_wb_chatbot_theme']) ? sanitize_text_field(wp_unslash($_POST['qcld_wb_chatbot_theme'])) : 'template-00');
                 qcld_wpbot_free_save_option('qcld_wb_chatbot_theme', $qcld_wb_chatbot_theme);
                 
                //Avatar Location
                if(isset($_POST['qcld_chatbot_avatar_location'])) {
                    $qcld_chatbot_avatar_location = sanitize_text_field(wp_unslash($_POST['qcld_chatbot_avatar_location']));
                    qcld_wpbot_free_save_option('qcld_chatbot_avatar_location', $qcld_chatbot_avatar_location);
                }
                //Theme custom background option
                if(isset( $_POST["qcld_wb_chatbot_change_bg"])) {
                    $qcld_wb_chatbot_change_bg = sanitize_text_field(wp_unslash($_POST["qcld_wb_chatbot_change_bg"]));
                }else{$qcld_wb_chatbot_change_bg='';}
                qcld_wpbot_free_save_option('qcld_wb_chatbot_change_bg', $qcld_wb_chatbot_change_bg);
				if(isset($_POST["qcld_wb_chatbot_board_bg_path"])){
					$qcld_wb_chatbot_board_bg_path = sanitize_text_field(wp_unslash($_POST["qcld_wb_chatbot_board_bg_path"]));
					qcld_wpbot_free_save_option('qcld_wb_chatbot_board_bg_path', wp_unslash($qcld_wb_chatbot_board_bg_path));
				}
                
       
        
				//To override style use custom css.
				if(isset($_POST["wp_chatbot_custom_css"])){
					$wp_chatbot_custom_css = wp_unslash($_POST["wp_chatbot_custom_css"]);
					qcld_wpbot_free_save_option('wp_chatbot_custom_css',  sanitize_textarea_field($wp_chatbot_custom_css));
				}
                
				if (isset($_POST["qlcd_wp_chatbot_dialogflow_project_id"])) {
                    $qlcd_wp_chatbot_dialogflow_project_id = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_dialogflow_project_id"]));
                } else {
                    $qlcd_wp_chatbot_dialogflow_project_id = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_dialogflow_project_id', $qlcd_wp_chatbot_dialogflow_project_id);

                if (isset($_POST["wp_chatbot_df_api"])) {
                    $wp_chatbot_df_api = sanitize_text_field(wp_unslash($_POST["wp_chatbot_df_api"]));
                } else {
                    $wp_chatbot_df_api = '';
                }
                qcld_wpbot_free_save_option('wp_chatbot_df_api', $wp_chatbot_df_api);

                if (isset($_POST["qlcd_wp_chatbot_dialogflow_project_key"])) {
                    $qlcd_wp_chatbot_dialogflow_project_key = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_dialogflow_project_key"]));
                    if ( function_exists( 'qcld_wpbot_is_masked_api_key' ) && qcld_wpbot_is_masked_api_key( $qlcd_wp_chatbot_dialogflow_project_key ) ) {
                        // The field shows a mask (it holds a private key): unchanged, keep the saved JSON.
                        $qlcd_wp_chatbot_dialogflow_project_key = get_option( 'qlcd_wp_chatbot_dialogflow_project_key', '' );
                    }
                } else {
                    $qlcd_wp_chatbot_dialogflow_project_key = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_dialogflow_project_key', $qlcd_wp_chatbot_dialogflow_project_key);
				
                /****Language center settings.   ****/
                // The chat's handoff and email thanks texts (the module's texts), for the site's language.
                if ( isset( $_POST['qcld_wpbot_chat_txt'] ) && is_array( $_POST['qcld_wpbot_chat_txt'] ) && function_exists( 'qcld_wpbot_free_save_handoff_texts' ) ) {
                    qcld_wpbot_free_save_handoff_texts( array_map( 'strval', wp_unslash( $_POST['qcld_wpbot_chat_txt'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per text in the function.
                }
                //identity
                if (isset($_POST["qlcd_wp_chatbot_host"])) {
                    $qlcd_wp_chatbot_host = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_host"]));
                } else {
                    $qlcd_wp_chatbot_host = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_host', $qlcd_wp_chatbot_host);

                if (isset($_POST["qlcd_wp_chatbot_agent"])) {
                    $qlcd_wp_chatbot_agent = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_agent"]));
                } else {
                    $qlcd_wp_chatbot_agent = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_agent', $qlcd_wp_chatbot_agent);

                if (isset($_POST["qlcd_wp_chatbot_shopper_demo_name"])) {
                    $qlcd_wp_chatbot_shopper_demo_name = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_shopper_demo_name"]));
                } else {
                    $qlcd_wp_chatbot_shopper_demo_name = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_shopper_demo_name', $qlcd_wp_chatbot_shopper_demo_name);

                if (isset($_POST["qlcd_wp_chatbot_yes"])) {
                    $qlcd_wp_chatbot_yes = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_yes"]));
                } else {
                    $qlcd_wp_chatbot_yes = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_yes', $qlcd_wp_chatbot_yes);

                if (isset($_POST["qlcd_wp_chatbot_no"])) {
                    $qlcd_wp_chatbot_no = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_no"]));
                } else {
                    $qlcd_wp_chatbot_no = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_no', $qlcd_wp_chatbot_no);

                if (isset($_POST["qlcd_wp_chatbot_or"])) {
                    $qlcd_wp_chatbot_or = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_or"]));
                } else {
                    $qlcd_wp_chatbot_or = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_or', $qlcd_wp_chatbot_or);

                if (isset($_POST["qlcd_wp_chatbot_sorry"])) {
                    $qlcd_wp_chatbot_sorry = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_sorry"]));
                } else {
                    $qlcd_wp_chatbot_sorry = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_sorry', $qlcd_wp_chatbot_sorry);

                if (isset($_POST["skip_chat_reactions_menu"])) {
                    $skip_chat_reactions_menu = sanitize_text_field(wp_unslash($_POST["skip_chat_reactions_menu"]));
                } else {
                    $skip_chat_reactions_menu = '';
                }
                qcld_wpbot_free_save_option('skip_chat_reactions_menu', $skip_chat_reactions_menu);

                if (isset($_POST["qlcd_wp_chatbot_report_text"])) {
                    $qlcd_wp_chatbot_report_text = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_report_text"]));
                } else {
                    $qlcd_wp_chatbot_report_text = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_report_text', $qlcd_wp_chatbot_report_text);

                if (isset($_POST["qlcd_wp_chatbot_report_text"])) {
                    $qlcd_wp_chatbot_report_text = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_report_text"]));
                } else {
                    $qlcd_wp_chatbot_report_text = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_report_text', $qlcd_wp_chatbot_report_text);

                if (isset($_POST["enable_chat_report_menu"])) {
                    $enable_chat_report_menu = sanitize_text_field(wp_unslash($_POST["enable_chat_report_menu"]));
                } else {
                    $enable_chat_report_menu = '';
                }
                qcld_wpbot_free_save_option('enable_chat_report_menu', $enable_chat_report_menu);

                if (isset($_POST["qlcd_wp_chatbot_like_text"])) {
                    $qlcd_wp_chatbot_like_text = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_like_text"]));
                } else {
                    $qlcd_wp_chatbot_like_text = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_like_text', $qlcd_wp_chatbot_like_text);

                if (isset($_POST["qlcd_wp_chatbot_dislike_text"])) {
                    $qlcd_wp_chatbot_dislike_text = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_dislike_text"]));
                } else {
                    $qlcd_wp_chatbot_dislike_text = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_dislike_text', $qlcd_wp_chatbot_dislike_text);

                if (isset($_POST["enable_chat_share_menu"])) {
                    $enable_chat_share_menu = sanitize_text_field(wp_unslash($_POST["enable_chat_share_menu"]));
                } else {
                    $enable_chat_share_menu = '';
                }
                qcld_wpbot_free_save_option('enable_chat_share_menu', $enable_chat_share_menu);

                if (isset($_POST["qlcd_wp_chatbot_share_text"])) {
                    $qlcd_wp_chatbot_share_text = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_share_text"]));
                } else {
                    $qlcd_wp_chatbot_share_text = '';
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_share_text', $qlcd_wp_chatbot_share_text);

                if (isset($_POST["qlcd_wp_chatbot_agent_join"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_agent_join =  wp_unslash($_POST["qlcd_wp_chatbot_agent_join"]);
                    $qlcd_wp_chatbot_agent_join = sanitize_array($qlcd_wp_chatbot_agent_join);
                } else {
                    $qlcd_wp_chatbot_agent_join = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_agent_join', maybe_serialize($qlcd_wp_chatbot_agent_join));

                //Greeting.
                if (isset($_POST["qlcd_wp_chatbot_welcome"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_welcome =  wp_unslash($_POST["qlcd_wp_chatbot_welcome"]);
                    $qlcd_wp_chatbot_welcome = sanitize_array($qlcd_wp_chatbot_welcome);
                } else {
                    $qlcd_wp_chatbot_welcome = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_welcome', maybe_serialize($qlcd_wp_chatbot_welcome));

                if (isset($_POST["qlcd_wp_chatbot_back_to_start"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_back_to_start =  wp_unslash($_POST["qlcd_wp_chatbot_back_to_start"]);
                    $qlcd_wp_chatbot_back_to_start = sanitize_array($qlcd_wp_chatbot_back_to_start);
                } else {
                    $qlcd_wp_chatbot_back_to_start = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_back_to_start', maybe_serialize($qlcd_wp_chatbot_back_to_start));

                if (isset($_POST["qlcd_wp_chatbot_hi_there"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_hi_there =  wp_unslash($_POST["qlcd_wp_chatbot_hi_there"]);
                    $qlcd_wp_chatbot_hi_there = sanitize_array($qlcd_wp_chatbot_hi_there);
                } else {
                    $qlcd_wp_chatbot_hi_there = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_hi_there', maybe_serialize($qlcd_wp_chatbot_hi_there));

                if (isset($_POST["qlcd_wp_chatbot_hello"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_hello =  wp_unslash($_POST["qlcd_wp_chatbot_hello"]);
                    $qlcd_wp_chatbot_hello = sanitize_array($qlcd_wp_chatbot_hello);
                } else {
                    $qlcd_wp_chatbot_hello = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_hello', maybe_serialize($qlcd_wp_chatbot_hello));

                if (isset($_POST["qlcd_wp_chatbot_welcome_back"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_welcome_back =  wp_unslash( $_POST["qlcd_wp_chatbot_welcome_back"] );
                    $qlcd_wp_chatbot_welcome_back = sanitize_array( $qlcd_wp_chatbot_welcome_back );
                } else {
                    $qlcd_wp_chatbot_welcome_back = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_welcome_back', maybe_serialize($qlcd_wp_chatbot_welcome_back));

                if (isset($_POST["qlcd_wp_chatbot_asking_name"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_asking_name = wp_unslash( $_POST["qlcd_wp_chatbot_asking_name"] );
                    $qlcd_wp_chatbot_asking_name = sanitize_array( $qlcd_wp_chatbot_asking_name );
                } else {
                    $qlcd_wp_chatbot_asking_name = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_name', maybe_serialize($qlcd_wp_chatbot_asking_name));

                if (isset($_POST["qlcd_wp_chatbot_name_greeting"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_name_greeting = wp_unslash( $_POST["qlcd_wp_chatbot_name_greeting"] );
                    $qlcd_wp_chatbot_name_greeting = sanitize_array( $qlcd_wp_chatbot_name_greeting );
                } else {
                    $qlcd_wp_chatbot_name_greeting = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_name_greeting', maybe_serialize($qlcd_wp_chatbot_name_greeting));

                if (isset($_POST["qlcd_wp_chatbot_i_am"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_i_am = wp_unslash( $_POST["qlcd_wp_chatbot_i_am"] );
                    $qlcd_wp_chatbot_i_am = sanitize_array( $qlcd_wp_chatbot_i_am );
                } else {
                    $qlcd_wp_chatbot_i_am = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_i_am', maybe_serialize($qlcd_wp_chatbot_i_am));

                if (isset($_POST["qlcd_wp_chatbot_is_typing"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_is_typing = wp_unslash( $_POST["qlcd_wp_chatbot_is_typing"] );
                    $qlcd_wp_chatbot_is_typing = sanitize_array( $qlcd_wp_chatbot_is_typing );
                } else {
                    $qlcd_wp_chatbot_is_typing = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_is_typing', maybe_serialize($qlcd_wp_chatbot_is_typing));

                if (isset($_POST["qlcd_wp_chatbot_send_a_msg"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_send_a_msg = wp_unslash( $_POST["qlcd_wp_chatbot_send_a_msg"] );
                    $qlcd_wp_chatbot_send_a_msg = sanitize_array( $qlcd_wp_chatbot_send_a_msg );
                } else {
                    $qlcd_wp_chatbot_send_a_msg = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_send_a_msg', maybe_serialize($qlcd_wp_chatbot_send_a_msg));

                if (isset($_POST["qlcd_wp_chatbot_choose_option"])) {
                    // Assuming 'sanitize_array' is a custom function that properly sanitizes each element of the array.
                    $qlcd_wp_chatbot_choose_option = wp_unslash( $_POST["qlcd_wp_chatbot_choose_option"] );
                    $qlcd_wp_chatbot_choose_option = sanitize_array( $qlcd_wp_chatbot_choose_option );
                } else {
                    $qlcd_wp_chatbot_choose_option = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_choose_option', maybe_serialize($qlcd_wp_chatbot_choose_option));

                if (isset($_POST["qlcd_wp_chatbot_viewed_products"])) {
        
                    $qlcd_wp_chatbot_viewed_products = wp_unslash( $_POST["qlcd_wp_chatbot_viewed_products"] );
                    $qlcd_wp_chatbot_viewed_products = sanitize_array( $qlcd_wp_chatbot_viewed_products );
                } else {
                    $qlcd_wp_chatbot_viewed_products = array();
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_viewed_products', maybe_serialize($qlcd_wp_chatbot_viewed_products));
                
                if(isset($_POST["qlcd_wp_chatbot_shopping_cart"])){
                    $qlcd_wp_chatbot_shopping_cart= esc_html((@wp_unslash($_POST["qlcd_wp_chatbot_shopping_cart"])));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_shopping_cart', maybe_serialize(sanitize_array($qlcd_wp_chatbot_shopping_cart)));
                }

                if(isset($_POST["qlcd_wp_chatbot_add_to_cart"])){
                    $qlcd_wp_chatbot_add_to_cart= (@wp_unslash($_POST["qlcd_wp_chatbot_add_to_cart"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_add_to_cart', maybe_serialize(sanitize_array($qlcd_wp_chatbot_add_to_cart)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_link"])){
                    $qlcd_wp_chatbot_cart_link= @wp_unslash($_POST["qlcd_wp_chatbot_cart_link"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_link', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_link)));
                }
                if(isset($_POST["qlcd_wp_chatbot_checkout_link"])){
                    $qlcd_wp_chatbot_checkout_link= @wp_unslash($_POST["qlcd_wp_chatbot_checkout_link"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_checkout_link', maybe_serialize(sanitize_array($qlcd_wp_chatbot_checkout_link)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_welcome"])){
                    $qlcd_wp_chatbot_cart_welcome= (@wp_unslash($_POST["qlcd_wp_chatbot_cart_welcome"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_welcome', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_welcome)));
                }
                if(isset($_POST["qlcd_wp_chatbot_featured_product_welcome"])){
                    $qlcd_wp_chatbot_featured_product_welcome= @wp_unslash($_POST["qlcd_wp_chatbot_featured_product_welcome"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_featured_product_welcome', maybe_serialize(sanitize_array($qlcd_wp_chatbot_featured_product_welcome)));
                }

                if(isset($_POST["qlcd_wp_chatbot_viewed_product_welcome"])){
                    $qlcd_wp_chatbot_viewed_product_welcome= @wp_unslash($_POST["qlcd_wp_chatbot_viewed_product_welcome"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_viewed_product_welcome', maybe_serialize(sanitize_array($qlcd_wp_chatbot_viewed_product_welcome)));
                }
                if(isset($_POST["qlcd_wp_chatbot_latest_product_welcome"])){
                    $qlcd_wp_chatbot_latest_product_welcome= @wp_unslash($_POST["qlcd_wp_chatbot_latest_product_welcome"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_latest_product_welcome', maybe_serialize(sanitize_array($qlcd_wp_chatbot_latest_product_welcome)));
                }

                if(isset($_POST["qlcd_wp_chatbot_cart_title"])){
                    $qlcd_wp_chatbot_cart_title= @wp_unslash($_POST["qlcd_wp_chatbot_cart_title"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_title', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_title)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_quantity"])){
                $qlcd_wp_chatbot_cart_quantity= @wp_unslash($_POST["qlcd_wp_chatbot_cart_quantity"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_quantity', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_quantity)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_price"])){
                    $qlcd_wp_chatbot_cart_price= @wp_unslash($_POST["qlcd_wp_chatbot_cart_price"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_price', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_price)));
                }
                if(isset($_POST["qlcd_wp_chatbot_no_cart_items"])){
                    $qlcd_wp_chatbot_no_cart_items= wp_unslash(@$_POST["qlcd_wp_chatbot_no_cart_items"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_no_cart_items', maybe_serialize(sanitize_array($qlcd_wp_chatbot_no_cart_items)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_updating"])){
                    $qlcd_wp_chatbot_cart_updating= @wp_unslash($_POST["qlcd_wp_chatbot_cart_updating"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_updating', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_updating)));
                }
                if(isset($_POST["qlcd_wp_chatbot_cart_removing"])){
                    $qlcd_wp_chatbot_cart_removing= @wp_unslash($_POST["qlcd_wp_chatbot_cart_removing"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_cart_removing', maybe_serialize(sanitize_array($qlcd_wp_chatbot_cart_removing)));
                }
                //wpwBot wildcard  settings
                if (isset($_POST["qlcd_wp_chatbot_wildcard_msg"])) {
                    $qlcd_wp_chatbot_wildcard_msg = wp_unslash( $_POST["qlcd_wp_chatbot_wildcard_msg"] );
                    $qlcd_wp_chatbot_wildcard_msg = sanitize_array( $qlcd_wp_chatbot_wildcard_msg );

                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_msg', maybe_serialize($qlcd_wp_chatbot_wildcard_msg));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_msg', maybe_serialize(array()));
                }
                //empty filter message repeat.
                if (isset($_POST["qlcd_wp_chatbot_empty_filter_msg"])) {
                    $qlcd_wp_chatbot_empty_filter_msg = wp_unslash( $_POST["qlcd_wp_chatbot_empty_filter_msg"] );
                    $qlcd_wp_chatbot_empty_filter_msg = sanitize_array( $qlcd_wp_chatbot_empty_filter_msg );

                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_empty_filter_msg', maybe_serialize($qlcd_wp_chatbot_empty_filter_msg));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_empty_filter_msg', maybe_serialize(array()));
                }
				
				if (isset($_POST["qlcd_wp_chatbot_did_you_mean"])) {
                    $qlcd_wp_chatbot_did_you_mean = wp_unslash( $_POST["qlcd_wp_chatbot_did_you_mean"] );
                    $qlcd_wp_chatbot_did_you_mean = sanitize_array( $qlcd_wp_chatbot_did_you_mean );
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_did_you_mean', maybe_serialize($qlcd_wp_chatbot_did_you_mean));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_did_you_mean', maybe_serialize(array()));
                }
               //help welcome and message
                if (isset($_POST["qlcd_wp_chatbot_help_welcome"])) {
                    $qlcd_wp_chatbot_help_welcome = wp_unslash( $_POST["qlcd_wp_chatbot_help_welcome"] );
                    $qlcd_wp_chatbot_help_welcome = sanitize_array( $qlcd_wp_chatbot_help_welcome );
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_help_welcome', maybe_serialize($qlcd_wp_chatbot_help_welcome));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_help_welcome', maybe_serialize(array()));
                }
                if (isset($_POST["qlcd_wp_chatbot_help_msg"])) {
                    $qlcd_wp_chatbot_help_msg = wp_unslash( $_POST["qlcd_wp_chatbot_help_msg"] );
                    $qlcd_wp_chatbot_help_msg = sanitize_array( $qlcd_wp_chatbot_help_msg );
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_help_msg', maybe_serialize($qlcd_wp_chatbot_help_msg));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_help_msg', maybe_serialize(array()));
                }
                //To clear Conversation history.
                if (isset($_POST["qlcd_wp_chatbot_reset"])) {
                    $qlcd_wp_chatbot_reset = wp_unslash( $_POST["qlcd_wp_chatbot_reset"] );
                    $qlcd_wp_chatbot_reset = sanitize_array( $qlcd_wp_chatbot_reset );
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_reset', maybe_serialize($qlcd_wp_chatbot_reset));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_reset', maybe_serialize(array()));
                }
                //systems keyword.
                if (isset($_POST["qlcd_wp_chatbot_sys_key_help"])) {
                    $qlcd_wp_chatbot_sys_key_help = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_sys_key_help"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_help', $qlcd_wp_chatbot_sys_key_help);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_help', '');
                }
                if(isset($_POST["qlcd_wp_chatbot_sys_key_product"])){
                    $qlcd_wp_chatbot_sys_key_product = esc_html((@wp_unslash($_POST["qlcd_wp_chatbot_sys_key_product"])));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_product', sanitize_text_field($qlcd_wp_chatbot_sys_key_product));
                }
                if(isset($_POST["qlcd_wp_chatbot_sys_key_catalog"])){
                    $qlcd_wp_chatbot_sys_key_catalog = (@wp_unslash($_POST["qlcd_wp_chatbot_sys_key_catalog"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_catalog', sanitize_text_field($qlcd_wp_chatbot_sys_key_catalog));
                }
                if(isset($_POST["qlcd_wp_chatbot_sys_key_order"])){
                    $qlcd_wp_chatbot_sys_key_order = (@wp_unslash($_POST["qlcd_wp_chatbot_sys_key_order"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_order', sanitize_text_field($qlcd_wp_chatbot_sys_key_order));
                }
                if (isset($_POST["qlcd_wp_chatbot_sys_key_support"])) {
                    $qlcd_wp_chatbot_sys_key_support = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_sys_key_support"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_support', $qlcd_wp_chatbot_sys_key_support);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_support', '');
                }
                if (isset($_POST["qlcd_wp_chatbot_sys_key_reset"])) {
                    $qlcd_wp_chatbot_sys_key_reset = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_sys_key_reset"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_reset', $qlcd_wp_chatbot_sys_key_reset);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_reset', '');
                }
                if (isset($_POST["qlcd_wp_chatbot_sys_key_email"])) {
                    $qlcd_wp_chatbot_sys_key_email = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_sys_key_email"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_email', $qlcd_wp_chatbot_sys_key_email);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sys_key_email', '');
                }
                if(isset($_POST["qlcd_wp_chatbot_wildcard_product"])){
                    $qlcd_wp_chatbot_wildcard_product = (@wp_unslash($_POST["qlcd_wp_chatbot_wildcard_product"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_product', maybe_serialize(sanitize_array($qlcd_wp_chatbot_wildcard_product)));
                }
                if(isset($_POST["qlcd_wp_chatbot_wildcard_catalog"])){
                    $qlcd_wp_chatbot_wildcard_catalog = (@wp_unslash($_POST["qlcd_wp_chatbot_wildcard_catalog"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_catalog', maybe_serialize(sanitize_array($qlcd_wp_chatbot_wildcard_catalog)));
                }
                if(isset($_POST["qlcd_wp_chatbot_featured_products"])){
                    $qlcd_wp_chatbot_featured_products = (@wp_unslash($_POST["qlcd_wp_chatbot_featured_products"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_featured_products', maybe_serialize(sanitize_array($qlcd_wp_chatbot_featured_products)));
                }
                if(isset($_POST["qlcd_wp_chatbot_sale_products"])){
                    $qlcd_wp_chatbot_sale_products = (@wp_unslash($_POST["qlcd_wp_chatbot_sale_products"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_sale_products', maybe_serialize(sanitize_array($qlcd_wp_chatbot_sale_products)));
                }
                
                if (isset($_POST["qlcd_wp_chatbot_wildcard_support"])) {
                    $qlcd_wp_chatbot_wildcard_support = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_wildcard_support"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_support', $qlcd_wp_chatbot_wildcard_support);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_support', '');
                }

                if (isset($_POST["qlcd_wp_chatbot_wildcard_site_search"])) {
                    $qlcd_wp_chatbot_wildcard_site_search = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_wildcard_site_search"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_site_search', $qlcd_wp_chatbot_wildcard_site_search);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_site_search', '');
                }
                
                if(isset($_POST["qlcd_wp_chatbot_messenger_label"])){
                    $qlcd_wp_chatbot_messenger_label = (@wp_unslash($_POST["qlcd_wp_chatbot_messenger_label"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_messenger_label', maybe_serialize(sanitize_array($qlcd_wp_chatbot_messenger_label)));
                }
                //Products search .
                if (isset($_POST["qlcd_wp_chatbot_product_success"])) {
                    // Unslash the input first, then sanitize deeply as text, assuming it's an array of texts or a single text.
                    $unslashed_data = wp_unslash($_POST["qlcd_wp_chatbot_product_success"]);
                    $qlcd_wp_chatbot_product_success = map_deep($unslashed_data, 'sanitize_text_field');
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_success', maybe_serialize($qlcd_wp_chatbot_product_success));
                }
                if (isset($_POST["qlcd_wp_chatbot_product_fail"])) {
                    $qlcd_wp_chatbot_product_fail = @wp_unslash($_POST["qlcd_wp_chatbot_product_fail"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_fail', maybe_serialize(sanitize_array($qlcd_wp_chatbot_product_fail)));
                }
                if(isset($_POST["qlcd_wp_chatbot_product_asking"])){
                    $qlcd_wp_chatbot_product_asking = @wp_unslash($_POST["qlcd_wp_chatbot_product_asking"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_asking', maybe_serialize(sanitize_array($qlcd_wp_chatbot_product_asking)));
                }
                if(isset($_POST["qlcd_wp_chatbot_product_suggest"])){   
                    $qlcd_wp_chatbot_product_suggest = @wp_unslash($_POST["qlcd_wp_chatbot_product_suggest"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_suggest', maybe_serialize(sanitize_array($qlcd_wp_chatbot_product_suggest)));
                }
                if(isset($_POST["qlcd_wp_chatbot_product_infinite"])){
                    $qlcd_wp_chatbot_product_infinite = @wp_unslash($_POST["qlcd_wp_chatbot_product_infinite"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_product_infinite', maybe_serialize(sanitize_array($qlcd_wp_chatbot_product_infinite)));
                }
                if(isset($_POST["qlcd_wp_chatbot_load_more"])){
                    $qlcd_wp_chatbot_load_more = @wp_unslash($_POST["qlcd_wp_chatbot_load_more"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_load_more', maybe_serialize(sanitize_array($qlcd_wp_chatbot_load_more)));
                }
                //Order
                if(isset($_POST["qlcd_wp_chatbot_wildcard_order"])){
                    $qlcd_wp_chatbot_wildcard_order = @wp_unslash($_POST["qlcd_wp_chatbot_wildcard_order"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_wildcard_order', maybe_serialize(sanitize_array($qlcd_wp_chatbot_wildcard_order)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_welcome"])){
                    $qlcd_wp_chatbot_order_welcome = @wp_unslash($_POST["qlcd_wp_chatbot_order_welcome"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_welcome', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_welcome)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_username_asking"])){
                    $qlcd_wp_chatbot_order_username_asking = @wp_unslash($_POST["qlcd_wp_chatbot_order_username_asking"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_username_asking', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_username_asking)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_username_not_exist"])){
                    $qlcd_wp_chatbot_order_username_not_exist = @wp_unslash($_POST["qlcd_wp_chatbot_order_username_not_exist"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_username_not_exist', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_username_not_exist)));
                }
                if (isset($_POST["qlcd_wp_chatbot_order_username_thanks"])) {
                    // Unslash the input first, then sanitize deeply as text, assuming it's an array of texts or a single text.
                    $unslashed_data = wp_unslash($_POST["qlcd_wp_chatbot_order_username_thanks"]);
                    $qlcd_wp_chatbot_order_username_thanks = map_deep($unslashed_data, 'sanitize_text_field');
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_username_thanks', maybe_serialize($qlcd_wp_chatbot_order_username_thanks));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_username_password"])){
                    $qlcd_wp_chatbot_order_username_password = @wp_unslash($_POST["qlcd_wp_chatbot_order_username_password"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_username_password', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_username_password)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_password_incorrect"])){
                    $qlcd_wp_chatbot_order_password_incorrect= @wp_unslash($_POST["qlcd_wp_chatbot_order_password_incorrect"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_password_incorrect', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_password_incorrect)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_not_found"])){
                    $qlcd_wp_chatbot_order_not_found= @wp_unslash($_POST["qlcd_wp_chatbot_order_not_found"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_not_found', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_not_found)));
                }
                if(isset($_POST["qlcd_wp_chatbot_order_found"])){
                    $qlcd_wp_chatbot_order_found= @wp_unslash($_POST["qlcd_wp_chatbot_order_found"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_found', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_found)));
                }
                if(isset( $_POST["qlcd_wp_chatbot_order_email_support"])){
                    $qlcd_wp_chatbot_order_email_support= @wp_unslash($_POST["qlcd_wp_chatbot_order_email_support"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_order_email_support', maybe_serialize(sanitize_array($qlcd_wp_chatbot_order_email_support)));
                }
                //Support
                if (isset($_POST["qlcd_wp_chatbot_support_welcome"])) {
                    $qlcd_wp_chatbot_support_welcome = wp_unslash($_POST["qlcd_wp_chatbot_support_welcome"]);
                    $qlcd_wp_chatbot_support_welcome = sanitize_array($qlcd_wp_chatbot_support_welcome);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_welcome', maybe_serialize($qlcd_wp_chatbot_support_welcome));
                }
                if (isset($_POST["qlcd_wp_chatbot_support_email"])) {
                    $qlcd_wp_chatbot_support_email = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_support_email"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_email', $qlcd_wp_chatbot_support_email);
                }
                if (isset($_POST["qlcd_wp_chatbot_asking_email"])) {
                    $qlcd_wp_chatbot_asking_email = wp_unslash($_POST["qlcd_wp_chatbot_asking_email"]);
                    $qlcd_wp_chatbot_asking_email = sanitize_array($qlcd_wp_chatbot_asking_email);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_email', maybe_serialize($qlcd_wp_chatbot_asking_email));
                }
                if (isset($_POST["qlcd_wp_chatbot_asking_msg"])) {
                    $qlcd_wp_chatbot_asking_msg = wp_unslash($_POST["qlcd_wp_chatbot_asking_msg"]);
                    $qlcd_wp_chatbot_asking_msg = sanitize_array($qlcd_wp_chatbot_asking_msg);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_msg', maybe_serialize($qlcd_wp_chatbot_asking_msg));
                }
				
                if(isset($_POST["qlcd_wp_chatbot_no_result"])){
                    $qlcd_wp_chatbot_no_result = @wp_unslash($_POST["qlcd_wp_chatbot_no_result"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_no_result', maybe_serialize(sanitize_array($qlcd_wp_chatbot_no_result)));
                }
				
                if (isset($_POST["qlcd_wp_chatbot_support_option_again"])) {
                    $qlcd_wp_chatbot_support_option_again = wp_unslash($_POST["qlcd_wp_chatbot_support_option_again"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_option_again', maybe_serialize(sanitize_array($qlcd_wp_chatbot_support_option_again)));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_option_again', maybe_serialize(array()));
                }

                if (isset($_POST["qlcd_wp_chatbot_invalid_email"])) {
                    $qlcd_wp_chatbot_invalid_email = wp_unslash($_POST["qlcd_wp_chatbot_invalid_email"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_invalid_email', maybe_serialize(sanitize_array($qlcd_wp_chatbot_invalid_email)));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_invalid_email', maybe_serialize(array()));
                }

                if (isset($_POST["qlcd_wp_chatbot_support_phone"])) {
                    $qlcd_wp_chatbot_support_phone = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_support_phone"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_phone', $qlcd_wp_chatbot_support_phone);
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_support_phone', '');
                }
				
                if (isset($_POST["qlcd_wp_chatbot_asking_phone"])) {
                    $qlcd_wp_chatbot_asking_phone = wp_unslash($_POST["qlcd_wp_chatbot_asking_phone"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_phone', maybe_serialize(sanitize_array($qlcd_wp_chatbot_asking_phone)));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_phone', maybe_serialize(array()));
                }

                if (isset($_POST["qlcd_wp_chatbot_thank_for_phone"])) {
                    $qlcd_wp_chatbot_thank_for_phone = wp_unslash($_POST["qlcd_wp_chatbot_thank_for_phone"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_thank_for_phone', maybe_serialize(sanitize_array($qlcd_wp_chatbot_thank_for_phone)));
                } else {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_thank_for_phone', maybe_serialize(array()));
                }

                // Moved to AI / Settings → Notifications (lead capture plan, step 3): saved only when posted.
                if (isset($_POST["qlcd_wp_chatbot_admin_email"])) {
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_admin_email', sanitize_email(wp_unslash($_POST["qlcd_wp_chatbot_admin_email"])));
                }
				
                // Sanitize early for qlcd_wp_chatbot_email_sub
                $qlcd_wp_chatbot_email_sub = '';
                if (isset($_POST["qlcd_wp_chatbot_email_sub"])) {
                    $qlcd_wp_chatbot_email_sub = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_email_sub"]));
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_email_sub', $qlcd_wp_chatbot_email_sub);
				
                // Sanitize early for qlcd_wp_site_search, only update if set
                if (isset($_POST["qlcd_wp_site_search"])) {
                    $qlcd_wp_site_search = sanitize_text_field(wp_unslash($_POST["qlcd_wp_site_search"]));
                    qcld_wpbot_free_save_option('qlcd_wp_site_search', $qlcd_wp_site_search);
                }
				
                // Sanitize early for qlcd_wp_chatbot_email_sent
                $qlcd_wp_chatbot_email_sent = '';
                if (isset($_POST["qlcd_wp_chatbot_email_sent"])) {
                    $qlcd_wp_chatbot_email_sent = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_email_sent"]));
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_email_sent', $qlcd_wp_chatbot_email_sent);

                // Sanitize early for qlcd_wp_chatbot_email_fail
                $qlcd_wp_chatbot_email_fail = '';
                if (isset($_POST["qlcd_wp_chatbot_email_fail"])) {
                    $qlcd_wp_chatbot_email_fail = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_email_fail"]));
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_email_fail', $qlcd_wp_chatbot_email_fail);

                // Sanitize early for qlcd_wp_chatbot_relevant_post_link_openai
                $qlcd_wp_chatbot_relevant_post_link_openai = '';
                if (isset($_POST["qlcd_wp_chatbot_relevant_post_link_openai"])) {
                    $qlcd_wp_chatbot_relevant_post_link_openai = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_relevant_post_link_openai"]));
                }
                qcld_wpbot_free_save_option('qlcd_wp_chatbot_relevant_post_link_openai', $qlcd_wp_chatbot_relevant_post_link_openai);
                //Notifications messages building.
                if (isset($_POST["qlcd_wp_chatbot_notification_interval"])) {
                    $qlcd_wp_chatbot_notification_interval = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_notification_interval"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_notification_interval', $qlcd_wp_chatbot_notification_interval);
                }

                if(isset($_POST["qlcd_wp_chatbot_notifications"])){
                    $qlcd_wp_chatbot_notifications = @wp_unslash($_POST["qlcd_wp_chatbot_notifications"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_notifications', maybe_serialize(sanitize_array($qlcd_wp_chatbot_notifications)));
                }
                //Support building part.
               
                $allowed_html = array(
                    'a' => array(
                        'href' => array(),
                        'title' => array()
                    ),
                    'br' => array(),
                    'em' => array(),
                    'strong' => array(),
                );
                $support_query = @wp_unslash($_POST["support_query"]);
                $clean_support_query = [];
                if(!empty($support_query)){
                    foreach($support_query as $key => $val) {
                    
                        $clean_support_query[wp_kses($key,$allowed_html)] = wp_kses($val,$allowed_html);
                    }
                }
                qcld_wpbot_free_save_option('support_query', (maybe_serialize($clean_support_query)));
                $support_ans = @wp_unslash($_POST["support_ans"]);
                $clean_support_ans = [];
                if(!empty($support_query)){
                    foreach($support_ans as $key => $val) {
                        // Paragraphs, lists and links from the editor are kept (support ticket 6515).
                        $clean_support_ans[wp_kses($key,$allowed_html)] = ( method_exists( '\QuantumCloud\Chatbot\Text\Owner_Text', 'faq_html' ) ? \QuantumCloud\Chatbot\Text\Owner_Text::faq_html( (string) $val ) : ( class_exists( '\QuantumCloud\Chatbot\Text\Owner_Text' ) ? \QuantumCloud\Chatbot\Text\Owner_Text::clean( (string) $val ) : wp_kses($val,$allowed_html) ) ); // FAQ answers keep their pictures.
                    }
                }
                qcld_wpbot_free_save_option('support_ans', (maybe_serialize($clean_support_ans)));
                //Create Mobile app pages.
                if(isset( $_POST["wp_chatbot_app_pages"])) {
                    $wp_chatbot_app_pages = wp_unslash($_POST["wp_chatbot_app_pages"]);
                }else{ $wp_chatbot_app_pages='';}
                qcld_wpbot_free_save_option('wp_chatbot_app_pages', wp_unslash($wp_chatbot_app_pages));
                //Messenger Options
                if(isset( $_POST["enable_wp_chatbot_messenger"])) {
                    $enable_wp_chatbot_messenger = wp_unslash($_POST["enable_wp_chatbot_messenger"]);
                }else{ $enable_wp_chatbot_messenger='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_messenger', wp_unslash($enable_wp_chatbot_messenger));
                if(isset( $_POST["enable_wp_chatbot_messenger_floating_icon"])) {
                    $enable_wp_chatbot_messenger_floating_icon = wp_unslash($_POST["enable_wp_chatbot_messenger_floating_icon"]);
                }else{ $enable_wp_chatbot_messenger_floating_icon='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_messenger_floating_icon', wp_unslash($enable_wp_chatbot_messenger_floating_icon));
                if(isset($_POST["qlcd_wp_chatbot_fb_app_id"])){
                    $qlcd_wp_chatbot_fb_app_id = @wp_unslash($_POST["qlcd_wp_chatbot_fb_app_id"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_fb_app_id', sanitize_text_field($qlcd_wp_chatbot_fb_app_id));
                }
                if(isset($_POST["qlcd_wp_chatbot_fb_page_id"])){
                    $qlcd_wp_chatbot_fb_page_id = @wp_unslash($_POST["qlcd_wp_chatbot_fb_page_id"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_fb_page_id', sanitize_text_field($qlcd_wp_chatbot_fb_page_id));
                }
                if(isset($_POST["qlcd_wp_chatbot_fb_color"])){
                    $qlcd_wp_chatbot_fb_color= @wp_unslash($_POST["qlcd_wp_chatbot_fb_color"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_fb_color', wp_unslash($qlcd_wp_chatbot_fb_color));
                }
                if(isset($_POST["qlcd_wp_chatbot_fb_in_msg"])){
                    $qlcd_wp_chatbot_fb_in_msg = @wp_unslash($_POST["qlcd_wp_chatbot_fb_in_msg"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_fb_in_msg', stripslashes(sanitize_text_field($qlcd_wp_chatbot_fb_in_msg)));
                }
                if(isset($_POST["qlcd_wp_chatbot_fb_out_msg"])){
                    $qlcd_wp_chatbot_fb_out_msg = @wp_unslash($_POST["qlcd_wp_chatbot_fb_out_msg"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_fb_out_msg', stripslashes(sanitize_text_field($qlcd_wp_chatbot_fb_out_msg)));
                }
                //Skype option
                if(isset( $_POST["enable_wp_chatbot_skype_floating_icon"])) {
                $enable_wp_chatbot_skype_floating_icon = wp_unslash($_POST["enable_wp_chatbot_skype_floating_icon"]);
                }else{ $enable_wp_chatbot_skype_floating_icon='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_skype_floating_icon', sanitize_text_field($enable_wp_chatbot_skype_floating_icon));
                if(isset( $_POST["enable_wp_chatbot_skype_id"])) {
                    $enable_wp_chatbot_skype_id = wp_unslash($_POST["enable_wp_chatbot_skype_id"]);
                }else{ $enable_wp_chatbot_skype_id='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_skype_id', sanitize_text_field($enable_wp_chatbot_skype_id));
                //WhatsApp
                if(isset( $_POST["enable_wp_chatbot_whats"])) {
                    $enable_wp_chatbot_whats= wp_unslash($_POST["enable_wp_chatbot_whats"]);
                }else{ $enable_wp_chatbot_whats='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_whats', sanitize_text_field($enable_wp_chatbot_whats));
                if(isset($_POST["qlcd_wp_chatbot_whats_label"])){
                    $qlcd_wp_chatbot_whats_label = @wp_unslash($_POST["qlcd_wp_chatbot_whats_label"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_whats_label', maybe_serialize(sanitize_array($qlcd_wp_chatbot_whats_label)));
                }
                if(isset( $_POST["enable_wp_chatbot_floating_whats"])) {
                    $enable_wp_chatbot_floating_whats= wp_unslash($_POST["enable_wp_chatbot_floating_whats"]);
                }else{ $enable_wp_chatbot_floating_whats='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_floating_whats', sanitize_text_field($enable_wp_chatbot_floating_whats));
                if(isset($_POST["qlcd_wp_chatbot_whats_num"])){
                    $qlcd_wp_chatbot_whats_num = @wp_unslash($_POST["qlcd_wp_chatbot_whats_num"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_whats_num', sanitize_text_field($qlcd_wp_chatbot_whats_num));
                }
               //Viber
                if(isset( $_POST["enable_wp_chatbot_floating_viber"])) {
                    $enable_wp_chatbot_floating_viber = wp_unslash($_POST["enable_wp_chatbot_floating_viber"]);
                }else{ $enable_wp_chatbot_floating_viber='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_floating_viber', sanitize_text_field($enable_wp_chatbot_floating_viber));
                if(isset($_POST["qlcd_wp_chatbot_viber_acc"])){
                    $qlcd_wp_chatbot_viber_acc = @wp_unslash($_POST["qlcd_wp_chatbot_viber_acc"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_viber_acc', sanitize_text_field($qlcd_wp_chatbot_viber_acc));
                }
                //Others integration
                if(isset( $_POST["enable_wp_chatbot_floating_phone"])) {
                    $enable_wp_chatbot_floating_phone = wp_unslash($_POST["enable_wp_chatbot_floating_phone"]);
                }else{ $enable_wp_chatbot_floating_phone='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_floating_phone', sanitize_text_field($enable_wp_chatbot_floating_phone));
                if(isset($_POST["qlcd_wp_chatbot_phone"])){
                    $qlcd_wp_chatbot_phone = @wp_unslash($_POST["qlcd_wp_chatbot_phone"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_phone', sanitize_text_field($qlcd_wp_chatbot_phone));
                }

                if(isset( $_POST["enable_wp_chatbot_floating_link"])) {
                    $enable_wp_chatbot_floating_link = wp_unslash($_POST["enable_wp_chatbot_floating_link"]);
                }else{ $enable_wp_chatbot_floating_link='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_floating_link', sanitize_text_field($enable_wp_chatbot_floating_link));
                if(isset($_POST["qlcd_wp_chatbot_weblink"])){
                    $qlcd_wp_chatbot_weblink = @wp_unslash($_POST["qlcd_wp_chatbot_weblink"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_weblink', sanitize_text_field($qlcd_wp_chatbot_weblink));
                }

                //Re Targetting.
                if(isset($_POST["qlcd_wp_chatbot_ret_greet"])){
                    $qlcd_wp_chatbot_ret_greet = @wp_unslash($_POST["qlcd_wp_chatbot_ret_greet"]);
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_ret_greet', sanitize_text_field($qlcd_wp_chatbot_ret_greet));
                }

                if(isset( $_POST["enable_wp_chatbot_exit_intent"])) {
                    $enable_wp_chatbot_exit_intent = wp_unslash($_POST["enable_wp_chatbot_exit_intent"]);
                }else{ $enable_wp_chatbot_exit_intent='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_exit_intent', sanitize_text_field($enable_wp_chatbot_exit_intent));

                if(isset($_POST["wp_chatbot_exit_intent_msg"])){
                    $wp_chatbot_exit_intent_msg = @wp_unslash($_POST["wp_chatbot_exit_intent_msg"]);
                    qcld_wpbot_free_save_option('wp_chatbot_exit_intent_msg', wp_unslash($wp_chatbot_exit_intent_msg));
                }

                if(isset( $_POST["wp_chatbot_exit_intent_once"])) {
                    $wp_chatbot_exit_intent_once = wp_unslash($_POST["wp_chatbot_exit_intent_once"]);
                }else{ $wp_chatbot_exit_intent_once='';}
                qcld_wpbot_free_save_option('wp_chatbot_exit_intent_once', sanitize_text_field($wp_chatbot_exit_intent_once));

                if(isset( $_POST["enable_wp_chatbot_scroll_open"])) {
                    $enable_wp_chatbot_scroll_open = wp_unslash($_POST["enable_wp_chatbot_scroll_open"]);
                }else{ $enable_wp_chatbot_scroll_open='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_scroll_open', sanitize_text_field($enable_wp_chatbot_scroll_open));

                if(isset($_POST["wp_chatbot_scroll_open_msg"])){
                    $wp_chatbot_scroll_open_msg= @wp_unslash($_POST["wp_chatbot_scroll_open_msg"]);
                    qcld_wpbot_free_save_option('wp_chatbot_scroll_open_msg', wp_unslash($wp_chatbot_scroll_open_msg));
                }

                if(isset($_POST["wp_chatbot_scroll_percent"])){
                    $wp_chatbot_scroll_percent= @wp_unslash($_POST["wp_chatbot_scroll_percent"]);
                    qcld_wpbot_free_save_option('wp_chatbot_scroll_percent', wp_unslash($wp_chatbot_scroll_percent));
                }

                if(isset( $_POST["wp_chatbot_scroll_once"])) {
                    $wp_chatbot_scroll_once = sanitize_text_field(wp_unslash($_POST["wp_chatbot_scroll_once"]));
                }else{ $wp_chatbot_scroll_once='';}
                qcld_wpbot_free_save_option('wp_chatbot_scroll_once', $wp_chatbot_scroll_once);

                if(isset( $_POST["enable_wp_chatbot_auto_open"])) {
                    $enable_wp_chatbot_auto_open = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_auto_open"]));
                }else{ $enable_wp_chatbot_auto_open='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_auto_open', $enable_wp_chatbot_auto_open);

                if(isset( $_POST["enable_wp_chatbot_ret_sound"])) {
                    $enable_wp_chatbot_ret_sound = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_ret_sound"]));
                }else{ $enable_wp_chatbot_ret_sound='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_ret_sound', $enable_wp_chatbot_ret_sound);

                if(isset( $_POST["enable_wp_chatbot_sound_initial"])) {
                    $enable_wp_chatbot_sound_initial = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_sound_initial"]));
                }else{ $enable_wp_chatbot_sound_initial='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_sound_initial', $enable_wp_chatbot_sound_initial);


                if(isset($_POST["wp_chatbot_auto_open_msg"])){
                    $wp_chatbot_auto_open_msg = @wp_unslash($_POST["wp_chatbot_auto_open_msg"]);
                    qcld_wpbot_free_save_option('wp_chatbot_auto_open_msg', wp_unslash($wp_chatbot_auto_open_msg));
                }

                if(isset($_POST["wp_chatbot_auto_open_time"])){
                    $wp_chatbot_auto_open_time = @wp_unslash($_POST["wp_chatbot_auto_open_time"]);
                    qcld_wpbot_free_save_option('wp_chatbot_auto_open_time', wp_unslash($wp_chatbot_auto_open_time));
                }
                //to complate checkout.
                if(isset( $_POST["enable_wp_chatbot_ret_user_show"])) {
                    $enable_wp_chatbot_ret_user_show = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_ret_user_show"]));
                }else{ $enable_wp_chatbot_ret_user_show='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_ret_user_show', $enable_wp_chatbot_ret_user_show);

                if(isset( $_POST["enable_wp_chatbot_inactive_time_show"])) {
                    $enable_wp_chatbot_inactive_time_show = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_inactive_time_show"]));
                }else{ $enable_wp_chatbot_inactive_time_show='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_inactive_time_show', $enable_wp_chatbot_inactive_time_show);

                if(isset($_POST["wp_chatbot_inactive_time"])){
                    $wp_chatbot_inactive_time = @wp_unslash($_POST["wp_chatbot_inactive_time"]);
                    qcld_wpbot_free_save_option('wp_chatbot_inactive_time', sanitize_text_field($wp_chatbot_inactive_time));
                }

                if(isset($_POST["wp_chatbot_checkout_msg"])){
                    $wp_chatbot_checkout_msg = @wp_unslash($_POST["wp_chatbot_checkout_msg"]);
                    qcld_wpbot_free_save_option('wp_chatbot_checkout_msg', wp_unslash($wp_chatbot_checkout_msg));
                }

                if(isset( $_POST["wp_chatbot_auto_open_once"])) {
                    $wp_chatbot_auto_open_once = sanitize_text_field(wp_unslash($_POST["wp_chatbot_auto_open_once"]));
                }else{ $wp_chatbot_auto_open_once='';}
                qcld_wpbot_free_save_option('wp_chatbot_auto_open_once', $wp_chatbot_auto_open_once);

                if(isset( $_POST["wp_chatbot_inactive_once"])) {
                    $wp_chatbot_inactive_once = sanitize_text_field(wp_unslash($_POST["wp_chatbot_inactive_once"]));
                }else{ $wp_chatbot_inactive_once='';}
                qcld_wpbot_free_save_option('wp_chatbot_inactive_once', $wp_chatbot_inactive_once);


                if(isset($_POST["wp_chatbot_proactive_bg_color"])){
                    $wp_chatbot_proactive_bg_color = @wp_unslash($_POST["wp_chatbot_proactive_bg_color"]);
                    qcld_wpbot_free_save_option('wp_chatbot_proactive_bg_color', sanitize_text_field($wp_chatbot_proactive_bg_color));
                }

                if(isset( $_POST["disable_wp_chatbot_call_gen"])) {
                    $disable_wp_chatbot_call_gen = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_call_gen"]));
                }else{ $disable_wp_chatbot_call_gen='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_call_gen', $disable_wp_chatbot_call_gen);
				
				if(isset( $_POST["disable_wp_chatbot_site_search"])) {
                    $disable_wp_chatbot_site_search = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_site_search"]));
                    qcld_wpbot_free_save_option('enable_wp_chatbot_post_content', '');
                }else{ $disable_wp_chatbot_site_search='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_site_search', $disable_wp_chatbot_site_search);

                if(isset( $_POST["enable_wp_chatbot_post_content"])) {
                    $enable_wp_chatbot_post_content = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_post_content"]));
                    
                }else{ $enable_wp_chatbot_post_content='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_post_content', $enable_wp_chatbot_post_content);

                if(isset( $_POST["disable_wp_chatbot_call_sup"])) {
                    $disable_wp_chatbot_call_sup = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_call_sup"]));
                }else{ $disable_wp_chatbot_call_sup='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_call_sup', $disable_wp_chatbot_call_sup);

                if(isset( $_POST["disable_wp_chatbot_feedback"])) {
                    $disable_wp_chatbot_feedback = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_feedback"]));
                }else{ $disable_wp_chatbot_feedback='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_feedback', $disable_wp_chatbot_feedback);
				
				if(isset( $_POST["disable_wp_chatbot_faq"])) {
                    $disable_wp_chatbot_faq = sanitize_text_field(wp_unslash($_POST["disable_wp_chatbot_faq"]));
                }else{ $disable_wp_chatbot_faq='';}
                qcld_wpbot_free_save_option('disable_wp_chatbot_faq', $disable_wp_chatbot_faq);

                if(isset($_POST["qlcd_wp_chatbot_feedback_label"])){
                    $qlcd_wp_chatbot_feedback_label = (@wp_unslash($_POST["qlcd_wp_chatbot_feedback_label"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_feedback_label', maybe_serialize(sanitize_array($qlcd_wp_chatbot_feedback_label)));
                }

                if(isset( $_POST["enable_wp_chatbot_meta_title"])) {
                    $enable_wp_chatbot_meta_title = sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_meta_title"]));
                }else{ $enable_wp_chatbot_meta_title='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_meta_title', $enable_wp_chatbot_meta_title);

                if(isset($_POST["qlcd_wp_chatbot_meta_label"])){
                    $qlcd_wp_chatbot_meta_label = esc_html(@wp_unslash($_POST["qlcd_wp_chatbot_meta_label"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_meta_label', stripslashes(sanitize_text_field($qlcd_wp_chatbot_meta_label)));
                }

                if (isset($_POST["qlcd_wp_chatbot_phone_sent"])) {
                    $qlcd_wp_chatbot_phone_sent = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_phone_sent"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_phone_sent', $qlcd_wp_chatbot_phone_sent);
                }

                if (isset($_POST["qlcd_wp_chatbot_phone_fail"])) {
                    $qlcd_wp_chatbot_phone_fail = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_phone_fail"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_phone_fail', $qlcd_wp_chatbot_phone_fail);
                }

                if (isset($_POST["qlcd_wp_chatbot_asking_search_keyword"])) {
                    $qlcd_wp_chatbot_asking_search_keyword = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_asking_search_keyword"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_asking_search_keyword', $qlcd_wp_chatbot_asking_search_keyword);
                }

                if (isset($_POST["qlcd_wp_chatbot_found_result"])) {
                    $qlcd_wp_chatbot_found_result = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_found_result"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_found_result', $qlcd_wp_chatbot_found_result);
                }
                
                if(isset( $_POST["enable_wp_chatbot_opening_hour"])) {
                    $enable_wp_chatbot_opening_hour = stripslashes(sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_opening_hour"])));
                }else{ $enable_wp_chatbot_opening_hour='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_opening_hour', esc_html($enable_wp_chatbot_opening_hour));

                if(isset($_POST["wpwbot_hours"])){
                    $wpwbot_hours= @wp_unslash($_POST["wpwbot_hours"]);
                    qcld_wpbot_free_save_option('wpwbot_hours', maybe_serialize(sanitize_array($wpwbot_hours)));
                }

                if(isset( $_POST["enable_wp_chatbot_dailogflow"])) {
                    $enable_wp_chatbot_dailogflow = stripslashes(sanitize_text_field(wp_unslash($_POST["enable_wp_chatbot_dailogflow"])));
                }else{ $enable_wp_chatbot_dailogflow='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_dailogflow', $enable_wp_chatbot_dailogflow);

                if(isset($_POST["qlcd_wp_chatbot_dialogflow_client_token"])){
                    $qlcd_wp_chatbot_dialogflow_client_token= esc_html(@wp_unslash($_POST["qlcd_wp_chatbot_dialogflow_client_token"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_dialogflow_client_token', stripslashes(sanitize_text_field($qlcd_wp_chatbot_dialogflow_client_token)));
                }

                if (isset($_POST["qlcd_wp_chatbot_dialogflow_defualt_reply"])) {
                    $qlcd_wp_chatbot_dialogflow_defualt_reply = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_dialogflow_defualt_reply"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_dialogflow_defualt_reply', $qlcd_wp_chatbot_dialogflow_defualt_reply);
                }
				
				if (isset($_POST["qlcd_wp_chatbot_dialogflow_agent_language"])) {
                    $qlcd_wp_chatbot_dialogflow_agent_language = sanitize_text_field(wp_unslash($_POST["qlcd_wp_chatbot_dialogflow_agent_language"]));
                    qcld_wpbot_free_save_option('qlcd_wp_chatbot_dialogflow_agent_language', $qlcd_wp_chatbot_dialogflow_agent_language);
                }
                // style option save.
                if(isset( $_POST["enable_wp_chatbot_custom_color"])) {
                    $enable_wp_chatbot_custom_color = esc_html(wp_unslash($_POST["enable_wp_chatbot_custom_color"]));
                }else{ $enable_wp_chatbot_custom_color='';}
                qcld_wpbot_free_save_option('enable_wp_chatbot_custom_color', stripslashes(sanitize_text_field($enable_wp_chatbot_custom_color)));
                if (isset($_POST["wp_chatbot_text_color"])) {
                    $wp_chatbot_text_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_text_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_text_color', $wp_chatbot_text_color);
                }
                
                if (isset($_POST["wp_chatbot_floatingiconbg_color"])) {
                    $wp_chatbot_floatingiconbg_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_floatingiconbg_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_floatingiconbg_color', $wp_chatbot_floatingiconbg_color);
                }

                if (isset($_POST["wp_chatbot_link_color"])) {
                    $wp_chatbot_link_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_link_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_link_color', $wp_chatbot_link_color);
                }

                if (isset($_POST["wp_chatbot_link_hover_color"])) {
                    $wp_chatbot_link_hover_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_link_hover_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_link_hover_color', $wp_chatbot_link_hover_color);
                }

                if (isset($_POST["wp_chatbot_bot_msg_bg_color"])) {
                    $wp_chatbot_bot_msg_bg_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_bot_msg_bg_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_bot_msg_bg_color', $wp_chatbot_bot_msg_bg_color);
                }

                if (isset($_POST["wp_chatbot_bot_msg_text_color"])) {
                    $wp_chatbot_bot_msg_text_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_bot_msg_text_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_bot_msg_text_color', $wp_chatbot_bot_msg_text_color);
                }

                if (isset($_POST["wp_chatbot_user_msg_bg_color"])) {
                    $wp_chatbot_user_msg_bg_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_user_msg_bg_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_user_msg_bg_color', $wp_chatbot_user_msg_bg_color);
                }

                if (isset($_POST["wp_chatbot_user_msg_text_color"])) {
                    $wp_chatbot_user_msg_text_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_user_msg_text_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_user_msg_text_color', $wp_chatbot_user_msg_text_color);
                }

				if (isset($_POST["wp_chatbot_buttons_bg_color"])) {
                    $wp_chatbot_buttons_bg_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_buttons_bg_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_buttons_bg_color', $wp_chatbot_buttons_bg_color);
                }

                if (isset($_POST["wp_chatbot_buttons_text_color"])) {
                    $wp_chatbot_buttons_text_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_buttons_text_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_buttons_text_color', $wp_chatbot_buttons_text_color);
                }

                if (isset($_POST["wp_chatbot_buttons_bg_color_hover"])) {
                    $wp_chatbot_buttons_bg_color_hover = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_buttons_bg_color_hover"]));
                    qcld_wpbot_free_save_option('wp_chatbot_buttons_bg_color_hover', $wp_chatbot_buttons_bg_color_hover);
                }

                if (isset($_POST["wp_chatbot_buttons_text_color_hover"])) {
                    $wp_chatbot_buttons_text_color_hover = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_buttons_text_color_hover"]));
                    qcld_wpbot_free_save_option('wp_chatbot_buttons_text_color_hover', $wp_chatbot_buttons_text_color_hover);
                }

                if (isset($_POST["wp_chatbot_theme_secondary_color"])) {
                    $wp_chatbot_theme_secondary_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_theme_secondary_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_theme_secondary_color', $wp_chatbot_theme_secondary_color);
                }
                if (isset($_POST["wp_chatbot_header_background_color"])) {
                    $wp_chatbot_header_background_color = sanitize_hex_color(wp_unslash($_POST["wp_chatbot_header_background_color"]));
                    qcld_wpbot_free_save_option('wp_chatbot_header_background_color', $wp_chatbot_header_background_color);
                }

                if (isset($_POST["wp_chatbot_font_size"])) {
                    $wp_chatbot_font_size = sanitize_text_field(wp_unslash($_POST["wp_chatbot_font_size"]));
                    // Additional validation for font size format (e.g., '14px', '1.2em') could be added here if strict adherence to CSS units is required.
                    qcld_wpbot_free_save_option('wp_chatbot_font_size', $wp_chatbot_font_size);
                }
                if (isset($_POST["wp_chat_bot_font_family"])) {
                    $wp_chat_bot_font_family = sanitize_text_field(wp_unslash($_POST["wp_chat_bot_font_family"]));
                    qcld_wpbot_free_save_option('wp_chat_bot_font_family', $wp_chat_bot_font_family);
                }
                if (isset($_POST["wp_chat_user_font_family"])) {
                    $wp_chat_user_font_family = sanitize_text_field(wp_unslash($_POST["wp_chat_user_font_family"]));
                    qcld_wpbot_free_save_option('wp_chat_user_font_family', $wp_chat_user_font_family);
                }
                if (isset($_POST['wp_chatbot_user_font'])) {
                    $wp_chatbot_user_font = sanitize_text_field(wp_unslash($_POST['wp_chatbot_user_font']));
                    qcld_wpbot_free_save_option('wp_chatbot_user_font', $wp_chatbot_user_font);
                }
                if (isset($_POST['wp_chatbot_bot_font'])) {
                    $wp_chatbot_bot_font = sanitize_text_field(wp_unslash($_POST['wp_chatbot_bot_font']));
                    qcld_wpbot_free_save_option('wp_chatbot_bot_font', $wp_chatbot_bot_font);
                }

                set_transient( 'qcld_bot_clear_cache', 1, DAY_IN_SECONDS );

                wp_enqueue_script( 'wp_chatbot_bot-front-js', plugins_url(basename(plugin_dir_path(__FILE__))) . '/js/sweetalrt.js', array('jquery'), '', true);
                $script = "
                    console.log('sdaas');
                    function callsweetalert(){
                        Swal.fire({
                            title: 'Your settings are saved.',
                            html: '<p style=font-size:14px>Please clear your browser <b>cache</b> and <b>cookies</b> both and reload the front end before testing. Alternatively, you can launch a new browser window in <b>Incognito</b>/Private mode (Ctrl+Shift+N in chrome) to test.</p>',
                            width: 450,
                            icon: 'success',
                         confirmButtonText: 'Got it',
                        confirmButtonWidth: 100,
                        confirmButtonClass: 'btn btn-lg',    
                        }).then((result) => {
                           // location.reload();
                        })
                    }
                  callsweetalert();
                ";

                wp_add_inline_script( 'wp_chatbot_bot-front-js', $script );
            }
        }
    }
    /**
     * Display Notifications on specific criteria.
     *
     * @since    2.14
     */
    public static function wpcommerce_inactive_notice_for_wp_chatbot()
    {
        if (current_user_can('activate_plugins')) :
            if (!class_exists('wpCommerce')) :
                deactivate_plugins(plugin_basename(__FILE__));
                ?>
<div id="message" class="error">
  <p>
    <?php
                        printf(
                            '%s WPBot for wpCommerce REQUIRES wpCommerce%s %swpCommerce%s must be active for WPBot to work. Please install & activate wpCommerce.',
                            '<strong>',
                            '</strong><br>',
                            '<a href="http://wordpress.org/extend/plugins/wpcommerce/" target="_blank" >',
                            '</a>'
                        );
                        ?>
  </p>
</div>
<?php
            elseif (version_compare(get_option('wpcommerce_db_version'), QCLD_wpCHATBOT_REQUIRED_wpCOMMERCE_VERSION, '<')) :
                ?>
<div id="message" class="error"> 
  <!--<p style="float: right; color: #9A9A9A; font-size: 13px; font-style: italic;">For more information <a href="http://cxthemes.com/plugins/update-notice.html" target="_blank" style="color: inheret;">click here</a></p>-->
  <p>
    <?php
                        printf(
                            '%WPBot for wpCommerce is inactive%s This version of WpBot requires wpCommerce %s or newer. For more information about our wpCommerce version support %sclick here%s.',
                            '<strong>',
                            '</strong><br>',
                            esc_html( QCLD_wpCHATBOT_REQUIRED_wpCOMMERCE_VERSION )
                        );
                        ?>
  </p>
  <div style="clear:both;"></div>
</div>
<?php
            endif;
        endif;
    }
    /**
     * Admin notice for table reindex
     */
    public function admin_notice_reindex() { ?>
<div class="updated notice is-dismissible">
  <p><?php
    // translators: %s: A link to the Re-Index Products page.
    printf( esc_html__( 'WPBot Pro : To Enable Title, Content, Excerpt, Categories, Tag and SKU Search Re-Index Products is required. %s', 'chatbot' ),'<a class="button button-secondary" href="'.esc_url( admin_url( 'admin.php?page=wpbot') ).'">'.esc_html__( 'Re-Index Products', 'chatbot' ).'</a>'); ?></p>
</div>
<?php }
}
}
/**
 * Instantiate plugin.
 *
 */
if (!function_exists('qcld_wb_chatboot_plugin_init')) {
    function qcld_wb_chatboot_plugin_init()
    {
        global $qcld_wb_chatbot;
        $qcld_wb_chatbot = qcld_wb_Chatbot_free::qcld_wb_chatbot_get_instance();
    }
}
add_action('plugins_loaded', 'qcld_wb_chatboot_plugin_init');
/*
 * Initial Options will be insert as defualt data
 */
register_activation_hook(__FILE__, 'qcld_wb_chatboot_defualt_options');
if( !function_exists('qcld_wb_chatboot_defualt_options') ){
function qcld_wb_chatboot_defualt_options(){
	
	global $wpdb;
	// A first install: no chat text and no Back to Start choice saved yet (every activation stores the texts).
	$qcld_first_install = false === get_option( 'qlcd_wp_chatbot_back_to_start' ) && false === get_option( 'disable_back_to_start_menu' );
	$collate = '';
	
	if ( $wpdb->has_cap( 'collation' ) ) {

		if ( ! empty( $wpdb->charset ) ) {

			$collate .= "DEFAULT CHARACTER SET $wpdb->charset";
		}
		if ( ! empty( $wpdb->collate ) ) {

			$collate .= " COLLATE $wpdb->collate";

		}
	}
	
    //Bot User Table
    $table1    = $wpdb->prefix.'wpbot_sessions';
	$sql_sliders_Table1 = "
		CREATE TABLE IF NOT EXISTS `$table1` (
		  `id` int(11) NOT NULL AUTO_INCREMENT,
		  `session` int(11) NOT NULL,
		  PRIMARY KEY (`id`)
		)  $collate AUTO_INCREMENT=1 ";
		
	require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql_sliders_Table1 );
	
	//Bot Response Table
    $table1    = $wpdb->prefix.'wpbot_response';
    // Whether this activation creates the response table (a fresh install), so the sample is only added then.
    $str_table_is_new = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table1 ) ) ) != $table1 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $sql_sliders_Table1 = "
        CREATE TABLE IF NOT EXISTS `$table1` (
        `id` INT UNSIGNED AUTO_INCREMENT NOT NULL PRIMARY KEY,
        `query` TEXT NOT NULL,
        `keyword` TEXT NOT NULL,
        `response` TEXT NOT NULL,
        `category` varchar(256) NOT NULL,
        `intent` varchar(256) NOT NULL,
        `custom` varchar(256) NOT NULL,
        `lang`	   varchar(25) NULL,
        FULLTEXT(`query`, `keyword`, `response`)
        )  $collate AUTO_INCREMENT=1 ENGINE=InnoDB";
        
    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql_sliders_Table1 );


    //Bot Response Table
			$table_rag_documents = $wpdb->prefix . "rag_documents";

			$charset = $wpdb->get_charset_collate();
			if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table_rag_documents))) != $table_rag_documents) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
				$sql_rag_documents = "CREATE TABLE $table_rag_documents (
				id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
				doc_id VARCHAR(100) DEFAULT NULL,
				title VARCHAR(255) NOT NULL,
				content LONGTEXT NOT NULL,
				embedding LONGTEXT NOT NULL,
				source_type VARCHAR(20) DEFAULT 'post', 
				source_url VARCHAR(255) DEFAULT NULL,
				file_url TEXT DEFAULT NULL,
				metadata LONGTEXT DEFAULT NULL,
				status VARCHAR(50) DEFAULT 'complete',
				created_at DATETIME DEFAULT CURRENT_TIMESTAMP
			) $charset;";
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				dbDelta($sql_rag_documents);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
                        $table_report = $wpdb->prefix . 'wpbot_chat_report';

			if ( $wpdb->get_var( $wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table_report)) ) != $table_report ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
			$charset_collate = $wpdb->get_charset_collate();
			$sql_report = "
				CREATE TABLE `$table_report` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`user_id` int(11) NOT NULL,
					`conversation_id` int(11) DEFAULT NULL,
					`message` longtext NOT NULL,
					`feedback` varchar(20) DEFAULT NULL,
					`meta_info` text DEFAULT NULL,
					`created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY (`id`)
				) $charset_collate AUTO_INCREMENT=1;
			";

				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				dbDelta( $sql_report );
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
	
	// New installs ask visitors for their email after their name (owner, 13 November 2026). Only on a fresh
	// install (the response table is created now) with no saved choice, so existing sites keep theirs.
	if ( $str_table_is_new && false === get_option( 'enable_asking_for_email', false ) ) {
		update_option( 'enable_asking_for_email', '1' );
	}

	// New installs turn on "Use the Knowledge Base" and "Use the current page" in AI Settings (owner,
	// 13 November 2026). The chatbot module reads this once, the first time it builds its AI settings.
	if ( $str_table_is_new ) {
		add_option( 'qcld_wpbot_chat_new_install', 1, '', false );
		// Off-grid round 1: the chatbot module sets the new site up on the next request (Off-grid mode
		// on, knowledge base reading, Help Center off) and the setup wizard opens.
		add_option( 'qcld_wpbot_chat_first_install', 'pending', '', false );
	}

	// Add the sample Simple Text Response only once, on a fresh install. It used to be re-added on every
	// activation after the owner deleted it (id 1 is never reused). The option remembers it was added.
	if ( $str_table_is_new && ! get_option( 'qcld_wpbot_sample_str_added' ) ) {
	
        $query = 'Sample Question ?';
        $response = 'Sample Answer';

		$data = array('query' => $query, 'keyword' => '', 'response'=> $response, 'intent'=> '');
		$format = array('%s','%s', '%s', '%s');
		$wpdb->insert($table1,$data,$format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
	update_option( 'qcld_wpbot_sample_str_added', 1, false );

    $table = $wpdb->prefix . 'wpbot_subscription';
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) != $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
            $sql_sliders_Table = "
            CREATE TABLE IF NOT EXISTS `$table` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(256) NOT NULL,
            `email` varchar(256) NOT NULL,
            `phone` varchar(256) NOT NULL,
            `url` text NOT NULL,
            `date` datetime NOT NULL,
            `user_agent` text NOT NULL,
            PRIMARY KEY (`id`)
            )  $collate AUTO_INCREMENT=1 ";
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql_sliders_Table);
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
	
    $url = get_site_url();
    $url = wp_parse_url($url);
    $domain = $url['host'];
    //$admin_email = "admin@" . $domain;
    $admin_email = get_option('admin_email');
    if(!get_option('wp_chatbot_position_x')) {
        update_option('wp_chatbot_position_x', 30);
    }
    if(!get_option('wp_chatbot_position_y')) {
        update_option('wp_chatbot_position_y', 30);
    }
    if(!get_option('disable_wp_chatbot')) {
        update_option('disable_wp_chatbot', '');
    }
    if(!get_option('disable_wp_chatbot_icon_animation')) {
        update_option('disable_wp_chatbot_icon_animation', '');
    }
    if(!get_option('disable_wp_chatbot_on_mobile')) {
        update_option('disable_wp_chatbot_on_mobile', '');
    }
	if(!get_option('qlcd_wp_chatbot_admin_email')) {
        update_option('qlcd_wp_chatbot_admin_email', get_option('admin_email'));
    }
    if(!get_option('disable_wp_chatbot_product_search')) {
        update_option('disable_wp_chatbot_product_search', '');
    }
    if(!get_option('disable_wp_chatbot_catalog')) {
        update_option('disable_wp_chatbot_catalog', '');
    }
    if(!get_option('disable_wp_chatbot_order_status')) {
        update_option('disable_wp_chatbot_order_status', '');
    }
    if(!get_option('enable_wp_chatbot_rtl')) {
        update_option('enable_wp_chatbot_rtl', '');
    }
	if ( false === get_option( 'show_menu_after_greetings' ) ) { // On by default; never turned back on after the owner switched it off (lead capture plan, bug 7).
        update_option('show_menu_after_greetings', 1);
    }
    if(!get_option('disable_back_to_start_menu')) {
        update_option('disable_back_to_start_menu', '');
    }
    if(!get_option('disable_floating_button')) {
        update_option('disable_floating_button', '');
    }
    // B7: the floating chat icon is on by default on a fresh install. Guarded so an upgrade never
    // re-enables an icon the site owner turned off.
    if ( false === get_option( 'enable_floating_icon', false ) ) {
        update_option( 'enable_floating_icon', 1 );
    }
    if(!get_option('enable_chat_session')) {
        update_option('enable_chat_session', '');
    }
    
    if ( false === get_option( 'enable_wp_chatbot_mobile_full_screen' ) ) { // On by default; never turned back on after the owner switched it off (lead capture plan, bug 7).
        update_option('enable_wp_chatbot_mobile_full_screen', 1);
    }
    if(!get_option('wpbot_preloading_time')) {
        update_option('wpbot_preloading_time', '800');
    }

     if ( false === get_option( 'disable_wp_chatbot_notification' ) ) { // On by default; never turned back on after the owner switched it off (lead capture plan, bug 7).
        update_option('disable_wp_chatbot_notification', '1');
    }
    if(!get_option('disable_wp_chatbot_cart_item_number')) {
        update_option('disable_wp_chatbot_cart_item_number', '');
    }
    if(!get_option('disable_wp_chatbot_featured_product')) {
        update_option('disable_wp_chatbot_featured_product', '');
    }
    if(!get_option('disable_wp_chatbot_sale_product')) {
        update_option('disable_wp_chatbot_sale_product', '');
    }
     if(!get_option('wp_chatbot_open_product_detail')) {
        update_option('wp_chatbot_open_product_detail', '');
    }
    if(!get_option('qlcd_wp_chatbot_product_orderby')) {
        update_option('qlcd_wp_chatbot_product_orderby', sanitize_text_field('title'));
    }
    if(!get_option('qlcd_wp_chatbot_product_order')) {
        update_option('qlcd_wp_chatbot_product_order', sanitize_text_field('ASC'));
    }
    if(!get_option('qlcd_wp_chatbot_ppp')) {
        update_option('qlcd_wp_chatbot_ppp', intval(6));
    }
    if(!get_option('wp_chatbot_exclude_stock_out_product')) {
        update_option('wp_chatbot_exclude_stock_out_product', '');
    }
    if(!get_option('wp_chatbot_show_sub_category')) {
        update_option('wp_chatbot_show_sub_category', '');
    }
    if(!get_option('wp_chatbot_vertical_custom')){
        update_option('wp_chatbot_vertical_custom', 'Go To');
    }
    if(!get_option('wp_chatbot_show_home_page')) {
        update_option('wp_chatbot_show_home_page', 'on');
    }
	// No seeded start menu (Start Menu relevance SR1): a site that never saved one gets the chatbot
	// module's default menu, built from what the site has switched on (Menu_Defaults).
	if(!get_option('qcld_chatbot_avatar_location')) {
        update_option('qcld_chatbot_avatar_location', 'side');
    }
    if(!get_option('wp_chatbot_show_posts')) {
        update_option('wp_chatbot_show_posts', 'on');
    }
    if(!get_option('wp_chatbot_show_pages')){
        update_option('wp_chatbot_show_pages', 'on');
    }
    if(!get_option('wp_chatbot_show_pages_list')) {
        update_option('wp_chatbot_show_pages_list', maybe_serialize(array()));
    }
    if(!get_option('wp_chatbot_exclude_post_list')) {
        update_option('wp_chatbot_exclude_post_list', maybe_serialize(array()));
    }
    
    if(!get_option('wp_chatbot_show_wpcommerce')) {
        update_option('wp_chatbot_show_wpcommerce', 'on');
    }
    if(!get_option('qlcd_wp_chatbot_stop_words_name')) {
        update_option('qlcd_wp_chatbot_stop_words_name', 'english');
    }
    if(!get_option('qlcd_wp_chatbot_stop_words')) {
        update_option('qlcd_wp_chatbot_stop_words', "a,able,about,above,abst,accordance,according,accordingly,across,act,actually,added,adj,affected,affecting,affects,after,afterwards,again,against,ah,all,almost,alone,along,already,also,although,always,am,among,amongst,an,and,announce,another,any,anybody,anyhow,anymore,anyone,anything,anyway,anyways,anywhere,apparently,approximately,are,aren,arent,arise,around,as,aside,ask,asking,at,auth,available,away,awfully,b,back,be,became,because,become,becomes,becoming,been,before,beforehand,begin,beginning,beginnings,begins,behind,being,believe,below,beside,besides,between,beyond,biol,both,brief,briefly,but,by,c,ca,came,can,cannot,can't,cause,causes,certain,certainly,co,com,come,comes,contain,containing,contains,could,couldnt,d,date,did,didn't,different,do,does,doesn't,doing,done,don't,down,downwards,due,during,e,each,ed,edu,effect,eg,eight,eighty,either,else,elsewhere,end,ending,enough,especially,et,et-al,etc,even,ever,every,everybody,everyone,everything,everywhere,ex,except,f,far,few,ff,fifth,first,five,fix,followed,following,follows,for,former,formerly,forth,found,four,from,further,furthermore,g,gave,get,gets,getting,give,given,gives,giving,go,goes,gone,got,gotten,h,had,happens,hardly,has,hasn't,have,haven't,having,he,hed,hence,her,here,hereafter,hereby,herein,heres,hereupon,hers,herself,hes,hi,hid,him,himself,his,hither,home,how,howbeit,however,hundred,i,id,ie,if,i'll,im,immediate,immediately,importance,important,in,inc,indeed,index,information,instead,into,invention,inward,is,isn't,it,itd,it'll,its,itself,i've,j,just,k,keep,keeps,kept,kg,km,know,known,knows,l,largely,last,lately,later,latter,latterly,least,less,lest,let,lets,like,liked,likely,line,little,'ll,look,looking,looks,ltd,m,made,mainly,make,makes,many,may,maybe,me,mean,means,meantime,meanwhile,merely,mg,might,million,miss,ml,more,moreover,most,mostly,mr,mrs,much,mug,must,my,myself,n,na,name,namely,nay,nd,near,nearly,necessarily,necessary,need,needs,neither,never,nevertheless,new,next,nine,ninety,no,nobody,non,none,nonetheless,noone,nor,normally,nos,not,noted,nothing,now,nowhere,o,obtain,obtained,obviously,of,off,often,oh,ok,okay,old,omitted,on,once,one,ones,only,onto,or,ord,other,others,otherwise,ought,our,ours,ourselves,out,outside,over,overall,owing,own,p,page,pages,part,particular,particularly,past,per,perhaps,placed,please,plus,poorly,possible,possibly,potentially,pp,predominantly,present,previously,primarily,probably,promptly,proud,provides,put,q,que,quickly,quite,qv,r,ran,rather,rd,re,readily,really,recent,recently,ref,refs,regarding,regardless,regards,related,relatively,research,respectively,resulted,resulting,results,right,run,s,said,same,saw,say,saying,says,sec,section,see,seeing,seem,seemed,seeming,seems,seen,self,selves,sent,seven,several,shall,she,shed,she'll,shes,should,shouldn't,show,showed,shown,showns,shows,significant,significantly,similar,similarly,since,six,slightly,so,some,somebody,somehow,someone,somethan,something,sometime,sometimes,somewhat,somewhere,soon,sorry,specifically,specified,specify,specifying,still,stop,strongly,sub,substantially,successfully,such,sufficiently,suggest,sup,sure,t,take,taken,taking,tell,tends,th,than,thank,thanks,thanx,that,that'll,thats,that've,the,their,theirs,them,themselves,then,thence,there,thereafter,thereby,thered,therefore,therein,there'll,thereof,therere,theres,thereto,thereupon,there've,these,they,theyd,they'll,theyre,they've,think,this,those,thou,though,thoughh,thousand,throug,through,throughout,thru,thus,til,tip,to,together,too,took,toward,towards,tried,tries,truly,try,trying,ts,twice,two,u,un,under,unfortunately,unless,unlike,unlikely,until,unto,up,upon,ups,us,use,used,useful,usefully,usefulness,uses,using,usually,v,value,various,'ve,very,via,viz,vol,vols,vs,w,want,wants,was,wasnt,way,we,wed,welcome,we'll,went,were,werent,we've,what,whatever,what'll,whats,when,whence,whenever,where,whereafter,whereas,whereby,wherein,wheres,whereupon,wherever,whether,which,while,whim,whither,who,whod,whoever,whole,who'll,whom,whomever,whos,whose,why,widely,willing,wish,with,within,without,wont,words,world,would,wouldnt,www,x,y,yes,yet,you,youd,you'll,your,youre,yours,yourself,yourselves,you've,z,zero");
    }
    if(!get_option('qlcd_wp_chatbot_order_user')) {
        update_option('qlcd_wp_chatbot_order_user', sanitize_text_field('login'));
    }
    if(!get_option('wp_chatbot_custom_agent_path')) {
        update_option('wp_chatbot_custom_agent_path', '');
    }
    if(!get_option('wp_chatbot_custom_icon_path')) {
        update_option('wp_chatbot_custom_icon_path', '');
    }

    if(!get_option('wp_chatbot_icon')) {
        // New installs start with the molecule icon of the new chat button design.
        update_option('wp_chatbot_icon', sanitize_text_field('icon-molecule.svg'));
    }
	if(!get_option('wp_chatbot_floatingiconbg_color')) {
        update_option('wp_chatbot_floatingiconbg_color', '#fff');
    }
    if(!get_option('wp_chatbot_agent_image')){
        update_option('wp_chatbot_agent_image',sanitize_text_field('agent-0.png'));
    }
    if(!get_option('qcld_wb_chatbot_theme')) {
        update_option('qcld_wb_chatbot_theme', sanitize_text_field('template-00'));
    }
    if(!get_option('qcld_wb_chatbot_change_bg')) {
        update_option('qcld_wb_chatbot_change_bg', '');
    }
    if(!get_option('wp_chatbot_custom_css')) {
        update_option('wp_chatbot_custom_css', '');
    }
    if(!get_option('qlcd_wp_chatbot_host')) {
        // The site title, not "Our Website" ("Welcome to Our Website!" on a fresh install).
        update_option('qlcd_wp_chatbot_host', sanitize_text_field(qcld_wpbot_default_host_name()));
    }
    if(!get_option('qlcd_wp_chatbot_agent')) {
        update_option('qlcd_wp_chatbot_agent', stripslashes(sanitize_text_field('Carrie')));
    }
    if(!get_option('qlcd_wp_chatbot_shopper_demo_name')) {
        update_option('qlcd_wp_chatbot_shopper_demo_name', stripslashes(sanitize_text_field('Amigo')));
    }
    if(!get_option('qlcd_wp_chatbot_yes')) {
        update_option('qlcd_wp_chatbot_yes', stripslashes(sanitize_text_field('YES')));
    }
    if(!get_option('qlcd_wp_chatbot_no')) {
        update_option('qlcd_wp_chatbot_no', stripslashes(sanitize_text_field('NO')));
    }
    if(!get_option('qlcd_wp_chatbot_or')) {
        update_option('qlcd_wp_chatbot_or', stripslashes(sanitize_text_field('OR')));
    }
    if(!get_option('qlcd_wp_chatbot_sorry')) {
        update_option('qlcd_wp_chatbot_sorry', stripslashes(sanitize_text_field('Sorry')));
    }
	
	 if(!get_option('qlcd_wp_chatbot_dialogflow_project_id')) {
        update_option('qlcd_wp_chatbot_dialogflow_project_id', '');
    }
    if(!get_option('wp_chatbot_df_api')) {
        update_option('wp_chatbot_df_api', 'v1');
    }

    
    if(!get_option('qlcd_wp_chatbot_dialogflow_project_key')) {
        update_option('qlcd_wp_chatbot_dialogflow_project_key', '');
    }
	
    if(!get_option('qlcd_wp_chatbot_agent_join')) {
        update_option('qlcd_wp_chatbot_agent_join', maybe_serialize(array('has joined the conversation')));
    }
    if(!get_option('qlcd_wp_chatbot_welcome')) {
        update_option('qlcd_wp_chatbot_welcome', maybe_serialize(array('Welcome to', 'Glad to have you at')));
    }
    if(!get_option('qlcd_wp_chatbot_back_to_start')) {
        update_option('qlcd_wp_chatbot_back_to_start', maybe_serialize(array('Back to Start')));
    }
    if(!get_option('qlcd_wp_chatbot_hi_there')) {
        update_option('qlcd_wp_chatbot_hi_there', maybe_serialize(array('Hi There!')));
    }
    if(!get_option('qlcd_wp_chatbot_hello')) {
        update_option('qlcd_wp_chatbot_hello', maybe_serialize(array('Hi There!')));
    }
    if(!get_option('qlcd_wp_chatbot_welcome_back')) {
        update_option('qlcd_wp_chatbot_welcome_back', maybe_serialize(array('Welcome back', 'Good to see your again')));
    }
    if(!get_option('qlcd_wp_chatbot_asking_name')) {
        update_option('qlcd_wp_chatbot_asking_name', maybe_serialize(array('May I know your name?', 'What should I call you?')));
    }
    if(!get_option('qlcd_wp_chatbot_name_greeting')) {
        update_option('qlcd_wp_chatbot_name_greeting', maybe_serialize(array('Nice to meet you')));
    }
    if(!get_option('qlcd_wp_chatbot_i_am')) {
        update_option('qlcd_wp_chatbot_i_am', maybe_serialize(array('I am', 'This is')));
    }
    if(!get_option('qlcd_wp_chatbot_is_typing')) {
        update_option('qlcd_wp_chatbot_is_typing', maybe_serialize(array('is typing...')));
    }
    if(!get_option('qlcd_wp_chatbot_send_a_msg')) {
        update_option('qlcd_wp_chatbot_send_a_msg', maybe_serialize(array('Send a message.')));
    }
    if(!get_option('qlcd_wp_chatbot_choose_option')) {
        update_option('qlcd_wp_chatbot_choose_option', maybe_serialize(array('Choose an option.')));
    }
    if(!get_option('qlcd_wp_chatbot_viewed_products')) {
        update_option('qlcd_wp_chatbot_viewed_products', maybe_serialize(array('Recently viewed products')));
    }
    if(!get_option('qlcd_wp_chatbot_add_to_cart')) {
        update_option('qlcd_wp_chatbot_add_to_cart', maybe_serialize(array('Add to Cart')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_link')) {
        update_option('qlcd_wp_chatbot_cart_link', maybe_serialize(array('Cart')));
    }
    if(!get_option('qlcd_wp_chatbot_checkout_link')) {
        update_option('qlcd_wp_chatbot_checkout_link', maybe_serialize(array('Checkout')));
    }
    if(!get_option('qlcd_wp_chatbot_featured_product_welcome')) {
        update_option('qlcd_wp_chatbot_featured_product_welcome', maybe_serialize(array('I have found following featured products')));
    }
    if(!get_option('qlcd_wp_chatbot_viewed_product_welcome')) {
        update_option('qlcd_wp_chatbot_viewed_product_welcome', maybe_serialize(array('I have found following recently viewed products')));
    }
    if(!get_option('qlcd_wp_chatbot_latest_product_welcome')) {
        update_option('qlcd_wp_chatbot_latest_product_welcome', maybe_serialize(array('I have found following latest products')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_welcome')) {
        update_option('qlcd_wp_chatbot_cart_welcome', maybe_serialize(array('I have found following items from Shopping Cart.')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_title')) {
        update_option('qlcd_wp_chatbot_cart_title', maybe_serialize(array('Title')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_quantity')) {
        update_option('qlcd_wp_chatbot_cart_quantity', maybe_serialize(array('Qty')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_price')) {
        update_option('qlcd_wp_chatbot_cart_price', maybe_serialize(array('Price')));
    }
    if(!get_option('qlcd_wp_chatbot_no_cart_items')) {
        update_option('qlcd_wp_chatbot_no_cart_items', maybe_serialize(array('No items in the cart')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_updating')) {
        update_option('qlcd_wp_chatbot_cart_updating', maybe_serialize(array('Updating cart items ...')));
    }
    if(!get_option('qlcd_wp_chatbot_cart_removing')) {
        update_option('qlcd_wp_chatbot_cart_removing', maybe_serialize(array('Removing cart items ...')));
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_msg')) {
        update_option('qlcd_wp_chatbot_wildcard_msg', maybe_serialize(array('I am here to find what you need. What are you looking for?')));
    }
    if(!get_option('qlcd_wp_chatbot_empty_filter_msg')) {
        update_option('qlcd_wp_chatbot_empty_filter_msg', maybe_serialize(array('Sorry, I did not understand you.')));
    }
	if(!get_option('qlcd_wp_chatbot_did_you_mean')) {
        update_option('qlcd_wp_chatbot_did_you_mean', maybe_serialize(array('Did you mean?')));
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_help')) {
        update_option('qlcd_wp_chatbot_sys_key_help', 'start');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_product')) {
        update_option('qlcd_wp_chatbot_sys_key_product', 'product');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_catalog')) {
        update_option('qlcd_wp_chatbot_sys_key_catalog', 'catalog');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_order')) {
        update_option('qlcd_wp_chatbot_sys_key_order', 'order');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_support')) {
        update_option('qlcd_wp_chatbot_sys_key_support', 'faq');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_reset')) {
        update_option('qlcd_wp_chatbot_sys_key_reset', 'reset');
    }
    if(!get_option('qlcd_wp_chatbot_sys_key_email')) {
        update_option('qlcd_wp_chatbot_sys_key_email', 'email');
    }
    if(!get_option('qlcd_wp_chatbot_help_welcome')) {
        update_option('qlcd_wp_chatbot_help_welcome', maybe_serialize(array('Welcome to Help Section.')));
    }
    if(!get_option('qlcd_wp_chatbot_help_msg')) {
        update_option('qlcd_wp_chatbot_help_msg', maybe_serialize(array('<b>Type and Hit Enter</b><br><ul><li> <b>start</b> to Get back to the main menu. </li><li> <b>faq</b> for FAQ. </li><li> <b>email </b> to send eMail </li><li> <b>reset</b> to restart the chat</li></ul>')));
     }
    if(!get_option('qlcd_wp_chatbot_reset')) {
        update_option('qlcd_wp_chatbot_reset', maybe_serialize(array('Do you want to clear our chat history and start over?')));
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_product')) {
        update_option('qlcd_wp_chatbot_wildcard_product', maybe_serialize(array('Product Search')));
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_catalog')) {
        update_option('qlcd_wp_chatbot_wildcard_catalog', maybe_serialize(array('Catalog')));
    }
    if(!get_option('qlcd_wp_chatbot_featured_products')) {
        update_option('qlcd_wp_chatbot_featured_products', maybe_serialize(array('Featured Products')));
    }
    if(!get_option('qlcd_wp_chatbot_sale_products')) {
        update_option('qlcd_wp_chatbot_sale_products', maybe_serialize(array('Products on  Sale')));
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_support')) {
        update_option('qlcd_wp_chatbot_wildcard_support', 'FAQ');
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_site_search')) {
        update_option('qlcd_wp_chatbot_wildcard_site_search', 'Site Search');
    }
    if(!get_option('qlcd_wp_chatbot_messenger_label')) {
        update_option('qlcd_wp_chatbot_messenger_label', maybe_serialize(array('Chat with Us on Facebook Messenger')));
    }
    if(!get_option('qlcd_wp_chatbot_product_success')) {
        update_option('qlcd_wp_chatbot_product_success', maybe_serialize(array('Great! We have these products for', 'Found these products for')));
    }
    if(!get_option('qlcd_wp_chatbot_product_fail')) {
        update_option('qlcd_wp_chatbot_product_fail', maybe_serialize(array('Sorry, I found nothing')));
    }
    if(!get_option('qlcd_wp_chatbot_product_asking')) {
        update_option('qlcd_wp_chatbot_product_asking', maybe_serialize(array('What are you shopping for?')));
    }
    if(!get_option('qlcd_wp_chatbot_product_suggest')) {
        update_option('qlcd_wp_chatbot_product_suggest', maybe_serialize(array('You can browse our extensive catalog. Just pick a category from below:')));
    }
    if(!get_option('qlcd_wp_chatbot_product_infinite')) {
        update_option('qlcd_wp_chatbot_product_infinite', maybe_serialize(array('Too many choices? Let\'s try another search term', 'I may have something else for you. Why not search again?')));
    }
    if(!get_option('qlcd_wp_chatbot_load_more')) {
        update_option('qlcd_wp_chatbot_load_more', maybe_serialize(array('Load More')));
    }
    if(!get_option('qlcd_wp_chatbot_wildcard_order')) {
        update_option('qlcd_wp_chatbot_wildcard_order', maybe_serialize(array('Order Status')));
    }
    if(!get_option('qlcd_wp_chatbot_order_welcome')) {
        update_option('qlcd_wp_chatbot_order_welcome', maybe_serialize(array('Welcome to Order status section!')));
    }
    if(!get_option('qlcd_wp_chatbot_order_username_asking')) {
        update_option('qlcd_wp_chatbot_order_username_asking', maybe_serialize(array('Please type your username?')));
    }
    if(!get_option('qlcd_wp_chatbot_order_username_password')) {
        update_option('qlcd_wp_chatbot_order_username_password', maybe_serialize(array('Please type your password')));
    }
    if(!get_option('qlcd_wp_chatbot_order_username_not_exist')) {
        update_option('qlcd_wp_chatbot_order_username_not_exist', maybe_serialize(array('This username does not exist.')));
    }
    if(!get_option('qlcd_wp_chatbot_order_username_thanks')) {
        update_option('qlcd_wp_chatbot_order_username_thanks', maybe_serialize(array('Thank you for the username')));
    }
    if(!get_option('qlcd_wp_chatbot_order_password_incorrect')) {
        update_option('qlcd_wp_chatbot_order_password_incorrect', maybe_serialize(array('Sorry Password is not correct!')));
    }
    if(!get_option('qlcd_wp_chatbot_asking_email')) {
        update_option('qlcd_wp_chatbot_asking_email', maybe_serialize(array('Please provide your email address')));
    }
    if(!get_option('qlcd_wp_chatbot_order_not_found')) {
        update_option('qlcd_wp_chatbot_order_not_found', maybe_serialize(array('I did not find any order by you')));
    }
     if(!get_option('qlcd_wp_chatbot_order_found')) {
        update_option('qlcd_wp_chatbot_order_found', maybe_serialize(array('I have found the following orders')));
    }
    if(!get_option('qlcd_wp_chatbot_order_email_support')) {
        update_option('qlcd_wp_chatbot_order_email_support', maybe_serialize(array('Email our support center about your order.')));
    }
    if(!get_option('qlcd_wp_chatbot_support_welcome')) {
        update_option('qlcd_wp_chatbot_support_welcome', maybe_serialize(array('Welcome to FAQ Section')));
    }
    if(!get_option('qlcd_wp_chatbot_support_email')) {
        update_option('qlcd_wp_chatbot_support_email', 'Send us Email.');
    }
    if(!get_option('qlcd_wp_chatbot_asking_msg')) {
        update_option('qlcd_wp_chatbot_asking_msg', maybe_serialize(array('Thanks! Please write your message now.')));
    }
	if(!get_option('qlcd_wp_chatbot_no_result')) {
        update_option('qlcd_wp_chatbot_no_result', maybe_serialize(array('Sorry, No result found!')));
    }
    if(!get_option('qlcd_wp_chatbot_invalid_email')) {
        update_option('qlcd_wp_chatbot_invalid_email', maybe_serialize(array('Sorry, Email address is not valid! Please provide a valid email.')));
    }
    if(!get_option('qlcd_wp_chatbot_support_phone')) {
        update_option('qlcd_wp_chatbot_support_phone', 'Leave your number. We will call you back!');
    }
    if(!get_option('qlcd_wp_chatbot_asking_phone')) {
        update_option('qlcd_wp_chatbot_asking_phone', maybe_serialize(array('Please provide your Phone number')));
    }
    if(!get_option('qlcd_wp_chatbot_thank_for_phone')) {
        update_option('qlcd_wp_chatbot_thank_for_phone', maybe_serialize(array('Thank you for Phone number')));
    }
    if(!get_option('qlcd_wp_chatbot_support_option_again')) {
        update_option('qlcd_wp_chatbot_support_option_again', maybe_serialize(array('You may choose option from below.')));
    }
    if(!get_option('qlcd_wp_chatbot_admin_email')) {
        update_option('qlcd_wp_chatbot_admin_email', $admin_email);
    }
    if(!get_option('qlcd_wp_chatbot_email_sub')) {
        update_option('qlcd_wp_chatbot_email_sub', sanitize_text_field('WPBot Support Mail'));
    }
	if(!get_option('qlcd_wp_site_search')) {
        update_option('qlcd_wp_site_search', sanitize_text_field('Site Search'));
    }
    if(!get_option('qlcd_wp_chatbot_email_sent')) {
        update_option('qlcd_wp_chatbot_email_sent', sanitize_text_field('Your email was sent successfully. Thanks!'));
    }
    if(!get_option('qlcd_wp_chatbot_email_fail')) {
        update_option('qlcd_wp_chatbot_email_fail', sanitize_text_field('Sorry! I could not send your mail! Please contact the webmaster.'));
    }
    if(!get_option('qlcd_wp_chatbot_relevant_post_link_openai')) {
        update_option('qlcd_wp_chatbot_relevant_post_link_openai', sanitize_text_field('Check the relevant pages for more details and up to date information:'));
    }
    if(!get_option('qlcd_wp_chatbot_notification_interval')) {
        update_option('qlcd_wp_chatbot_notification_interval', sanitize_text_field(5));
    }
    if(!get_option('qlcd_wp_chatbot_notifications')) {
        update_option('qlcd_wp_chatbot_notifications', maybe_serialize(array('Welcome to WPBot')));
    }
    if(!get_option('support_query')) {
        update_option('support_query', maybe_serialize(array('Sample Question?')));
    }
    if(!get_option('support_ans')) {
        update_option('support_ans', maybe_serialize(array('Sample Answer')));
    }
    if(!get_option('qlcd_wp_chatbot_search_option')) {
        update_option('qlcd_wp_chatbot_search_option', 'standard');
    }
    if(!get_option('wp_chatbot_index_count')) {
        update_option('wp_chatbot_index_count', 0);
    }
    if(!get_option('wp_chatbot_app_pages')) {
        update_option('wp_chatbot_app_pages', 0);
    }
    //messenger options.
    if(!get_option('enable_wp_chatbot_messenger')) {
        update_option('enable_wp_chatbot_messenger', '');
    }
    if(!get_option('enable_wp_chatbot_messenger_floating_icon')) {
        update_option('enable_wp_chatbot_messenger_floating_icon', '');
    }
    if(!get_option('qlcd_wp_chatbot_fb_app_id')) {
        update_option('qlcd_wp_chatbot_fb_app_id', '');
    }
    if(!get_option('qlcd_wp_chatbot_fb_page_id')) {
        update_option('qlcd_wp_chatbot_fb_page_id', '');
    }
    if(!get_option('qlcd_wp_chatbot_fb_color')) {
        update_option('qlcd_wp_chatbot_fb_color', '#0084ff');
    }
    if(!get_option('qlcd_wp_chatbot_fb_in_msg')) {
        update_option('qlcd_wp_chatbot_fb_in_msg', 'Welcome to WPBot!');
    }
    if(!get_option('qlcd_wp_chatbot_fb_out_msg')) {
        update_option('qlcd_wp_chatbot_fb_out_msg', 'You are not logged in');
    }
    //Skype option
    if(!get_option('enable_wp_chatbot_skype_floating_icon')) {
        update_option('enable_wp_chatbot_skype_floating_icon', '');
    }
    if(!get_option('enable_wp_chatbot_skype_id')) {
        update_option('enable_wp_chatbot_skype_id', '');
    }
     //Whats App
    if(!get_option('enable_wp_chatbot_whats')) {
        update_option('enable_wp_chatbot_whats', '');
    }
    if(!get_option('qlcd_wp_chatbot_whats_label')) {
        update_option('qlcd_wp_chatbot_whats_label', maybe_serialize(array('Chat with Us on WhatsApp')));
    }
    if(!get_option('enable_wp_chatbot_floating_whats')) {
        update_option('enable_wp_chatbot_floating_whats', '');
    }
    if(!get_option('qlcd_wp_chatbot_whats_num')) {
        update_option('qlcd_wp_chatbot_whats_num', '');
    }
    //Viber
    if(!get_option('enable_wp_chatbot_floating_viber')) {
        update_option('enable_wp_chatbot_floating_viber', '');
    }
    if(!get_option('qlcd_wp_chatbot_viber_acc')) {
        update_option('qlcd_wp_chatbot_viber_acc', '');
    }
    //Integration others
    if(!get_option('enable_wp_chatbot_floating_phone')) {
        update_option('enable_wp_chatbot_floating_phone', '');
    }
    if(!get_option('qlcd_wp_chatbot_phone')) {
        update_option('qlcd_wp_chatbot_phone', '');
    }
    if(!get_option('enable_wp_chatbot_floating_link')) {
        update_option('enable_wp_chatbot_floating_link', '');
    }

    if(!get_option('qlcd_wp_chatbot_weblink')) {
        update_option('qlcd_wp_chatbot_weblink', '');
    }
    //Re-Tagetting
    if(!get_option('qlcd_wp_chatbot_ret_greet')) {
        update_option('qlcd_wp_chatbot_ret_greet', 'Hello');
    }
    if(!get_option('enable_wp_chatbot_exit_intent')) {
        update_option('enable_wp_chatbot_exit_intent', '');
    }
    if(!get_option('wp_chatbot_exit_intent_msg')) {
        update_option('wp_chatbot_exit_intent_msg', 'WAIT, WE HAVE A SPECIAL OFFER FOR YOU! Get Your 50% Discount Now. Use Coupon Code QC50 during checkout.');
    }
    if(!get_option('wp_chatbot_exit_intent_once')) {
        update_option('wp_chatbot_exit_intent_once', '');
    }

    if(!get_option('enable_wp_chatbot_scroll_open')) {
        update_option('enable_wp_chatbot_scroll_open', '');
    }
    if(!get_option('wp_chatbot_scroll_open_msg')) {
        update_option('wp_chatbot_scroll_open_msg', 'WE HAVE A VERY SPECIAL OFFER FOR YOU! Get Your 50% Discount Now. Use Coupon Code QC50 during checkout.');
    }
    if(!get_option('wp_chatbot_scroll_percent')) {
        update_option('wp_chatbot_scroll_percent', 50);
    }
    if(!get_option('wp_chatbot_scroll_once')) {
        update_option('wp_chatbot_scroll_once', '');
    }

    if(!get_option('enable_wp_chatbot_auto_open')) {
        update_option('enable_wp_chatbot_auto_open', '');
    }

    if(!get_option('enable_wp_chatbot_ret_sound')) {
        update_option('enable_wp_chatbot_ret_sound', '');
    }
    if(!get_option('enable_wp_chatbot_sound_initial')) {
        update_option('enable_wp_chatbot_sound_initial', '');
    }


    if(!get_option('wp_chatbot_auto_open_msg')) {
        update_option('wp_chatbot_auto_open_msg', 'A SPECIAL OFFER FOR YOU! Get Your 50% Discount Now. Use Coupon Code QC50 during checkout.');
    }
    if(!get_option('wp_chatbot_auto_open_time')) {
        update_option('wp_chatbot_auto_open_time', 10);
    }
    if(!get_option('wp_chatbot_auto_open_once')) {
        update_option('wp_chatbot_auto_open_once', '');
    }
     if(!get_option('wp_chatbot_inactive_once')) {
        update_option('wp_chatbot_inactive_once', '');
    }

    //To complete checkout.
    if(!get_option('enable_wp_chatbot_ret_user_show')) {
        update_option('enable_wp_chatbot_ret_user_show', '');
    }
    if(!get_option('wp_chatbot_auto_open_msg')) {
        update_option('wp_chatbot_checkout_msg', 'You have products in shopping cart, please complete your order.');
    }
    if(!get_option('wp_chatbot_inactive_time')) {
        update_option('wp_chatbot_inactive_time', 300);
    }
    if(!get_option('enable_wp_chatbot_inactive_time_show')) {
        update_option('enable_wp_chatbot_inactive_time_show', '');
    }

    if(!get_option('wp_chatbot_proactive_bg_color')) {
        update_option('wp_chatbot_proactive_bg_color', '#ffffff');
    }
    if(!get_option('disable_wp_chatbot_feedback')) {
        update_option('disable_wp_chatbot_feedback','');
    }
	if(!get_option('disable_wp_chatbot_faq')) {
        update_option('disable_wp_chatbot_faq','');
    }
    if(!get_option('qlcd_wp_chatbot_feedback_label')) {
        update_option('qlcd_wp_chatbot_feedback_label',maybe_serialize(array('Send Feedback')));
    }

    if(!get_option('enable_wp_chatbot_meta_title')) {
        update_option('enable_wp_chatbot_meta_title','');
    }
    if(!get_option('qlcd_wp_chatbot_meta_label')) {
        update_option('qlcd_wp_chatbot_meta_label','*New Messages');
    }

    if(!get_option('disable_wp_chatbot_call_gen')) {
        update_option('disable_wp_chatbot_call_gen', '');
    }
	
	if(!get_option('disable_wp_chatbot_site_search')) {
        update_option('disable_wp_chatbot_site_search', '');
    }
    if(!get_option('disable_wp_chatbot_call_sup')) {
        update_option('disable_wp_chatbot_call_sup', '');
    }

    if(!get_option('qlcd_wp_chatbot_phone_sent')) {
        update_option('qlcd_wp_chatbot_phone_sent',  'Thanks for your phone number. We will call you ASAP!');
    }
    if(!get_option('qlcd_wp_chatbot_phone_fail')) {
        update_option('qlcd_wp_chatbot_phone_fail', 'Sorry! I could not collect your phone number!');
    }
    if(!get_option('qlcd_wp_chatbot_asking_search_keyword')){
        update_option('qlcd_wp_chatbot_asking_search_keyword', 'Please enter your keyword for searching');
    }
    if(!get_option('qlcd_wp_chatbot_found_result')){
        update_option('qlcd_wp_chatbot_found_result', 'We have found these results');
    }
    if(!get_option('enable_wp_chatbot_opening_hour')) {
        update_option('enable_wp_chatbot_opening_hour', '');
    }
    if(!get_option('enable_wp_chatbot_opening_hour')) {
        update_option('wpwbot_hours', array());
    }
    wpbot_free_set_content_height_defaults();
    
    if(!get_option('enable_wp_chatbot_dailogflow')) {
        update_option('enable_wp_chatbot_dailogflow', '');
    }
    if(!get_option('qlcd_wp_chatbot_dialogflow_client_token')) {
        update_option('qlcd_wp_chatbot_dialogflow_client_token', '');
    }
    if(!get_option('qlcd_wp_chatbot_dialogflow_defualt_reply')) {
        update_option('qlcd_wp_chatbot_dialogflow_defualt_reply', 'Sorry, I did not understand you. You may browse');
    }
    if(!get_option('openai_max_tokens')) {
        update_option('openai_max_tokens', '200');
    }
    if(!get_option('qcld_openai_suffix')) {
        update_option('qcld_openai_suffix', 'qcld');
    }
	if(!get_option('qlcd_wp_chatbot_dialogflow_agent_language')) {
        update_option('qlcd_wp_chatbot_dialogflow_agent_language', 'en');
    }
    if ( false === get_option( 'enable_wp_chatbot_post_content' ) ) { // On by default; never turned back on after the owner switched it off (lead capture plan, bug 7).
        update_option('enable_wp_chatbot_post_content', '1');
    }
    if(!get_option('openai_engines')) {
        update_option('openai_engines', 'gpt-4o');
    }
   // if(!get_option('skip_wp_greetings')) {
        add_option( 'skip_wp_greetings', '' ); // Never reset the owner's choice on reactivation (bug 7).
    //}
    // A new WPBot Free site: no Back to Start button after answers (owner, 7 December 2026). WPBot
    // Free's chat script reads only this checkbox ("Disable Back to Action Start Menu"); the typed
    // start keyword still brings the menu. Existing sites keep their choice.
    if ( $qcld_first_install ) {
        update_option( 'disable_back_to_start_menu', '1' );
    }
    set_transient( 'qcld_bot_clear_cache', 1, DAY_IN_SECONDS );
}
}
/*
 * Reset Options will be insert as defualt data
 */
add_action('wp_ajax_qcld_wb_chatboot_delete_all_options', 'qcld_wb_chatboot_delete_all_options');
//add_action('wp_ajax_nopriv_qcld_wb_chatboot_delete_all_options', 'qcld_wb_chatboot_delete_all_options');

/**
 * Security checks for a visitor-submitted AI form entry.
 *
 * @param array $json_data Decoded entry.
 * @return bool
 */
if ( ! function_exists( 'qcld_wpbot_ai_form_entry_allowed' ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
function qcld_wpbot_ai_form_entry_allowed( $json_data ) {
    $normalize = function ( $title ) {
        return preg_replace( '/[^a-z0-9]+/', '', strtolower( wp_strip_all_tags( (string) $title ) ) );
    };
    $wanted = $normalize( $json_data['form_title'] );
    $forms  = get_option( 'wpbot_ai_forms', array() );
    $match  = false;
    if ( '' !== $wanted && is_array( $forms ) ) {
        foreach ( $forms as $form ) {
            if ( ! empty( $form['title'] ) && $normalize( $form['title'] ) === $wanted ) {
                $match = true;
                break;
            }
        }
    }
    if ( ! $match ) {
        return false;
    }
    if ( isset( $json_data['data'] ) ) {
        if ( ! is_array( $json_data['data'] ) || count( $json_data['data'] ) > 30 ) {
            return false;
        }
        foreach ( $json_data['data'] as $value ) {
            if ( ! is_scalar( $value ) || strlen( (string) $value ) > 2000 ) {
                return false;
            }
        }
    }
    $ip_key = 'qcld_ai_form_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
    $count  = (int) get_transient( $ip_key );
    if ( $count >= 5 ) {
        return false;
    }
    set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );
    return true;
}
}

add_action('wp_ajax_qcld_save_ai_form', 'qcld_save_ai_form');
add_action('wp_ajax_nopriv_qcld_save_ai_form', 'qcld_save_ai_form');

if ( ! function_exists( 'qcld_save_ai_form' ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
function qcld_save_ai_form() {
    check_ajax_referer('wp_chatbot', 'nonce');
    if (isset($_POST['data'])) {
        $data_string = stripslashes($_POST['data']);
        $json_data = json_decode($data_string, true);
        // Security: this endpoint is public, so only accept entries for a form the admin configured,
        // limit how many each visitor can create, and cap the size of what is stored and emailed.
        if ( is_array( $json_data ) && isset( $json_data['form_title'] ) && ! qcld_wpbot_ai_form_entry_allowed( $json_data ) ) {
            wp_send_json_error( array( 'message' => 'Form entry not accepted.' ) );
        }
        if ($json_data && isset($json_data['form_title'])) {
            $post_title = sanitize_text_field($json_data['form_title']) . ' - ' . current_time('mysql');
            $post_id = wp_insert_post(array(
                'post_title' => $post_title,
                'post_type' => 'wpbot_form_entry',
                'post_status' => 'publish'
            ));
            if ($post_id && isset($json_data['data']) && is_array($json_data['data'])) {
                $primary_color = '#5b4e96';
                $site_name     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ); // Plain text: email subjects showed &amp;.
                $site_url      = site_url();
                $date_str      = current_time( 'M j, Y - g:i a' );
                $form_title    = sanitize_text_field($json_data['form_title']);
                $admin_email   = sanitize_email(get_option('admin_email'));
                $from_email    = get_option('qlcd_wp_chatbot_from_email') ?: $admin_email;
                $from_name     = $site_name . ' Support';
                $entries_url   = admin_url('edit.php?post_type=wpbot_form_entry');

                // Extract user's email for Reply-To (not From, to avoid SMTP rejection)
                $reply_to = '';
                $rows_html = '';
                $row_index = 0;

                foreach ($json_data['data'] as $key => $value) {
                    update_post_meta($post_id, sanitize_text_field($key), sanitize_text_field($value));
                    $clean_key = ucwords(str_replace(array('-', '_'), ' ', sanitize_text_field($key)));
                    $clean_val = sanitize_text_field($value);

                    // Extract email from value — handles plain, [bracketed], and combined answers
                    if (preg_match('/\[?([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})\]?/', $value, $email_match)) {
                        $candidate = sanitize_email(trim($email_match[1]));
                        if (is_email($candidate)) {
                            $reply_to = $candidate;
                        }
                    }

                    $bg_color = ( $row_index % 2 === 0 ) ? '#ffffff' : '#faf9fd';
                    $row_index++;

                    // Format links if email or url
                    if ( is_email( $clean_val ) ) {
                        $val_rendered = '<a href="mailto:' . esc_attr( $clean_val ) . '" style="color: ' . esc_attr( $primary_color ) . '; font-weight: 600; text-decoration: underline;">' . esc_html( $clean_val ) . '</a>';
                    } elseif ( filter_var( $clean_val, FILTER_VALIDATE_URL ) ) {
                        $val_rendered = '<a href="' . esc_url( $clean_val ) . '" target="_blank" style="color: ' . esc_attr( $primary_color ) . '; text-decoration: underline;">' . esc_html( $clean_val ) . '</a>';
                    } else {
                        $val_rendered = nl2br( esc_html( $clean_val ) );
                    }

                    $rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9; background-color: ' . esc_attr( $bg_color ) . ';">
                        <td style="padding: 12px 16px; font-size: 13.5px; font-weight: 600; color: #475569; width: 35%; vertical-align: top;">' . esc_html( $clean_key ) . '</td>
                        <td style="padding: 12px 16px; font-size: 13.5px; color: #1e293b; vertical-align: top; word-break: break-word;">' . $val_rendered . '</td>
                    </tr>';
                }

                $email_body = '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . esc_html( $form_title ) . ' - ' . esc_html__( 'New AI Form Submission', 'chatbot' ) . '</title>
<style>
:root {
	--woobot-primary-color: ' . esc_attr( $primary_color ) . ';
}
.woobot-primary-btn {
	background-color: ' . esc_attr( $primary_color ) . ' !important;
	border: 1px solid ' . esc_attr( $primary_color ) . ' !important;
	color: #ffffff !important;
}
.woobot-primary-tab {
	background-color: ' . esc_attr( $primary_color ) . ' !important;
	border: 1px solid ' . esc_attr( $primary_color ) . ' !important;
	color: #ffffff !important;
}
</style>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f6fb; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; color: #334155;">
	<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f4f6fb; padding: 30px 10px;">
		<tr>
			<td align="center">
				<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 640px; background-color: #ffffff; border-radius: 14px; overflow: hidden; box-shadow: 0 6px 24px rgba(91, 78, 150, 0.08); border: 1px solid #e2e8f0;">
					<!-- Header Banner -->
					<tr>
						<td class="woobot-primary-tab" style="background: ' . esc_attr( $primary_color ) . '; background: linear-gradient(135deg, ' . esc_attr( $primary_color ) . ' 0%, #463a7a 100%); padding: 32px 30px; text-align: left; color: #ffffff;">
							<div style="font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; color: rgba(255,255,255,0.85); margin-bottom: 6px;">' . esc_html( $site_name ) . '</div>
							<h1 style="margin: 0; font-size: 24px; font-weight: 700; color: #ffffff; line-height: 1.3;">' . esc_html__( 'New AI Form Submission', 'chatbot' ) . '</h1>
							<p style="margin: 6px 0 16px 0; font-size: 14px; color: rgba(255,255,255,0.9); line-height: 1.4;">' . sprintf( esc_html__( 'New submission received for "%s".', 'chatbot' ), esc_html( $form_title ) ) . '</p>
							<div>
								<span style="display: inline-block; background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.3); color: #ffffff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-right: 6px; margin-top: 4px;">' . esc_html( $form_title ) . '</span>
								<span style="display: inline-block; background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.3); color: #ffffff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-right: 6px; margin-top: 4px;">' . esc_html( $date_str ) . '</span>
								<span style="display: inline-block; background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.3); color: #ffffff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-top: 4px;">' . esc_html__( 'Source: AI Actions', 'chatbot' ) . '</span>
							</div>
						</td>
					</tr>
					<!-- Content -->
					<tr>
						<td style="padding: 28px 30px; background-color: #ffffff;">
							<!-- Details Table -->
							<div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; margin-bottom: 10px;">' . esc_html__( 'Submitted Form Data', 'chatbot' ) . '</div>
							<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse: collapse; margin-bottom: 25px; border: 1px solid #e4e0f2; border-radius: 10px; overflow: hidden;">
								' . $rows_html . '
							</table>

							<!-- Action Buttons -->
							<div style="margin-top: 30px; text-align: center;">
								' . ( ! empty( $reply_to ) ? '
								<a href="mailto:' . esc_attr( $reply_to ) . '?subject=' . rawurlencode( 'Re: ' . $form_title . ' - ' . $site_name ) . '" class="woobot-primary-btn" style="background-color: ' . esc_attr( $primary_color ) . '; border: 1px solid ' . esc_attr( $primary_color ) . '; color: #ffffff; padding: 12px 28px; border-radius: 8px; font-weight: 600; font-size: 14px; text-decoration: none; display: inline-block; box-shadow: 0 4px 12px rgba(91, 78, 150, 0.25); margin: 4px;">
									' . esc_html__( 'Reply to Submitter', 'chatbot' ) . ' &rarr;
								</a>' : '' ) . '
								<a href="' . esc_url( $entries_url ) . '" style="background-color: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 14px; text-decoration: none; display: inline-block; margin: 4px;">
									' . esc_html__( 'View All Form Entries', 'chatbot' ) . ' &rarr;
								</a>
							</div>
						</td>
					</tr>
					<!-- Footer -->
					<tr>
						<td style="background-color: #faf9fd; padding: 20px 30px; border-top: 1px solid #e4e0f2; text-align: center; color: #64748b; font-size: 12.5px; line-height: 1.5;">
							<p style="margin: 0 0 4px 0;">' . sprintf( esc_html__( 'This AI form submission was recorded on %s via WPBot.', 'chatbot' ), '<strong>' . esc_html( $site_name ) . '</strong>' ) . '</p>
							<p style="margin: 0; color: #94a3b8; font-size: 11.5px;">&copy; ' . gmdate( 'Y' ) . ' ' . esc_html( $site_name ) . ' &bull; <a href="' . esc_url( $site_url ) . '" style="color: ' . esc_attr( $primary_color ) . '; text-decoration: none;">' . esc_html( wp_parse_url( $site_url, PHP_URL_HOST ) ) . '</a></p>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>';

                $email_enabled = true; // Default to true if not found for backwards compatibility
                $per_action_emails = '';
                $saved_forms = get_option('wpbot_ai_forms', array());
                $ai_form_title = strtolower( trim( sanitize_text_field( $json_data['form_title'] ) ) );
                if (is_array($saved_forms)) {
                    foreach ($saved_forms as $form) {
                        if ( strtolower( trim( $form['title'] ) ) === $ai_form_title ) {
                            if (isset($form['email'])) {
                                $email_enabled = $form['email'] == 1;
                            }
                            $per_action_emails = isset($form['email_addresses']) ? trim($form['email_addresses']) : '';
                            break;
                        }
                    }
                }
                
                if ($email_enabled) {
                    if (!empty($per_action_emails)) {
                        $to = array_map('trim', explode(',', $per_action_emails));
                    } else {
                        $default = get_option('qlcd_wp_chatbot_admin_email', '');
                        $to = !empty($default) ? array_map('trim', explode(',', $default)) : get_option('admin_email');
                    }
                    $subject = sanitize_text_field($json_data['form_title']) . " - " . esc_html__('New AI Form Submission', 'chatbot');
                    $headers = array('Content-Type: text/html; charset=UTF-8');
                    $headers[] = 'From: ' . esc_html( $from_name ) . ' <' . esc_html( $from_email ) . '>';
                    if (!empty($reply_to)) {
                        $headers[] = 'Reply-To: ' . $reply_to;
                    }
                    wp_mail($to, $subject, $email_body, $headers);
                }

                wp_send_json_success('Saved successfully');
            }
        }
    }
    wp_send_json_error('Failed to save');
}
}

add_action('wp_ajax_qcld_get_ai_form_entries', 'qcld_get_ai_form_entries');
if ( ! function_exists( 'qcld_get_ai_form_entries' ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
function qcld_get_ai_form_entries() {
    check_ajax_referer('wp_chatbot_ai_actions', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    $form_title = isset($_POST['form_title']) ? sanitize_text_field($_POST['form_title']) : '';
    if (empty($form_title)) {
        wp_send_json_error('No title provided');
    }

    global $wpdb;
    $title_prefix = $form_title . ' - ';
    $where_filter = function ( $where ) use ( $wpdb, $title_prefix ) {
        $where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $wpdb->esc_like( $title_prefix ) . '%' );
        return $where;
    };
    add_filter( 'posts_where', $where_filter );
    $query = new WP_Query( array(
        'post_type'      => 'wpbot_form_entry',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
    ) );
    remove_filter( 'posts_where', $where_filter );

    ob_start();
    if ($query->have_posts()) {
        echo '<table class="wp-list-table widefat fixed striped" style="width: 100%; text-align: left;">';
        echo '<thead><tr><th>Entry</th><th>Data</th><th>Date</th><th>Action</th></tr></thead>';
        echo '<tbody>';
        while ($query->have_posts()) {
            $query->the_post();
            $meta = get_post_meta(get_the_ID());
            echo '<tr>';
            echo '<td><strong>' . esc_html( get_the_title() ) . '</strong></td>';
            echo '<td>';
            foreach ($meta as $key => $values) {
                if (strpos($key, '_') !== 0) { // skip hidden meta
                    echo '<strong>' . esc_html($key) . ':</strong> ' . esc_html($values[0]) . '<br>';
                }
            }
            echo '</td>';
            echo '<td>' . esc_html( get_the_date() ) . ' ' . esc_html( get_the_time() ) . '</td>';
            echo '<td><button type="button" class="button qcld-delete-ai-entry" data-id="' . esc_attr(get_the_ID()) . '" style="color: #a00; border-color: #a00;">Delete</button></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        wp_reset_postdata();
    } else {
        echo '<p>No entries found for this form.</p>';
    }
    $html = ob_get_clean();
    wp_send_json_success(array('html' => $html));
}
}

add_action('wp_ajax_qcld_delete_ai_form_entry', 'qcld_delete_ai_form_entry');
if ( ! function_exists( 'qcld_delete_ai_form_entry' ) ) { // Declared only when this plugin runs (WPBot Free and WoowBot Free share this file).
function qcld_delete_ai_form_entry() {
    check_ajax_referer('wp_chatbot_ai_actions', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    
    $entry_id = isset($_POST['entry_id']) ? intval($_POST['entry_id']) : 0;
    if (empty($entry_id)) {
        wp_send_json_error('No entry ID provided');
    }
    
    if (get_post_type($entry_id) === 'wpbot_form_entry') {
        wp_delete_post($entry_id, true);
        wp_send_json_success('Entry deleted successfully');
    } else {
        wp_send_json_error('Invalid entry');
    }
}
}
//Jarvis all option will be delete during uninstlling.
if( !function_exists('qcld_wb_chatboot_delete_all_options') ){
function qcld_wb_chatboot_delete_all_options(){
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized access' );
    }
    
    if ( ! isset( $_POST['wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpnonce'] ) ), 'wp_chatbot' ) ) {
        wp_die( 'No cheating' );
    }
    delete_option('disable_wp_chatbot');
    delete_option('disable_wp_chatbot_icon_animation');
    delete_option('disable_wp_chatbot_on_mobile');
    delete_option('qlcd_wp_chatbot_admin_email');
    delete_option('qlcd_wp_chatbot_from_email');

    delete_option('disable_back_to_start_menu');
    delete_option('disable_floating_button');
    
    delete_option('disable_wp_chatbot_product_search');
    delete_option('disable_wp_chatbot_catalog');
    delete_option('disable_wp_chatbot_order_status');
    delete_option('disable_wp_chatbot_notification');
    delete_option('enable_wp_chatbot_rtl');
    delete_option('show_menu_after_greetings');
    delete_option('enable_chat_session');
    
    delete_option('enable_wp_chatbot_mobile_full_screen');
    delete_option('wpbot_preloading_time');
    delete_option('disable_wp_chatbot_cart_item_number');
    delete_option('disable_wp_chatbot_featured_product');
    delete_option('disable_wp_chatbot_sale_product');
    delete_option('wp_chatbot_open_product_detail');
    delete_option('qlcd_wp_chatbot_product_orderby');
    delete_option('qlcd_wp_chatbot_product_order');
    delete_option('qlcd_wp_chatbot_ppp');
    delete_option('wp_chatbot_show_parent_category');
    delete_option('wp_chatbot_show_sub_category');
    delete_option('wp_chatbot_exclude_stock_out_product');
    delete_option('wp_chatbot_show_home_page');
    delete_option('qc_wpbot_menu_order');
	
    delete_option('wp_chatbot_show_posts');
    delete_option('wp_chatbot_show_pages');
    delete_option('wp_chatbot_show_pages_list');
    delete_option('wp_chatbot_exclude_post_list');
    delete_option('wp_chatbot_show_wpcommerce');
    delete_option('qlcd_wp_chatbot_stop_words_name');
    delete_option('qlcd_wp_chatbot_stop_words');
    delete_option('qlcd_wp_chatbot_order_user');
    delete_option('wp_chatbot_icon');
    delete_option('wp_chatbot_floatingiconbg_color');
    delete_option('wp_chatbot_agent_image');
    delete_option('qcld_wb_chatbot_theme');
    delete_option('qcld_wb_chatbot_change_bg');
    delete_option('wp_chatbot_custom_css');
    delete_option('qlcd_wp_chatbot_host');
    delete_option('qlcd_wp_chatbot_agent');
    delete_option('qlcd_wp_chatbot_yes');
    delete_option('qlcd_wp_chatbot_no');
    delete_option('qlcd_wp_chatbot_or');
    delete_option('qlcd_wp_chatbot_sorry');
    delete_option('qlcd_wp_chatbot_agent_join');
    delete_option('qlcd_wp_chatbot_welcome');
    delete_option('qlcd_wp_chatbot_back_to_start');
    delete_option('qlcd_wp_chatbot_hi_there');
    delete_option('qlcd_wp_chatbot_hello');
    delete_option('qlcd_wp_chatbot_welcome_back');
    delete_option('qlcd_wp_chatbot_asking_name');
    delete_option('qlcd_wp_chatbot_name_greeting');
    delete_option('qlcd_wp_chatbot_i_am');
    delete_option('qlcd_wp_chatbot_wildcard_msg');
    delete_option('qlcd_wp_chatbot_empty_filter_msg');
    delete_option('qlcd_wp_chatbot_did_you_mean');
    delete_option('qlcd_wp_chatbot_wildcard_product');
    delete_option('qlcd_wp_chatbot_wildcard_catalog');
    delete_option('qlcd_wp_chatbot_featured_products');
    delete_option('qlcd_wp_chatbot_sale_products');
    delete_option('qlcd_wp_chatbot_wildcard_support');
    delete_option('qlcd_wp_chatbot_wildcard_site_search');
    delete_option('qlcd_wp_chatbot_messenger_label');
    delete_option('qlcd_wp_chatbot_product_success');
    delete_option('qlcd_wp_chatbot_product_fail');
    delete_option('qlcd_wp_chatbot_product_asking');
    delete_option('qlcd_wp_chatbot_product_suggest');
    delete_option('qlcd_wp_chatbot_product_infinite');
    delete_option('qlcd_wp_chatbot_load_more');
    delete_option('qlcd_wp_chatbot_wildcard_order');
    delete_option('qlcd_wp_chatbot_order_welcome');
    delete_option('qlcd_wp_chatbot_order_username_asking');
    delete_option('qlcd_wp_chatbot_order_username_password');
    delete_option('qlcd_wp_chatbot_support_welcome');
    delete_option('qlcd_wp_chatbot_support_email');
    delete_option('qlcd_wp_chatbot_asking_email');
    delete_option('qlcd_wp_chatbot_asking_msg');
    delete_option('qlcd_wp_chatbot_no_result');
    delete_option('qlcd_wp_chatbot_admin_email');
    delete_option('open_links_new_window');
    delete_option('qlcd_wp_chatbot_email_sub');
    delete_option('qlcd_wp_site_search');
    delete_option('qlcd_wp_chatbot_email_sent');
    delete_option('qlcd_wp_chatbot_support_phone');
    delete_option('qlcd_wp_chatbot_asking_phone');
    delete_option('qlcd_wp_chatbot_thank_for_phone');
    delete_option('qlcd_wp_chatbot_sys_key_help');
    delete_option('qlcd_wp_chatbot_sys_key_product');
    delete_option('qlcd_wp_chatbot_sys_key_catalog');
    delete_option('qlcd_wp_chatbot_sys_key_order');
    delete_option('qlcd_wp_chatbot_sys_key_support');
    delete_option('qlcd_wp_chatbot_sys_key_reset');
    delete_option('qlcd_wp_chatbot_sys_key_email');
    delete_option('qlcd_wp_chatbot_order_username_not_exist');
    delete_option('qlcd_wp_chatbot_order_username_thanks');
    delete_option('qlcd_wp_chatbot_order_password_incorrect');
    delete_option('qlcd_wp_chatbot_order_not_found');
    delete_option('qlcd_wp_chatbot_order_found');
    delete_option('qlcd_wp_chatbot_order_email_support');
    delete_option('qlcd_wp_chatbot_support_option_again');
    delete_option('qlcd_wp_chatbot_invalid_email');
    delete_option('qlcd_wp_chatbot_shopping_cart');
    delete_option('qlcd_wp_chatbot_add_to_cart');
    delete_option('qlcd_wp_chatbot_cart_link');
    delete_option('qlcd_wp_chatbot_checkout_link');
    delete_option('qlcd_wp_chatbot_cart_welcome');
    delete_option('qlcd_wp_chatbot_featured_product_welcome');
    delete_option('qlcd_wp_chatbot_viewed_product_welcome');
    delete_option('qlcd_wp_chatbot_latest_product_welcome');
    delete_option('qlcd_wp_chatbot_cart_title');
    delete_option('qlcd_wp_chatbot_cart_quantity');
    delete_option('qlcd_wp_chatbot_cart_price');
    delete_option('qlcd_wp_chatbot_no_cart_items');
    delete_option('qlcd_wp_chatbot_cart_updating');
    delete_option('qlcd_wp_chatbot_cart_removing');
    delete_option('qlcd_wp_chatbot_email_fail');
    delete_option('qlcd_wp_chatbot_relevant_post_link_openai');
    delete_option('support_query');
    delete_option('support_ans');
    delete_option('qlcd_wp_chatbot_notification_interval');
    delete_option('qlcd_wp_chatbot_notifications');
    delete_option( 'qlcd_wp_chatbot_search_option');
    delete_option( 'wp_chatbot_index_count');
    delete_option( 'wp_chatbot_app_pages');
    //messenger option
    delete_option( 'enable_wp_chatbot_messenger');
    delete_option( 'enable_wp_chatbot_messenger_floating_icon');
    delete_option( 'qlcd_wp_chatbot_fb_app_id');
    delete_option( 'qlcd_wp_chatbot_fb_page_id');
    delete_option( 'qlcd_wp_chatbot_fb_color');
    delete_option( 'qlcd_wp_chatbot_fb_in_msg');
    delete_option( 'qlcd_wp_chatbot_fb_out_msg');
    //skype option
    delete_option( 'enable_wp_chatbot_skype_floating_icon');
    delete_option( 'enable_wp_chatbot_skype_id');
    //whats app
    delete_option( 'enable_wp_chatbot_whats');
    delete_option( 'qlcd_wp_chatbot_whats_label');
    delete_option( 'enable_wp_chatbot_floating_whats');
    delete_option( 'qlcd_wp_chatbot_whats_num');
    // Viber
    delete_option( 'enable_wp_chatbot_floating_viber');
    delete_option( 'qlcd_wp_chatbot_viber_acc');
    //Integration others
    delete_option( 'enable_wp_chatbot_floating_phone');
    delete_option( 'qlcd_wp_chatbot_phone');
    delete_option( 'enable_wp_chatbot_floating_link');
    delete_option( 'qlcd_wp_chatbot_weblink');
    //Re Targetting
    delete_option( 'qlcd_wp_chatbot_ret_greet');
    delete_option( 'enable_wp_chatbot_exit_intent');
    delete_option( 'wp_chatbot_exit_intent_msg');
    delete_option( 'wp_chatbot_exit_intent_once');

    delete_option( 'enable_wp_chatbot_scroll_open');
    delete_option( 'wp_chatbot_scroll_open_msg');
    delete_option( 'wp_chatbot_scroll_percent');
    delete_option( 'wp_chatbot_scroll_once');

    delete_option( 'enable_wp_chatbot_auto_open');
    delete_option( 'enable_wp_chatbot_ret_sound');
    delete_option( 'enable_wp_chatbot_sound_initial');
    delete_option( 'disable_wp_chatbot_feedback');
    delete_option( 'disable_wp_chatbot_faq');
    delete_option( 'qlcd_wp_chatbot_feedback_label');
    delete_option( 'enable_wp_chatbot_meta_title');
    delete_option( 'qlcd_wp_chatbot_meta_label');
    delete_option( 'wp_chatbot_auto_open_msg');
    delete_option( 'wp_chatbot_auto_open_time');
    delete_option( 'wp_chatbot_auto_open_once');
    delete_option( 'wp_chatbot_inactive_once');
    delete_option( 'wp_chatbot_proactive_bg_color');
    delete_option( 'qlcd_wp_chatbot_phone_sent');
    delete_option( 'qlcd_wp_chatbot_phone_fail');
    delete_option('qlcd_wp_chatbot_asking_search_keyword');
    delete_option('qlcd_wp_chatbot_found_result');
    delete_option( 'disable_wp_chatbot_call_gen');
    delete_option( 'disable_wp_chatbot_site_search');
    delete_option( 'enable_wp_chatbot_post_content');
    delete_option( 'disable_wp_chatbot_call_sup');

    delete_option( 'enable_wp_chatbot_ret_user_show');
    delete_option( 'enable_wp_chatbot_inactive_time_show');
    delete_option( 'wp_chatbot_inactive_time');
    delete_option( 'wp_chatbot_checkout_msg');
    delete_option( 'qlcd_wp_chatbot_shopper_demo_name');
    delete_option( 'qlcd_wp_chatbot_is_typing');
    delete_option( 'qlcd_wp_chatbot_send_a_msg');
    delete_option( 'qlcd_wp_chatbot_choose_option');
    delete_option( 'qlcd_wp_chatbot_viewed_products');
    delete_option( 'qlcd_wp_chatbot_help_welcome');
    delete_option( 'qlcd_wp_chatbot_help_msg');
    delete_option( 'qlcd_wp_chatbot_reset');
    delete_option( 'enable_wp_chatbot_opening_hour');
    delete_option( 'wpwbot_hours');
    delete_option( 'enable_wp_chatbot_dailogflow');
    delete_option( 'qlcd_wp_chatbot_dialogflow_client_token');
    delete_option( 'qlcd_wp_chatbot_dialogflow_defualt_reply');
    delete_option( 'qlcd_wp_chatbot_dialogflow_agent_language');

	delete_option( 'qlcd_wp_chatbot_dialogflow_project_id');
    delete_option( 'wp_chatbot_df_api');    
    delete_option( 'qlcd_wp_chatbot_dialogflow_project_key');

    delete_option( 'wp_chatbot_bot_msg_bg_color');
    delete_option( 'wp_chatbot_bot_msg_text_color');
    delete_option( 'wp_chatbot_user_msg_bg_color');
    delete_option( 'wp_chatbot_user_msg_text_color');
    delete_option( 'wp_chatbot_buttons_bg_color');
    delete_option( 'wp_chatbot_buttons_text_color');

    delete_option( 'wp_chatbot_buttons_bg_color_hover');
    delete_option( 'wp_chatbot_buttons_text_color_hover');
    
    delete_option( 'wp_chatbot_theme_secondary_color');
    delete_option( 'wp_chatbot_theme_primary_color');
    delete_option( 'wp_chatbot_header_background_color');
    delete_option('wp_chatbot_font_size');
    delete_option('wp_chat_user_font_family');
    delete_option('wp_chat_bot_font_family');
    delete_option('wp_chatbot_bot_font');
    delete_option('wp_chatbot_user_font');
    delete_option('qcld_chatbot_avatar_location');
	set_transient( 'qcld_bot_clear_cache', 1, DAY_IN_SECONDS );
    qcld_wb_chatboot_defualt_options();
    $html='Reset all options to default successfully.';
    wp_send_json($html);
}
}

if( !function_exists('wpbot_free_set_content_height_defaults') ){
    function wpbot_free_set_content_height_defaults() {
        $chatbot_content_max_height = get_option( 'chatbot_content_max_height', false );
        if ( $chatbot_content_max_height === false || $chatbot_content_max_height === '' ) {
            update_option( 'chatbot_content_max_height', '80' );
        }

        $chatbot_content_max_height_responsive = get_option( 'chatbot_content_max_height_responsive', false );
        if ( $chatbot_content_max_height_responsive === false || $chatbot_content_max_height_responsive === '' ) {
            update_option( 'chatbot_content_max_height_responsive', '90' );
        }
    }
}

if( !function_exists('wpbot_free_qc_upgrade_completed') ){
    function wpbot_free_qc_upgrade_completed( $upgrader_object, $options ) {
        // The path to our plugin's main file
        $our_plugin = plugin_basename( __FILE__ );
        // If an update has taken place and the updated type is plugins and the plugins element exists
        if( $options['action'] == 'update' && $options['type'] == 'plugin' && isset( $options['plugins'] ) ) {
            // Iterate through the plugins being updated and check if ours is there
            foreach( $options['plugins'] as $plugin ) {
                if( $plugin == $our_plugin ) {
                    set_transient( 'qcld_bot_clear_cache', 1, DAY_IN_SECONDS );
                    wpbot_free_set_content_height_defaults();
                }
            }
        }
        update_option( 'qcld_openai_relevant_post', ['post','page'] );
    }
}
add_action( 'upgrader_process_complete', 'wpbot_free_qc_upgrade_completed', 10, 2 );

 

/**
 *
 * Open Ai integration
 *
 */
if( !function_exists('wpbot_openAi_setting_func') ){
function wpbot_openAi_setting_func (){
    // Round R2: the chatbot module's AI Settings (Providers, Answers, Knowledge Base, Limits and cost).
    if ( class_exists( '\\QuantumCloud\\Chatbot\\Admin\\Ai_Settings_Page' ) ) {
        // Roles allowed on WPBot > Permissions pass the module's manage_options check while it is drawn.
        if ( class_exists( 'QCLD_WPBot_AI_Settings_Access' ) ) {
            // No AI setup wizard for them (it saves keys): the wizard and its button are taken off.
            if ( method_exists( 'QCLD_WPBot_AI_Settings_Access', 'is_limited_user' ) && QCLD_WPBot_AI_Settings_Access::is_limited_user() ) {
                remove_action( 'qcld_wpbot_chat/ai_settings_wizard', array( 'QuantumCloud\\Chatbot\\Admin\\Ai_Wizard', 'render' ) );
            }
            QCLD_WPBot_AI_Settings_Access::render( array( '\\QuantumCloud\\Chatbot\\Admin\\Ai_Settings_Page', 'render' ) );
            return;
        }
        \QuantumCloud\Chatbot\Admin\Ai_Settings_Page::render();
        return;
    }
    require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/admin/templates/ai-admin.php");
   // require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."qcld-openai-bot.php");

}
}
if( !function_exists('wpbot_Ai_actions_func') ){
    function wpbot_Ai_actions_func (){

        require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."includes/admin/templates/ai-actions.php");
    // require_once(QCLD_wpCHATBOT_PLUGIN_DIR_PATH."qcld-openai-bot.php");

}
}

/**
 *
 * Function to load translation files.
 *
 */

if( !function_exists('wp_chatbot_lang_init') ){
    function wp_chatbot_lang_init() {
        load_plugin_textdomain( 'chatbot', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }
}
add_action( 'plugins_loaded', 'wp_chatbot_lang_init');

if ( class_exists( 'Qcld_Wp_Usage_Feedback' ) ) {
	$wpbot_feedback = new Qcld_Wp_Usage_Feedback(
			__FILE__,
			'plugins@quantumcloud.net',
			false,
			true

		);
}
if( !function_exists('wpbot_help_page_callback_func') ){
function wpbot_help_page_callback_func(){
	?>



<div class="wrap qcld-main-wrapper">
<div class="qcld-wp-chatbot-wrap-header">

    <div class="qcld-wp-chatbot-wrap-header-logo"><a href="#" class="qcld-wp-chatbot-wrap-site__logo"><img src="<?php echo esc_url( qcld_wpbot_brand_logo_url() ); ?>" alt="Dialogflow CX"> WPBot Control Panel </a>
    <p><strong>Core Version:</strong> v<?php echo esc_html( QCLD_wpCHATBOT_VERSION ); ?></p>
    </div>
    <ul class="qcld-wp-chatbot-wrap-version-wrapper">
        <li>
      
      </li>
	  </ul>
</div> 
   <div class="qcld-wrap swpm-admin-menu-wrap">
      <div class="nav-tab-wrapper sld_nav_container wppt_nav_container qcld_help_wppt_nav_container"> 
         <a class="nav-tab sld_click_handle nav-tab-active"  href="#general_int"><span class="wpwbot-admin-tab-icon "> <i class="fa fa-rocket"></i> </span><?php echo esc_html('Getting Started'); ?></a> 
         <a class="nav-tab sld_click_handle "  href="#general_wp_nutshell"><span class="wpwbot-admin-tab-icon "> <i class="fa fa-hourglass-start"></i> </span><?php echo esc_html('WPBot – In a Nutshell'); ?></a> 
         <a class="nav-tab sld_click_handle" id="general_debuggings"  href="#general_debugging"><span class="wpwbot-admin-tab-icon "> <i class="fa fa-question-circle-o"></i> </span><?php echo esc_html('Troubleshooting & FAQ'); ?></a> 
      </div>
      <div class="content_qcbot_help_secion">
         <div class=" wppt-settings-section" id="general_wp_nutshell" style="display:none;">
            <div class="content form-container qcbot_help_secion" style="">
               <!-- new Section -->
               <h3 class="qcld-wpbot-main-tabs-title"><?php echo esc_html__('WPBot – In a Nutshell', 'chatbot'); ?></h3>
               <p><?php echo esc_html__('This is by no means a comprehensive list of WPBot features. But knowing these core terms will help you understand how WPBot was designed to work.', 'chatbot'); ?></p>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="IntentheadingOne">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#IntentcollapseOne" aria-expanded="false" aria-controls="IntentcollapseOne"> <?php esc_html_e('Intents', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="IntentcollapseOne" class="panel-collapse collapse" role="tabpanel" aria-labelledby="IntentheadingOne">
                     <div class="panel-body"> 
                        <?php echo esc_html_e(' Intent is all about what the user wants to get out of the interaction. Whenever a user types something or clicks a button, the ChatBot will try to understand what the user wants and fulfill the request with appropriate responses.', 'chatbot'); ?></br></br>
                        <?php echo esc_html_e('You have to create possible Intent Responses using different features of the WPBot so the bot can respond accordingly. You can create Responses for various Intents using:', 'chatbot'); ?><b>
                        <?php echo esc_html_e('Simple Text Responses, Conversational form builder, FAQ, Site Search, Send an eMail, Newsletter Subscription, DialogFlow, OpenAI etc.', 'chatbot'); ?></b></br></br>
                        <?php echo esc_html_e('Please check this article for', 'chatbot'); ?> <span class="wppt_nav_container qcld-plan-tab-text"> 
                        <a  href="#general_int"><?php echo esc_html_e('more details', 'chatbot'); ?></a> </span>  <?php echo esc_html_e('on how you can create Intents and Responses.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingSix">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseSix" aria-expanded="false" aria-controls="collapseSix"> <?php esc_html_e('Action Start Menu', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseSix" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingSix">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('While using a ChatBot, users can get lost or not know how to Interact with the Bot. That is why we have a Action Start Menu to always give the user', 'chatbot'); ?> <b><?php echo esc_html_e('options to do more', 'chatbot'); ?></b>. <?php echo esc_html_e('From ChatBot->Settings->Action Start Menu you can drag Available Menu Items (Intents) to the Active Menu Items area.', 'chatbot'); ?></br></br>
                        <?php echo esc_html_e('Besides the built-in Intents, you can also create custom Intents for your Action Start Menu using', 'chatbot'); ?> <b><?php echo esc_html_e('Simple Text Responses', 'chatbot'); ?></b> and <b><?php echo esc_html_e('Conversational form builder', 'chatbot'); ?></b>. <?php echo esc_html_e('You can create almost any kind of response with the combinations of the two.', 'chatbot'); ?></br></br>
                        <?php echo esc_html_e('We recommend enabling', 'chatbot'); ?><b><?php echo esc_html_e(' Show Action Start Menu After Greetings ', 'chatbot'); ?></b><?php echo esc_html_e('from ChatBot > Settings > General.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingSeven">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseSeven" aria-expanded="false" aria-controls="collapseSeven"> <?php esc_html_e('Settings', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseSeven" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingSeven">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Head over to ChatBot > Settings > General and make sure to Enable the Floating Icon. As soon as you do that, the ChatBot can start working for your users. Make sure to drag some items to the Active Menu area under the Action Start Menu.', 'chatbot'); ?></br></br>
                        <?php echo esc_html_e('The ChatBot settings area is full of options. Do not be intimidated by that. You do not need to use all the options – just what you need. Head over to the Settings->', 'chatbot'); ?><b><?php echo esc_html_e('Icons and Themes', 'chatbot'); ?></b> <?php echo esc_html_e('for options to customize your ChatBot. You will also find options to embed the ChatBot on a page, click to chat, FAQ builder etc. under the Setting options.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingEight">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseEight" aria-expanded="false" aria-controls="collapseEight"> <?php esc_html_e('Language Center', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseEight" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingEight">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('You can use the ChatBot in', 'chatbot'); ?> <b><?php echo esc_html_e('ANY language', 'chatbot'); ?></b>. <?php echo esc_html_e('Just translate the texts used by the ChatBot from the WordPress dashboard ChatBot > ', 'chatbot'); ?><b><?php echo esc_html_e('Language Center. Multi language', 'chatbot'); ?></b> <?php echo esc_html_e('module is available in the Master License..', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingtwo">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapsetwo" aria-expanded="false" aria-controls="collapseOne"> <?php esc_html_e('Simple Text Responses', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapsetwo" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingtwo">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('You can use ChatBot > Simple Text Responses to create', 'chatbot'); ?> <b><?php echo esc_html_e('text-based responses', 'chatbot'); ?></b> <?php echo esc_html_e('that users may ask your ChatBot. Just define the questions, answers, and some keywords and you are done. This is a much simpler', 'chatbot'); ?>  <b><?php echo esc_html_e('alternative ', 'chatbot'); ?></b> <?php echo esc_html_e('to DialogFlow or OpenAI.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingThree">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseThree" aria-expanded="false" aria-controls="collapseThree"> <?php esc_html_e('Conversational Forms', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseThree" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingThree">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Use conversational forms to collect information from the users. This is also great for Button driven workflow. Create conditional conversations and forms for a native WordPress ChatBot experience. Build Standard Forms, Dynamic Forms with', 'chatbot'); ?> <b> <?php echo esc_html_e('conditional fields, Calculators, Appointment booking', 'chatbot'); ?></b> <?php echo esc_html_e('etc.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingten">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseten" aria-expanded="false" aria-controls="collapseten"> <?php esc_html_e('Retargeting (Pro feature)', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseten" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingten">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Retargeting is a powerful feature to grab your user’s attention with motivating information (a sale, coupon, ebook etc.). You can trigger a Retargeting message and the ChatBot window will automatically', 'chatbot'); ?> <b> <?php echo esc_html_e('automatically ', 'chatbot'); ?></b><?php echo esc_html_e('open up with your message.  You can trigger Retargeting for ', 'chatbot'); ?><b> <?php echo esc_html_e('Exit Intent, Exit Intent, Scroll Intent, Auto After “X” Seconds, Checkout', 'chatbot'); ?></b> <?php echo esc_html_e('etc.', 'chatbot'); ?>
                        <?php qcld_wpbot_free_pro_lists( 'retargeting', array( 'compact' => true, 'heading' => false ) ); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingFour">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseFour" aria-expanded="false" aria-controls="collapseFour"> <?php esc_html_e('OpenAI or DialogFlow', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseFour" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingFour">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('If you need a bot that can understand natural language better, use either OpenAI or DialogFlow. Between the two', 'chatbot'); ?> <b> <?php echo esc_html_e('DialogFlow', 'chatbot'); ?></b> <?php echo esc_html_e('is better if you want to', 'chatbot'); ?> <b> <?php echo esc_html_e('provide customer support', 'chatbot'); ?></b>. <?php echo esc_html_e('OpenAI is better at generic questions and training OpenAI also requires a large dataset. But you do not have to use either 3rd party service. Using OpenAI or DialogFlow requires some patience and', 'chatbot'); ?> <b> <?php echo esc_html_e('effort', 'chatbot'); ?></b>. <?php echo esc_html_e('You may very well achieve what you need using ', 'chatbot'); ?><b> <?php echo esc_html_e('Simple Text Responses', 'chatbot'); ?></b> <?php echo esc_html_e('and/or', 'chatbot'); ?> <b> <?php echo esc_html_e('Conversational form builder', 'chatbot'); ?></b> <?php echo esc_html_e('instead.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingFive">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseFive" aria-expanded="false" aria-controls="collapseFive"> <?php esc_html_e('Getting Help', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseFive" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingFive">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('We have built-in Help section under each module. Please check them out and you will get many answers to the questions you may have. If you cannot find the answer to something particular, just contact us.', 'chatbot'); ?> <b><?php echo esc_html_e('Pro version ', 'chatbot'); ?></b><?php echo esc_html_e('users can open a support ticket from here. We are ', 'chatbot'); ?><b><?php echo esc_html_e('friendly ', 'chatbot'); ?></b><?php echo esc_html_e('and always here to help.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class=" wppt-settings-section" id="general_int">
            <div class="content form-container qcbot_help_secion" style="">
               <!-- new Section -->
               <h3 class="qcld-wpbot-main-tabs-title"><?php echo esc_html__('WPBot Interactions', 'chatbot'); ?></h3>
               <p><?php echo esc_html__('You can use WPBot to both answer user questions and collect information from the users.', 'chatbot'); ?></p>
               <h4><?php echo esc_html__('To create answers to user questions you can use:', 'chatbot'); ?></h4>
               <p> <b> <?php echo esc_html__('Simple Text Responses (built-in), FAQ(built-in), Site search(built-in), Product search(built-in Pro feature), DialogFlow(3rd Party) or OpenAI(3rd Party)', 'chatbot'); ?></b></p>
               <h4> <?php echo esc_html__('To collect information from your users you can use:', 'chatbot'); ?></h4>
               <p><?php echo esc_html__('Conversational forms(built-in), Mail us(built-in), Call me back(built-in), Collect feedback(built-in) features', 'chatbot'); ?></p>
                <hr>
                     <p>
                   <b> <?php echo esc_html__('When you activate the plugin, by default only the Site search option will work. Site search displays links to your website pages that contain the keywords in the user query. ', 'chatbot'); ?>
                    </b></p>
                    <p><b><?php echo esc_html__('To generate direct text responses, you need to use either Simple Text Responses or AI services. ', 'chatbot'); ?>
                    </b></p>              
               <hr>
               <h4><?php echo esc_html__('You can create user interactions in the following ways:', 'chatbot'); ?></h4>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingOne">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseOne" aria-expanded="false" aria-controls="collapseOne"> <?php esc_html_e('Predefined intents - Built-in ChatBot Features', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="collapseOne" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingOne">
                     <div class="panel-body">
                        <?php esc_html_e('Predefined intents can work without integration to DialogFlow API and AI. These are readily available as soon as you install the plugin and can be turned on or off individually.', 'chatbot'); ?>  
                        <div class="section-container">
                           <div class="wpb_column vc_column_container vc_col-sm-6">
                              <div class="vc_column-inner ">
                                 <div class="wpb_wrapper">
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span><?php esc_html_e('Simple Text Responses', 'chatbot'); ?> 
                                          </h3>
                                          <p><?php esc_html_e('Create unlimited text responses from your WordPress backend. The ChatBot uses advanced search algorithm for natural language phrase matching with user input.', 'chatbot'); ?> </p>
                                       </div>
                                    </div>
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span><?php esc_html_e('Send eMail, Call Me Back &amp; Feedback Collection', 'chatbot'); ?>
                                          </h3>
                                          <p><?php esc_html_e('Users can send a email to the site admin directly from the Chat window for customer support. The Call Me Back feature lets you get call requests from your customers which will be emailed to you. You can also use WPBot to collect Feedback from your customers regarding anything! You can disable/enable these features from the Action Start Menu.', 'chatbot'); ?></p>
                                       </div>
                                    </div>
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span><?php esc_html_e('Advanced Site Search', 'chatbot'); ?> <span class="qc_wpbot_pro">PRO</span>
                                          </h3>
                                          <p><?php esc_html_e('If no matching text response is found WPBot will conduct an advanced website search and try to match user queries with your website contents and show results.', 'chatbot'); ?>  </p>
                                          <?php qcld_wpbot_free_pro_lists( 'search', array( 'compact' => true, 'heading' => false ) ); ?>
                                       </div>
                                    </div>
                                 </div>
                              </div>
                           </div>
                           <div class="wpb_column vc_column_container vc_col-sm-6">
                              <div class="vc_column-inner ">
                                 <div class="wpb_wrapper">
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span><?php esc_html_e('Frequently Asked Questions', 'chatbot'); ?>
                                          </h3>
                                          <p><?php esc_html_e('Create a set of Frequently Asked Questions or FAQ so users can quickly find answers to the most common questions they have.', 'chatbot'); ?></p>
                                       </div>
                                    </div>
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span>Ask for name, email, phone number etc.
                                          </h3>
                                          <p><?php esc_html_e('Asking for the name is the default workflow. In the pro version, you can also ask for an email and phone number if you want to or skip the Greetings part altogether and load any intent of your choice.', 'chatbot'); ?></p>
                                       </div>
                                    </div>
                                    <div class="to-icon-box  left txt-left">
                                       <div class="to-icon-txt fa-4x-txt ">
                                          <h3>
                                             <span>// </span><?php esc_html_e('Newsletter Subscription', 'chatbot'); ?> <span class="qc_wpbot_pro">PRO</span>
                                          </h3>
                                          <p><?php esc_html_e('WPBot can prompt User for eMail subscription. Link this with your Retargeting ChatBot window popup and a special offer. People can register their email address that you can later export as CSV!', 'chatbot'); ?> <strong>GDPR compliant</strong> with unsubscribe option from the ChatBot! </p>
                                          <?php qcld_wpbot_free_pro_lists( 'crm', array( 'compact' => true, 'heading' => false ) ); ?>
                                       </div>
                                    </div>
                                 </div>
                              </div>
                           </div>
                        </div>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="headingTwo">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#collapseTwo" aria-expanded="false" aria-controls="collapseTwo"><?php esc_html_e(' Menu Driven - Created with Conversational Form Builder Addon', 'chatbot'); ?> </a>
                     </h4>
                  </div>
                  <div id="collapseTwo" class="panel-collapse collapse" role="tabpanel" aria-labelledby="headingTwo">
                     <div class="panel-body">
                        <p><?php esc_html_e('Extend the Action Start Menu with the', 'chatbot'); ?> <strong><?php esc_html_e('powerful Conversational Forms', 'chatbot'); ?></strong>&nbsp;<?php esc_html_e(' Addon for WPBot. It extends WPBot’s functionality and adds the ability to create', 'chatbot'); ?> <strong><?php esc_html_e('conditional conversations', 'chatbot'); ?></strong> <?php esc_html_e('and/or', 'chatbot'); ?> <strong><?php esc_html_e('forms', 'chatbot'); ?></strong> <?php esc_html_e('for the WPBot. It is a visual,', 'chatbot'); ?> <strong><?php esc_html_e('drag and drop', 'chatbot'); ?></strong><?php esc_html_e(' form builder that is easy to use and very flexible. Supports conditional logic and use of variables to build all types of forms or just', 'chatbot'); ?> <strong><?php esc_html_e('menu driven', 'chatbot'); ?></strong>
                           <strong><?php esc_html_e('conversations', 'chatbot'); ?> </strong><?php esc_html_e('with if else logic', 'chatbot'); ?>  <strong>. </strong><?php esc_html_e('Conversations or forms can be', 'chatbot'); ?> <strong><?php esc_html_e('eMailed', 'chatbot'); ?></strong> <?php esc_html_e('to you and', 'chatbot'); ?>  <strong><?php esc_html_e('saved in the database', 'chatbot'); ?></strong>.
                        </p>
                        <h4><?php esc_html_e('Conversational Form Builder Free or Pro version works with the WPBot Free or Pro versions.', 'chatbot'); ?></h4>
                        <a class="FormBuilder" href="https://wordpress.org/plugins/conversational-forms/" target="_blank"><?php esc_html_e('Download Free Version', 'chatbot'); ?></a>
                        <a class="FormBuilder" href="https://www.quantumcloud.net/products/conversations-and-form-builder/" target="_blank"><?php esc_html_e('Grab the Pro version', 'chatbot'); ?></a>
                        <h4><?php esc_html_e('What Can You Do with it?', 'chatbot'); ?></h4>
                        <p><?php esc_html_e('Conversation Forms allows you to create a wide variety of forms, that might include:', 'chatbot'); ?></p>
                        <ul>
                           <li><?php esc_html_e('Create menu or button driven conversations', 'chatbot'); ?></li>
                           <li><?php esc_html_e('Conditional <strong>Menu Driven Conversations', 'chatbot'); ?></strong>
                              <span class="qc_wpbot_pro" style="font-size: 9px;"><?php esc_html_e('PRO', 'chatbot'); ?></span>
                           </li>
                           <li><?php esc_html_e('Standard Contact Forms', 'chatbot'); ?></li>
                           <li><?php esc_html_e('Dynamic,', 'chatbot'); ?> <strong><?php esc_html_e('conditional Forms', 'chatbot'); ?></strong> <?php esc_html_e('– where fields can change based on the user selections', 'chatbot'); ?> <span class="qc_wpbot_pro" style="font-size: 9px;">PRO</span>
                           </li>
                           <li>Job <strong><?php esc_html_e('Application Forms', 'chatbot'); ?></strong>
                           </li>
                           <li>
                              <strong><?php esc_html_e('Lead Capture', 'chatbot'); ?></strong> <?php esc_html_e('Forms', 'chatbot'); ?>
                           </li>
                           <li><?php esc_html_e('Various types of', 'chatbot'); ?> <strong><?php esc_html_e('Calculators', 'chatbot'); ?></strong>
                              <span class="qc_wpbot_pro" style="font-size: 9px;"><?php esc_html_e('PRO', 'chatbot'); ?></span>
                           </li>
                           <li><?php esc_html_e('Feedback', 'chatbot'); ?> <strong>Survey</strong><?php esc_html_e(' Forms etc.', 'chatbot'); ?> </li>
                        </ul>
                        <?php qcld_wpbot_free_pro_lists( 'forms', array( 'compact' => true ) ); ?>
                     </div>
                  </div>
               </div>
               <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="AIheadingThree">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#AIcollapseThree" aria-expanded="false" aria-controls="AIcollapseThree"> <?php esc_html_e('DialogFlow ES and CX, OpenAI', 'chatbot'); ?> </a>
                     </h4>
                  </div>
                  <div id="AIcollapseThree" class="panel-collapse collapse" role="tabpanel" aria-labelledby="AIheadingThree">
                     <div class="panel-body">
                        <div class="section-container">
                           <div class="wpb_column vc_column_container vc_col-sm-6">
                              <div class="wpb_wrapper">
                                 <h3><?php esc_html_e('DialogFlow Essential', 'chatbot'); ?></h3>
                                 <?php esc_html_e('Intents created in Dialogflow give you the power to build a truly human like, intelligent and comprehensive chatbot. Build any type of Intents and Responses (including rich message responses) directly in DialogFlow and train the bot accordingly. When you create custom intents and responses in DialogFlow, WPBot will automatically display them when user inputs match with your Custom Intents along with the responses you created. You can also build Rich responses by enabling Facebook messenger Response option.', 'chatbot'); ?>
                                 <p><?php esc_html_e('In addition you can also Enable ', 'chatbot'); ?> <?php esc_html_e('Advanced Chained Question and Answers using follow up Intents, Contexts, Entities etc. and then have resulting answers from your users emailed to you. This feature lets you create a a series of questions in DialogFlow that will be asked by the bot and based on the user inputs a response will be displayed.', 'chatbot'); ?> <span class="qc_wpbot_pro" style="font-size: 9px;">PRO</span>
                                 </p>
                                 <p><?php esc_html_e('WPBot also supports Rich responses using Facebook Messenger integration. This allows you to display Image,', 'chatbot'); ?> Cards<?php esc_html_e(', Quick Text Reply or Custom PayLoad inside the ChatBot window. You can also insert an ', 'chatbot'); ?><?php esc_html_e('image', 'chatbot'); ?><?php esc_html_e(' or', 'chatbot'); ?> <?php esc_html_e('youtube video', 'chatbot'); ?><?php esc_html_e(' link inside the DialogFlow responses and they will be automatically rendered by the WPBot!', 'chatbot'); ?> <span class="qc_wpbot_pro" style="font-size: 9px;"><?php esc_html_e('PRO', 'chatbot'); ?></span>
                                 </p>
                                 <h3><?php esc_html_e('OpenAI', 'chatbot'); ?></h3>
                                 <?php esc_html_e('Connect the ChatBot to an AI provider (OpenAI, Google Gemini, Anthropic Claude, xAI Grok, OpenRouter, Mistral, DeepSeek or Ollama) to answer visitors’ questions from your website’s content. Add your own API key under AI Settings and choose a model.', 'chatbot'); ?>
                              </div>
                           </div>
                           <div class="wpb_column vc_column_container vc_col-sm-6">
                              <div class="wpb_wrapper">
                                 <h3><?php esc_html_e('DialogFlow CX', 'chatbot'); ?> <span class="qc_wpbot_pro">PRO</span>
                                 </h3>
                                 <p><?php esc_html_e('WPBot supports', 'chatbot'); ?> <?php esc_html_e('visual workflow builder', 'chatbot'); ?><?php esc_html_e(' Dialogflow CX. It provides a new way of designing agents, taking a state machine approach to agent design. This gives you clear and explicit control over a conversation, a better end-user experience, and a better development', 'chatbot'); ?> <?php esc_html_e('workflow', 'chatbot'); ?>. </p>
                                 <ul>
                                    <li>
                                       <?php esc_html_e('Console visualization', 'chatbot'); ?><?php esc_html_e(': A new', 'chatbot'); ?> <?php esc_html_e('visual builder', 'chatbot'); ?> <?php esc_html_e('makes building and maintaining agents easier. Conversation paths are graphed as a state machine model, which makes conversations easier to design, enhance, and maintain.', 'chatbot'); ?>
                                    </li>
                                    <li>
                                       <?php esc_html_e('Intuitive and powerful conversation control', 'chatbot'); ?>: <?php esc_html_e('Conversation states and state transitions are first-class types that provide explicit and powerful control over conversation paths. You can clearly define a series of steps that you want the end-user to go through.', 'chatbot'); ?>
                                    </li>
                                    <li>
                                       <?php esc_html_e('Flows for agent partitions', 'chatbot'); ?>: <?php esc_html_e('With flows, you can partition your agent into smaller conversation topics. Different team members can own different flows, which makes large and complex agents easy to build.', 'chatbot'); ?>
                                    </li>
                                    <img style="width:100%" src="<?php echo esc_url( QCLD_wpCHATBOT_IMG_URL . '/dialogflow-cx-1024x676.jpg' );?>" alt="Dialogflow CX">
                                 </ul>
                                 <?php qcld_wpbot_free_pro_lists( 'dialogflow', array( 'compact' => true, 'heading' => false ) ); ?>
                              </div>
                           </div>
                        </div>
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class=" wppt-settings-section" id="general_debugging" style="display:none;">
            <div class="content form-container qcbot_help_secion" >
               <div class="" >
                  <h3 class="qcld-wpbot-main-tabs-title"><?php esc_html_e('Tips', 'chatbot'); ?></h3>
                  <h3><?php esc_html_e('Tutorial', 'chatbot'); ?></h3>
                  <p><?php esc_html_e('You will find some helpful video tutorials and the ChatBot workflow on this', 'chatbot'); ?> <a href="https://www.wpbot.pro/chatbot-workflow/" target="_blank">page</a>.</p>
                  <h3><?php esc_html_e('Simple Text Responses', 'chatbot'); ?></h3>
                  <p><?php esc_html_e('Create simple text responses easily for your chatbot. The ChatBot will use advanced search algorithm for natural language phrase matching with user input. You can also adjust the Phrase matching accuracy for better user experience.', 'chatbot'); ?></p>
                  <h3><?php esc_html_e('Setting Updates', 'chatbot'); ?></h3>
                  <p><?php esc_html_e('After making changes in the language center or settings, please type reset and hit enter in the ChatBot to start testing from the beginning or open a new Incognito window (Ctrl+Shit+N in chrome).', 'chatbot'); ?></p>
                  <h3><?php esc_html_e('Note', 'chatbot'); ?></h3>
                  <p><?php esc_html_e('You could use &lt;br&gt; tag in Language Center & Dialogflow Responses for line break.', 'chatbot'); ?></p>
               </div>
            </div>
            






                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqone">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapseOne" aria-expanded="false" aria-controls="faqcollapseOne"> <?php esc_html_e('Problem: I changed language and/or some settings but do not see the changes.', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapseOne" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqone">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('WPBot saves a lot of information in the browser`s local storage. After making any language or settings change you must clear browser cache and cookies both and reload the page for testing. An easier alternative is to always launch a new browser window in Incognito mode (Ctrl+Shift+N in chrome) and test there. Also, you need to purge cache plugin and CDN caching if you have any.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>
               
              


                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqtwo">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsetwo" aria-expanded="false" aria-controls="faqcollapsetwo"> <?php esc_html_e('Problem: I cannot connect to the DialogFlow', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsetwo" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqtwo">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('To Debug: ', 'chatbot'); ?><br>
                       <?php echo esc_html_e(' 1. Make sure that you have created the Google Project and the Service account as an Owner', 'chatbot'); ?><br>
                        <?php echo esc_html_e('2. Make sure that you have connected to the correct Dialogflow agent', 'chatbot'); ?><br>
                        <?php echo esc_html_e('3. Follow the steps in this tutorial correctly: https://www.wpbot.pro/dialogflow-integration', 'chatbot'); ?><br>
                        <?php echo esc_html_e('4. Make sure that the Google Client Package is Installed on Your Website. 5. For DialogFlow agent region, try choosing any region other than the EU region which has known issues. 6. Make sure to download and import the sample DialogFlow agent to your agent 7. Test the ChatBot in the browser Incognito mode', 'chatbot'); ?>
                     </div>
                  </div>
               </div>


                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqthree">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsethree" aria-expanded="false" aria-controls="faqcollapsethree"> <?php esc_html_e('Problem: I am not getting emails from the ChatBot
', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsethree" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqthree">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('The WPBot ChatBot uses the WordPress` default email function. If you are not getting emails from the ChatBot`s email feature, it is likely that no emails are getting through from your WordPress site or they are ending up in the Spam box. Try using an SMTP mailer plugin. Also, try changing the to and from email addresses in the ChatBot`s general settings area.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>

                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqfour">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsefour" aria-expanded="false" aria-controls="faqcollapsefour"> <?php esc_html_e('Problem: Simple text responses are not working or getting an error
', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsefour" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqfour">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('WPBot requires mysql version 5.6+ for the simple text responses to work. If your server has a version below that, you might see some PHP error or the Simple Text Responses will not work at all. Please request your hosting support to update the mysql version on your server.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>


                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqfive">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsefive" aria-expanded="false" aria-controls="faqcollapsefive"> <?php esc_html_e('Problem: I changed language or some other settings but do not see them when testing', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsefive" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqfive">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Please clear the browser cache and <strong>cookies</strong> to see any change you have made. Alternatively, you can open a fresh browser window in incognito mode (Ctrl+Shift+N in chrome) to test your changes. Also, you may need to purge any cache plugin and CDN caching.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>



                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqsix">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsesix" aria-expanded="false" aria-controls="faqcollapsesix"> <?php esc_html_e('Problem: The ChatBot is NOT working in the front end.', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsesix" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqsix">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('The most common reason for this is if the theme is coded incorrectly and jQuery is loaded from external source. jQuery is included with WordPress core and according to WordPress standard, jQuery must be included using wp_enqueue_script. https://developer.wordpress.org/reference/functions/wp_enqueue_script/ .', 'chatbot'); ?><br> <?php echo esc_html_e('Please make sure if that is the case in your theme.', 'chatbot'); ?><br>
                        <?php echo esc_html_e('Also go to Simple Text Responses and press the Re-Index button.', 'chatbot'); ?><br>
                       <?php echo esc_html_e(' After that try purging any cache and test the chatbot in Incognito mode', 'chatbot'); ?><br>
                        <?php echo esc_html_e('Please contact us if you need [further help] https://www.wpbot.pro/free-support/). We take all user feedback sriously.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>


                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqseven">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapseseven" aria-expanded="false" aria-controls="faqcollapseseven"> <?php esc_html_e('Problem: The ChatBot is stuck on typing or loading', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapseseven" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqseven">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('This usually happens if you enabled DialogFlow but did not complete the set up. Please make sure that you have carefully followed all the steps for DialogFlow integration in the Settings->DialogFlow section.', 'chatbot'); ?><br>
                        <?php echo esc_html_e('This can also happen if there is any empty language fields or Simple Text Responses database needs updating because of mysql version changes. Try saving both the Language Center and Simple Text Responses and test again.', 'chatbot'); ?><br>
                        <?php echo esc_html_e('Also go to Simple Text Responses and press the Re-Index button.', 'chatbot'); ?><br>
                        <?php echo esc_html_e('After that remember to test in a browser Incognito mode to avoid cache and cookies.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>

                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqeight">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapseeight" aria-expanded="false" aria-controls="faqcollapseeight"> <?php esc_html_e('Problem: How do I add new conversations to the ChatBot?', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapseeight" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqeight">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Please check the plugin`s Help Section for details on this', 'chatbot'); ?>
                     </div>
                  </div>
               </div>

                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqnine">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsenine" aria-expanded="false" aria-controls="faqcollapsenine"> <?php esc_html_e('Problem: How do I add Line Breaks?', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsenine" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqnine">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Please use the <br> tag for line breaks.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>

                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqten">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapseten" aria-expanded="false" aria-controls="faqcollapseten"> <?php esc_html_e('Problem: Are HTML tags supported?', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapseten" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqten">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('Yes, common HTML tags link link href, strong, br etc. are supported.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>

                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqeleven">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapseeleven" aria-expanded="false" aria-controls="faqcollapseeleven"> <?php esc_html_e('Problem: I want to add images, GIFs, Videos', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapseeleven" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqeleven">
                     <div class="panel-body"> 
                        <?php esc_html_e('Paste an image link (JPG, PNG, GIF, WebP, AVIF or SVG) or a YouTube link into any chat text: the chat shows the image or plays the video. To add a video, music, an image or a download as its own start menu button, use Create a menu item in the start menu.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>


                <div class="panel panel-default">
                  <div class="panel-heading" role="tab" id="faqtwelve">
                     <h4 class="panel-title">
                        <a class="collapsed" role="button" data-toggle="collapse" data-parent="#accordion" href="#faqcollapsetwelve" aria-expanded="false" aria-controls="faqcollapsetwelve"> <?php esc_html_e('How to disable Predefined Intent?', 'chatbot'); ?>  </a>
                     </h4>
                  </div>
                  <div id="faqcollapsetwelve" class="panel-collapse collapse" role="tabpanel" aria-labelledby="faqtwelve">
                     <div class="panel-body"> 
                        <?php echo esc_html_e('You can disable predefined intents FAQ, eMail, Call me from WPBot Lite > Settings page`s Action Start Menu Section.', 'chatbot'); ?>
                     </div>
                  </div>
               </div>


            
         </div>
      </div>
   </div>
</div>
<script type="text/javascript">  
    jQuery(document).ready(function($){
        var url=document.URL;
        var arr=url.split('#');
        var tab_tar = '.'+arr[1];
        setTimeout(function(){
            jQuery(tab_tar).trigger('click');
        }, 500);
        jQuery('.wppt_nav_container .nav-tab').on('click', function(e){
            e.preventDefault();
            var section_id = jQuery(this).attr('href');
            jQuery('.wppt_nav_container .nav-tab').removeClass('nav-tab-active');
            jQuery(this).addClass('nav-tab-active');
            jQuery('.wppt-settings-section').hide();
            jQuery('.wppt-settings-section').each(function(){
                jQuery(section_id).show();
            });
        });
    })
</script>
<?php
}
}

add_action('init', 'qc_wp_latest_update_check');
if( !function_exists('qc_wp_latest_update_check') ){
function qc_wp_latest_update_check(){
	global $wpdb;
    if (current_user_can( 'manage_options' )) {
        if (isset($_POST['str_nonce'])) {
            $sanitized_nonce = sanitize_text_field(wp_unslash($_POST['str_nonce']));
            if (wp_verify_nonce($sanitized_nonce, 'str-nonce')) {
            
            if(!get_option('qc_wp_ludate_ck')){
                update_option('qlcd_wp_chatbot_support_phone', 'Leave your number. We will call you back!');
                update_option('qlcd_wp_chatbot_support_email', 'Send us Email');
                update_option('qlcd_wp_chatbot_wildcard_support', 'FAQ');
                update_option('qlcd_wp_chatbot_wildcard_site_search', 'Site Search');
                update_option('qc_wp_ludate_ck', 'done');
            }
            
            if( ! get_option( 'wpbot-admin-notice-oninstallation' ) ){
                update_option('wpbot-admin-notice-oninstallation', 'show');
            }
            
            if(!get_option('qc_wpb_simple_response_db_upgrade_free2')){
                
                $collate = '';
                if ( $wpdb->has_cap( 'collation' ) ) {
            
                    if ( ! empty( $wpdb->charset ) ) {
            
                        $collate .= "DEFAULT CHARACTER SET $wpdb->charset";
                    }
                    if ( ! empty( $wpdb->collate ) ) {
            
                        $collate .= " COLLATE $wpdb->collate";
            
                    }
                }
                //Bot Response Table
                $table1    = $wpdb->prefix.'wpbot_response';
                $sql_sliders_Table1 = "
                    CREATE TABLE IF NOT EXISTS `$table1` (
                    `id` INT UNSIGNED AUTO_INCREMENT NOT NULL PRIMARY KEY,
                    `query`    TEXT NOT NULL,
                    `keyword`  TEXT NOT NULL,
                    `response` TEXT NOT NULL,
                    `category` varchar(256) NOT NULL,
                    `intent`   varchar(256) NOT NULL,
                    `custom`   varchar(256) NOT NULL,
                    `lang`	   varchar(25) NULL,
                    FULLTEXT(`query`, `keyword`, `response`)
                    )  $collate AUTO_INCREMENT=1 ENGINE=InnoDB";
                    
                require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                dbDelta( $sql_sliders_Table1 );

                if(!get_option('qlcd_wp_chatbot_did_you_mean')) {
                    update_option('qlcd_wp_chatbot_did_you_mean', maybe_serialize(array('Did you mean?')));
                }

                if(!get_option('qlcd_wp_chatbot_did_you_mean')) {
                    update_option('qlcd_wp_chatbot_did_you_mean', maybe_serialize(array('Did you mean?')));
                }

                $sqlqry = $wpdb->get_results( $wpdb->prepare( "select * from {$table1} where id = %d", 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                // Never re-add the sample once it has been added (and possibly deleted by the owner).
                if ( empty( $sqlqry ) && ! get_option( 'qcld_wpbot_sample_str_added' ) ) {
                    update_option( 'qcld_wpbot_sample_str_added', 1, false );
                
                    $query = 'Sample Question?';
                    $response = 'Sample Answer';

                    $data = array('query' => $query, 'keyword' => '', 'response'=> $response, 'intent'=> '');
                    $format = array('%s','%s', '%s', '%s');
                    $wpdb->insert($table1,$data,$format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                }
                
                update_option('qc_wpb_simple_response_db_upgrade_free2', 'done');

            }
            
            if(!get_option('qc_wp_db_engine_update_free')){

                $table1    = $wpdb->prefix.'wpbot_response';

                // phpcs:ignore
                $wpdb->query("ALTER TABLE $table1 ENGINE = InnoDB");
                
                update_option('qc_wp_db_engine_update_free', 'done');
            }
            if(!get_option('qc_wp_db_engine_update_free_unassign')){

                $table1    = $wpdb->prefix.'wpbot_response';

                // phpcs:ignore
                $wpdb->query("ALTER TABLE $table1 CHANGE `id` `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT;");

                update_option('qc_wp_db_engine_update_free_unassign', 'done');
            }
            
            if(isset($_POST['qc_bot_str_query']) && $_POST['qc_bot_str_query']!='' && !class_exists('Qcld_str_pro')){
                
                
                if ( ! isset( $_POST['str_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['str_nonce'] ) ), 'str-nonce' ) ) {
                    die( esc_html__( 'Security check failed', 'chatbot' ) ); 
                } 
                $query = sanitize_text_field(wp_unslash($_POST['qc_bot_str_query']));
                $keyword = isset($_POST['qc_bot_str_keyword']) ? sanitize_text_field(wp_unslash($_POST['qc_bot_str_keyword'])) : '';
                $intent = isset($_POST['qc_bot_str_intent']) ? sanitize_text_field(wp_unslash($_POST['qc_bot_str_intent'])) : '';
                
                $category = '';
                
                $response = isset($_POST['qc_bot_str_response']) ? wp_kses(wp_unslash($_POST['qc_bot_str_response']), 'post') : '';
                
                $table = $wpdb->prefix.'wpbot_response';
                $data = array('query' => $query, 'keyword' => $keyword, 'response'=> $response, 'intent'=> $intent, 'category'=> $category);
                $format = array('%s','%s', '%s', '%s', '%s');
                
                if(isset($_POST['qc_bot_str_id']) && wp_unslash($_POST['qc_bot_str_id'])!=''){
                    $id = sanitize_text_field(wp_unslash($_POST['qc_bot_str_id']));
                    $where = array('id'=>$id);
                    $whereformat = array('%d');
                    $wpdb->update( $table, $data, $where, $format, $whereformat ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                }else{
                    $wpdb->insert($table,$data,$format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                }

                qcld_mysql_remove_existing_indexes();

                // phpcs:ignore
                $wpdb->query("ALTER TABLE $table ADD FULLTEXT(`query`, `keyword`, `response`)");
                
                wp_safe_redirect(admin_url('admin.php?page=simple-text-response'));exit;
                
            }
            $table = $wpdb->prefix.'wpbot_response';
            
            if(isset($_POST['qc-re-index'])){

                qcld_mysql_remove_existing_indexes();

                // phpcs:ignore
                $wpdb->query("ALTER TABLE $table ADD FULLTEXT(`query`, `keyword`)");

                add_action('admin_notices', 'general_admin_notice_str' );

            }
            if(isset($_POST['qc_bot_str_weight']) && wp_unslash($_POST['qc_bot_str_weight'])!=''){
                $weight = sanitize_text_field(wp_unslash($_POST['qc_bot_str_weight']));
                update_option('qc_bot_str_weight', $weight);
            }
            if(isset($_POST['qc_bot_str_remove_stopwords']) && wp_unslash($_POST['qc_bot_str_remove_stopwords'])!=''){
                
                $stopwords = sanitize_text_field(wp_unslash($_POST['qc_bot_str_remove_stopwords']));
                update_option('qc_bot_str_remove_stopwords', '1');
            }
            if ( isset($_POST['qc_bot_str_allow_author_editor']) && wp_unslash($_POST['qc_bot_str_allow_author_editor']) != '' ) {
				$qc_bot_str_allow_author_editor = sanitize_text_field(wp_unslash($_POST['qc_bot_str_allow_author_editor']));
				update_option( 'qc_bot_str_allow_author_editor', $qc_bot_str_allow_author_editor );
			} else {
				delete_option( 'qc_bot_str_allow_author_editor' );
			}
            if(isset($_POST['qc_bot_str_fields']) && !empty($_POST['qc_bot_str_fields'])){
                $table = $wpdb->prefix.'wpbot_response';
                $fields = rest_sanitize_array(wp_unslash($_POST['qc_bot_str_fields']));
                
                $allowed_fields = array('query', 'keyword', 'response');
                $valid_fields = array();
                if(is_array($fields)){
                    foreach($fields as $field){
                        if(in_array($field, $allowed_fields)){
                            $valid_fields[] = $field;
                        }
                    }
                }
                $fields = $valid_fields;

                update_option('qc_bot_str_fields', $fields);
                qcld_mysql_remove_existing_indexes();
                
                if($fields && !empty($fields)){
                    $safe_fields = array_map(function($f) { return '`' . $f . '`'; }, $fields);
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE $table ADD FULLTEXT(".implode(', ', $safe_fields).")");

                }
            }
            
            if(!get_option('wpbot_preloading_time')) {
                update_option('wpbot_preloading_time', '800');
            }
        }
    }
}
}
if( !function_exists('general_admin_notice_str') ){
    function general_admin_notice_str(){
    	if ( isset($_GET['page']) && $_GET['page'] == 'simple-text-response' ) {
    		 echo '<div class="notice notice-success is-dismissible">
    			 <p>Re-Indexing has been completed!</p>
    		 </div>';
    	}
    }
}
}
if( !function_exists('qcld_wpbot_simple_response_intent') ){
    function qcld_wpbot_simple_response_intent(){
        global $wpdb;
        $table = $wpdb->prefix.'wpbot_response';
        $results = $wpdb->get_results("SELECT `intent` FROM `{$table}` WHERE 1 and `intent` !=''"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $response = array();
        if(!empty($results)){
            foreach($results as $result){
                $response[] = $result->intent;
            }
        }
        return $response;
    }
}
if( !function_exists('qcld_mysql_remove_existing_indexes') ){
    function qcld_mysql_remove_existing_indexes(){
        global $wpdb;
        $table = $wpdb->prefix.'wpbot_response';
        
        $results = $wpdb->get_results("SHOW INDEX FROM {$table}"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $indexes = array();
        foreach($results as $result){
            
            
            
            if("PRIMARY" != $result->Key_name && !in_array($result->Key_name, $indexes)){

                // phpcs:ignore
                $wpdb->query("ALTER TABLE $table DROP INDEX `".$result->Key_name."`;");
                
                $indexes[] = $result->Key_name;
            }
            
        }
    }
}

add_action( 'activated_plugin', 'qc_wpbotfree_activation_redirect' );
if( !function_exists('qc_wpbotfree_activation_redirect') ){
    function qc_wpbotfree_activation_redirect( $plugin ){
        // Only on the Plugins screen: REST, AJAX and other requests that activate a plugin have no
        // screen (get_current_screen() is not even loaded there, which was a fatal error).
        if ( ! function_exists( 'get_current_screen' ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }
        // Not when several plugins are activated at once (bulk action).
        if ( isset( $_GET['activate-multi'] ) || ( isset( $_POST['checked'] ) && is_array( $_POST['checked'] ) && count( $_POST['checked'] ) > 1 ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Only reads how the plugin was activated.
            return;
        }
        $screen = get_current_screen();
        if( ( isset( $screen->base ) && $screen->base == 'plugins' ) && $plugin == plugin_basename( __FILE__ ) ) {
            if( $plugin == plugin_basename( __FILE__ ) ) {
                // phpcs:ignore
                // AI / Settings with the setup wizard open (owner, 13 December 2026).
                exit( wp_redirect( esc_url_raw( add_query_arg( 'wpbot-wizard', '1', admin_url( 'admin.php?page=wpbot_openAi' ) ) ) ) );
            }
        }
    }
}

// AI Marketing: synced core module (includes/ai-marketing/, qcld/wpbot-ai-marketing) in "essentials" mode.
// Old AI Marketing data (wpbot_crm_*) is copied by the module and never deleted.
if ( file_exists( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-marketing.php' ) ) {
	require_once QCLD_wpCHATBOT_PLUGIN_DIR_PATH . 'includes/class-wpbot-free-marketing.php';
	if ( function_exists( 'qcld_wpbot_free_marketing_deactivate' ) ) {
		register_deactivation_hook( __FILE__, 'qcld_wpbot_free_marketing_deactivate' );
	}
}
