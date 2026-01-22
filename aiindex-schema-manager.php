<?php
/**
 * Plugin Name: AIIndex Schema Manager
 * Plugin URI: https://github.com/YOUR_USERNAME/aiindex-schema-manager
 * Description: Receives and displays JSON-LD schema markup and LLMs.txt files from the AIIndex platform.
 * Version: 1.1.1
 * Author: AIIndex
 * Author URI: https://aiindex.com
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: aiindex-schema-manager
 * Requires at least: 5.8
 * Tested up to: 6.4
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('AIINDEX_SCHEMA_VERSION', '1.1.0');
define('AIINDEX_SCHEMA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AIINDEX_SCHEMA_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Main Plugin Class
 */
class AIIndex_Schema_Manager {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Initialize hooks
        add_action('init', array($this, 'init'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('wp_head', array($this, 'output_schemas'), 1);
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'admin_styles'));
        
        // Auto-updater
        require_once AIINDEX_SCHEMA_PLUGIN_DIR . 'includes/class-updater.php';
        new AIIndex_Schema_Updater();
    }
    
    /**
     * Get custom menu icon (AiIndex brand logo - monochrome version with sparkles and checkboxes)
     */
    private function get_menu_icon() {
        // Base64 encoded SVG icon - Official AiIndex brand logo (mono) adapted for WP toolbar
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor">
            <!-- Main sparkle -->
            <path d="M238.26,317.74c-7.93-27.76-10.5-30.41-39.43-38.93-1.66-.49-1.64-2.86.03-3.32,27.94-7.86,31.61-10.54,39.21-39.56.45-1.73,2.92-1.72,3.35.01,7.03,28.21,11.83,32.4,40.37,39.67,1.72.44,1.74,2.88.03,3.35-26.77,7.28-32.42,9.52-40.22,38.76-.45,1.69-2.85,1.72-3.33.03Z"/>
            <path d="M233.36,332.85c-13.14-29.2-40.1-46.73-71.94-52.62-2.07-.38-1.76-3.41.34-3.42.06,0,.12,0,.18,0,24.09-.09,52.64,10.19,65.47,32.16,4.22,7.22,7.27,14.83,9.21,22.78.5,2.03-2.4,3.01-3.26,1.1Z"/>
            <path d="M294.04,250.08l-2.78,7.72c-.55,1.52-2.7,1.52-3.25,0-4.35-11.93-4.99-13.32-17.43-17.1-1.61-.49-1.63-2.77-.03-3.3,12.08-3.97,13.26-4.9,17.25-17.42.51-1.59,2.76-1.61,3.29-.02,3.92,11.72,4.36,12.98,17.64,17.35,1.58.52,1.6,2.75.02,3.28-5.45,1.82-12.63,3.68-14.71,9.48Z"/>
            <path d="M226.55,245.13c-3.75,10.21-10.93,17.53-21.39,21.16-1.94.67-3.21-2.01-1.47-3.1,8-5,14.71-11.7,19.79-19.6,1.13-1.76,3.79-.42,3.07,1.55Z"/>
            <path d="M213.57,245.9c-.6,1.18-1.71,2.17-2.78,2.94-.73.52-1.73.4-2.32-.28l-25.63-29.81c-.68-.79-2.77-.94-1.8-3.01,1.28.54,1.59,1.87,2.59,2.73l29.5,25.38c.59.51.79,1.35.44,2.05Z"/>
            <path d="M182.34,334.18c-1,.87-1.3,2.98-3.26,2.1l23.91-28.74c.63-.75,1.75-.82,2.49-.18.88.77,1.54,1.53,2.1,2.34.48.7.4,1.64-.21,2.24-8.06,7.95-16.51,14.85-25.04,22.24Z"/>
            <!-- AIINDEX text -->
            <path d="M245.71,381.11c-3.4,1.55-6.78.29-10.74.66l.03-41.05c3.92-.19,7.08-.29,10.59.23l.11,40.16Z"/>
            <path d="M317.07,381.5c-3.14.69-5.68.15-9.13.43l-22.59-28.7-.38,28.33c-3.53.4-6.74.32-10.65.02v-46.81c3.23-.3,6.96-.92,9.59.04l22.14,28.18.66-28.25c3.58-.52,6.75-.4,10.28.11l.09,46.65Z"/>
            <path d="M415.79,362.37l-21.54.29c-.54,3.38-.58,6.6.05,9.89l25.15.05c.44,3.15.48,5.87.04,9.15l-36.31.05.1-47.37h35.46c.63,3.16.43,5.72.2,9.04l-24.79.23c-.43,3.36-.31,6.27-.08,9.56l21.39.06c.73,2.74.54,5.07.32,9.05Z"/>
            <path d="M469.74,381.46c-4.23.53-7.9.25-12.07.28l-10.77-15.81-10.56,15.58c-3.99.21-7.98.46-12.48-.14l16.33-23.52-14.8-22.98c4.29-1.08,7.79-.21,11.94-.48l9.83,14.5,9.29-14.32c3.97-.09,7.64-.74,11.98.3l-14.34,22.36,15.64,24.21Z"/>
            <path d="M262.45,381.52c-3.93.53-6.88.38-10.75.11l-.02-46.83c3.87-.26,6.86-.3,10.54-.04l.22,46.76Z"/>
            <path d="M352.92,381.45c-8.3.95-15.71.07-23.79.31l-.09-47.3c8.39.14,16.47-.62,24.44.42,12.25,1.6,20.93,11.39,20.94,23.31.01,11.74-8.6,21.77-21.49,23.26Z"/>
            <path d="M352.79,371.7c-4.43,1.06-8.53.47-12.85.39l-.08-27.83c4.1-.52,8.22-.65,12.47.23,6.69,1.38,10.4,7.01,10.69,12.87.32,6.41-3.19,12.65-10.23,14.34Z"/>
            <path d="M212.6,371.69l-20.37.04c-2.09,2.68-2.06,7.05-4.58,9.47-2.7,1.34-7.04.35-10.88.25l20.1-46.77c3.82-.48,7.21-.5,10.95.16l20.43,46.44c-3.94.92-7.57.37-11.41.37l-4.23-9.97Z"/>
            <path d="M208.66,361.91c-4.42.66-7.79.37-12.3.2,1.61-5.13,3.71-9.23,6.01-14.48,2.57,4.64,4.01,8.81,6.29,14.28Z" fill="black"/>
            <!-- Secondary sparkle -->
            <path d="M177.79,244.49c-12.24,4.07-13.47,4.86-17.31,17.19-.5,1.6-2.75,1.62-3.29.03-4.18-12.38-5.71-13.61-17.94-17.11-1.68-.48-1.67-2.86.01-3.33,12.49-3.48,13.77-5.06,17.81-17.42.52-1.6,2.78-1.59,3.29.01,3.98,12.43,4.94,13.27,17.41,17.35,1.58.52,1.59,2.76,0,3.29Z"/>
            <!-- Checkboxes -->
            <path d="M54.19,387.04c-6.92.03-13.73-4.68-13.75-12.07l-.19-53.92c-.02-6.74,5.7-12.52,12.19-12.55l54.84-.26c7.5-.04,14.43,4.87,14.46,12.89l.24,51.73c.03,7.35-4.63,13.89-12.1,13.92"/>
            <path d="M52.5,349.93l8.42-8.32,12.34,13.24,29.77-33.35c3.52,1.61,5.59,4.95,8.82,7.5l-37.95,43.09-21.39-22.16Z" fill="black"/>
            <path d="M54.19,293.99c-6.92.03-13.73-4.68-13.75-12.07l-.19-53.92c-.02-6.74,5.7-12.52,12.19-12.55l54.84-.26c7.5-.04,14.43,4.87,14.46,12.89l.24,51.73c.03,7.35-4.63,13.89-12.1,13.92"/>
            <path d="M52.5,256.88l8.42-8.32,12.34,13.24,29.77-33.35c3.52,1.61,5.59,4.95,8.82,7.5l-37.95,43.09-21.39-22.16Z" fill="black"/>
            <path d="M54.19,200.94c-6.92.03-13.73-4.68-13.75-12.07l-.19-53.92c-.02-6.74,5.7-12.52,12.19-12.55l54.84-.26c7.5-.04,14.43,4.87,14.46,12.89l.24,51.73c.03,7.35-4.63,13.89-12.1,13.92"/>
            <path d="M52.5,163.83l8.42-8.32,12.34,13.24,29.77-33.35c3.52,1.61,5.59,4.95,8.82,7.5l-37.95,43.09-21.39-22.16Z" fill="black"/>
        </svg>';
        
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
    
    /**
     * Plugin initialization
     */
    public function init() {
        load_plugin_textdomain('aiindex-schema-manager', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    
    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        // Schema endpoints
        register_rest_route('aiindex/v1', '/schema', array(
            'methods' => 'POST',
            'callback' => array($this, 'receive_schema'),
            'permission_callback' => array($this, 'verify_request'),
        ));
        
        register_rest_route('aiindex/v1', '/schema', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'delete_schema'),
            'permission_callback' => array($this, 'verify_request'),
        ));
        
        register_rest_route('aiindex/v1', '/schemas', array(
            'methods' => 'GET',
            'callback' => array($this, 'list_schemas'),
            'permission_callback' => array($this, 'verify_request'),
        ));
        
        // LLMs.txt endpoints
        register_rest_route('aiindex/v1', '/llms', array(
            'methods' => 'POST',
            'callback' => array($this, 'receive_llms'),
            'permission_callback' => array($this, 'verify_request'),
        ));
        
        register_rest_route('aiindex/v1', '/llms', array(
            'methods' => 'GET',
            'callback' => array($this, 'list_llms'),
            'permission_callback' => '__return_true',
        ));
        
        // Health check
        register_rest_route('aiindex/v1', '/health', array(
            'methods' => 'GET',
            'callback' => array($this, 'health_check'),
            'permission_callback' => '__return_true',
        ));
    }
    
    /**
     * Verify incoming request using HMAC signature
     */
    public function verify_request(WP_REST_Request $request) {
        $api_secret = get_option('aiindex_api_secret', '');
        
        if (empty($api_secret)) {
            return new WP_Error('no_api_secret', 'API secret not configured', array('status' => 500));
        }
        
        $signature = $request->get_header('X-AIIndex-Signature');
        $timestamp = $request->get_header('X-AIIndex-Timestamp');
        
        if (empty($signature) || empty($timestamp)) {
            return new WP_Error('missing_auth', 'Missing authentication headers', array('status' => 401));
        }
        
        // Check timestamp (allow 5 minute window)
        $current_time = time();
        if (abs($current_time - intval($timestamp)) > 300) {
            return new WP_Error('expired_request', 'Request has expired', array('status' => 401));
        }
        
        // Verify HMAC signature
        $body = $request->get_body();
        $expected_signature = hash_hmac('sha256', $timestamp . $body, $api_secret);
        
        if (!hash_equals($expected_signature, $signature)) {
            return new WP_Error('invalid_signature', 'Invalid signature', array('status' => 401));
        }
        
        return true;
    }
    
    /**
     * Receive and store schema
     */
    public function receive_schema(WP_REST_Request $request) {
        $params = $request->get_json_params();
        
        // Support both 'schema_id' and 'id' for backwards compatibility
        $schema_id = isset($params['schema_id']) ? $params['schema_id'] : (isset($params['id']) ? $params['id'] : null);
        
        if (empty($schema_id) || empty($params['json_content'])) {
            return new WP_Error('invalid_data', 'Missing required fields', array('status' => 400));
        }
        
        $schema_id = sanitize_text_field($schema_id);
        $json_content = $params['json_content'];
        $target_pages = isset($params['target_pages']) ? array_map('esc_url_raw', $params['target_pages']) : array('*');
        $title = isset($params['title']) ? sanitize_text_field($params['title']) : '';
        $schema_type = isset($params['schema_type']) ? sanitize_text_field($params['schema_type']) : (isset($params['type']) ? sanitize_text_field($params['type']) : 'Custom');
        
        // Validate JSON
        if (!is_array($json_content) && !is_object($json_content)) {
            $decoded = json_decode($json_content, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new WP_Error('invalid_json', 'Invalid JSON content', array('status' => 400));
            }
            $json_content = $decoded;
        }
        
        // Store schema
        $schemas = get_option('aiindex_schemas', array());
        $schemas[$schema_id] = array(
            'id' => $schema_id,
            'title' => $title,
            'schema_type' => $schema_type,
            'json_content' => $json_content,
            'target_pages' => $target_pages,
            'updated_at' => current_time('mysql'),
        );
        
        update_option('aiindex_schemas', $schemas);
        
        // Log the action
        $this->log_action('schema_received', $schema_id, $title);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Schema saved successfully',
            'schema_id' => $schema_id,
        ), 200);
    }
    
    /**
     * Receive and store LLMs.txt files
     */
    public function receive_llms(WP_REST_Request $request) {
        $params = $request->get_json_params();
        
        if (empty($params['file_type']) || empty($params['content'])) {
            return new WP_Error('invalid_data', 'Missing required fields (file_type and content)', array('status' => 400));
        }
        
        $file_type = sanitize_text_field($params['file_type']);
        
        // Validate file type
        if (!in_array($file_type, array('llms.txt', 'llms-full.txt'))) {
            return new WP_Error('invalid_file_type', 'Invalid file type. Must be llms.txt or llms-full.txt', array('status' => 400));
        }
        
        // Sanitize content (allow markdown formatting)
        $content = wp_kses_post($params['content']);
        
        // Store LLMs file
        $llms_files = get_option('aiindex_llms_files', array());
        $llms_files[$file_type] = array(
            'file_type' => $file_type,
            'content' => $content,
            'updated_at' => current_time('mysql'),
            'size' => strlen($content),
        );
        
        update_option('aiindex_llms_files', $llms_files);
        
        // Also save to actual file in root directory for public access
        $this->save_llms_file($file_type, $content);
        
        // Log the action
        $this->log_action('llms_received', $file_type, $file_type);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => $file_type . ' saved successfully',
            'file_type' => $file_type,
            'size' => strlen($content),
            'url' => home_url('/' . $file_type),
        ), 200);
    }
    
    /**
     * Save LLMs file to WordPress root directory
     */
    private function save_llms_file($file_type, $content) {
        // Get WordPress root directory
        $root_dir = ABSPATH;
        $file_path = $root_dir . $file_type;
        
        // Try to write file
        $result = @file_put_contents($file_path, $content);
        
        if ($result === false) {
            // Log error but don't fail the request
            error_log('AIIndex: Failed to write ' . $file_type . ' to ' . $file_path);
            return false;
        }
        
        return true;
    }
    
    /**
     * List LLMs files
     */
    public function list_llms(WP_REST_Request $request) {
        $llms_files = get_option('aiindex_llms_files', array());
        
        $files = array();
        foreach ($llms_files as $file_type => $data) {
            $files[] = array(
                'file_type' => $file_type,
                'updated_at' => $data['updated_at'],
                'size' => $data['size'],
                'url' => home_url('/' . $file_type),
            );
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'files' => $files,
            'count' => count($files),
        ), 200);
    }
    
    /**
     * Delete a schema
     */
    public function delete_schema(WP_REST_Request $request) {
        $params = $request->get_json_params();
        
        if (empty($params['schema_id'])) {
            return new WP_Error('invalid_data', 'Missing schema_id', array('status' => 400));
        }
        
        $schema_id = sanitize_text_field($params['schema_id']);
        $schemas = get_option('aiindex_schemas', array());
        
        if (!isset($schemas[$schema_id])) {
            return new WP_Error('not_found', 'Schema not found', array('status' => 404));
        }
        
        unset($schemas[$schema_id]);
        update_option('aiindex_schemas', $schemas);
        
        $this->log_action('schema_deleted', $schema_id);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Schema deleted successfully',
        ), 200);
    }
    
    /**
     * List all schemas
     */
    public function list_schemas(WP_REST_Request $request) {
        $schemas = get_option('aiindex_schemas', array());
        
        return new WP_REST_Response(array(
            'success' => true,
            'schemas' => array_values($schemas),
            'count' => count($schemas),
        ), 200);
    }
    
    /**
     * Health check endpoint
     */
    public function health_check(WP_REST_Request $request) {
        $llms_files = get_option('aiindex_llms_files', array());
        
        return new WP_REST_Response(array(
            'status' => 'healthy',
            'plugin_version' => AIINDEX_SCHEMA_VERSION,
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'timestamp' => current_time('mysql'),
            'llms_files' => array_keys($llms_files),
        ), 200);
    }
    
    /**
     * Output schemas in wp_head
     */
    public function output_schemas() {
        $schemas = get_option('aiindex_schemas', array());
        
        if (empty($schemas)) {
            return;
        }
        
        $current_url = $this->get_current_url();
        
        foreach ($schemas as $schema) {
            if ($this->should_display_schema($schema, $current_url)) {
                $json = json_encode($schema['json_content'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                echo "\n<!-- AIIndex Schema: " . esc_html($schema['title']) . " -->\n";
                echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
            }
        }
    }
    
    /**
     * Check if schema should display on current page
     */
    private function should_display_schema($schema, $current_url) {
        $target_pages = $schema['target_pages'];
        
        // Wildcard means all pages
        if (in_array('*', $target_pages)) {
            return true;
        }
        
        // Check exact match or pattern match
        foreach ($target_pages as $pattern) {
            // Exact match
            if ($pattern === $current_url) {
                return true;
            }
            
            // Wildcard pattern matching
            $regex_pattern = str_replace(array('\*', '\?'), array('.*', '.'), preg_quote($pattern, '/'));
            if (preg_match('/^' . $regex_pattern . '$/i', $current_url)) {
                return true;
            }
            
            // Path-only matching
            $current_path = parse_url($current_url, PHP_URL_PATH);
            $pattern_path = parse_url($pattern, PHP_URL_PATH);
            if ($current_path === $pattern_path) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get current page URL
     */
    private function get_current_url() {
        global $wp;
        return home_url(add_query_arg(array(), $wp->request));
    }
    
    /**
     * Log actions for debugging
     */
    private function log_action($action, $schema_id, $title = '') {
        if (!get_option('aiindex_enable_logging', false)) {
            return;
        }
        
        $logs = get_option('aiindex_logs', array());
        $logs[] = array(
            'action' => $action,
            'schema_id' => $schema_id,
            'title' => $title,
            'timestamp' => current_time('mysql'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        );
        
        // Keep only last 100 logs
        $logs = array_slice($logs, -100);
        update_option('aiindex_logs', $logs);
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('AIIndex Schemas', 'aiindex-schema-manager'),
            __('AIIndex', 'aiindex-schema-manager'),
            'manage_options',
            'aiindex-schemas',
            array($this, 'admin_page'),
            $this->get_menu_icon(),
            80
        );
        
        add_submenu_page(
            'aiindex-schemas',
            __('Schemas', 'aiindex-schema-manager'),
            __('Schemas', 'aiindex-schema-manager'),
            'manage_options',
            'aiindex-schemas',
            array($this, 'admin_page')
        );
        
        add_submenu_page(
            'aiindex-schemas',
            __('LLMs.txt', 'aiindex-schema-manager'),
            __('LLMs.txt', 'aiindex-schema-manager'),
            'manage_options',
            'aiindex-llms',
            array($this, 'llms_page')
        );
        
        add_submenu_page(
            'aiindex-schemas',
            __('Settings', 'aiindex-schema-manager'),
            __('Settings', 'aiindex-schema-manager'),
            'manage_options',
            'aiindex-settings',
            array($this, 'settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('aiindex_settings', 'aiindex_api_secret');
        register_setting('aiindex_settings', 'aiindex_enable_logging');
    }
    
    /**
     * Admin styles
     */
    public function admin_styles($hook) {
        if (strpos($hook, 'aiindex') === false) {
            return;
        }
        
        echo '<style>
            .aiindex-wrap { max-width: 1200px; }
            .aiindex-card { background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; padding: 20px; margin-bottom: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04); }
            .aiindex-card h3 { margin-top: 0; display: flex; align-items: center; gap: 8px; }
            .aiindex-schema-item { border-left: 4px solid #0073aa; padding-left: 15px; margin-bottom: 15px; }
            .aiindex-schema-meta { color: #666; font-size: 12px; }
            .aiindex-code { background: #f1f1f1; padding: 10px; border-radius: 4px; overflow-x: auto; font-family: monospace; font-size: 12px; max-height: 400px; overflow-y: auto; }
            .aiindex-status { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; }
            .aiindex-status-active { background: #d4edda; color: #155724; }
            .aiindex-status-llms { background: #cce5ff; color: #004085; }
            .aiindex-log-table { width: 100%; border-collapse: collapse; }
            .aiindex-log-table th, .aiindex-log-table td { padding: 8px; text-align: left; border-bottom: 1px solid #eee; }
            .aiindex-file-card { border-left: 4px solid #28a745; padding-left: 15px; margin-bottom: 15px; }
            .aiindex-file-meta { color: #666; font-size: 12px; margin-bottom: 10px; }
            .aiindex-copy-btn { margin-left: 10px; }
            .aiindex-header-icon { font-size: 24px; }
        </style>';
    }
    
    /**
     * Admin page - View schemas
     */
    public function admin_page() {
        $schemas = get_option('aiindex_schemas', array());
        ?>
        <div class="wrap aiindex-wrap">
            <h1><span class="aiindex-header-icon">✨</span> <?php _e('AIIndex Schema Manager', 'aiindex-schema-manager'); ?></h1>
            
            <div class="aiindex-card">
                <h3>🔗 <?php _e('Connection Status', 'aiindex-schema-manager'); ?></h3>
                <?php
                $api_secret = get_option('aiindex_api_secret', '');
                if (empty($api_secret)) {
                    echo '<p style="color: #dc3545;">⚠️ ' . __('API Secret not configured. Go to Settings to configure.', 'aiindex-schema-manager') . '</p>';
                } else {
                    echo '<p style="color: #28a745;">✓ ' . __('Connected and ready to receive schemas.', 'aiindex-schema-manager') . '</p>';
                }
                ?>
                <p><strong><?php _e('Endpoint:', 'aiindex-schema-manager'); ?></strong> <code><?php echo rest_url('aiindex/v1/schema'); ?></code></p>
            </div>
            
            <div class="aiindex-card">
                <h3>📋 <?php _e('Active Schemas', 'aiindex-schema-manager'); ?> (<?php echo count($schemas); ?>)</h3>
                
                <?php if (empty($schemas)) : ?>
                    <p><?php _e('No schemas received yet. Push schemas from the AIIndex platform.', 'aiindex-schema-manager'); ?></p>
                <?php else : ?>
                    <?php foreach ($schemas as $schema) : ?>
                        <div class="aiindex-schema-item">
                            <h4>
                                <?php echo esc_html($schema['title'] ?: $schema['id']); ?>
                                <span class="aiindex-status aiindex-status-active"><?php echo esc_html($schema['schema_type']); ?></span>
                            </h4>
                            <p class="aiindex-schema-meta">
                                <?php _e('ID:', 'aiindex-schema-manager'); ?> <?php echo esc_html($schema['id']); ?> |
                                <?php _e('Updated:', 'aiindex-schema-manager'); ?> <?php echo esc_html($schema['updated_at']); ?> |
                                <?php _e('Target:', 'aiindex-schema-manager'); ?> <?php echo esc_html(implode(', ', $schema['target_pages'])); ?>
                            </p>
                            <details>
                                <summary><?php _e('View JSON-LD', 'aiindex-schema-manager'); ?></summary>
                                <pre class="aiindex-code"><?php echo esc_html(json_encode($schema['json_content'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                            </details>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <?php if (get_option('aiindex_enable_logging', false)) : ?>
                <div class="aiindex-card">
                    <h3>📝 <?php _e('Recent Activity Log', 'aiindex-schema-manager'); ?></h3>
                    <?php
                    $logs = get_option('aiindex_logs', array());
                    $logs = array_reverse($logs);
                    $logs = array_slice($logs, 0, 20);
                    ?>
                    <?php if (empty($logs)) : ?>
                        <p><?php _e('No activity logged yet.', 'aiindex-schema-manager'); ?></p>
                    <?php else : ?>
                        <table class="aiindex-log-table">
                            <thead>
                                <tr>
                                    <th><?php _e('Time', 'aiindex-schema-manager'); ?></th>
                                    <th><?php _e('Action', 'aiindex-schema-manager'); ?></th>
                                    <th><?php _e('Item', 'aiindex-schema-manager'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log) : ?>
                                    <tr>
                                        <td><?php echo esc_html($log['timestamp']); ?></td>
                                        <td><?php echo esc_html($log['action']); ?></td>
                                        <td><?php echo esc_html($log['title'] ?: $log['schema_id']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * LLMs.txt page
     */
    public function llms_page() {
        $llms_files = get_option('aiindex_llms_files', array());
        ?>
        <div class="wrap aiindex-wrap">
            <h1><span class="aiindex-header-icon">📄</span> <?php _e('LLMs.txt Files', 'aiindex-schema-manager'); ?></h1>
            
            <div class="aiindex-card">
                <h3>🤖 <?php _e('About LLMs.txt', 'aiindex-schema-manager'); ?></h3>
                <p><?php _e('LLMs.txt files help AI agents and crawlers understand your site content. These files are pushed from the AIIndex platform and served at your site root.', 'aiindex-schema-manager'); ?></p>
                <p><strong><?php _e('Endpoint:', 'aiindex-schema-manager'); ?></strong> <code><?php echo rest_url('aiindex/v1/llms'); ?></code></p>
            </div>
            
            <div class="aiindex-card">
                <h3>📁 <?php _e('Active Files', 'aiindex-schema-manager'); ?> (<?php echo count($llms_files); ?>)</h3>
                
                <?php if (empty($llms_files)) : ?>
                    <p><?php _e('No LLMs.txt files received yet. Generate and push files from the AIIndex platform.', 'aiindex-schema-manager'); ?></p>
                <?php else : ?>
                    <?php foreach ($llms_files as $file_type => $data) : ?>
                        <div class="aiindex-file-card">
                            <h4>
                                <?php echo esc_html($file_type); ?>
                                <span class="aiindex-status aiindex-status-llms"><?php echo esc_html(size_format($data['size'])); ?></span>
                            </h4>
                            <p class="aiindex-file-meta">
                                <?php _e('Updated:', 'aiindex-schema-manager'); ?> <?php echo esc_html($data['updated_at']); ?> |
                                <?php _e('URL:', 'aiindex-schema-manager'); ?> <a href="<?php echo esc_url(home_url('/' . $file_type)); ?>" target="_blank"><?php echo esc_html(home_url('/' . $file_type)); ?></a>
                            </p>
                            <details>
                                <summary><?php _e('View Content', 'aiindex-schema-manager'); ?></summary>
                                <pre class="aiindex-code"><?php echo esc_html($data['content']); ?></pre>
                            </details>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Settings page
     */
    public function settings_page() {
        ?>
        <div class="wrap aiindex-wrap">
            <h1><span class="aiindex-header-icon">⚙️</span> <?php _e('AIIndex Settings', 'aiindex-schema-manager'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('aiindex_settings'); ?>
                
                <div class="aiindex-card">
                    <h3>🔑 <?php _e('API Configuration', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="aiindex_api_secret"><?php _e('API Secret', 'aiindex-schema-manager'); ?></label>
                            </th>
                            <td>
                                <input type="password" 
                                       id="aiindex_api_secret" 
                                       name="aiindex_api_secret" 
                                       value="<?php echo esc_attr(get_option('aiindex_api_secret', '')); ?>" 
                                       class="regular-text"
                                       autocomplete="off" />
                                <p class="description">
                                    <?php _e('Enter the API secret from your AIIndex dashboard. This must match the secret shown when you added this site.', 'aiindex-schema-manager'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="aiindex-card">
                    <h3>🐛 <?php _e('Debug Options', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php _e('Enable Logging', 'aiindex-schema-manager'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="aiindex_enable_logging" 
                                           value="1" 
                                           <?php checked(get_option('aiindex_enable_logging', false)); ?> />
                                    <?php _e('Log all schema and LLMs operations for debugging', 'aiindex-schema-manager'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="aiindex-card">
                    <h3>🌐 <?php _e('Endpoints', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><?php _e('Health Check', 'aiindex-schema-manager'); ?></th>
                            <td><code><?php echo rest_url('aiindex/v1/health'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('Receive Schema', 'aiindex-schema-manager'); ?></th>
                            <td><code>POST <?php echo rest_url('aiindex/v1/schema'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('Receive LLMs.txt', 'aiindex-schema-manager'); ?></th>
                            <td><code>POST <?php echo rest_url('aiindex/v1/llms'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('Delete Schema', 'aiindex-schema-manager'); ?></th>
                            <td><code>DELETE <?php echo rest_url('aiindex/v1/schema'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('List Schemas', 'aiindex-schema-manager'); ?></th>
                            <td><code>GET <?php echo rest_url('aiindex/v1/schemas'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('List LLMs Files', 'aiindex-schema-manager'); ?></th>
                            <td><code>GET <?php echo rest_url('aiindex/v1/llms'); ?></code></td>
                        </tr>
                    </table>
                </div>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

// Initialize plugin
add_action('plugins_loaded', array('AIIndex_Schema_Manager', 'get_instance'));

// Activation hook
register_activation_hook(__FILE__, function() {
    // Set default options
    add_option('aiindex_schemas', array());
    add_option('aiindex_llms_files', array());
    add_option('aiindex_logs', array());
    add_option('aiindex_enable_logging', false);
    
    // Flush rewrite rules for REST API
    flush_rewrite_rules();
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    flush_rewrite_rules();
});
