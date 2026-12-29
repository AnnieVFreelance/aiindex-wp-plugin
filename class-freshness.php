<?php
/**
 * Works out which pages changed after the llms files were last published, and says so.
 * It reads WordPress itself, so it does not depend on the XML sitemap.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Freshness {

    const CACHE = 'aiindex_llms_status';
    const LIST_LIMIT = 50;

    public function __construct() {
        foreach (array('save_post', 'deleted_post', 'trashed_post', 'untrashed_post', 'permalink_structure_changed') as $hook) {
            add_action($hook, array(__CLASS__, 'clear'));
        }
        foreach (array('aiindex_intent_mode', 'aiindex_intent_map', 'aiindex_technical_site', 'aiindex_llms_files') as $option) {
            add_action('update_option_' . $option, array(__CLASS__, 'clear'));
            add_action('add_option_' . $option, array(__CLASS__, 'clear'));
        }
        add_action('admin_notices', array($this, 'notice'));
    }

    public static function clear() {
        delete_transient(self::CACHE);
        delete_transient(AIIndex_Intent::MAP_CACHE);
    }

    /** published: when the oldest llms file was pushed. pages: what changed since. */
    public static function status() {
        $cached = get_transient(self::CACHE);
        if (is_array($cached)) {
            return $cached;
        }
        $files = (array) get_option('aiindex_llms_files', array());
        $times = array_filter(array_column($files, 'updated_at'));
        $status = array('published' => $times ? min($times) : '', 'needs_update' => false, 'count' => 0, 'pages' => array());
        if ($times) {
            $types = get_post_types(array('public' => true));
            unset($types['attachment']);
            $query = new WP_Query(array(
                'post_type' => array_values($types),
                'post_status' => array('publish', 'trash'),
                'has_password' => false,
                'posts_per_page' => self::LIST_LIMIT,
                'orderby' => 'modified',
                'order' => 'DESC',
                'date_query' => array(array('column' => 'post_modified', 'after' => $status['published'], 'inclusive' => false)),
            ));
            foreach ($query->posts as $post) {
                $change = 'trash' === $post->post_status ? 'removed' : ($post->post_date > $status['published'] ? 'new' : 'updated');
                if ('removed' === $change && $post->post_date > $status['published']) {
                    $query->found_posts--;
                    continue; // Added and removed between pushes, so the files never listed it.
                }
                $status['pages'][] = array('title' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8'), 'url' => 'removed' === $change ? '' : get_permalink($post), 'change' => $change);
            }
            $status['count'] = max(count($status['pages']), (int) $query->found_posts);
            $status['needs_update'] = $status['count'] > 0;
        }
        set_transient(self::CACHE, $status, HOUR_IN_SECONDS);
        return $status;
    }

    public static function summary($status) {
        return sprintf(
            _n('%d page has changed since your llms files were last published.', '%d pages have changed since your llms files were last published.', $status['count'], 'aiindex-schema-manager'),
            $status['count']
        );
    }

    /** A reminder on the main Dashboard only, so it doesn't follow people around. */
    public function notice() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || 'dashboard' !== $screen->id || !current_user_can('manage_options')) {
            return;
        }
        $status = self::status();
        if ($status['needs_update']) {
            printf(
                '<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
                esc_html('AIIndex: ' . self::summary($status)),
                esc_url(admin_url('admin.php?page=aiindex-llms')),
                esc_html__('See what changed', 'aiindex-schema-manager')
            );
        }
    }

    public static function card() {
        $status = self::status();
        if (!$status['published']) {
            return;
        }
        $labels = array('new' => __('New', 'aiindex-schema-manager'), 'updated' => __('Updated', 'aiindex-schema-manager'), 'removed' => __('Removed', 'aiindex-schema-manager'));
        ?>
        <div class="aiindex-card">
            <h3><?php esc_html_e('Are they up to date?', 'aiindex-schema-manager'); ?></h3>
            <?php if (!$status['needs_update']) : ?>
                <p><?php esc_html_e('Yes. No pages have changed since the files were last published.', 'aiindex-schema-manager'); ?></p>
            <?php else : ?>
                <p><strong><?php echo esc_html(self::summary($status)); ?></strong>
                <?php esc_html_e('If the changes matter, regenerate the files in your AIIndex dashboard and push them again.', 'aiindex-schema-manager'); ?></p>
                <details><summary><?php esc_html_e('See the pages', 'aiindex-schema-manager'); ?></summary>
                <table class="widefat striped"><tbody>
                <?php foreach ($status['pages'] as $page) : ?>
                    <tr><td><?php echo esc_html($labels[$page['change']]); ?></td><td><?php if ($page['url']) : ?><a href="<?php echo esc_url($page['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($page['title'] ?: $page['url']); ?></a><?php else : echo esc_html($page['title']); endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></details>
            <?php endif; ?>
        </div>
        <?php
    }
}
