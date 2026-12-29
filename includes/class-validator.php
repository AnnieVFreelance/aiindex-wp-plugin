<?php
/**
 * Checks JSON-LD against the Schema.org vocabulary before it goes live.
 * Vocabulary data: Schema.org 30.0, CC BY-SA 3.0, https://schema.org
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIIndex_Schema_Validator {

    private static $vocab = null;
    private $issues = array();

    /** Returns a list of plain-English issues. An empty list means none were found. */
    public static function check($data) {
        $self = new self();
        if (!is_array($data) || !$data) {
            return array(__('The schema is empty.', 'aiindex-schema-manager'));
        }
        $roots = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : (isset($data[0]) ? $data : array($data));
        if (!isset($data['@context']) && !isset($data[0]['@context'])) {
            $self->add(__('"@context" is missing. Use "https://schema.org".', 'aiindex-schema-manager'));
        }
        foreach ($roots as $root) {
            if (!is_array($root) || (empty($root['@type']) && empty($root['@id']))) {
                $self->add(__('An item has no "@type".', 'aiindex-schema-manager'));
            }
        }
        $self->walk($roots);
        return array_values(array_unique($self->issues));
    }

    private function add($text) {
        $this->issues[] = $text;
    }

    private static function vocab() {
        if (null === self::$vocab) {
            $raw = file_get_contents(__DIR__ . '/schema-vocab.json');
            $data = $raw ? json_decode($raw, true) : null;
            self::$vocab = is_array($data) ? $data : array('types' => array(), 'props' => array(), 'superseded' => array());
        }
        return self::$vocab;
    }

    private static function short($name) {
        return preg_replace('#^(https?://schema\.org/|schema:)#', '', (string) $name);
    }

    private static function parents($type, &$seen = array()) {
        $v = self::vocab();
        if (isset($seen[$type])) {
            return $seen;
        }
        $seen[$type] = true;
        foreach (isset($v['types'][$type]) ? $v['types'][$type] : array() as $parent) {
            self::parents($parent, $seen);
        }
        return $seen;
    }

    private function walk($node) {
        if (is_string($node) && strpos($node, 'REPLACE') !== false) {
            $this->add(__('Some placeholder text still says REPLACE.', 'aiindex-schema-manager'));
        }
        if (!is_array($node)) {
            return;
        }
        if (isset($node['@type'])) {
            $this->check_node($node);
        }
        foreach ($node as $key => $child) {
            if ('@context' !== $key) {
                $this->walk($child);
            }
        }
    }

    private function check_node($node) {
        $v = self::vocab();
        if (!$v['types']) {
            return;
        }
        $types = array_map(array(__CLASS__, 'short'), array_filter((array) $node['@type'], 'is_string'));
        $allowed = array();
        foreach ($types as $type) {
            if (strpos($type, ':') !== false) {
                return; // A type from another vocabulary, which we can't judge.
            }
            if (!isset($v['types'][$type])) {
                $this->add(sprintf(__('"%s" is not a Schema.org type.', 'aiindex-schema-manager'), $type));
                return;
            }
            $allowed += self::parents($type);
        }
        $label = implode('/', $types);
        foreach ($node as $key => $value) {
            $prop = self::short($key);
            if ('' === $prop || '@' === $prop[0] || strpos($prop, ':') !== false) {
                continue;
            }
            if (!isset($v['props'][$prop])) {
                $this->add(sprintf(__('"%1$s" (on %2$s) is not a Schema.org property.', 'aiindex-schema-manager'), $prop, $label));
            } elseif (!array_intersect_key(array_flip($v['props'][$prop]), $allowed)) {
                $this->add(sprintf(__('"%1$s" does not belong on %2$s.', 'aiindex-schema-manager'), $prop, $label));
            } elseif (isset($v['superseded'][$prop])) {
                $this->add(sprintf(__('"%1$s" (on %2$s) has been replaced by "%3$s".', 'aiindex-schema-manager'), $prop, $label, $v['superseded'][$prop]));
            }
        }
        foreach (array('price', 'lowPrice', 'highPrice', 'minPrice', 'maxPrice') as $key) {
            if (isset($node[$key]) && !is_array($node[$key]) && !is_numeric($node[$key])) {
                $this->add(sprintf(__('"%1$s" must be a number, not "%2$s".', 'aiindex-schema-manager'), $key, $node[$key]));
            }
        }
        if (isset($node['addressCountry']) && 'UK' === $node['addressCountry']) {
            $this->add(__('"addressCountry" should be "GB", not "UK".', 'aiindex-schema-manager'));
        }
        if (in_array('Product', $types, true) && !isset($node['offers']) && !isset($node['review']) && !isset($node['aggregateRating'])) {
            $this->add(__('Product: Google needs a price, a review or a rating before it can show a product result.', 'aiindex-schema-manager'));
        }
    }
}
