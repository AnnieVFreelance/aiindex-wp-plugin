<?php
/**
 * Admin screens added in 1.4.0: add or edit a schema, and page intent.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Admin {

    const PER_PAGE = 50;

    public function __construct() {
        add_action('admin_menu', array($this, 'menu'), 11);
        add_action('admin_post_aiindex_save_schema', array($this, 'save_schema'));
        add_action('admin_post_aiindex_delete_schema', array($this, 'remove_schema'));
        add_action('admin_post_aiindex_save_intents', array($this, 'save_intents'));
        add_action('admin_post_aiindex_import_intents', array($this, 'import_intents'));
        add_action('admin_post_aiindex_export_intents', array($this, 'export_intents'));
    }

    public function menu() {
        add_submenu_page('aiindex-schemas', __('Add Schema', 'aiindex-schema-manager'), __('Add Schema', 'aiindex-schema-manager'), 'manage_options', 'aiindex-edit', array($this, 'edit_page'), 1);
        add_submenu_page('aiindex-schemas', __('Page Intent', 'aiindex-schema-manager'), __('Page Intent', 'aiindex-schema-manager'), 'manage_options', 'aiindex-intent', array($this, 'intent_page'), 2);
    }

    private function guard($action) {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'aiindex-schema-manager'), 403);
        }
        check_admin_referer($action);
    }

    private function draft_key() {
        return 'aiindex_draft_' . get_current_user_id();
    }

    /* ---------- Add or edit a schema ---------- */

    public static function is_local($id) {
        return strpos((string) $id, 'local-') === 0;
    }

    public function edit_page() {
        $id = isset($_GET['schema']) ? sanitize_text_field(wp_unslash($_GET['schema'])) : '';
        $schemas = (array) get_option('aiindex_schemas', array());
        $schema = self::is_local($id) && isset($schemas[$id]) ? $schemas[$id] : null;
        $form = array('id' => $schema ? $id : '', 'title' => '', 'targets' => '', 'json' => '', 'error' => '');
        if ($schema) {
            $form['title'] = $schema['title'];
            $form['targets'] = implode("\n", $schema['target_pages']);
            $form['json'] = wp_json_encode($schema['json_content'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $draft = get_transient($this->draft_key());
        if (isset($_GET['error']) && is_array($draft)) {
            $form = $draft;
        }
        delete_transient($this->draft_key());
        $templates = (string) file_get_contents(__DIR__ . '/schema-templates.json');
        $templates = json_decode($templates, true);
        ?>
        <div class="wrap aiindex-wrap">
            <h1><?php echo $form['id'] ? esc_html__('Edit Schema', 'aiindex-schema-manager') : esc_html__('Add Schema', 'aiindex-schema-manager'); ?></h1>
            <?php if ($form['error']) : ?>
                <div class="notice notice-error"><p><?php echo esc_html($form['error']); ?></p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aiindex-card">
                <input type="hidden" name="action" value="aiindex_save_schema" />
                <input type="hidden" name="schema_id" value="<?php echo esc_attr($form['id']); ?>" />
                <?php wp_nonce_field('aiindex_save_schema'); ?>
                <p>
                    <label for="aiindex-template"><strong><?php esc_html_e('Start from a template', 'aiindex-schema-manager'); ?></strong></label><br />
                    <select id="aiindex-template">
                        <option value=""><?php esc_html_e('Choose a type', 'aiindex-schema-manager'); ?></option>
                        <?php foreach (array_keys((array) $templates) as $name) : ?>
                            <option><?php echo esc_html($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="aiindex-title"><strong><?php esc_html_e('Name', 'aiindex-schema-manager'); ?></strong></label><br />
                    <input type="text" id="aiindex-title" name="title" class="regular-text" required value="<?php echo esc_attr($form['title']); ?>" />
                </p>
                <p>
                    <label for="aiindex-targets"><strong><?php esc_html_e('Pages, one per line', 'aiindex-schema-manager'); ?></strong></label><br />
                    <textarea id="aiindex-targets" name="targets" rows="3" class="large-text code" required placeholder="/about/"><?php echo esc_textarea($form['targets']); ?></textarea>
                    <span class="description"><?php esc_html_e('Use / for the homepage, /blog/* for everything under blog, or * for every page.', 'aiindex-schema-manager'); ?></span>
                </p>
                <p>
                    <label for="aiindex-json"><strong><?php esc_html_e('JSON-LD', 'aiindex-schema-manager'); ?></strong></label><br />
                    <textarea id="aiindex-json" name="json" rows="22" class="large-text code" required spellcheck="false"><?php echo esc_textarea($form['json']); ?></textarea>
                </p>
                <?php submit_button(__('Check and Save', 'aiindex-schema-manager')); ?>
            </form>
        </div>
        <script>
        (function () {
            var templates = <?php echo wp_json_encode($templates, JSON_HEX_TAG | JSON_HEX_AMP); ?>,
                select = document.getElementById('aiindex-template'), json = document.getElementById('aiindex-json');
            select.addEventListener('change', function () {
                if (!templates[select.value]) { return; }
                if (json.value.trim() && !window.confirm(<?php echo wp_json_encode(__('Replace the JSON below with this template?', 'aiindex-schema-manager')); ?>)) { return; }
                json.value = JSON.stringify(templates[select.value], null, 2);
            });
        })();
        </script>
        <?php
    }

    public function save_schema() {
        $this->guard('aiindex_save_schema');
        $id = isset($_POST['schema_id']) ? sanitize_text_field(wp_unslash($_POST['schema_id'])) : '';
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $raw = isset($_POST['json']) ? trim((string) wp_unslash($_POST['json'])) : '';
        $lines = isset($_POST['targets']) ? (string) wp_unslash($_POST['targets']) : '';
        $targets = AIIndex_Output::clean_targets(preg_split('/\R/', $lines));

        // Accept JSON pasted with its <script> tag.
        $raw = trim(preg_replace('#^\s*<script[^>]*>|</script>\s*$#i', '', $raw));
        $data = json_decode($raw, true);
        $error = '';
        if (!is_array($data)) {
            $error = sprintf(__('This is not valid JSON (%s), so it was not saved.', 'aiindex-schema-manager'), json_last_error_msg());
        } elseif (!$targets) {
            $error = __('Add at least one page.', 'aiindex-schema-manager');
        }
        if ($error) {
            set_transient($this->draft_key(), array('id' => $id, 'title' => $title, 'targets' => $lines, 'json' => $raw, 'error' => $error), 600);
            wp_safe_redirect(admin_url('admin.php?page=aiindex-edit&error=1'));
            exit;
        }

        $schemas = (array) get_option('aiindex_schemas', array());
        if (!self::is_local($id) || !isset($schemas[$id])) {
            $id = 'local-' . strtolower(wp_generate_password(10, false));
        }
        $type = isset($data['@type']) ? implode(', ', (array) $data['@type']) : __('Graph', 'aiindex-schema-manager');
        $schemas[$id] = array(
            'id' => $id,
            'title' => $title ?: $type,
            'schema_type' => sanitize_text_field($type),
            'json_content' => $data,
            'target_pages' => $targets,
            'updated_at' => current_time('mysql'),
        );
        update_option('aiindex_schemas', $schemas);
        wp_safe_redirect(admin_url('admin.php?page=aiindex-schemas&saved=1'));
        exit;
    }

    public function remove_schema() {
        $this->guard('aiindex_delete_schema');
        $id = isset($_POST['schema_id']) ? sanitize_text_field(wp_unslash($_POST['schema_id'])) : '';
        $schemas = (array) get_option('aiindex_schemas', array());
        if (self::is_local($id) && isset($schemas[$id])) {
            unset($schemas[$id]);
            update_option('aiindex_schemas', $schemas);
        }
        wp_safe_redirect(admin_url('admin.php?page=aiindex-schemas'));
        exit;
    }

    /* ---------- Page intent ---------- */

    private static function post_types() {
        $types = get_post_types(array('public' => true));
        unset($types['attachment']);
        return array_values($types);
    }

    public function intent_page() {
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $query = new WP_Query(array('post_type' => self::post_types(), 'post_status' => 'publish', 'posts_per_page' => self::PER_PAGE, 'paged' => $paged, 'orderby' => array('type' => 'ASC', 'title' => 'ASC')));
        $terms = AIIndex_Intent::terms();
        $mode = get_option('aiindex_intent_mode', 'off');
        ?>
        <div class="wrap aiindex-wrap">
            <h1><?php esc_html_e('Page Intent', 'aiindex-schema-manager'); ?></h1>
            <?php if (isset($_GET['saved'])) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Page settings saved.', 'aiindex-schema-manager'); ?></p></div>
            <?php endif; ?>
            <?php if ('off' === $mode) : ?>
                <div class="notice notice-warning"><p><?php esc_html_e('Intent schema is off, so nothing is published yet. Turn it on in Settings.', 'aiindex-schema-manager'); ?></p></div>
            <?php endif; ?>
            <?php $report = get_transient('aiindex_import_' . get_current_user_id()); ?>
            <?php if (is_array($report)) : delete_transient('aiindex_import_' . get_current_user_id()); ?>
                <div class="notice notice-<?php echo $report['error'] ? 'error' : 'success'; ?>"><p><?php echo esc_html($report['error'] ?: sprintf(__('%1$d pages updated. %2$d rows skipped.', 'aiindex-schema-manager'), $report['saved'], count($report['skipped']))); ?></p>
                <?php if ($report['skipped']) : ?><details><summary><?php esc_html_e('Skipped rows (no matching published page, or an unknown category)', 'aiindex-schema-manager'); ?></summary><ul><?php foreach (array_slice($report['skipped'], 0, 100) as $url) : ?><li><code><?php echo esc_html($url); ?></code></li><?php endforeach; ?></ul></details><?php endif; ?></div>
            <?php endif; ?>
            <p><?php esc_html_e('Set the SEO Colour Wheel intent for each page. Suggestions come from the page address and follow the Site Intent Mapper, so check them.', 'aiindex-schema-manager'); ?></p>
            <div class="aiindex-card">
                <h3><?php esc_html_e('Use your intent map', 'aiindex-schema-manager'); ?></h3>
                <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="aiindex_import_intents" />
                    <?php wp_nonce_field('aiindex_import_intents'); ?>
                    <label for="aiindex-csv"><?php esc_html_e('Import the CSV from the Site Intent Mapper. It needs URL and Category columns.', 'aiindex-schema-manager'); ?></label><br />
                    <input type="file" id="aiindex-csv" name="csv" accept=".csv,text/csv" required />
                    <?php submit_button(__('Import', 'aiindex-schema-manager'), 'secondary', 'import', false); ?>
                    <a class="button-link" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiindex_export_intents'), 'aiindex_export_intents')); ?>"><?php esc_html_e('Download this site’s intents as CSV', 'aiindex-schema-manager'); ?></a>
                </form>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="aiindex_save_intents" />
                <input type="hidden" name="paged" value="<?php echo (int) $paged; ?>" />
                <?php wp_nonce_field('aiindex_save_intents'); ?>
                <table class="widefat striped">
                    <thead><tr>
                        <th><?php esc_html_e('Page', 'aiindex-schema-manager'); ?></th>
                        <th><?php esc_html_e('Intent', 'aiindex-schema-manager'); ?></th>
                        <th><?php esc_html_e('Rank Math schema', 'aiindex-schema-manager'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($query->posts as $post) :
                        $saved = get_post_meta($post->ID, AIIndex_Intent::META, true);
                        $rm = get_post_meta($post->ID, AIIndex_Intent::META_RM, true);
                        $suggested = AIIndex_Intent::suggest($post);
                        $title = get_the_title($post) ?: __('(no title)', 'aiindex-schema-manager');
                        ?>
                        <tr>
                            <td><a href="<?php echo esc_url(get_permalink($post)); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html($title); ?></strong></a><br /><code><?php echo esc_html(wp_parse_url(get_permalink($post), PHP_URL_PATH) ?: '/'); ?></code></td>
                            <td><select name="intent[<?php echo (int) $post->ID; ?>]" aria-label="<?php echo esc_attr(sprintf(__('Intent for %s', 'aiindex-schema-manager'), $title)); ?>">
                                <option value=""><?php echo esc_html(sprintf(__('Not set (suggested: %s)', 'aiindex-schema-manager'), $terms[$suggested][0])); ?></option>
                                <?php foreach ($terms as $key => $term) : ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($saved, $key); ?>><?php echo esc_html($term[0]); ?></option>
                                <?php endforeach; ?>
                                <option value="none" <?php selected($saved, 'none'); ?>><?php esc_html_e('Leave out', 'aiindex-schema-manager'); ?></option>
                            </select><?php if ('' === $saved && AIIndex_Intent::needs_review($post)) : ?><br /><small>⚑ <?php esc_html_e('Check this one. It could be a hub or showcase page.', 'aiindex-schema-manager'); ?></small><?php endif; ?></td>
                            <td><select name="rank_math[<?php echo (int) $post->ID; ?>]" aria-label="<?php echo esc_attr(sprintf(__('Rank Math schema for %s', 'aiindex-schema-manager'), $title)); ?>">
                                <option value=""><?php esc_html_e('Use the site setting', 'aiindex-schema-manager'); ?></option>
                                <?php foreach (AIIndex_Output::modes() as $key => $label) : ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($rm, $key); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p>
                    <?php submit_button(__('Save', 'aiindex-schema-manager'), 'primary', 'save', false); ?>
                    <?php submit_button(__('Accept suggestions for unset pages here', 'aiindex-schema-manager'), 'secondary', 'accept', false); ?>
                </p>
            </form>
            <?php echo wp_kses_post((string) paginate_links(array('base' => add_query_arg('paged', '%#%', admin_url('admin.php?page=aiindex-intent')), 'format' => '', 'current' => $paged, 'total' => max(1, $query->max_num_pages)))); ?>
        </div>
        <?php
    }

    public function save_intents() {
        $this->guard('aiindex_save_intents');
        $intents = isset($_POST['intent']) ? (array) wp_unslash($_POST['intent']) : array();
        $modes = isset($_POST['rank_math']) ? (array) wp_unslash($_POST['rank_math']) : array();
        $accept = isset($_POST['accept']);
        foreach ($intents as $post_id => $intent) {
            $post_id = (int) $post_id;
            if (!get_post($post_id)) {
                continue;
            }
            $intent = is_string($intent) ? sanitize_key($intent) : '';
            if ('' === $intent && $accept) {
                $intent = AIIndex_Intent::suggest($post_id);
            }
            $this->set_meta($post_id, AIIndex_Intent::META, $intent, array_merge(array_keys(AIIndex_Intent::terms()), array('none')));
            $mode = isset($modes[$post_id]) && is_string($modes[$post_id]) ? sanitize_key($modes[$post_id]) : '';
            $this->set_meta($post_id, AIIndex_Intent::META_RM, $mode, array_keys(AIIndex_Output::modes()));
        }
        delete_transient(AIIndex_Intent::MAP_CACHE);
        $paged = isset($_POST['paged']) ? max(1, (int) $_POST['paged']) : 1;
        wp_safe_redirect(admin_url('admin.php?page=aiindex-intent&saved=1&paged=' . $paged));
        exit;
    }

    public function import_intents() {
        $this->guard('aiindex_import_intents');
        $report = array('error' => '', 'saved' => 0, 'skipped' => array());
        $file = isset($_FILES['csv']) ? $_FILES['csv'] : array();
        $path = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
        if (empty($path) || !empty($file['error']) || !is_uploaded_file($path) || $file['size'] > 5 * MB_IN_BYTES) {
            $report['error'] = __('The file could not be read. Choose a CSV smaller than 5 MB.', 'aiindex-schema-manager');
        } else {
            $items = self::read_csv($path);
            if (null === $items) {
                $report['error'] = __('This file needs a URL column and a Category or Intent column in its first row.', 'aiindex-schema-manager');
            } else {
                $report = array_merge($report, AIIndex_Intent::import($items));
            }
        }
        set_transient('aiindex_import_' . get_current_user_id(), $report, 600);
        wp_safe_redirect(admin_url('admin.php?page=aiindex-intent'));
        exit;
    }

    /** Reads url and intent pairs, or returns null if the columns aren't there. */
    public static function read_csv($path) {
        $handle = fopen($path, 'r');
        if (!$handle) {
            return null;
        }
        $first = (string) fgets($handle);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($handle);
        $header = fgetcsv($handle, 0, $delimiter, '"', '\\');
        $url = null;
        $intent = null;
        foreach ((array) $header as $i => $name) {
            $name = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $name), " \t\""));
            if (null === $url && in_array($name, array('url', 'address', 'page', 'top pages', 'landing page'), true)) {
                $url = $i;
            }
            if (null === $intent && in_array($name, array('category', 'intent', 'category 1', 'intent category'), true)) {
                $intent = $i;
            }
        }
        if (null === $url || null === $intent) {
            fclose($handle);
            return null;
        }
        $items = array();
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            // "Informational (review)" and "Informational" both mean informational.
            $value = strtolower(trim((string) (isset($row[$intent]) ? $row[$intent] : '')));
            $items[] = array('url' => isset($row[$url]) ? (string) $row[$url] : '', 'intent' => preg_replace('/[^a-z].*$/', '', $value));
        }
        fclose($handle);
        return $items;
    }

    public function export_intents() {
        $this->guard('aiindex_export_intents');
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="site-intents.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('URL', 'Category', 'Status'), ',', '"', '\\');
        $ids = get_posts(array('post_type' => self::post_types(), 'post_status' => 'publish', 'posts_per_page' => AIIndex_Intent::MAP_LIMIT, 'fields' => 'ids'));
        foreach ($ids as $id) {
            $saved = get_post_meta($id, AIIndex_Intent::META, true);
            if ('none' !== $saved) {
                fputcsv($out, array(get_permalink($id), ucfirst($saved ?: AIIndex_Intent::suggest($id)), $saved ? 'Set' : 'Suggested'), ',', '"', '\\');
            }
        }
        fclose($out);
        exit;
    }

    private function set_meta($post_id, $key, $value, $allowed) {
        if (in_array($value, $allowed, true)) {
            update_post_meta($post_id, $key, $value);
        } else {
            delete_post_meta($post_id, $key);
        }
    }
}
