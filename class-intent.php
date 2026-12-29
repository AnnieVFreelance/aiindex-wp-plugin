<?php
/**
 * SEO Colour Wheel intent: labels each page with its intent and next step,
 * using standard Schema.org features (DefinedTerm and potentialAction).
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Intent {

    const META = '_aiindex_intent';
    const META_RM = '_aiindex_rank_math';
    const MAP_CACHE = 'aiindex_intent_map';
    const MAP_LIMIT = 2000;
    const MAP_PER_INTENT = 25;

    /** The seven intents in the wheel's clockwise order. */
    public static function terms() {
        return array(
            'functional'    => array(__('Functional', 'aiindex-schema-manager'), 'Compliance and back-of-house pages, such as contact, account, checkout and policies.'),
            'presentation'  => array(__('Presentation', 'aiindex-schema-manager'), 'Rich media and showcase pages, such as galleries, demos, podcasts and case studies.'),
            'informational' => array(__('Informational', 'aiindex-schema-manager'), 'Educational and editorial content.'),
            'application'   => array(__('Application', 'aiindex-schema-manager'), 'Technical and specification-led content.'),
            'desire'        => array(__('Desire', 'aiindex-schema-manager'), 'Aspirational, lifestyle and benefit-led content.'),
            'product'       => array(__('Product', 'aiindex-schema-manager'), 'Transactional and purchase pages.'),
            'brand'         => array(__('Brand', 'aiindex-schema-manager'), 'The homepage, company identity and pages about people.'),
        );
    }

    /**
     * Suggests an intent from the address, following the Site Intent Mapper's rule order.
     * People pages are always Brand. Anything unclear is Informational.
     */
    public static function suggest($post) {
        $post = get_post($post);
        if (!$post) {
            return 'informational';
        }
        $slug = strtolower($post->post_name);
        $path = '/' . trim(strtolower((string) wp_parse_url(get_permalink($post), PHP_URL_PATH)), '/') . '/';
        // A folder or page called exactly this, such as /shop/ or /shop/item/.
        $part = function ($words) use ($path) {
            return (bool) preg_match('~/(?:' . $words . ')/~', $path);
        };
        // A word within the page's own address, such as meet-the-team.
        $word = function ($words) use ($slug) {
            return (bool) preg_match('~(?:^|-)(?:' . $words . ')(?:-|$)~', $slug);
        };
        $is_page = 'post' !== $post->post_type;

        if ((int) get_option('page_on_front') === (int) $post->ID
            || $part('about|about-us|our-story|company|why-us')
            || ($is_page && $word('bio|biography|team|staff|founders?|authors?'))) {
            $intent = 'brand';
        } elseif ('product' === $post->post_type || $part('purchase-online|products?|shop|collections|p')) {
            $intent = 'product';
        } elseif (get_option('aiindex_technical_site') && $part('specs?|specification|datasheets?|technical|docs|manual|api')) {
            $intent = 'application';
        } elseif (in_array(get_post_format($post), array('video', 'audio', 'gallery'), true)
            || $part('demo|gallery|portfolio|watch|podcasts?|videos?|case-stud(?:y|ies)[a-z0-9-]*')
            || ($is_page && $word('case-stud(?:y|ies)|podcasts?|gallery|portfolio'))) {
            $intent = 'presentation';
        } elseif ($part('inspiration|lookbook|lifestyle|stories') || ($is_page && strpos($slug, 'why-') === 0)) {
            $intent = 'desire';
        } elseif ($part('login|log-in|account|my-account|auth|register|checkout|cart|basket|terms|privacy|cookies?|returns|shipping|faqs?|support|contact|contact-us|gdpr|gdpr-notice|sitemap')
            || ($is_page && $word('policy|terms|privacy|gdpr'))) {
            $intent = 'functional';
        } else {
            $intent = 'informational';
        }
        return apply_filters('aiindex_suggested_intent', $intent, $post);
    }

    /** True when the suggestion is only the default on a top-level page, so it needs a person to look. */
    public static function needs_review($post) {
        $post = get_post($post);
        return $post && 'page' === $post->post_type && !$post->post_parent && 'informational' === self::suggest($post);
    }

    /**
     * Saves intents by address. Each item needs a url and an intent.
     * Returns the number saved and the addresses that could not be used.
     */
    public static function import($items) {
        $allowed = array_merge(array_keys(self::terms()), array('none'));
        $home = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        $site = self::host(home_url('/'));
        $saved = 0;
        $skipped = array();
        foreach ((array) $items as $item) {
            $url = is_array($item) && isset($item['url']) && is_string($item['url']) ? trim($item['url']) : '';
            $intent = is_array($item) && isset($item['intent']) && is_string($item['intent']) ? strtolower(trim($item['intent'])) : '';
            if ('' === $url && '' === $intent) {
                continue;
            }
            $path = trim((string) wp_parse_url($url, PHP_URL_PATH), '/');
            $full = (bool) preg_match('#^https?://#i', $url);
            $post_id = 0;
            // Addresses on other domains or subdomains belong to other sites.
            if ('' !== $url && (!$full || self::host($url) === $site)) {
                if ('' === $path || $path === $home) {
                    $post_id = (int) get_option('page_on_front');
                } else {
                    $local = '' !== $home && strpos($path . '/', $home . '/') === 0 ? substr($path, strlen($home) + 1) : $path;
                    $post_id = url_to_postid(home_url('/' . trim($local, '/') . '/'));
                }
            }
            if (!$post_id || !in_array($intent, $allowed, true)) {
                $skipped[] = $url;
                continue;
            }
            update_post_meta($post_id, self::META, $intent);
            $saved++;
        }
        delete_transient(self::MAP_CACHE);
        return array('saved' => $saved, 'skipped' => $skipped);
    }

    private static function host($url) {
        return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
    }

    /** Every page the map can use: published, public, open to search engines, and given an intent. */
    public static function grouped() {
        $cached = get_transient(self::MAP_CACHE);
        if (is_array($cached)) {
            return $cached;
        }
        $groups = array_fill_keys(array_keys(self::terms()), array());
        $types = get_post_types(array('public' => true));
        unset($types['attachment']);
        $ids = get_posts(array('post_type' => array_values($types), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => self::MAP_LIMIT, 'fields' => 'ids', 'orderby' => array('menu_order' => 'ASC', 'date' => 'ASC')));
        foreach ($ids as $id) {
            $robots = get_post_meta($id, 'rank_math_robots', true);
            $intent = self::for_post($id);
            if ('' === $intent || (is_array($robots) && in_array('noindex', $robots, true))) {
                continue;
            }
            $groups[$intent][] = array('name' => html_entity_decode(wp_strip_all_tags(get_the_title($id)), ENT_QUOTES, 'UTF-8'), 'url' => get_permalink($id));
        }
        set_transient(self::MAP_CACHE, $groups, DAY_IN_SECONDS);
        return $groups;
    }

    /** The whole site's intent map as one list, published on the homepage. */
    public static function site_map() {
        if (!get_option('aiindex_intent_map') || 'off' === get_option('aiindex_intent_mode', 'off')) {
            return null;
        }
        $lists = array();
        $terms = self::terms();
        foreach (self::grouped() as $intent => $pages) {
            if (!$pages) {
                continue;
            }
            $items = array();
            foreach (array_slice($pages, 0, self::MAP_PER_INTENT) as $i => $page) {
                $items[] = array('@type' => 'ListItem', 'position' => $i + 1, 'name' => $page['name'], 'url' => $page['url']);
            }
            $lists[] = array('@type' => 'ListItem', 'position' => count($lists) + 1, 'item' => array(
                '@type' => 'ItemList',
                'name' => ucfirst($intent) . ' intent',
                'description' => $terms[$intent][1],
                'numberOfItems' => count($pages),
                'itemListElement' => $items,
            ));
        }
        if (!$lists) {
            return null;
        }
        return apply_filters('aiindex_site_intent_map', array(
            '@type' => 'ItemList',
            '@id' => home_url('/') . '#site-intent-map',
            'name' => 'Site intent map',
            'description' => 'Pages on this site grouped by intent, using the SEO Colour Wheel.',
            'numberOfItems' => count($lists),
            'itemListElement' => $lists,
        ));
    }

    /** The intent to publish for a page, or '' for none. */
    public static function for_post($post_id) {
        $mode = get_option('aiindex_intent_mode', 'off');
        if ('off' === $mode || !$post_id) {
            return '';
        }
        $intent = (string) get_post_meta($post_id, self::META, true);
        if ('none' === $intent) {
            return '';
        }
        if ('' === $intent && 'all' === $mode) {
            $intent = self::suggest($post_id);
        }
        $terms = self::terms();
        return isset($terms[$intent]) ? $intent : '';
    }

    /** Builds the page's intent node. It shares Rank Math's page ID, so both describe one page. */
    public static function node($post_id) {
        $intent = self::for_post($post_id);
        if ('' === $intent) {
            return null;
        }
        $terms = self::terms();
        $url = get_permalink($post_id);
        $framework = esc_url_raw(get_option('aiindex_framework_url', ''));
        $set = array('@type' => 'DefinedTermSet', 'name' => 'SEO Colour Wheel');
        $term = array('@type' => 'DefinedTerm', 'termCode' => $intent, 'name' => ucfirst($intent) . ' intent', 'description' => $terms[$intent][1]);
        if ($framework) {
            $set['@id'] = $framework . '#seo-colour-wheel';
            $set['url'] = $framework;
            $term['@id'] = $framework . '#' . $intent;
        }
        $term['inDefinedTermSet'] = $set;
        $node = array('@type' => 'WebPage', '@id' => $url . '#webpage', 'url' => $url, 'keywords' => array($term));
        if ((int) get_option('page_on_front') === (int) $post_id && self::site_map()) {
            $node['mentions'] = array('@id' => home_url('/') . '#site-intent-map');
        }
        $action = self::action($intent, $post_id, $url);
        if ($action) {
            $node['potentialAction'] = array($action);
        }
        return apply_filters('aiindex_intent_node', $node, $intent, $post_id);
    }

    private static function action($intent, $post_id, $url) {
        $slug = (string) get_post_field('post_name', $post_id);
        $contact = esc_url_raw(get_option('aiindex_contact_url', ''));
        $type = '';
        $target = $url;
        if ('product' === $intent || 'desire' === $intent) {
            if ('product' === get_post_type($post_id)) {
                $type = 'BuyAction';
            } elseif ($contact) {
                $type = 'QuoteAction';
                $target = $contact;
            } elseif ('desire' === $intent) {
                $type = 'ReadAction';
            }
        } elseif ('presentation' === $intent) {
            $type = preg_match('/podcast|audio/', $slug) ? 'ListenAction' : (preg_match('/video|watch|demo/', $slug) || 'video' === get_post_format($post_id) ? 'WatchAction' : 'ViewAction');
        } elseif ('application' === $intent || 'informational' === $intent) {
            $type = 'ReadAction';
        } elseif ('functional' === $intent) {
            if (strpos($slug, 'contact') !== false) {
                $type = 'CommunicateAction';
            } elseif (preg_match('/^log-?in|account/', $slug)) {
                $type = 'LoginAction';
            } elseif (strpos($slug, 'register') === 0) {
                $type = 'RegisterAction';
            }
        }
        return $type ? array('@type' => $type, 'target' => $target) : null;
    }
}
