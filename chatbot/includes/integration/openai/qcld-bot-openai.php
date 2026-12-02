<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

if(!class_exists('qcld_wpopenai_addons')){


    /**
     * Main Class.
     */
    final class qcld_wpopenai_addons
    {
        private $id = 'Open AI';

        /**
         * WPBot Pro version.
         *
         * @var string
         */
        public $version = '1.0.6';
        
        /**
         * WPBot Pro helper.
         *
         * @var object
         */
        public $helper;

        /**
         * The single instance of the class.
         *
         * @var qcld_wb_Chatbot
         * @since 1.0.0
         */
        protected static $_instance = null;
        
        /**
         * Main wpbot Instance.
         *
         * Ensures only one instance of wpbot is loaded or can be loaded.
         *
         * @return qcld_wb_Chatbot - Main instance.
         * @since 1.0.0
         * @static
         */
        public static function instance() {
            if ( is_null( self::$_instance ) ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        public $response_list;

        /**
         *  Constructor
         */
        public function __construct()
        {
            $this->define_constants();
            $this->includes();
            add_action('wp_ajax_openai_settings_option', [$this, 'openai_settings_option_callback']);
            add_action('wp_ajax_update_settings_option', [$this, 'qcld_update_settings_option_callback']);
            add_action('wp_ajax_qcld_rag_settings_option', array($this, 'rag_settings_option_callback'));
            add_action('wp_ajax_qcld_openai_response',[$this,'qcld_openai_response_callback']);
            add_action('wp_ajax_nopriv_qcld_openai_response', [$this, 'qcld_openai_response_callback']);
            add_action('wp_ajax_qcld_stream_openai', [$this, 'qcld_stream_openai_callback']);
            add_action('wp_ajax_nopriv_qcld_stream_openai', [$this, 'qcld_stream_openai_callback']);
            add_action('wp_ajax_openai_troubleshooting',[$this,'openai_troubleshooting']);
            add_action('wp_ajax_wpbot_wizard_save', array($this, 'wpbot_wizard_save_callback'));
            add_action('wp_ajax_wpbot_wizard_verify_key', array($this, 'wpbot_wizard_verify_key_callback'));
            if (is_admin() && !empty($_GET["page"]) && (($_GET["page"] == "openai-panel_dashboard") || ($_GET["page"] == "openai-panel_file") || ($_GET["page"] == "openai-panel_help"))) {
                add_action('admin_enqueue_scripts', array($this, 'qcld_wb_chatbot_admin_scripts'));
            }
     
        }

        
        /**
         * Define wpbot Constants.
         *
         * @return void
         * @since 1.0.0
         */
        public function define_constants() {
            if( ! defined( 'QCLD_openai_addon_VERSION' ) ){
                define('QCLD_openai_addon_VERSION', $this->version);
            }
           //define('QCLD_openai_addon_REQUIRED_wpCOMMERCE_VERSION', 2.2);

            if( ! defined( 'QCLD_openai_addon_PLUGIN_DIR_PATH' ) ){
                define('QCLD_openai_addon_PLUGIN_DIR_PATH', plugin_dir_path(__FILE__));
            }
            if( ! defined( 'QCLD_openai_addon_PLUGIN_URL' ) ){
                define('QCLD_openai_addon_PLUGIN_URL', plugin_dir_url(__FILE__));
            }
            if( ! defined( 'QCLD_openai_addon_IMG_URL' ) ){
                define('QCLD_openai_addon_IMG_URL', QCLD_openai_addon_PLUGIN_URL . "images/");
            }
            if( ! defined( 'QCLD_openai_addon_IMG_ABSOLUTE_PATH' ) ){
                define('QCLD_openai_addon_IMG_ABSOLUTE_PATH', plugin_dir_path(__FILE__) . "images");
            }

        }


        public function qcld_wb_chatbot_admin_scripts(){
            // wp_register_style('qlcd-open-ai-bootstap', QCLD_openai_addon_PLUGIN_URL . 'css/openai-bootstrap.css', '', QCLD_openai_addon_VERSION, 'screen');
            // wp_enqueue_style('qlcd-open-ai-bootstap');
            // wp_register_style('qlcd-open-ai-admin-style', QCLD_openai_addon_PLUGIN_URL . 'css/openai-admin-style.css', '', QCLD_openai_addon_VERSION, 'screen');
            // wp_enqueue_style('qlcd-open-ai-admin-style');
            // wp_register_script('qlcd-openai_collapse', QCLD_openai_addon_PLUGIN_URL . 'js/collapse.js', array('jquery'),'',QCLD_openai_addon_VERSION,true);
            // wp_enqueue_script('qlcd-openai_collapse');
            // wp_register_script('qlcd-openai_settings', QCLD_openai_addon_PLUGIN_URL . 'js/openai_settings.js', array('jquery'),'',QCLD_openai_addon_VERSION,true);
            // wp_enqueue_script('qlcd-openai_settings');
            
            // wp_localize_script( 'qlcd-openai_settings', 'openai_ajax', array(
            //     'url' => admin_url( 'admin-ajax.php' ),
            // ) );
            
        }
        /**
         * Include all required files
         *
         * since 1.0.0
         *
         * @return void
         */
        public function includes() {
            require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . "includes/integration/openai/qcld_wp_OpenAI.php" );
            require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . "includes/integration/openai/OpenAi_WPBot_Menu.php" );
            require_once( QCLD_wpCHATBOT_PLUGIN_DIR_PATH . "includes/Parsedown.php" );
            
        }
  
      
        public function buildFormBody( $fields, $boundary )
        {
            $body = '';
            foreach ( $fields as $name => $value ) {
            if ( $name == 'data' ) {
                continue;
            }
            $body .= "--$boundary\r\n";
            $body .= "Content-Disposition: form-data; name=\"$name\"";
            if ( $name == 'file' ) {
                $body .= "; filename=\"{$value}\"\r\n";
                $body .= "Content-Type: application/json\r\n\r\n";
                $body .= $fields['data'] . "\r\n";
            }else {
                $body .= "\r\n\r\n$value\r\n";
            }
            }
            $body .= "--$boundary--\r\n";
            return $body;
        }

        // public function openai_file_list_callback(){
        //     $url = 'https://api.openai.com/v1/files';
        //     $apt_key = "Authorization: Bearer ". get_option('open_ai_api_key');
        //     $curl = curl_init();
        //     curl_setopt($curl, CURLOPT_URL, $url);
        //     $headers = array(
        //         "Content-Type: application/json",
        //         $apt_key,
        //     );
        //     curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        //     curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        //     $response = curl_exec($curl);
        //     curl_close($curl);
        //     wp_send_json( json_decode($response));
		//     wp_die();
        // }
        public function qcld_sanitize_text_or_array_field($array_or_string) {
            if( is_string($array_or_string) ){
                $array_or_string = sanitize_text_field($array_or_string);
            }elseif( is_array($array_or_string) ){
                foreach ( $array_or_string as $key => &$value ) {
                    if ( is_array( $value ) ) {
                        $value = $this->qcld_sanitize_text_or_array_field($value);
                    }
                    else {
                        $value = sanitize_text_field( $value );
                    }
                }
            }

            return $array_or_string;
        }
     
        // public function openai_file_upload_callback(){
        //     $uploadedfile = $_FILES['file'];
        //     $url = 'https://api.openai.com/v1/files';
        //     $apt_key = "Authorization: Bearer ". get_option('open_ai_api_key');
        //     $curl = curl_init($url);
        //     curl_setopt($curl, CURLOPT_URL, $url);
        //     curl_setopt($curl, CURLOPT_POST, true);
        //     $headers = array(
        //         "Content-Type: multipart/form-data",
        //         $apt_key,
        //     );
        //     if (function_exists('curl_file_create')) { 
        //         $tmp_file = curl_file_create($uploadedfile['tmp_name'], 'jsonl', $uploadedfile['name']);
        //     } else { 
        //         $tmp_file = open($uploadedfile['tmp_name']);
        //     }
        //     $data = array('file'=> $tmp_file,'purpose'=> 'fine-tune');
        //     $init = curl_init();
        //     //function parameteres
        //     curl_setopt($init, CURLOPT_URL,$url);
        //     curl_setopt($init, CURLOPT_HTTPHEADER, $headers);
        //     curl_setopt($init, CURLOPT_POSTFIELDS, $data);
        //     curl_setopt($init, CURLOPT_RETURNTRANSFER, true);
        //     $res = json_decode(curl_exec ($init));
            
        //     curl_close ($init);
        //     if(!empty($res->error)){
        //         $response['status'] = 'error';
        //         $response['message'] = $res->error->message;
        //     }
            
        //     if(!empty($res->status)){
        //         $response['status'] = 'success';
        //         $response['message'] = 'Successfully Created file' . $res->id ; 
                
        //     }
        //     echo wp_send_json([$response]);
        //     wp_die();
        // }

        public function openai_finetune_create($file_id,$ft_suffix,$ft_engines){
            $api_key = get_option('open_ai_api_key');
            $request_headers = array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            );
            $qcld_openai_suffix = isset($ft_suffix) ? $ft_suffix : get_option('qcld_openai_suffix');
            $openai_engines = isset($ft_engines) ? $ft_engines : get_option('openai_engines');
            $base_engine = explode('-',$openai_engines);
            if( $base_engine[0] == 'gpt'){
                $url = "https://api.openai.com/v1/fine_tuning/jobs";
                $response = wp_remote_post( $url, array(
                    'headers' => $request_headers,
                    'body'    => wp_json_encode( array('training_file'=>$file_id,'model' => $openai_engines, 'suffix' => $qcld_openai_suffix ) ),
                    'timeout' => 60,
                ) );
                $result = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ) ) : null;
                $ft_model = $openai_engines;
            }else{
                $url = "https://api.openai.com/v1/fine-tunes";
                $response = wp_remote_post( $url, array(
                    'headers' => $request_headers,
                    'body'    => wp_json_encode( array('training_file'=>$file_id,'model' => $base_engine[1], 'suffix' => $qcld_openai_suffix ) ),
                    'timeout' => 60,
                ) );
                $result = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ) ) : null;
                $ft_model = $base_engine[1];
            }
            if ( isset( $result->id ) ) {
                // Training job created: cost is billed later by the provider, so the price is not known here.
                qcld_wpbot_spend_record( 'chatbot', 'fine_tune', array(), array( 'provider' => 'openai', 'model' => $ft_model, 'job_id' => $result->id, 'cost' => 0, 'price_known' => false ) );
            }
            return $result;  
        }
        public function relevant_pagelink($search_query){
			
			$stopwords = explode( ',', get_option('qlcd_wp_chatbot_stop_words') );

            $finalQueryWordsWithoutStopWords = $this->qcpd_remove_wa_stopwords( strtolower($search_query), $stopwords );

            $cleanWordsWithoutPunctuationMarks = preg_replace('/[\p{P}]/u', '', $finalQueryWordsWithoutStopWords);

            $q = trim($cleanWordsWithoutPunctuationMarks);
        
            $links = [];
			
            $post_type_array = get_option('qcld_openai_relevant_post');
        
            //Proceeding with traditional search
        
                $the_query = new WP_Query( array( 'post_status' => 'publish', 'posts_per_page' => 5, 's' => esc_attr( $q ), 'post_type' => $post_type_array ) );
        
                if( $the_query->have_posts() ){
        
                    while( $the_query->have_posts() ){ 
        
                        $the_query->the_post();
        
                        $url  = esc_url( get_permalink() );
        
                        $link = '<li><mark><a style="color: #000" href=' . $url . '>' . get_the_title() . '</a><mark></li>';
        
                        array_push($links, $link);
        
                    } //End of WHILE
        
                    wp_reset_postdata();  
        
                } //End of IF
        
            $links = array_unique($links);
        
            return $links;
            
        } //End of function relevant_pagelink()
        public function openai_retrive_fine_tune($keyword){
            $api_key = get_option('open_ai_api_key');
            $request_headers = array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            );
            $max_tokens       = (int)get_option( 'openai_max_tokens');
            $temp             = (float)get_option( 'openai_temperature');
            $frequency_penalty= (float)get_option( 'frequency_penalty');
            $presence_penalty = (float)get_option( 'presence_penalty');
            $custom_model     = get_option( 'qcld_openai_custom_model');
            $custom_model     = explode(":", $custom_model);
            $prompts          = $this->get_prompt($keyword);

            if ( isset( $custom_model[1] ) && $custom_model[1] !== 'gpt-3.5-turbo-0613' ) {
                $response = qcld_wpbot_spend_post( 'chatbot', 'fine_tune_reply', 'https://api.openai.com/v1/completions', array(
                    'headers' => $request_headers,
                    'body'    => wp_json_encode( array(
                        'prompt'            => $prompts,
                        'model'             => get_option( 'qcld_openai_custom_model'),
                        'max_tokens'        => $max_tokens,
                        'temperature'       => $temp,
                        'top_p'             => 1,
                        'presence_penalty'  => $frequency_penalty,
                        'frequency_penalty' => $presence_penalty,
                        'best_of'           => 1,
                        'stop'              => ["\n###\n","###"]
                    ) ),
                    'timeout' => 60,
                ), array( 'provider' => 'openai' ) );
                if ( qcld_wpbot_spend_is_limit( $response ) ) {
                    return wp_json_encode( array( 'choices' => array( array( 'text' => qcld_wpbot_spend_visitor_reply( $keyword ) ) ) ) );
                }
                if ( is_wp_error( $response ) ) { return ''; }
                $result = str_replace( "#", "", wp_remote_retrieve_body( $response ) );
                return $result;
            } else {
                $response = qcld_wpbot_spend_post( 'chatbot', 'fine_tune_reply', 'https://api.openai.com/v1/chat/completions', array(
                    'headers' => $request_headers,
                    'body'    => wp_json_encode( array(
                        'model'    => get_option( 'qcld_openai_custom_model'),
                        'messages' => [ [ 'role' => 'user', 'content' => $keyword ] ],
                    ) ),
                    'timeout' => 60,
                ), array( 'provider' => 'openai' ) );
                if ( qcld_wpbot_spend_is_limit( $response ) ) { return qcld_wpbot_spend_visitor_reply( $keyword ); }
                if ( is_wp_error( $response ) ) { return ''; }
                $results = str_replace( "#", "", wp_remote_retrieve_body( $response ) );
                $decoded = json_decode( $results );
                return isset( $decoded->choices[0]->message->content ) ? $decoded->choices[0]->message->content : '';
            }
        }
        public function response_form_file($keyword){
            $max_tokens =  (int)get_option( 'openai_max_tokens');
            $temp = (float)get_option( 'openai_temperature');
            $frequency_penalty = (float)get_option( 'frequency_penalty');
            $presence_penalty = (float)get_option( 'presence_penalty');
            $engines = explode('-',get_option( 'openai_engines'));
            if($engines[0] != 'gpt'){
               // $prompts = $this->get_prompt($keyword);
            }
         
            $request_body = [
                "prompt" =>   $keyword,
                "model" => get_option( 'qcld_openai_custom_model'),
                "max_tokens" => $max_tokens,
                "temperature" => 0,
                "top_p" => 1,
                "stop" => [], 
                "presence_penalty" => 0,
                "frequency_penalty"=> 0,
                "best_of"=> 1,
            ];
            $postFields = wp_json_encode($request_body);
            $OpenAI =  new qcld_wp_OpenAI();
            $result = $OpenAI->get_response($postFields);

            return $result;
        }
        public function get_prompt($keyword){
          $openai_include_keyword =  get_option( 'openai_include_keyword'); 
          $openai_exclude_keyword = get_option( 'openai_exclude_keyword'); 
          $qcld_openai_prompt = get_option('qcld_openai_prompt',true);
        }
        public function include_exclude_prompt($keyword){
            $openai_include_keyword = strtolower(get_option('openai_include_keyword'));
            $openai_exclude_keyword = strtolower(get_option('openai_exclude_keyword'));
           
            if((get_option('openai_include_keyword')  != '') || (get_option('openai_exclude_keyword')  == '')){
                $prompts    = 'If the query is not relevant  to one of the keywords: '.$openai_include_keyword .' then only say DUH. Provide a response only if the following query is relevant to one of the keywords: '.$openai_include_keyword .' The actual query is as follows: '. $keyword;
                return $prompts;
            }else if((get_option('openai_include_keyword')  == '') || (get_option('openai_exclude_keyword')  != '')){
                
                $prompts = 'If the query is relevant to one of the keywords: ' .$openai_exclude_keyword . ',  then do not respond and only say "DUH."   The actual query is as follows: '. $keyword. '?/n';
                return $prompts;
            }else if((get_option('openai_include_keyword')  != '') || (get_option('openai_exclude_keyword')  != '')){
                $prompts    = 'If the query is not relevant  to one of the keywords: '.$openai_include_keyword .' then only say "DUH." Provide a response only if the following query is relevant to one of the keywords: '.$openai_include_keyword .' The actual query is as follows: '. $keyword;
                return $prompts;
            }
        }
        public function qcld_include_keyword_exist( $keyword ){
            $keyword = isset($keyword) ? $keyword : '';
            $openai_include_keywords = strtolower(get_option('openai_include_keyword'));
            if(!empty($keyword)){
                $openai_include_keyword = ( isset( $openai_include_keywords ) ?  $openai_include_keywords : '');
    
                if( !empty($openai_include_keyword)){
                    $include_items = explode(',', $openai_include_keyword);
                    if(!empty($include_items)){
                        foreach($include_items as $k => $item){
                            if((strpos($keyword,trim($item)) !== false) && !empty($item)){
                                return true;
                            }
                        }
                    }
                    return false;
                }
            }
        
            return false;
    
        }

        public function qcld_stream_openai_callback() {
            if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'wp_chatbot' ) ) {
                echo "data: [ERROR] Security check failed.\n\n";
                flush();
                wp_die();
            }
            if ( get_option( 'is_rate_limiting_enabled' ) == '1' ) {
                do_action( 'rate_limit_checker' );
            }

            if ( function_exists( 'apache_setenv' ) ) {
                @apache_setenv( 'no-gzip', 1 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            }
            @ini_set( 'zlib.output_compression', 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            @ini_set( 'implicit_flush', 1 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( class_exists( 'Qcld_WPBot_AI_Friendly_Errors' ) ) { Qcld_WPBot_AI_Friendly_Errors::clear_buffers(); } else { while ( ob_get_level() > 0 ) { ob_end_clean(); } } // Keeps the friendly-error filter.
            ob_implicit_flush( true );

            header( 'Content-Type: text/event-stream' );
            header( 'Cache-Control: no-cache' );
            header( 'Connection: keep-alive' );

            $api_key = trim( get_option( 'open_ai_api_key' ) );
            $keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) ) : '';

            if ( empty( $api_key ) || empty( $keyword ) ) {
                echo "data: [ERROR] Missing API key or message.\n\n";
                flush();
                wp_die();
            }

            $is_playground = isset( $_POST['is_ai_actions_playground'] ) && intval( $_POST['is_ai_actions_playground'] ) === 1 && current_user_can( 'manage_options' ); // Security: playground is admin-only.
            $active_ai_action = isset( $_POST['active_ai_action'] ) ? sanitize_text_field( wp_unslash( $_POST['active_ai_action'] ?? '' ) ) : '';
            $raw_ai_history = isset( $_POST['ai_history'] ) ? json_decode( stripslashes( $_POST['ai_history'] ), true ) : array();
            $is_ai_action = $is_playground || ! empty( $active_ai_action ) || ( class_exists( 'Qcld_WPBot_Common_Functions' ) && Qcld_WPBot_Common_Functions::is_ai_action_in_progress( $raw_ai_history, $keyword ) );

            $system_content = $is_playground ? 'You are a helpful AI assistant. You MUST strictly follow the interactive form instructions if the user asks for them.' : get_option( 'qcld_openai_system_content' );
            if ( empty( $system_content ) ) {
                $system_content = 'You are a helpful assistant.';
            }
            if ( ! $is_playground ) {
                $system_content = qcld_wpbot_ai_scope( $system_content ); // Answer scope (AI Settings), after the saved prompt.
            }
            
            // AI Interactive Form
            $saved_ai_forms = get_option( 'wpbot_ai_forms', array() );

            if ( ! empty( $saved_ai_forms ) && is_array( $saved_ai_forms ) ) {
                $system_content .= "\n\nYou must handle the following interactive forms when the user asks for them:\n";
                foreach ( $saved_ai_forms as $form ) {
                    if ( ! empty( $form['title'] ) && ! empty( $form['prompt'] ) ) {
                        $system_content .= "\nForm Title: " . $form['title'] . "\nInstructions: " . $form['prompt'] . "\n";
                    }
                }
                $system_content .= "\n\nCRITICAL INSTRUCTIONS FOR INTERACTIVE FORMS:\n";
                $system_content .= "When a user triggers an interactive form, you must act as a step-by-step data collection agent.\n";
                $system_content .= "1. DO NOT ask all questions at once. Ask exactly ONE question at a time.\n";
                $system_content .= "2. Wait for the user's response before asking the next question.\n";
                $system_content .= "3. Once all necessary information is collected for the form, you MUST output a final JSON block summarizing the collected data. The keys inside the \"data\" object MUST be dynamically named based on the specific questions you asked during the form collection (e.g., \"Full Name\", \"Company Size\", \"Email\", etc.). The final JSON block must be wrapped EXACTLY in these delimiters:\n";
                $system_content .= "__AI_FORM_DATA__{ \"form_title\": \"<Form Title>\", \"data\": { \"<Generated Key 1>\": \"Answer 1\", \"<Generated Key 2>\": \"Answer 2\" } }__AI_FORM_DATA_END__\n";
                $system_content .= "Do not include any other text after this JSON block once the form is complete.\n";
                $system_content .= "4. If the user provides an invalid, irrelevant, or nonsensical answer to your question, DO NOT apologize or state that you lack information. Instead, politely inform the user in the language of the conversation (the language the user is speaking in, e.g. German if communicating in German) that their answer is invalid or cannot be assigned, and ask the exact same question again in the user's language. NEVER output the English phrase 'Invalid answer found' unless the user is communicating in English.\n";
                $system_content .= "5. MULTI-LANGUAGE SUPPORT: Always communicate, ask questions, validate answers, and reply strictly in the user's language (matching the language used by the user, e.g. German, French, Spanish, etc.). Understand and accept valid answers in the user's language.";
            }

            $action_prompt = ( !empty($_POST['action_prompt']) && current_user_can('manage_options') ) ? wp_unslash($_POST['action_prompt']) : ''; // Security: raw action prompts only from the admin AI Actions playground.
            if (empty($action_prompt) && class_exists('Qcld_WPBot_Common_Functions')) {
                $action_prompt = Qcld_WPBot_Common_Functions::get_active_ai_action_prompt($raw_ai_history, $keyword, $active_ai_action);
            }
            if (!empty($action_prompt)) {
                $system_content .= "\n\nCRITICAL ACTIVE ACTION INSTRUCTION:\n" . $action_prompt;
            }

            if ( $is_ai_action ) {
                $system_content .= "\n\nCRITICAL ACTIVE FORM COLLECTION INSTRUCTION:\n" .
                "You are currently conducting an interactive step-by-step form data collection.\n" .
                "RULES FOR ACTIVE FORM COLLECTION:\n" .
                "1. The user's message is an answer to your last question (e.g. name, email, dates, guests, room type, phone number, etc.).\n" .
                "2. Review the conversation history carefully. Notice which questions from the form have ALREADY been asked and answered.\n" .
                "3. NEVER repeat questions that have already been answered earlier in the conversation.\n" .
                "4. Ask the NEXT missing question in the form sequence, exactly ONE question at a time.\n" .
                "5. Once ALL questions for this form have been answered, DO NOT ask any more questions or restart the form. Immediately output the final summary JSON block wrapped in __AI_FORM_DATA__{ \"form_title\": \"...\", \"data\": { ... } }__AI_FORM_DATA_END__.\n" .
                "6. DO NOT apologize or state that you lack information in documentation. Just proceed with the form collection.\n" .
                "7. LANGUAGE CONSISTENCY: Always respond, ask questions, validate answers, and provide feedback in the user's language (the language the user is speaking, e.g. German, French, Spanish, etc.). Do not switch to English. If an answer cannot be assigned or is invalid, explain this politely in the user's language and re-ask the question in that language. Always accept valid answers in the user's language.";
            }

            // RAG integration
            if ( get_option( 'is_page_rag_enabled' ) == '1' ) {
                if ( class_exists( 'Qcld_Bot_Rag' ) ) {
                    $rag_context_text = Qcld_Bot_Rag::instance()->run_rag_search( $keyword );
                    if ( ! empty( $rag_context_text ) && $rag_context_text !== 'No knowledge base found.' ) {
                        $system_content .= "\n\nRelevant Knowledge Base:\n" . $rag_context_text;
                    }
                }
            }

            // Context awareness
            if ( get_option( 'context_awareness_enabled' ) == '1' ) {
                $site_name = get_bloginfo( 'name' );
                $site_desc = get_bloginfo( 'description' );
                $context_bits = [];
                if ( $site_name ) { $context_bits[] = 'Site: ' . $site_name; }
                if ( $site_desc ) { $context_bits[] = 'Tagline: ' . $site_desc; }
                $ref = wp_get_referer();
                if ( ! $ref && isset( $_SERVER['HTTP_REFERER'] ) ) {
                    $ref = esc_url_raw( $_SERVER['HTTP_REFERER'] );
                }
                if ( $ref ) {
                    $context_bits[] = 'URL: ' . $ref;
                    $post_id = url_to_postid( $ref );
                    if ( $post_id && qcld_wpbot_is_public_post( $post_id ) ) {
                        $context_bits[] = 'Page title: ' . get_the_title( $post_id );
                    }
                }
                if ( ! empty( $context_bits ) ) {
                    $system_content .= "\n\nContext: " . implode( '. ', $context_bits );
                }
            }

            $model = get_option( 'qcld_openai_custom_model' );
            if ( empty( $model ) ) {
                $model = get_option( 'openai_engines', 'gpt-4o' );
            }

            $messages = [
                [ 'role' => 'system', 'content' => $system_content ]
            ];

            if (isset($_POST['ai_history'])) {
                $ai_history = json_decode(stripslashes($_POST['ai_history']), true);
                if (is_array($ai_history) && !empty($ai_history)) {
                    foreach ($ai_history as $hist_msg) {
                        if (isset($hist_msg['role']) && isset($hist_msg['content'])) {
                            $messages[] = [
                                'role' => ( 'assistant' === $hist_msg['role'] ? 'assistant' : 'user' ), // Security: visitors cannot inject system messages.
                                'content' => sanitize_text_field($hist_msg['content'])
                            ];
                        }
                    }
                }
            }
            $last_msg = end($messages);
            if (!$last_msg || $last_msg['role'] !== 'user' || $last_msg['content'] !== $keyword) {
                $messages[] = [ 'role' => 'user', 'content' => $keyword ];
            }

            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $api_key,
            ];

            $post_data = wp_json_encode( [
                'model'    => $model,
                'messages' => $messages,
                'stream'   => true,
            ] );

            // Spending limits: checked before the stream starts, recorded once it finished.
            $spend_allowed = qcld_wpbot_spend_allow( 'chatbot', 'chat' );
            if ( is_wp_error( $spend_allowed ) ) {
                $spend_reply = $is_playground ? $spend_allowed->get_error_message() : qcld_wpbot_spend_visitor_reply( $keyword );
                echo 'data: ' . wp_json_encode( array( 'choices' => array( array( 'delta' => array( 'content' => $spend_reply ) ) ) ) ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE JSON
                echo "data: [DONE]\n\n";
                flush();
                exit;
            }
            $spend_raw = '';

            // phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_errno, WordPress.WP.AlternativeFunctions.curl_curl_error, WordPress.WP.AlternativeFunctions.curl_curl_close -- SSE streaming requires cURL write callback.
            $ch = curl_init( 'https://api.openai.com/v1/chat/completions' );
            curl_setopt( $ch, CURLOPT_POST, true );
            curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
            curl_setopt( $ch, CURLOPT_POSTFIELDS, $post_data );
            curl_setopt( $ch, CURLOPT_WRITEFUNCTION, function ( $ch, $chunk ) use ( &$spend_raw ) {
                $spend_raw .= $chunk;
                echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE streaming raw output
                echo str_repeat( ' ', 1024 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE streaming padding
                flush();
                return strlen( $chunk );
            } );
            curl_exec( $ch );
            if ( curl_errno( $ch ) ) {
                echo 'data: [ERROR] ' . esc_html( curl_error( $ch ) ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- curl_error is already escaped above
                flush();
            }
            curl_close( $ch );
            // phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_errno, WordPress.WP.AlternativeFunctions.curl_curl_error, WordPress.WP.AlternativeFunctions.curl_curl_close
            $spend_answer = '';
            foreach ( explode( "\n", $spend_raw ) as $spend_line ) {
                $spend_data = json_decode( trim( preg_replace( '/^data:\s*/', '', trim( $spend_line ) ) ), true );
                if ( isset( $spend_data['choices'][0]['delta']['content'] ) && is_string( $spend_data['choices'][0]['delta']['content'] ) ) {
                    $spend_answer .= $spend_data['choices'][0]['delta']['content'];
                }
            }
            if ( '' !== $spend_answer ) {
                qcld_wpbot_spend_record_text( 'chatbot', 'chat', 'openai', $model, $post_data, $spend_answer );
            }
            do_action( 'qcld_openai_user_rate_cal', 1 );
            exit;
        }

        public function qcld_openai_response_callback() {
             if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'wp_chatbot' ) ) {
                    wp_send_json_error([
                        'status'  => 'error',
                        'message' => esc_html__( 'Security check failed. Unauthorized request.', 'chatbot' )
                    ]);
                    wp_die();
                }
                if (get_option('is_rate_limiting_enabled') == '1') {
                    do_action('rate_limit_checker');
                }
                $response['status'] = 'success';
                $response['message'] ='A preset message';
                $OpenAI =  new qcld_wp_OpenAI();
                $gptkeyword = [];
                $keyword = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
                $relevant_pagelink = $this->relevant_pagelink($keyword);

                // Check if from AI Actions Playground
                $is_playground = isset($_POST['is_ai_actions_playground']) && intval($_POST['is_ai_actions_playground']) === 1 && current_user_can( 'manage_options' ); // Security: playground is admin-only.
                $active_ai_action = isset($_POST['active_ai_action']) ? sanitize_text_field( wp_unslash( $_POST['active_ai_action'] ?? '' ) ) : '';

                $raw_ai_history = isset($_POST['ai_history']) ? json_decode(stripslashes($_POST['ai_history']), true) : array();
                $is_ai_action = $is_playground || !empty($active_ai_action) || (class_exists('Qcld_WPBot_Common_Functions') && Qcld_WPBot_Common_Functions::is_ai_action_in_progress($raw_ai_history, $keyword));

                // Build context-aware system instructions
                $system_content = $is_playground ? 'You are a helpful AI assistant. You MUST strictly follow the interactive form instructions if the user asks for them.' : get_option('qcld_openai_system_content');
                if ( empty( $system_content ) ) {
                    $system_content = 'You are a helpful assistant.';
                }
                if ( ! $is_playground ) {
                    $system_content = qcld_wpbot_ai_scope( $system_content ); // Answer scope (AI Settings), after the saved prompt.
                }
                
                // AI Interactive Form
                $saved_ai_forms = get_option('wpbot_ai_forms', array());
                
                if (!empty($saved_ai_forms) && is_array($saved_ai_forms)) {
                    $system_content .= "\n\nYou must handle the following interactive forms when the user asks for them:\n";
                    foreach ($saved_ai_forms as $form) {
                        if ( ! empty( $form['title'] ) && ! empty( $form['prompt'] ) ) {
                            $system_content .= "\nForm Title: " . $form['title'] . "\nInstructions: " . $form['prompt'] . "\n";
                        }
                    }
                    $system_content .= "\n\nCRITICAL INSTRUCTIONS FOR INTERACTIVE FORMS:\n";
                    $system_content .= "When a user triggers an interactive form, you must act as a step-by-step data collection agent.\n";
                    $system_content .= "1. DO NOT ask all questions at once. Ask exactly ONE question at a time.\n";
                    $system_content .= "2. Wait for the user's response before asking the next question.\n";
                    $system_content .= "3. Once all necessary information is collected for the form, you MUST output a final JSON block summarizing the collected data. The keys inside the \"data\" object MUST be dynamically named based on the specific questions you asked during the form collection (e.g., \"Full Name\", \"Company Size\", \"Email\", etc.). The final JSON block must be wrapped EXACTLY in these delimiters:\n";
                    $system_content .= "__AI_FORM_DATA__{ \"form_title\": \"<Form Title>\", \"data\": { \"<Generated Key 1>\": \"Answer 1\", \"<Generated Key 2>\": \"Answer 2\" } }__AI_FORM_DATA_END__\n";
                    $system_content .= "Do not include any other text after this JSON block once the form is complete.\n";
                    $system_content .= "4. If the user provides an invalid, irrelevant, or nonsensical answer to your question, DO NOT apologize or state that you lack information. Instead, politely inform the user in the language of the conversation (the language the user is speaking in, e.g. German if communicating in German) that their answer is invalid or cannot be assigned, and ask the exact same question again in the user's language. NEVER output the English phrase 'Invalid answer found' unless the user is communicating in English.\n";
                    $system_content .= "5. MULTI-LANGUAGE SUPPORT: Always communicate, ask questions, validate answers, and reply strictly in the user's language (matching the language used by the user, e.g. German, French, Spanish, etc.). Understand and accept valid answers in the user's language.";
                }

                $action_prompt = ( !empty($_POST['action_prompt']) && current_user_can('manage_options') ) ? wp_unslash($_POST['action_prompt']) : ''; // Security: raw action prompts only from the admin AI Actions playground.
                if (empty($action_prompt) && class_exists('Qcld_WPBot_Common_Functions')) {
                    $action_prompt = Qcld_WPBot_Common_Functions::get_active_ai_action_prompt($raw_ai_history, $keyword, $active_ai_action);
                }
                if (!empty($action_prompt)) {
                    $system_content .= "\n\nCRITICAL ACTIVE ACTION INSTRUCTION:\n" . $action_prompt;
                }

                if ($is_ai_action) {
                    $system_content .= "\n\nCRITICAL ACTIVE FORM COLLECTION INSTRUCTION:\n" .
                    "You are currently conducting an interactive step-by-step form data collection.\n" .
                    "RULES FOR ACTIVE FORM COLLECTION:\n" .
                    "1. The user's message is an answer to your last question (e.g. name, email, dates, guests, room type, phone number, etc.).\n" .
                    "2. Review the conversation history carefully. Notice which questions from the form have ALREADY been asked and answered.\n" .
                    "3. NEVER repeat questions that have already been answered earlier in the conversation.\n" .
                    "4. Ask the NEXT missing question in the form sequence, exactly ONE question at a time.\n" .
                    "5. Once ALL questions for this form have been answered, DO NOT ask any more questions or restart the form. Immediately output the final summary JSON block wrapped in __AI_FORM_DATA__{ \"form_title\": \"...\", \"data\": { ... } }__AI_FORM_DATA_END__.\n" .
                    "6. DO NOT apologize or state that you lack information in documentation. Just proceed with the form collection.\n" .
                    "7. LANGUAGE CONSISTENCY: Always respond, ask questions, validate answers, and provide feedback in the user's language (the language the user is speaking, e.g. German, French, Spanish, etc.). Do not switch to English. If an answer cannot be assigned or is invalid, explain this politely in the user's language and re-ask the question in that language. Always accept valid answers in the user's language.";
                }
                
                // RAG Integration
                if (!$is_playground && !$is_ai_action && get_option('is_page_rag_enabled') == '1') {
                    $rag_context_text = Qcld_Bot_Rag::instance()->run_rag_search($keyword);
                    if (!empty($rag_context_text) && $rag_context_text != "No knowledge base found.") {
                         $rag_context = "Relevant Knowledge Base Information:\n";
                         $rag_context .= $rag_context_text;
                         $rag_context .= "\n\nUse the above information to answer the user's question. If the answer is not in the Knowledge Base, rely on your general knowledge but mention that this information is not in the local knowledge base.";
                         $system_content .= "\n\n" . $rag_context;
                    }
                }

                if ( !$is_playground && get_option('context_awareness_enabled') == '1' ) {
                    $site_name = get_bloginfo('name');
                    $site_desc = get_bloginfo('description');
                    
                    // Get current page URL and title more reliably
                    $current_url = '';
                    $page_title = '';
                    $page_summary = '';
                    
                    // Try to get from referrer first
                    $ref = wp_get_referer();
                    if ( ! $ref && isset($_SERVER['HTTP_REFERER']) ) {
                        $ref = esc_url_raw( $_SERVER['HTTP_REFERER'] );
                    }
                    
                    if ( $ref ) {
                        $current_url = $ref;
                        
                        // Try to get post/page by URL
                        $post_id = url_to_postid( $ref );
                        if ( $post_id && qcld_wpbot_is_public_post( $post_id ) ) {
                            $page_title = get_the_title( $post_id );
                            $raw_content = get_post_field( 'post_content', $post_id );
                            $text_content = wp_strip_all_tags( $raw_content );
                            $page_summary = wp_trim_words( $text_content, 120, '…' );
                        } else {
                            // If not a post/page, try to extract title from URL or use current page
                            $parsed_url = wp_parse_url( $ref );
                            if ( isset($parsed_url['path']) ) {
                                $path = trim($parsed_url['path'], '/');
                                if ( ! empty($path) ) {
                                    // Try to get title from current page if we're on it
                                    if ( is_singular() ) {
                                        $page_title = get_the_title();
                                        $raw_content = get_the_content();
                                        $text_content = wp_strip_all_tags( $raw_content );
                                        $page_summary = wp_trim_words( $text_content, 120, '…' );
                                    } elseif ( is_archive() ) {
                                        $page_title = get_the_archive_title();
                                    } elseif ( is_search() ) {
                                        $page_title = 'Search Results';
                                    } elseif ( is_404() ) {
                                        $page_title = 'Page Not Found';
                                    }
                                }
                            }
                        }
                    } else {
                        // Fallback to current page info.
                        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
                        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
                        $request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
                        $current_url = esc_url_raw($scheme . '://' . $host . $request_uri);
                        
                        if ( is_singular() ) {
                            $page_title = get_the_title();
                            $raw_content = get_the_content();
                            $text_content = wp_strip_all_tags( $raw_content );
                            $page_summary = wp_trim_words( $text_content, 120, '…' );
                        } elseif ( is_archive() ) {
                            $page_title = get_the_archive_title();
                        } elseif ( is_search() ) {
                            $page_title = 'Search Results';
                        } elseif ( is_404() ) {
                            $page_title = 'Page Not Found';
                        }
                    }

                    $context_bits = array();
                    if ( $site_name ) { $context_bits[] = 'Site: ' . $site_name; }
                    if ( $site_desc ) { $context_bits[] = 'Tagline: ' . $site_desc; }
                    if ( $page_title ) { $context_bits[] = 'Page title: ' . $page_title; }
                    if ( $current_url ) { $context_bits[] = 'URL: ' . $current_url; }
                    if ( $page_summary ) { $context_bits[] = 'Page summary: ' . $page_summary; }

                    if ( ! empty( $context_bits ) ) {
                        $context_info = 'Context Information: ' . implode( '. ', $context_bits ) . '. Please use this context to provide more relevant and accurate responses.';
                        $system_content = $system_content . "\n\n" . $context_info;
                    }
                }

                $relevant_pagelink = array_slice($relevant_pagelink, 0, 5, true);

                if( !$is_ai_action && (get_option('page_suggestion_enabled') == '1') && count($relevant_pagelink) > 0 ){
					
                    $relevant_post_link = get_option('qlcd_wp_chatbot_relevant_post_link_openai');
                    
                    if(is_array($relevant_post_link )){
                       
                        $relevant_pagelinks = qcld_wpbot_relevant_links_html( implode('', $relevant_post_link), $relevant_pagelink );
                   }else{
                    $relevant_pagelinks = qcld_wpbot_relevant_links_html( $relevant_post_link, $relevant_pagelink );
                   }
                }else{
                    $relevant_pagelinks = '';
                }
              

                        $gptkeyword[] = array(
                            "role" => "system",
                            "content" => $system_content
                        );
                        
                        if (isset($_POST['ai_history'])) {
                            $ai_history = json_decode(stripslashes($_POST['ai_history']), true);
                            if (is_array($ai_history) && !empty($ai_history)) {
                                foreach ($ai_history as $hist_msg) {
                                    if (isset($hist_msg['role']) && isset($hist_msg['content'])) {
                                        $gptkeyword[] = array(
                                            "role" => ( 'assistant' === $hist_msg['role'] ? 'assistant' : 'user' ), // Security: visitors cannot inject system messages.
                                            "content" => sanitize_text_field($hist_msg['content'])
                                        );
                                    }
                                }
                            }
                        }
                        $last_msg = end($gptkeyword);
                        if (!$last_msg || $last_msg['role'] !== 'user' || $last_msg['content'] !== $keyword) {
                            $gptkeyword[] = array(
                                "role" => "user",
                                "content" => $keyword
                            );
                        }
                        if(((get_option('openai_include_keyword')  != '') ||  (get_option('openai_exclude_keyword')  != '')) && (get_option('qcld_openai_relevant_enabled') == '0')){
                            if($this->qcld_include_keyword_exist($keyword) == false){
                                $response['message'] = 'Sorry, No result found!';
                                wp_send_json( $response );
                            }
                        }
                        $res = $OpenAI->gptcomplete(
                            $gptkeyword
                        );   
                        $mess = json_decode($res); 
                        if ( isset( $mess->error->code ) && 'qcld_wpbot_core_budget_reached' === $mess->error->code ) {
                            // Spending limit: playground (admin) sees why, visitors get the normal no-answer reply.
                            $response['message'] = $is_playground ? esc_html( $mess->error->message ) : qcld_wpbot_spend_visitor_reply( $keyword );
                            wp_send_json( $response );
                        }
                        $Qcld_Parsedown = new Qcld_Parsedown();
                        $msg = isset($mess->output[0]->content[0]->text) ? $mess->output[0]->content[0]->text : '';
                        if( empty($msg) && isset($mess->output[1]->content[0]->text) ){
                            $msg = $mess->output[1]->content[0]->text;
                        }
                        if ( '' === trim( (string) $msg ) ) {
                            // No answer (wrong key, no credit, unknown model...): report an error instead of an empty
                            // "success" that showed nothing. Visitors get the friendly message; admins see this text.
                            $why = isset( $mess->error->message ) ? $mess->error->message : ( is_string( $res ) && '' !== $res ? wp_strip_all_tags( substr( $res, 0, 300 ) ) : 'No answer from OpenAI' );
                            wp_send_json( array( 'status' => 'error', 'message' => esc_html( 'OpenAI Error: ' . $why ) ) );
                        }
                        // An AI Action's data block is read before Markdown: Markdown turned __AI_FORM_DATA__ and
                        // _keys_ into <strong>/<em>, the JSON failed and the raw block reached the chat (session
                        // review, 30 November 2026).
                        if ($is_ai_action || strpos($msg, 'AI_FORM_DATA') !== false) {
                            $msg = $this->format_and_save_ai_form_response($msg);
                        }
                        $msg = $Qcld_Parsedown->text($msg);
                  
                        if(($msg == 'DUH.') || ($msg == 'DUH')){
                            $response['message'] = 'Sorry, No result found!';
                        }else{
                            if ($is_ai_action || strpos($msg, 'AI_FORM_DATA') !== false) {
                                $msg = $this->format_and_save_ai_form_response($msg);
                                $response['message'] = $msg;
                            } else {
                                $response['message'] = $msg . $relevant_pagelinks;
                            }
                        }
                do_action('qcld_openai_user_rate_cal', 1);
                wp_send_json( $response );
            //}
        }
        public function openai_settings_option_callback() {
		    $nonce =  sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );

            if (! wp_verify_nonce($nonce,'wp_chatbot') || ! current_user_can('manage_options')) {
                wp_send_json(array('success' => false, 'msg' => esc_html__('Failed in Security check', 'chatbot')));
                wp_die();

            }else{
               
                $api_key = qcld_wpbot_posted_api_key( 'api_key', 'open_ai_api_key' );
                $openai_engines = sanitize_text_field( wp_unslash( $_POST['openai_engines'] ?? '' ) );

                $qcld_openai_prompt =  isset( $_POST['qcld_openai_prompt'] ) ? sanitize_text_field( wp_unslash( $_POST['qcld_openai_prompt'] ?? '' ) ) : '';
                

                $max_tokens = sanitize_text_field( wp_unslash( $_POST['max_tokens'] ?? '' ) );
                $qcld_openai_suffix = (!empty($_POST['qcld_openai_suffix'])) ? sanitize_text_field( wp_unslash( $_POST['qcld_openai_suffix'] ?? '' ) ) : '';

                $qcld_openai_custom_model = isset( $_POST['qcld_openai_custom_model'] ) ?  sanitize_text_field( wp_unslash( $_POST['qcld_openai_custom_model'] ?? '' ) ) : '';

                

                $frequency_penalty = sanitize_text_field( wp_unslash( $_POST['frequency_penalty'] ?? '' ) );
                $presence_penalty = sanitize_text_field( wp_unslash( $_POST['presence_penalty'] ?? '' ) );
                $temperature = sanitize_text_field( wp_unslash( $_POST['temperature'] ?? '' ) );
                $ai_enabled = sanitize_text_field( wp_unslash( $_POST['ai_enabled'] ?? '' ) );
                $suggestion_enabled = sanitize_text_field( wp_unslash( $_POST['is_page_suggestion_enabled'] ?? '' ) );
                $context_awareness_enabled = sanitize_text_field( wp_unslash( $_POST['is_context_awareness_enabled'] ?? '' ) );
                $is_page_rag_enabled = sanitize_text_field( wp_unslash( $_POST['is_page_rag_enabled'] ?? '' ) );
                $is_stream_enabled = isset($_POST['is_stream_enabled']) ? sanitize_text_field( wp_unslash( $_POST['is_stream_enabled'] ?? '' ) ) : '0';

                $is_relevant_enabled = sanitize_text_field( wp_unslash( $_POST['is_relevant_enabled'] ?? '' ) );
                $file_id = (!empty($_POST['file_id'])) ? sanitize_text_field( wp_unslash( $_POST['file_id'] ?? '' ) ) : '';

                $qcld_openai_prompt_custom = isset( $_POST['qcld_openai_prompt_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['qcld_openai_prompt_custom'] ?? '' ) ) : '';
           
                $openai_post_types = array();
                if (isset($_POST['openai_post_type'])) {
                    $raw_post_types = wp_unslash($_POST['openai_post_type']);
                    if (is_array($raw_post_types)) {
                        $openai_post_types = array_map('sanitize_text_field', $raw_post_types);
                    } else {
                        $openai_post_types = sanitize_text_field($raw_post_types);
                    }
                }
                update_option('qcld_openai_relevant_post', $openai_post_types);

                $conversation_continuity = sanitize_text_field( wp_unslash( $_POST['conversation_continuity'] ?? '' ) );
				$qcld_openai_system_content = sanitize_textarea_field(wp_unslash($_POST['qcld_openai_system_content']));
                $qcld_openai_append_content = sanitize_text_field( wp_unslash( $_POST['qcld_openai_append_content'] ?? '' ) );
                $email_addresses = isset($_POST['email_addresses']) ? array_map(function($email){ return sanitize_textarea_field(wp_unslash($email)); }, (array)$_POST['email_addresses']) : [];

				/* Customized by Kadir on 05-12-2023 : To set empty value for API field */
                $disable_ss = isset( $_POST['disable_ss'] ) ? sanitize_text_field( wp_unslash( $_POST['disable_ss'] ?? '' ) ) : ''; 

                
                if($api_key  != ''){
                    update_option( 'open_ai_api_key', $api_key );
                }
                else{
                    delete_option( 'open_ai_api_key');
                }
                
                /* Ends: Customized by Kadir on 05-12-2023 : To set empty value for API field */
				
                if($openai_engines  != ''){
                    update_option( 'openai_engines', $openai_engines );
                }
                if($conversation_continuity  != ''){
                    update_option( 'conversation_continuity', $conversation_continuity );
                }
                update_option( 'openai_max_tokens', $max_tokens );
                
                if($qcld_openai_suffix != ''){
                update_option('qcld_openai_suffix', $qcld_openai_suffix);
                }
                if($frequency_penalty  != ''){
                update_option( 'frequency_penalty', $frequency_penalty );
                }
                if($presence_penalty  != ''){
                    update_option( 'presence_penalty', $presence_penalty );
                }
                if($temperature  != ''){
                    update_option( 'openai_temperature', $temperature );
                }
                if($qcld_openai_prompt_custom  != ''){
                    update_option('qcld_openai_prompt_custom', $qcld_openai_prompt_custom );
                }
                update_option('qcld_openai_custom_model',$qcld_openai_custom_model);
                update_option( 'qcld_openai_system_content', stripslashes( $qcld_openai_system_content) );
                update_option( 'qcld_openai_append_content', stripslashes( $qcld_openai_append_content) );

                update_option('ai_enabled',$ai_enabled);
                update_option('is_stream_enabled', $is_stream_enabled);
                if( $ai_enabled == 1 ){
                    qcld_wpbot_ai_provider_switched_on( 'ai_enabled' ); // Others off, site search off.
                }
               
                update_option('qcld_openai_relevant_enabled',$is_relevant_enabled);
                update_option('page_suggestion_enabled',$suggestion_enabled);
                update_option('context_awareness_enabled',$context_awareness_enabled);
                update_option('is_page_rag_enabled',$is_page_rag_enabled);


                if($file_id  != ''){
                    update_option('file_id',$file_id);
                }
                $openai_include_keyword = sanitize_text_field( wp_unslash( $_POST['openai_include_keyword'] ?? '' ) );
                update_option('openai_include_keyword',$openai_include_keyword);
                $openai_exclude_keyword = sanitize_text_field( wp_unslash( $_POST['openai_exclude_keyword'] ?? '' ) );
                update_option('openai_exclude_keyword',$openai_exclude_keyword);
				
				
				/* Customized by Kadir on 05-12-2023 : To Disable Site Search*/
                //Disable Site Search
                if( $disable_ss == 1 ){
                    update_option('disable_wp_chatbot_site_search',1);
                    update_option('enable_wp_chatbot_post_content', '');
                }
                /* Ends: Customized by Kadir on 05-12-2023 : To Disable Site Search*/
                if($qcld_openai_prompt != ''){
                    update_option('qcld_openai_prompt', $qcld_openai_prompt);
                }
            }
               $OpenAI = new qcld_wp_OpenAI();
				$gptkeyword = array();
				array_push(
					$gptkeyword,
					array(
						'role'    => 'user',
						'content' => 'If you get this query respond in plain text: "Congrats! You are connected to AI."',
					)
				);
				$res = $OpenAI->gptcomplete(
					$gptkeyword,
					'key_test'
				);

				if ( empty( json_decode( $res )->error ) ) {
					$mess = json_decode( $res );
					$msg  = preg_replace( "/\r\n|\r|\n/", '<br/>', $mess->output[0]->content[0]->text );
					wp_send_json(
						array(
							'success' => true,
							'title'   => esc_html__( 'success', 'chatbot' ),
							'icon'    => esc_html__( 'success', 'chatbot' ),
							'msg'     => esc_html( $msg ),
						)
					);
				} else {

					wp_send_json(
						array(
							'success' => true,
							'title'   => esc_html__( 'Error', 'chatbot' ),
							'icon'    => esc_html__( 'error', 'chatbot' ),
							'msg'     => esc_html( json_decode( $res )->error->message ),
						)
					);
				}
            
             //   echo wp_json_encode($ai_enabled);wp_die();
            
        }
        public function rag_settings_option_callback()
		{
            $nonce = isset($_POST['nonce']) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ) : '';
            if (!wp_verify_nonce($nonce, 'wp_chatbot') || !current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__('Security check failed', 'chatbot')));
                wp_die();
            }
            // Owner, 12 Nov 2026: the knowledge base sources (Pages, Posts, Simple Text Responses, post types)
            // are saved whatever the AI provider. They used to be saved only with the old OpenAI or Gemini RAG
            // turned on, while the screen still said "saved"; WPBot Core's knowledge base uses them with any provider.
            $rag_embed_pages       = '1' === sanitize_text_field( wp_unslash( $_POST['rag_embed_pages'] ?? '0' ) ) ? '1' : '0';
            $rag_embed_posts       = '1' === sanitize_text_field( wp_unslash( $_POST['rag_embed_posts'] ?? '0' ) ) ? '1' : '0';
            $rag_embed_str         = '1' === sanitize_text_field( wp_unslash( $_POST['rag_embed_str'] ?? '0' ) ) ? '1' : '0';
            $rag_auto_sync_enabled = '1' === sanitize_text_field( wp_unslash( $_POST['rag_auto_sync_enabled'] ?? '0' ) ) ? '1' : '0';
            $rag_embed_cpts        = isset( $_POST['rag_embed_cpts'] ) ? (array) wp_unslash( $_POST['rag_embed_cpts'] ) : array();
            $rag_embed_cpts        = array_values( array_filter( array_map( 'sanitize_key', $rag_embed_cpts ) ) );

            if ( isset( $_POST['is_page_rag_enabled'] ) ) {
                $is_rag_enabled = sanitize_text_field( wp_unslash( $_POST['is_page_rag_enabled'] ) );
                update_option( 'is_page_rag_enabled', $is_rag_enabled );
                if ( '1' == $is_rag_enabled ) {
                    update_option( 'is_asst_enabled', 0 );
                }
            }
            update_option( 'rag_embed_pages', $rag_embed_pages );
            update_option( 'rag_embed_str', $rag_embed_str );
            update_option( 'rag_embed_posts', $rag_embed_posts );
            update_option( 'rag_auto_sync_enabled', $rag_auto_sync_enabled );
            update_option( 'rag_embed_cpts', $rag_embed_cpts );
            wp_send_json( array( 'status' => 'success' ) );
		}
        public function qcld_update_settings_option_callback(){
            // Verify nonce for CSRF protection
            $nonce = isset($_POST['nonce']) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ) : '';
            if (!wp_verify_nonce($nonce, 'wp_chatbot') || !current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__('Security check failed', 'chatbot')));
                wp_die();
            }
        
            // Check user capability - only administrators can modify settings
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__('Unauthorized access', 'chatbot')));
                wp_die();
            }
            
            // Proceed with option updates
            update_option('disable_wp_chatbot_site_search', 1);
            update_option('enable_wp_chatbot_post_content', '');
            
            // Send success response
            wp_send_json_success(array('message' => esc_html__('Settings updated successfully', 'chatbot')));
            wp_die();
        }
        public function qcpd_remove_wa_stopwords($query, $stopwords){
			
            return preg_replace('/\b('.implode('|',$stopwords).')\b/','',$query);
			
        }
		public function openai_troubleshooting() {
			$nonce  = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
			$OpenAI = new qcld_wp_OpenAI();
			if ( ! wp_verify_nonce( $nonce, 'wp_chatbot' ) ) {
				wp_send_json(
					array(
						'success' => false,
						'msg'     => esc_html__( 'Failed in Security check', 'chatbot' ),
					)
				);
				wp_die();

			} elseif ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json(
					array(
						'success' => false,
						'msg'     => esc_html__( 'Unauthorized user', 'chatbot' ),
					)
				);
				wp_die();
			} else {
				$gptkeyword = array();
				array_push(
					$gptkeyword,
					array(
						'role'    => 'user',
						'content' => 'If you get this query respond in plain text: "Congrats! You are connected to AI."',
					)
				);
				$res = $OpenAI->gptcomplete(
					$gptkeyword,
					'key_test'
				);

				if ( empty( json_decode( $res )->error ) ) {
					$mess = json_decode( $res );
					$msg  = preg_replace( "/\r\n|\r|\n/", '<br/>', $mess->output[0]->content[0]->text );
					wp_send_json(
						array(
							'success' => true,
							'title'   => esc_html__( 'success', 'chatbot' ),
							'icon'    => esc_html__( 'success', 'chatbot' ),
							'msg'     => esc_html( $msg ),
						)
					);
				} else {

					wp_send_json(
						array(
							'success' => true,
							'title'   => esc_html__( 'Error', 'chatbot' ),
							'icon'    => esc_html__( 'error', 'chatbot' ),
							'msg'     => esc_html( json_decode( $res )->error->message ),
						)
					);
				}
			}
		}

		/**
		 * Option that holds each AI Setup Wizard provider's API key.
		 *
		 * @return array<string,string> Provider id => option name.
		 */
		public static function wizard_key_options() {
			return array(
				'openai'     => 'open_ai_api_key',
				'gemini'     => 'qcld_gemini_api_key',
				'grok'       => 'qcld_grok_api_key',
				'openrouter' => 'qcld_openrouter_api_key',
				'claude'     => 'qcld_claude_api_key',
				'mistral'    => 'qcld_mistral_api_key',
				'deepseek'   => 'qcld_deepseekai_api_key',
			);
		}

		/**
		 * API key the wizard posted for a provider. The field shows the saved key's mask: the mask, or an
		 * empty field, means "keep the saved key" (never saved over it).
		 *
		 * @param string $provider Provider id.
		 * @return string Key ('' when none is typed or saved).
		 */
		private function wizard_posted_key( $provider ) {
			$options = self::wizard_key_options();
			if ( ! isset( $options[ $provider ] ) ) {
				return '';
			}
			if ( function_exists( 'qcld_wpbot_posted_api_key' ) ) {
				return (string) qcld_wpbot_posted_api_key( 'api_key', $options[ $provider ], true );
			}
			$posted = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce.
			return ( '' === $posted || false !== strpos( $posted, '****' ) ) ? (string) get_option( $options[ $provider ], '' ) : $posted;
		}

		public function wpbot_wizard_save_callback()
		{
			$nonce = isset($_POST['nonce']) ? sanitize_text_field( $_POST['nonce'] ?? '' ) : '';

			if (! wp_verify_nonce($nonce, 'wp_chatbot')) {
				wp_send_json_error(esc_html__('Failed in Security check', 'chatbot'));
				wp_die();
			}

			if (!current_user_can('manage_options')) {
				wp_send_json_error(esc_html__('Insufficient permissions', 'chatbot'));
				wp_die();
			}

			$is_skipped = isset($_POST['is_skipped']) ? intval($_POST['is_skipped']) : 0;
			
			if ($is_skipped) {
				wp_send_json_success();
				wp_die();
			}

			// 1. Save AI Provider and API key
			$provider    = isset( $_POST['ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_provider'] ) ) : '';
			$key_options = self::wizard_key_options();
			if ( ! isset( $key_options[ $provider ] ) ) {
				wp_send_json_error( esc_html__( 'Choose an AI provider.', 'chatbot' ) );
			}
			// The field shows the saved key's mask: the mask or an empty field keeps the saved key.
			$api_key = $this->wizard_posted_key( $provider );
			if ( '' === $api_key ) {
				wp_send_json_error( esc_html__( 'Please enter your API key.', 'chatbot' ) );
			}
			if ( (string) get_option( $key_options[ $provider ], '' ) !== $api_key ) {
				update_option( $key_options[ $provider ], $api_key );
			}

			// 2. Enable AI for selected provider automatically
			// Reset all providers first
			update_option('ai_enabled', 0);
			update_option('qcld_gemini_enabled', 0);
			update_option('qcld_grok_enabled', 0);
			update_option( 'qcld_mistral_enabled', 0 );
			update_option( 'qcld_deepseekai_enabled', 0 );
			update_option('qcld_claude_enabled', 0);
			update_option('qcld_openrouter_enabled', 0);
			update_option('enable_wp_chatbot_dailogflow', 0);

			if ($provider === 'openai') {
				update_option('ai_enabled', 1);
			} elseif ($provider === 'gemini') {
				update_option('qcld_gemini_enabled', 1);
			} elseif ($provider === 'grok') {
				update_option('qcld_grok_enabled', 1);
			} elseif ($provider === 'openrouter') {
				update_option('qcld_openrouter_enabled', 1);
			} elseif ($provider === 'claude') {
				update_option('qcld_claude_enabled', 1);
			} elseif ($provider === 'mistral') {
				update_option('qcld_mistral_enabled', 1);
			} elseif ($provider === 'deepseek') {
				update_option('qcld_deepseekai_enabled', 1);
			}

			// Same rule as the settings screens: only the chosen provider is on, site search off.
			$qcld_wizard_switches = array( 'openai' => 'ai_enabled', 'gemini' => 'qcld_gemini_enabled', 'grok' => 'qcld_grok_enabled', 'openrouter' => 'qcld_openrouter_enabled', 'claude' => 'qcld_claude_enabled', 'ollama' => 'qcld_ollama_enabled', 'mistral' => 'qcld_mistral_enabled', 'deepseek' => 'qcld_deepseekai_enabled' );
			if ( isset( $qcld_wizard_switches[ $provider ] ) && function_exists( 'qcld_wpbot_ai_provider_switched_on' ) ) {
				qcld_wpbot_ai_provider_switched_on( $qcld_wizard_switches[ $provider ] );
			}

			// 3. Auto-enable Streaming by default
			update_option('is_stream_enabled', 1);

			// 4. Auto-enable RAG by default (globally & for provider-specific config)
			update_option('is_page_rag_enabled', 1);
			update_option('qcld_gemini_rag_enabled', ($provider === 'gemini') ? 1 : 0);
			update_option('qcld_grok_rag_enabled', ($provider === 'grok') ? 1 : 0);
			update_option('qcld_openrouter_rag_enabled', ($provider === 'openrouter') ? 1 : 0);
			update_option('qcld_claude_rag_enabled', ($provider === 'claude') ? 1 : 0);
			update_option('qcld_mistral_rag_enabled', ($provider === 'mistral') ? 1 : 0);
			update_option('qcld_deepseekai_rag_enabled', ($provider === 'deepseek') ? 1 : 0);

			// 5. Knowledge Base settings (default Top K to 5)
			update_option('rag_top_k', 5);

			// Auto-initialize system content defaults if not set yet
			if (false === get_option('qcld_openai_system_content')) {
				update_option('qcld_openai_system_content', qcld_wpbot_ai_default_prompt()); // What the AI may answer is the Answer scope setting.
			}
			if (false === get_option('qcld_gemini_system_content')) {
				update_option('qcld_gemini_system_content', 'You are a helpful assistant.');
			}
			if (false === get_option('qcld_grok_system_content')) {
				update_option('qcld_grok_system_content', 'You are a helpful assistant for the website ' . site_url() . '. Answer the visitor\'s questions clearly and briefly.'); // The old default ("do not introduce additional topics") made Grok refuse general questions.
			}

			// 6. Embed sources
			$rag_embed_pages = isset($_POST['rag_embed_pages']) ? intval($_POST['rag_embed_pages']) : 0;
			update_option('rag_embed_pages', $rag_embed_pages);

			$rag_embed_posts = isset($_POST['rag_embed_posts']) ? intval($_POST['rag_embed_posts']) : 0;
			update_option('rag_embed_posts', $rag_embed_posts);

			$rag_embed_cpts = isset($_POST['rag_embed_cpts']) ? array_map('sanitize_text_field', $_POST['rag_embed_cpts']) : array();
			update_option('rag_embed_cpts', $rag_embed_cpts);

			// Mark wizard as completed permanently in DB
			update_option('wpbot_ai_setup_wizard_done', 1);

			wp_send_json_success(esc_html__('AI Setup configuration saved successfully.', 'chatbot'));
			wp_die();
		}

		public function wpbot_wizard_verify_key_callback()
		{
			$nonce = isset($_POST['nonce']) ? sanitize_text_field( $_POST['nonce'] ?? '' ) : '';

			if (! wp_verify_nonce($nonce, 'wp_chatbot')) {
				wp_send_json_error(esc_html__('Failed in Security check', 'chatbot'));
				wp_die();
			}

			if (!current_user_can('manage_options')) {
				wp_send_json_error(esc_html__('Insufficient permissions', 'chatbot'));
				wp_die();
			}

			$provider = isset( $_POST['ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_provider'] ) ) : '';
			if ( ! array_key_exists( $provider, self::wizard_key_options() ) ) {
				wp_send_json_error( esc_html__( 'Choose an AI provider.', 'chatbot' ) );
			}
			// The saved key's mask (or an empty field) means "check the saved key".
			$api_key = $this->wizard_posted_key( $provider );
			if ( '' === $api_key ) {
				wp_send_json_error( esc_html__( 'Please enter your API key before continuing.', 'chatbot' ) );
			}

			if ($provider === 'openai') {
				$url = 'https://api.openai.com/v1/models';
				$args = array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
					),
					'timeout' => 15,
				);
			} elseif ($provider === 'gemini') {
				$url = 'https://generativelanguage.googleapis.com/v1beta/models'; // The key goes in a header, never in the address.
				$args = array(
					'timeout' => 15,
					'headers' => array( 'x-goog-api-key' => $api_key ),
				);
			} elseif ($provider === 'grok') {
				$url = 'https://api.x.ai/v1/models';
				$args = array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
					),
					'timeout' => 15,
				);
			} elseif ($provider === 'claude') {
				$url = 'https://api.anthropic.com/v1/models';
				$args = array(
					'headers' => array(
						'x-api-key' => $api_key,
						'anthropic-version' => '2023-06-01'
					),
					'timeout' => 15,
				);
			} elseif ($provider === 'deepseek') {
				$url = 'https://api.deepseek.com/models';
				$args = array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
					),
					'timeout' => 15,
				);
			} elseif ($provider === 'mistral') {
				$url = 'https://api.mistral.ai/v1/models';
				$args = array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
					),
					'timeout' => 15,
				);
			} elseif ($provider === 'openrouter') {
				$url = 'https://openrouter.ai/api/v1/models';
				$args = array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
					),
					'timeout' => 15,
				);
			}

			$response = wp_remote_get($url, $args);

			if (is_wp_error($response)) {
				wp_send_json_error($response->get_error_message());
				wp_die();
			}

			$code = wp_remote_retrieve_response_code($response);
			if ($code === 200) {
				wp_send_json_success();
			} else {
				$body = wp_remote_retrieve_body($response);
				$data = json_decode($body, true);
				$msg = '';
				if (isset($data['error']['message'])) {
					$msg = $data['error']['message'];
				} elseif (isset($data['error']['metadata']['message'])) {
					$msg = $data['error']['metadata']['message'];
				} elseif (isset($data['error'])) {
					$msg = is_string($data['error']) ? $data['error'] : json_encode($data['error']);
				} else {
					$msg = 'HTTP Status ' . $code;
				}
				wp_send_json_error($msg);
			}
			wp_die();
		}

		public function format_and_save_ai_form_response($msg) {
			if (empty($msg) || (strpos($msg, 'AI_FORM_DATA') === false)) {
				return $msg;
			}

			$pattern = '/(?:<[^>]+>)*\s*(?:__|<strong>|<b>)?AI_FORM_DATA(?:__|<\/strong>|<\/b>)?[\s\S]*?(?:__|<strong>|<b>)?AI_FORM_DATA_END(?:__|<\/strong>|<\/b>)?\s*(?:<\/[^>]+>)*/i';

			if (preg_match($pattern, $msg, $matches)) {
				$block = $matches[0];
				if (preg_match('/\{[\s\S]*\}/', $block, $json_matches)) {
					$json_str = trim($json_matches[0]);
					$data = json_decode($json_str, true);
					if (!is_array($data)) {
						// Markup added around the JSON (Markdown, <br>) is removed before a second try.
						$data = json_decode(html_entity_decode(wp_strip_all_tags(str_ireplace(array('<br>', '<br/>', '<br />'), "\n", $json_str)), ENT_QUOTES), true);
					}

					if ($data && isset($data['form_title'])) {
						$post_title = sanitize_text_field($data['form_title']) . ' - ' . current_time('mysql');
						$post_id = wp_insert_post(array(
							'post_title'  => $post_title,
							'post_type'   => 'wpbot_form_entry',
							'post_status' => 'publish'
						));

						if ($post_id && isset($data['data']) && is_array($data['data'])) {
							$email_body = "<h2>" . esc_html__('New AI Chat Submission', 'chatbot') . "</h2>";
							$email_body .= "<p><strong>" . esc_html__('Chat', 'chatbot') . ":</strong> " . sanitize_text_field($data['form_title']) . "</p>";
							$email_body .= "<table border='1' cellpadding='10' cellspacing='0' style='border-collapse: collapse; width: 100%; max-width: 600px; font-family: sans-serif;'>";
							
							// Extract user's email for Reply-To (not From, to avoid SMTP rejection)
							$reply_to = '';
							
							foreach ($data['data'] as $key => $value) {
								update_post_meta($post_id, sanitize_text_field($key), sanitize_text_field($value));
								$clean_key = ucwords(str_replace(array('-', '_'), ' ', sanitize_text_field($key)));
								$email_body .= "<tr><td style='background: #f4f4f4; width: 40%;'><strong>" . esc_html($clean_key) . "</strong></td><td>" . esc_html(sanitize_text_field($value)) . "</td></tr>";
								
								// Extract email from value — handles plain, [bracketed], and combined answers
								if (preg_match('/\[?([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})\]?/', $value, $email_match)) {
									$candidate = sanitize_email(trim($email_match[1]));
									if (is_email($candidate)) {
										$reply_to = $candidate;
									}
								}
							}
							$email_body .= "</table>";

							$email_enabled = true;
							$per_action_emails = '';
							$saved_forms = get_option('wpbot_ai_forms', array());
							$ai_form_title = strtolower( trim( sanitize_text_field( $data['form_title'] ) ) );
							if (is_array($saved_forms)) {
								foreach ($saved_forms as $form) {
									if ( strtolower( trim( $form['title'] ) ) === $ai_form_title ) {
										if (isset($form['email'])) {
											$email_enabled = $form['email'] == 1;
										}
										$per_action_emails = isset($form['email_addresses']) ? trim($form['email_addresses']) : '';
										//error_log('[WPBot AI] Matched form: "' . $form['title'] . '" | email_addresses stored: "' . $per_action_emails . '"');
										break;
									}
								}
							}

							if ($email_enabled) {
								// Per-action email_addresses → fallback to qlcd_wp_chatbot_admin_email → fallback to WP admin_email
								if (!empty($per_action_emails)) {
									$to = array_map('trim', explode(',', $per_action_emails));
								} else {
									$default = get_option('qlcd_wp_chatbot_admin_email', '');
									$to = !empty($default) ? array_map('trim', explode(',', $default)) : get_option('admin_email');
								}
								$subject = sanitize_text_field($data['form_title']) . " - " . esc_html__('New AI Chat Submission', 'chatbot');
								$headers = array('Content-Type: text/html; charset=UTF-8');
								if (!empty($reply_to)) {
									$headers[] = 'Reply-To: ' . $reply_to;
								}
								wp_mail($to, $subject, $email_body, $headers);
							}
						}

						$summary_html = '<div class="ai-form-summary-card" style="background: #f4f6f9; border-left: 4px solid #0073aa; padding: 12px 14px; margin: 10px 0; border-radius: 4px; font-size: 13px; line-height: 1.5; color: #333;">';
						if (!empty($data['form_title'])) {
							$summary_html .= '<div style="font-weight: 600; color: #0073aa; margin-bottom: 8px; text-transform: capitalize; font-size: 14px;">' . esc_html($data['form_title']) . '</div>';
						}
						if (!empty($data['data']) && is_array($data['data'])) {
							$summary_html .= '<table style="width: 100%; border-collapse: collapse; margin-top: 4px;">';
							foreach ($data['data'] as $k => $v) {
								$clean_k = ucwords(str_replace(array('-', '_'), ' ', sanitize_text_field($k)));
								$summary_html .= '<tr><td style="padding: 3px 6px 3px 0; color: #555; font-weight: 600; width: 42%; vertical-align: top;">' . esc_html($clean_k) . ':</td><td style="padding: 3px 0; color: #222; vertical-align: top;">' . esc_html($v) . '</td></tr>';
							}
							$summary_html .= '</table>';
						}
						$summary_html .= '</div>';

						$msg = preg_replace($pattern, $summary_html, $msg);
					}
				}
				// A block that could not be read is never shown to the visitor as raw data.
				if (strpos($msg, 'AI_FORM_DATA') !== false) {
					$msg = trim(preg_replace($pattern, '', $msg));
				}
			}

			return $msg;
		}
	}

    /**
     * @return qcld_wpopenai_addon
     */
    if(!function_exists('qcld_wpopenai_addons')){
        function qcld_openais() {
            $qcld_wpopenai_addon = new qcld_wpopenai_addons();
            return $qcld_wpopenai_addon->instance();
        
        }
    }
  
    //fire off the plugin
    qcld_openais();

}
