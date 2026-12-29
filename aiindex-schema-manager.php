<?php
/**
 * Plugin Name: AIIndex Schema Manager
 * Plugin URI: https://ai.answers-hub.club/plugin-guide
 * Description: Receives and displays JSON-LD schema markup and LLMs.txt files from the AIIndex platform.
 * Version: 1.5.0
 * Author: AIIndex
 * Author URI: https://ai.answers-hub.club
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
define('AIINDEX_SCHEMA_VERSION', '1.5.0');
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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'admin_styles'));
        // Keep the menu icon at menu size on every admin screen
        add_action('admin_head', function () {
            echo '<style>#toplevel_page_aiindex-schemas .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1}</style>';
        });
        
        // Page output, validation, intent and extra admin screens
        foreach (array('validator', 'intent', 'output', 'freshness', 'admin') as $file) {
            require_once AIINDEX_SCHEMA_PLUGIN_DIR . 'includes/class-' . $file . '.php';
        }
        new AIIndex_Output();
        new AIIndex_Freshness();
        if (is_admin()) {
            new AIIndex_Admin();
        }
        
        // Auto-updater
        require_once AIINDEX_SCHEMA_PLUGIN_DIR . 'includes/class-updater.php';
        new AIIndex_Schema_Updater();
    }
    
    /**
     * Get custom menu icon (AiIndex brand icon)
     */
    private function get_menu_icon() {
        return plugins_url('assets/icon.png', __FILE__);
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
        
        // Which pages changed since the llms files were published
        register_rest_route('aiindex/v1', '/llms-status', array(
            'methods' => 'GET',
            'callback' => function () {
                return new WP_REST_Response(array('success' => true) + AIIndex_Freshness::status(), 200);
            },
            'permission_callback' => array($this, 'verify_request'),
        ));
        
        // Set page intents and check a schema without saving it
        register_rest_route('aiindex/v1', '/intents', array(
            'methods' => 'POST',
            'callback' => array($this, 'receive_intents'),
            'permission_callback' => array($this, 'verify_request'),
        ));
        register_rest_route('aiindex/v1', '/validate', array(
            'methods' => 'POST',
            'callback' => array($this, 'validate_schema'),
            'permission_callback' => array($this, 'verify_request'),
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
        $target_pages = isset($params['target_pages']) ? AIIndex_Output::clean_targets($params['target_pages']) : array('*');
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
        if (!is_array($json_content) || !$json_content) {
            return new WP_Error('invalid_json', 'Invalid JSON content', array('status' => 400));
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
            // Saved either way; these help the platform show what to correct.
            'warnings' => AIIndex_Schema_Validator::check($json_content),
        ), 200);
    }
    
    /**
     * Set the SEO Colour Wheel intent of pages, by address
     */
    public function receive_intents(WP_REST_Request $request) {
        $params = $request->get_json_params();
        if (empty($params['items']) || !is_array($params['items'])) {
            return new WP_Error('invalid_data', 'Missing items', array('status' => 400));
        }
        $result = AIIndex_Intent::import($params['items']);
        $this->log_action('intents_received', $result['saved'] . ' pages');
        return new WP_REST_Response(array('success' => true) + $result, 200);
    }
    
    /**
     * Check a schema without saving it
     */
    public function validate_schema(WP_REST_Request $request) {
        $params = $request->get_json_params();
        $content = isset($params['json_content']) ? $params['json_content'] : null;
        $content = is_string($content) ? json_decode($content, true) : $content;
        if (!is_array($content)) {
            return new WP_Error('invalid_json', 'Invalid JSON content', array('status' => 400));
        }
        $warnings = AIIndex_Schema_Validator::check($content);
        return new WP_REST_Response(array('success' => true, 'valid' => !$warnings, 'warnings' => $warnings), 200);
    }
    
    /**
     * Receive and store LLMs.txt files
     */
    public function receive_llms(WP_REST_Request $request) {
        $params = $request->get_json_params();
        
        if (!is_array($params) || !isset($params['file_type'], $params['content']) ||
            !is_string($params['file_type']) || !is_string($params['content']) ||
            trim($params['content']) === '') {
            return new WP_Error('invalid_data', 'Missing required fields (file_type and content)', array('status' => 400));
        }
        
        $file_type = $params['file_type'];
        
        // Validate file type
        if (!in_array($file_type, array('llms.txt', 'llms-full.txt'), true)) {
            return new WP_Error('invalid_file_type', 'Invalid file type. Must be llms.txt or llms-full.txt', array('status' => 400));
        }
        
        // These are plain-text files from an authenticated push, not HTML.
        // Preserve generated Markdown, metadata, Unicode and subdomain links exactly.
        $content = $params['content'];

        // Do not report a successful push or replace stored data if publication fails.
        if (!$this->save_llms_file($file_type, $content)) {
            return new WP_Error('file_write_failed',
                'Could not publish ' . $file_type . '. Check permissions on the website root directory; the previous file has been kept.',
                array('status' => 500));
        }
        
        // Store LLMs file
        $llms_files = get_option('aiindex_llms_files', array());
        $llms_files[$file_type] = array(
            'file_type' => $file_type,
            'content' => $content,
            'updated_at' => current_time('mysql'),
            'size' => strlen($content),
            'sha256' => hash('sha256', $content),
        );
        
        update_option('aiindex_llms_files', $llms_files, false);
        
        // Log the action
        $this->log_action('llms_received', $file_type, $file_type);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => $file_type . ' saved successfully',
            'file_type' => $file_type,
            'size' => strlen($content),
            'sha256' => hash('sha256', $content),
            'url' => home_url('/' . $file_type),
        ), 200);
    }
    
    /**
     * Save LLMs file to WordPress root directory
     */
    private function save_llms_file($file_type, $content) {
        // Use the public website root even when WordPress lives in a subdirectory.
        if (!function_exists('get_home_path')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $root_dir = trailingslashit(get_home_path());
        $file_path = $root_dir . $file_type;

        if (!is_dir($root_dir) || !is_writable($root_dir) || is_link($file_path)) {
            return false;
        }

        // Write alongside the destination, then atomically replace it. Never truncate
        // the live file while a crawler is reading it or when a write is incomplete.
        $temporary = @tempnam($root_dir, '.aiindex-');
        if ($temporary === false) {
            return false;
        }
        $written = @file_put_contents($temporary, $content, LOCK_EX);
        $permissions = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644;
        $published = $written === strlen($content) &&
            @chmod($temporary, $permissions) && @rename($temporary, $file_path);
        if (!$published) {
            @unlink($temporary);
        }
        return $published;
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
                'sha256' => isset($data['sha256']) ? $data['sha256'] : hash('sha256', $data['content']),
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
            'features' => array('warnings', 'validate', 'intents', 'rank_math_modes', 'llms_status', 'intent_map'),
        ), 200);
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
        update_option('aiindex_logs', $logs, false);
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
        register_setting('aiindex_settings', 'aiindex_rank_math_mode', array('sanitize_callback' => function ($value) {
            return is_string($value) && isset(AIIndex_Output::modes()[$value]) ? $value : 'keep';
        }));
        register_setting('aiindex_settings', 'aiindex_intent_mode', array('sanitize_callback' => function ($value) {
            return in_array($value, array('off', 'set', 'all'), true) ? $value : 'off';
        }));
        foreach (array('aiindex_intent_map', 'aiindex_technical_site') as $flag) {
            register_setting('aiindex_settings', $flag, array('sanitize_callback' => function ($value) {
                return $value ? '1' : '';
            }));
        }
        register_setting('aiindex_settings', 'aiindex_contact_url', array('sanitize_callback' => 'esc_url_raw'));
        register_setting('aiindex_settings', 'aiindex_framework_url', array('sanitize_callback' => 'esc_url_raw'));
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
            .aiindex-issues { background: #fff8e5; border: 1px solid #f0c33c; border-radius: 4px; padding: 8px 12px; margin: 8px 0; }
            .aiindex-issues ul { list-style: disc; margin: 6px 0 0 20px; }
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
                            <?php $issues = AIIndex_Schema_Validator::check($schema['json_content']); ?>
                            <?php if ($issues) : ?>
                                <details class="aiindex-issues" open>
                                    <summary><?php printf(esc_html(_n('%d thing to check', '%d things to check', count($issues), 'aiindex-schema-manager')), count($issues)); ?></summary>
                                    <ul><?php foreach ($issues as $issue) : ?><li><?php echo esc_html($issue); ?></li><?php endforeach; ?></ul>
                                </details>
                            <?php endif; ?>
                            <?php if (AIIndex_Admin::is_local($schema['id'])) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aiindex-edit&schema=' . rawurlencode($schema['id']))); ?>"><?php _e('Edit', 'aiindex-schema-manager'); ?></a>
                                    <input type="hidden" name="action" value="aiindex_delete_schema" />
                                    <input type="hidden" name="schema_id" value="<?php echo esc_attr($schema['id']); ?>" />
                                    <?php wp_nonce_field('aiindex_delete_schema'); ?>
                                    <button class="button-link button-link-delete" onclick="return confirm('<?php echo esc_js(__('Delete this schema?', 'aiindex-schema-manager')); ?>')"><?php _e('Delete', 'aiindex-schema-manager'); ?></button>
                                </form>
                            <?php endif; ?>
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
                <p><?php _e('Save All Settings protects your dashboard inputs. Refresh page titles checks and saves current titles without changing categories, page addresses or existing content. Afterwards, generate the files and push them here to replace the published versions.', 'aiindex-schema-manager'); ?></p>
                <p><?php _e('Crawl Entire Site and Include subdomains supply content for llms-full.txt only. The llms.txt directory continues to use your selected categories, pages and agent choices, including OAI-SearchBot when selected. Scraping and refresh progress are managed in the dashboard, not in this plugin.', 'aiindex-schema-manager'); ?></p>
                <p><?php _e('If a successful push still shows old text publicly, clear your website or CDN cache for llms.txt and llms-full.txt. This plugin does not automatically purge external caches.', 'aiindex-schema-manager'); ?></p>
                <p><strong><?php _e('Endpoint:', 'aiindex-schema-manager'); ?></strong> <code><?php echo rest_url('aiindex/v1/llms'); ?></code></p>
            </div>
            
            <?php AIIndex_Freshness::card(); ?>
            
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
                    <h3><?php _e('Rank Math', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="aiindex_rank_math_mode"><?php _e('When both add schema', 'aiindex-schema-manager'); ?></label></th>
                            <td>
                                <select id="aiindex_rank_math_mode" name="aiindex_rank_math_mode">
                                    <?php foreach (AIIndex_Output::modes() as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected(get_option('aiindex_rank_math_mode', 'keep'), $key); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php _e('Merge gives one combined block. Replace turns Rank Math schema off only on pages with their own AIIndex schema. Titles, descriptions and sitemaps are never affected. You can change this for one page under Page Intent.', 'aiindex-schema-manager'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="aiindex-card">
                    <h3><?php _e('Intent schema', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="aiindex_intent_mode"><?php _e('Publish intent', 'aiindex-schema-manager'); ?></label></th>
                            <td>
                                <select id="aiindex_intent_mode" name="aiindex_intent_mode">
                                    <?php foreach (array('off' => __('Off', 'aiindex-schema-manager'), 'set' => __('Only pages I have set', 'aiindex-schema-manager'), 'all' => __('Every page, using suggestions where unset', 'aiindex-schema-manager')) as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected(get_option('aiindex_intent_mode', 'off'), $key); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php _e('Site intent map', 'aiindex-schema-manager'); ?></th>
                            <td><label><input type="checkbox" name="aiindex_intent_map" value="1" <?php checked(get_option('aiindex_intent_map')); ?> /> <?php _e('Publish a map of pages grouped by intent, on the homepage', 'aiindex-schema-manager'); ?></label>
                            <p class="description"><?php _e('Lists up to 25 pages for each intent, with the total. Pages set to noindex in Rank Math and password-protected pages are left out.', 'aiindex-schema-manager'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php _e('Technical content', 'aiindex-schema-manager'); ?></th>
                            <td><label><input type="checkbox" name="aiindex_technical_site" value="1" <?php checked(get_option('aiindex_technical_site')); ?> /> <?php _e('This site has specification-led pages, so suggest the Application intent', 'aiindex-schema-manager'); ?></label></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="aiindex_contact_url"><?php _e('Quote or contact page', 'aiindex-schema-manager'); ?></label></th>
                            <td>
                                <input type="url" id="aiindex_contact_url" name="aiindex_contact_url" class="regular-text" value="<?php echo esc_attr(get_option('aiindex_contact_url', '')); ?>" />
                                <p class="description"><?php _e('Used as the next step on Product and Desire pages.', 'aiindex-schema-manager'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="aiindex_framework_url"><?php _e('SEO Colour Wheel page', 'aiindex-schema-manager'); ?></label></th>
                            <td>
                                <input type="url" id="aiindex_framework_url" name="aiindex_framework_url" class="regular-text" placeholder="https://content-intent-audit.answers-hub.club/about" value="<?php echo esc_attr(get_option('aiindex_framework_url', '')); ?>" />
                                <p class="description"><?php _e('Optional. A page that explains the framework, so the labels link back to it.', 'aiindex-schema-manager'); ?></p>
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
