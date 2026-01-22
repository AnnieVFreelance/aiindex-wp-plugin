<?php
/**
 * Plugin Name: AIIndex Schema Manager
 * Plugin URI: https://github.com/YOUR_USERNAME/aiindex-schema-manager
 * Description: Receives and displays JSON-LD schema markup from the AIIndex platform.
 * Version: 1.0.0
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
define('AIINDEX_SCHEMA_VERSION', '1.0.0');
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
     * Plugin initialization
     */
    public function init() {
        load_plugin_textdomain('aiindex-schema-manager', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    
    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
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
        
        if (empty($params['schema_id']) || empty($params['json_content'])) {
            return new WP_Error('invalid_data', 'Missing required fields', array('status' => 400));
        }
        
        $schema_id = sanitize_text_field($params['schema_id']);
        $json_content = $params['json_content'];
        $target_pages = isset($params['target_pages']) ? array_map('esc_url_raw', $params['target_pages']) : array('*');
        $title = isset($params['title']) ? sanitize_text_field($params['title']) : '';
        $schema_type = isset($params['schema_type']) ? sanitize_text_field($params['schema_type']) : 'Custom';
        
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
        return new WP_REST_Response(array(
            'status' => 'healthy',
            'plugin_version' => AIINDEX_SCHEMA_VERSION,
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'timestamp' => current_time('mysql'),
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
            __('AIIndex Schemas', 'aiindex-schema-manager'),
            'manage_options',
            'aiindex-schemas',
            array($this, 'admin_page'),
            'dashicons-schema',
            80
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
            .aiindex-card { background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; padding: 20px; margin-bottom: 20px; }
            .aiindex-card h3 { margin-top: 0; }
            .aiindex-schema-item { border-left: 4px solid #0073aa; padding-left: 15px; margin-bottom: 15px; }
            .aiindex-schema-meta { color: #666; font-size: 12px; }
            .aiindex-code { background: #f1f1f1; padding: 10px; border-radius: 4px; overflow-x: auto; font-family: monospace; font-size: 12px; }
            .aiindex-status { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; }
            .aiindex-status-active { background: #d4edda; color: #155724; }
            .aiindex-log-table { width: 100%; border-collapse: collapse; }
            .aiindex-log-table th, .aiindex-log-table td { padding: 8px; text-align: left; border-bottom: 1px solid #eee; }
        </style>';
    }
    
    /**
     * Admin page - View schemas
     */
    public function admin_page() {
        $schemas = get_option('aiindex_schemas', array());
        ?>
        <div class="wrap aiindex-wrap">
            <h1><?php _e('AIIndex Schema Manager', 'aiindex-schema-manager'); ?></h1>
            
            <div class="aiindex-card">
                <h3><?php _e('Connection Status', 'aiindex-schema-manager'); ?></h3>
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
                <h3><?php _e('Active Schemas', 'aiindex-schema-manager'); ?> (<?php echo count($schemas); ?>)</h3>
                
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
                    <h3><?php _e('Recent Activity Log', 'aiindex-schema-manager'); ?></h3>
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
                                    <th><?php _e('Schema', 'aiindex-schema-manager'); ?></th>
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
     * Settings page
     */
    public function settings_page() {
        ?>
        <div class="wrap aiindex-wrap">
            <h1><?php _e('AIIndex Settings', 'aiindex-schema-manager'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('aiindex_settings'); ?>
                
                <div class="aiindex-card">
                    <h3><?php _e('API Configuration', 'aiindex-schema-manager'); ?></h3>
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
                    <h3><?php _e('Debug Options', 'aiindex-schema-manager'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php _e('Enable Logging', 'aiindex-schema-manager'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="aiindex_enable_logging" 
                                           value="1" 
                                           <?php checked(get_option('aiindex_enable_logging', false)); ?> />
                                    <?php _e('Log all schema operations for debugging', 'aiindex-schema-manager'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="aiindex-card">
                    <h3><?php _e('Endpoints', 'aiindex-schema-manager'); ?></h3>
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
                            <th><?php _e('Delete Schema', 'aiindex-schema-manager'); ?></th>
                            <td><code>DELETE <?php echo rest_url('aiindex/v1/schema'); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php _e('List Schemas', 'aiindex-schema-manager'); ?></th>
                            <td><code>GET <?php echo rest_url('aiindex/v1/schemas'); ?></code></td>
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
    add_option('aiindex_logs', array());
    add_option('aiindex_enable_logging', false);
    
    // Flush rewrite rules for REST API
    flush_rewrite_rules();
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    flush_rewrite_rules();
});
