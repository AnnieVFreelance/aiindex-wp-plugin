<?php
/**
 * Decides which schemas belong on a page, prints them, and manages overlap with Rank Math.
 *
 * keep    - print AIIndex schema alongside Rank Math's (the behaviour before 1.4.0)
 * merge   - add AIIndex items to Rank Math's own block; items with the same @id are combined
 * replace - print AIIndex schema only, and switch Rank Math's schema off on that page
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Output {

    private $nodes = null;
    private $mode = 'keep';
    private $merged = false;

    public function __construct() {
        add_action('wp_head', array($this, 'output'), 1);
        add_action('wp_head', array($this, 'output_unmerged'), 99);
        add_filter('rank_math/json_ld', array($this, 'filter_rank_math'), 9999);
    }

    public static function modes() {
        return array(
            'keep'    => __('Keep both', 'aiindex-schema-manager'),
            'merge'   => __('Merge into Rank Math', 'aiindex-schema-manager'),
            'replace' => __('Replace Rank Math', 'aiindex-schema-manager'),
        );
    }

    /** Works out the current page's schemas once. */
    private function prepare() {
        if (null !== $this->nodes) {
            return;
        }
        $this->nodes = array();
        $page_specific = false;
        foreach ((array) get_option('aiindex_schemas', array()) as $schema) {
            $targets = isset($schema['target_pages']) ? (array) $schema['target_pages'] : array();
            if (empty($schema['json_content']) || !self::matches($targets, self::current_path())) {
                continue;
            }
            $this->nodes[] = array('title' => (string) $schema['title'], 'data' => $schema['json_content']);
            if (!self::is_global($targets)) {
                $page_specific = true;
            }
        }

        $post_id = is_singular() || (is_home() && !is_front_page()) ? (int) get_queried_object_id() : 0;
        $node = AIIndex_Intent::node($post_id);
        if ($node) {
            $this->nodes[] = array('title' => 'Page intent', 'data' => array('@context' => 'https://schema.org') + $node);
        }

        $map = is_front_page() && !is_paged() ? AIIndex_Intent::site_map() : null;
        if ($map) {
            $this->nodes[] = array('title' => 'Site intent map', 'data' => array('@context' => 'https://schema.org') + $map);
        }

        $mode = $post_id ? get_post_meta($post_id, AIIndex_Intent::META_RM, true) : '';
        if (!isset(self::modes()[$mode])) {
            $mode = get_option('aiindex_rank_math_mode', 'keep');
        }
        // A sitewide schema or an intent label alone must never switch Rank Math off.
        if ('replace' === $mode && !$page_specific) {
            $mode = 'merge';
        }
        $this->mode = isset(self::modes()[$mode]) ? $mode : 'keep';
    }

    public function output() {
        $this->prepare();
        if ('merge' !== $this->mode || !defined('RANK_MATH_VERSION')) {
            $this->print_nodes();
        }
    }

    /** If Rank Math printed no schema to merge into, print ours separately. */
    public function output_unmerged() {
        if ('merge' === $this->mode && defined('RANK_MATH_VERSION') && !$this->merged) {
            $this->print_nodes();
        }
    }

    private function print_nodes() {
        foreach ($this->nodes as $node) {
            // JSON_HEX_TAG stops text such as </script> from ending the block early.
            $json = wp_json_encode($node['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
            if (false === $json) {
                continue;
            }
            echo "\n<!-- AIIndex Schema: " . esc_html($node['title']) . " -->\n";
            echo '<script type="application/ld+json" class="aiindex-schema">' . $json . '</script>' . "\n";
        }
    }

    public function filter_rank_math($data) {
        if (!is_array($data) || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return $data;
        }
        $this->prepare();
        if (!$this->nodes || 'keep' === $this->mode) {
            return $data;
        }
        if ('replace' === $this->mode) {
            return array();
        }
        if (!$data) {
            return $data;
        }
        foreach ($this->nodes as $entry) {
            foreach (self::items($entry['data']) as $item) {
                unset($item['@context']);
                $match = null;
                foreach ($data as $key => $existing) {
                    if (is_array($existing) && isset($item['@id'], $existing['@id']) && $item['@id'] === $existing['@id']) {
                        $match = $key;
                        break;
                    }
                }
                if (null === $match) {
                    $data['aiindex-' . count($data)] = $item;
                    continue;
                }
                // Rank Math's more specific page type (such as AboutPage) wins over a plain WebPage.
                if (isset($item['@type']) && 'WebPage' === $item['@type'] && isset($data[$match]['@type'])) {
                    unset($item['@type']);
                }
                $data[$match] = array_replace($data[$match], $item);
            }
        }
        $this->merged = true;
        return $data;
    }

    private static function items($data) {
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            $data = $data['@graph'];
        } elseif (!isset($data[0])) {
            $data = array($data);
        }
        return array_filter($data, 'is_array');
    }

    /* ---------- Page targeting ---------- */

    public static function current_path() {
        $request = isset($GLOBALS['wp']->request) ? $GLOBALS['wp']->request : '';
        return self::path(home_url('/' . $request));
    }

    private static function path($url) {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        return '/' . trim(rawurldecode($path), '/');
    }

    public static function is_global($targets) {
        // "http://*" is how versions before 1.4.0 stored "*".
        return (bool) array_intersect(array_map('strval', (array) $targets), array('*', '/*', 'http://*', 'https://*'));
    }

    /**
     * Matches full addresses or paths, with or without a trailing slash. Supports * and :name.
     * Paths may include or leave out the folder WordPress is installed in.
     */
    public static function matches($targets, $path) {
        if (self::is_global($targets)) {
            return true;
        }
        $candidates = array($path);
        $home = self::path(home_url('/'));
        if ('/' !== $home && ($path === $home || strpos($path, $home . '/') === 0)) {
            $candidates[] = '/' . trim(substr($path, strlen($home)), '/');
        }
        foreach ((array) $targets as $target) {
            $target = trim((string) $target);
            if ('' === $target) {
                continue;
            }
            // A full address is matched on its path; the site's own folder must be included.
            $full = (bool) preg_match('#^https?://#i', $target);
            $pattern = $full ? preg_replace('#^https?://[^/?\#]+#i', '', $target) : $target;
            $pattern = preg_replace('/[?#].*$/', '', $pattern);
            $pattern = '/' . trim(rawurldecode($pattern), '/');
            $regex = preg_quote($pattern, '~');
            $regex = str_replace('\*', '.*', $regex);
            $regex = preg_replace('~/(?:\\\\)?:[A-Za-z_][A-Za-z0-9_]*~', '/[^/]+', $regex);
            foreach ($full ? array($path) : $candidates as $candidate) {
                if (preg_match('~^' . $regex . '$~iu', $candidate)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Cleans targets without damaging * or paths. */
    public static function clean_targets($targets) {
        $clean = array();
        foreach ((array) $targets as $target) {
            if (!is_scalar($target)) {
                continue;
            }
            $target = trim(preg_replace('/[\x00-\x1F\x7F<>"\']/', '', (string) $target));
            if ('' !== $target) {
                $clean[] = $target;
            }
        }
        return array_values(array_unique($clean));
    }
}
