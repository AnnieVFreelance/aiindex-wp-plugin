<?php
/**
 * AIIndex Schema Manager - GitHub Auto-Updater
 * 
 * Checks GitHub releases for plugin updates and enables one-click updates
 * through the WordPress admin dashboard.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Schema_Updater {
    
    private $slug;
    private $plugin_file;
    private $github_repo;
    private $github_response;
    private $plugin_data;
    private $authorize_token;
    
    public function __construct() {
        $this->slug = 'aiindex-schema-manager';
        $this->plugin_file = 'aiindex-schema-manager/aiindex-schema-manager.php';
        $this->github_repo = 'AnnieVFreelance/aiindex-wp-plugin';
        
        add_filter('pre_set_site_transient_update_plugins', array($this, 'check_update'));
        add_filter('plugins_api', array($this, 'plugin_info'), 20, 3);
        add_filter('upgrader_post_install', array($this, 'after_install'), 10, 3);
        add_action('upgrader_process_complete', array($this, 'purge_cache'), 10, 2);
    }
    
    /**
     * Get plugin data from main file header
     */
    private function get_plugin_data() {
        if (!$this->plugin_data) {
            $this->plugin_data = get_plugin_data(AIINDEX_SCHEMA_PLUGIN_DIR . 'aiindex-schema-manager.php');
        }
        return $this->plugin_data;
    }
    
    /**
     * Fetch release information from GitHub
     */
    private function get_github_release_info() {
        if (!empty($this->github_response)) {
            return $this->github_response;
        }
        
        $request_uri = "https://api.github.com/repos/{$this->github_repo}/releases/latest";
        
        $args = array(
            'headers' => array(
                'Accept' => 'application/vnd.github.v3+json',
                'User-Agent' => 'WordPress/' . get_bloginfo('version'),
            ),
        );
        
        // Add authorization if token is set
        if ($this->authorize_token) {
            $args['headers']['Authorization'] = "Bearer {$this->authorize_token}";
        }
        
        $response = wp_remote_get($request_uri, $args);
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $this->github_response = json_decode($body);
        
        return $this->github_response;
    }
    
    /**
     * Check for updates
     */
    public function check_update($transient) {
        if (empty($transient->checked)) {
            return $transient;
        }
        
        $release_info = $this->get_github_release_info();
        
        if (!$release_info) {
            return $transient;
        }
        
        $plugin_data = $this->get_plugin_data();
        
        // Compare versions (strip 'v' prefix from GitHub tag)
        $github_version = ltrim($release_info->tag_name, 'v');
        $current_version = $plugin_data['Version'];
        
        if (version_compare($github_version, $current_version, '>')) {
            // Find the zip asset
            $download_url = '';
            if (!empty($release_info->assets)) {
                foreach ($release_info->assets as $asset) {
                    if (strpos($asset->name, '.zip') !== false) {
                        $download_url = $asset->browser_download_url;
                        break;
                    }
                }
            }
            
            // Fallback to zipball
            if (empty($download_url)) {
                $download_url = $release_info->zipball_url;
            }
            
            $transient->response[$this->plugin_file] = (object) array(
                'slug' => $this->slug,
                'plugin' => $this->plugin_file,
                'new_version' => $github_version,
                'url' => $release_info->html_url,
                'package' => $download_url,
                'icons' => array(),
                'banners' => array(),
                'tested' => get_bloginfo('version'),
                'requires_php' => '7.4',
            );
        }
        
        return $transient;
    }
    
    /**
     * Provide plugin information for the WordPress plugin details popup
     */
    public function plugin_info($result, $action, $args) {
        if ($action !== 'plugin_information') {
            return $result;
        }
        
        if ($args->slug !== $this->slug) {
            return $result;
        }
        
        $release_info = $this->get_github_release_info();
        $plugin_data = $this->get_plugin_data();
        
        if (!$release_info) {
            return $result;
        }
        
        // Find download URL
        $download_url = '';
        if (!empty($release_info->assets)) {
            foreach ($release_info->assets as $asset) {
                if (strpos($asset->name, '.zip') !== false) {
                    $download_url = $asset->browser_download_url;
                    break;
                }
            }
        }
        if (empty($download_url)) {
            $download_url = $release_info->zipball_url;
        }
        
        return (object) array(
            'name' => $plugin_data['Name'],
            'slug' => $this->slug,
            'version' => ltrim($release_info->tag_name, 'v'),
            'author' => $plugin_data['Author'],
            'author_profile' => $plugin_data['AuthorURI'],
            'homepage' => $plugin_data['PluginURI'],
            'short_description' => $plugin_data['Description'],
            'sections' => array(
                'description' => $plugin_data['Description'],
                'changelog' => $this->format_changelog($release_info->body),
            ),
            'download_link' => $download_url,
            'last_updated' => $release_info->published_at,
            'requires' => '5.8',
            'tested' => get_bloginfo('version'),
            'requires_php' => '7.4',
        );
    }
    
    /**
     * Format GitHub release notes as changelog
     */
    private function format_changelog($body) {
        // Convert markdown to HTML
        $changelog = nl2br(esc_html($body));
        $changelog = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $changelog);
        $changelog = preg_replace('/\*(.*?)\*/', '<em>$1</em>', $changelog);
        $changelog = preg_replace('/^- (.*)$/m', '• $1', $changelog);
        
        return '<div class="changelog">' . $changelog . '</div>';
    }
    
    /**
     * Handle post-installation (fix folder name from GitHub)
     */
    public function after_install($response, $hook_extra, $result) {
        global $wp_filesystem;
        
        // Only handle our plugin
        if (!isset($hook_extra['plugin']) || $hook_extra['plugin'] !== $this->plugin_file) {
            return $result;
        }
        
        $install_directory = plugin_dir_path($this->plugin_file);
        $wp_filesystem->move($result['destination'], $install_directory);
        $result['destination'] = $install_directory;
        
        // Reactivate plugin
        activate_plugin($this->plugin_file);
        
        return $result;
    }
    
    /**
     * Purge the GitHub response cache after updates
     */
    public function purge_cache($upgrader, $options) {
        if ($options['action'] === 'update' && $options['type'] === 'plugin') {
            delete_transient('aiindex_github_response');
            $this->github_response = null;
        }
    }
}
