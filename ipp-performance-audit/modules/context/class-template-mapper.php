<?php
/**
 * Template Mapper Class
 *
 * Maps template usage patterns and identifies optimization opportunities
 * for WooCommerce and theme templates
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Context
 */

namespace IPP_Performance_Audit\Modules\Context;

if (!defined('ABSPATH')) {
    exit;
}

class Template_Mapper {
    
    /**
     * Template hierarchy tracking
     *
     * @var array
     */
    private $template_hierarchy = [];
    
    /**
     * Loaded templates
     *
     * @var array
     */
    private $loaded_templates = [];
    
    /**
     * Template parts tracking
     *
     * @var array
     */
    private $template_parts = [];
    
    /**
     * WooCommerce template overrides
     *
     * @var array
     */
    private $woo_overrides = [];
    
    /**
     * Performance metrics per template
     *
     * @var array
     */
    private $template_metrics = [];
    
    /**
     * Initialize template mapper
     */
    public function __construct() {
        add_action('template_redirect', [$this, 'start_template_tracking'], 1);
        add_filter('template_include', [$this, 'track_main_template'], 999);
        add_action('get_template_part', [$this, 'track_template_part'], 10, 3);
        add_filter('wc_get_template', [$this, 'track_woo_template'], 10, 5);
        add_filter('wc_get_template_part', [$this, 'track_woo_template_part'], 10, 3);
        add_action('shutdown', [$this, 'finalize_mapping']);
    }
    
    /**
     * Start template tracking
     */
    public function start_template_tracking() {
        $this->template_hierarchy = $this->get_template_hierarchy();
        $this->template_metrics['start_time'] = microtime(true);
        $this->template_metrics['start_memory'] = memory_get_usage(true);
    }
    
    /**
     * Get current template hierarchy
     *
     * @return array
     */
    private function get_template_hierarchy() {
        global $wp_query;
        
        $hierarchy = [];
        
        if (is_404()) {
            $hierarchy = ['404.php', 'index.php'];
        } elseif (is_search()) {
            $hierarchy = ['search.php', 'archive.php', 'index.php'];
        } elseif (is_front_page()) {
            $hierarchy = ['front-page.php', 'home.php', 'index.php'];
        } elseif (is_home()) {
            $hierarchy = ['home.php', 'index.php'];
        } elseif (is_singular()) {
            $post_type = get_post_type();
            $post_id = get_the_ID();
            
            $hierarchy[] = "{$post_type}-{$post_id}.php";
            $hierarchy[] = "{$post_type}.php";
            $hierarchy[] = 'single.php';
            $hierarchy[] = 'singular.php';
            $hierarchy[] = 'index.php';
            
            // WooCommerce product template
            if ($post_type === 'product') {
                array_unshift($hierarchy, 'single-product.php');
            }
        } elseif (is_archive()) {
            if (is_category()) {
                $category = get_queried_object();
                $hierarchy[] = "category-{$category->slug}.php";
                $hierarchy[] = "category-{$category->term_id}.php";
                $hierarchy[] = 'category.php';
            } elseif (is_tag()) {
                $tag = get_queried_object();
                $hierarchy[] = "tag-{$tag->slug}.php";
                $hierarchy[] = "tag-{$tag->term_id}.php";
                $hierarchy[] = 'tag.php';
            } elseif (is_tax()) {
                $term = get_queried_object();
                $hierarchy[] = "taxonomy-{$term->taxonomy}-{$term->slug}.php";
                $hierarchy[] = "taxonomy-{$term->taxonomy}.php";
                $hierarchy[] = 'taxonomy.php';
            } elseif (is_post_type_archive()) {
                $post_type = get_query_var('post_type');
                $hierarchy[] = "archive-{$post_type}.php";
                $hierarchy[] = 'archive.php';
            }
            
            $hierarchy[] = 'archive.php';
            $hierarchy[] = 'index.php';
            
            // WooCommerce shop page
            if (function_exists('is_shop') && is_shop()) {
                array_unshift($hierarchy, 'archive-product.php');
            }
        }
        
        return $hierarchy;
    }
    
    /**
     * Track main template
     *
     * @param string $template Template path
     * @return string
     */
    public function track_main_template($template) {
        $theme_root = get_theme_root();
        $template_name = str_replace([$theme_root, WP_CONTENT_DIR], '', $template);
        
        $this->loaded_templates['main'] = [
            'file' => $template_name,
            'full_path' => $template,
            'theme' => $this->identify_template_source($template),
            'hierarchy_position' => $this->get_hierarchy_position($template),
            'load_time' => microtime(true) - $this->template_metrics['start_time'],
            'memory_usage' => memory_get_usage(true) - $this->template_metrics['start_memory']
        ];
        
        return $template;
    }
    
    /**
     * Identify template source
     *
     * @param string $template Template path
     * @return string
     */
    private function identify_template_source($template) {
        $theme = wp_get_theme();
        $parent_theme = $theme->parent();
        
        if (strpos($template, $theme->get_stylesheet_directory()) !== false) {
            return $theme->get('Name');
        } elseif ($parent_theme && strpos($template, $parent_theme->get_template_directory()) !== false) {
            return $parent_theme->get('Name') . ' (parent)';
        } elseif (strpos($template, WP_PLUGIN_DIR) !== false) {
            preg_match('/plugins\/([^\/]+)/', $template, $matches);
            return isset($matches[1]) ? $matches[1] . ' (plugin)' : 'plugin';
        }
        
        return 'unknown';
    }
    
    /**
     * Get hierarchy position
     *
     * @param string $template Template path
     * @return int
     */
    private function get_hierarchy_position($template) {
        $basename = basename($template);
        
        foreach ($this->template_hierarchy as $index => $template_file) {
            if ($basename === $template_file) {
                return $index;
            }
        }
        
        return -1;
    }
    
    /**
     * Track template part
     *
     * @param string $slug Template slug
     * @param string $name Template name
     * @param array $args Template arguments
     */
    public function track_template_part($slug, $name, $args) {
        $start_time = microtime(true);
        $start_memory = memory_get_usage(true);
        
        $template_part = $name ? "{$slug}-{$name}" : $slug;
        
        if (!isset($this->template_parts[$template_part])) {
            $this->template_parts[$template_part] = [
                'count' => 0,
                'total_time' => 0,
                'total_memory' => 0,
                'locations' => []
            ];
        }
        
        $this->template_parts[$template_part]['count']++;
        $this->template_parts[$template_part]['locations'][] = $this->get_calling_location();
        
        // Track performance impact
        add_action('get_template_part_' . $slug, function() use ($template_part, $start_time, $start_memory) {
            $this->template_parts[$template_part]['total_time'] += microtime(true) - $start_time;
            $this->template_parts[$template_part]['total_memory'] += memory_get_usage(true) - $start_memory;
        }, 999);
    }
    
    /**
     * Track WooCommerce template
     *
     * @param string $template Template path
     * @param string $template_name Template name
     * @param array $args Template arguments
     * @param string $template_path Template path
     * @param string $default_path Default path
     * @return string
     */
    public function track_woo_template($template, $template_name, $args, $template_path, $default_path) {
        $is_override = strpos($template, WP_PLUGIN_DIR . '/woocommerce') === false;
        
        $this->woo_overrides[$template_name] = [
            'template' => $template,
            'is_override' => $is_override,
            'source' => $is_override ? $this->identify_template_source($template) : 'WooCommerce',
            'args' => array_keys($args),
            'load_count' => ($this->woo_overrides[$template_name]['load_count'] ?? 0) + 1
        ];
        
        return $template;
    }
    
    /**
     * Track WooCommerce template part
     *
     * @param string $template Template path
     * @param string $slug Template slug
     * @param string $name Template name
     * @return string
     */
    public function track_woo_template_part($template, $slug, $name) {
        $template_name = $name ? "{$slug}-{$name}.php" : "{$slug}.php";
        return $this->track_woo_template($template, $template_name, [], '', '');
    }
    
    /**
     * Get calling location
     *
     * @return array
     */
    private function get_calling_location() {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
        
        foreach ($backtrace as $trace) {
            if (isset($trace['file']) && 
                strpos($trace['file'], 'class-template-mapper.php') === false &&
                strpos($trace['file'], 'template.php') === false) {
                return [
                    'file' => str_replace(ABSPATH, '', $trace['file']),
                    'line' => $trace['line'] ?? 0
                ];
            }
        }
        
        return ['file' => 'unknown', 'line' => 0];
    }
    
    /**
     * Finalize mapping
     */
    public function finalize_mapping() {
        if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        
        $this->template_metrics['end_time'] = microtime(true);
        $this->template_metrics['end_memory'] = memory_get_usage(true);
        $this->template_metrics['total_time'] = $this->template_metrics['end_time'] - $this->template_metrics['start_time'];
        $this->template_metrics['total_memory'] = $this->template_metrics['end_memory'] - $this->template_metrics['start_memory'];
        
        $this->analyze_template_usage();
        $this->store_mapping();
    }
    
    /**
     * Analyze template usage
     */
    private function analyze_template_usage() {
        $this->analysis = [
            'main_template' => $this->loaded_templates['main'] ?? null,
            'template_parts_count' => count($this->template_parts),
            'template_parts_duplicates' => $this->find_duplicate_parts(),
            'woo_overrides_count' => count(array_filter($this->woo_overrides, function($override) {
                return $override['is_override'];
            })),
            'most_used_parts' => $this->get_most_used_parts(),
            'slowest_parts' => $this->get_slowest_parts(),
            'memory_intensive_parts' => $this->get_memory_intensive_parts(),
            'recommendations' => $this->generate_recommendations()
        ];
    }
    
    /**
     * Find duplicate template parts
     *
     * @return array
     */
    private function find_duplicate_parts() {
        $duplicates = [];
        
        foreach ($this->template_parts as $part => $data) {
            if ($data['count'] > 1) {
                $duplicates[$part] = [
                    'count' => $data['count'],
                    'impact' => [
                        'time' => $data['total_time'],
                        'memory' => $data['total_memory']
                    ]
                ];
            }
        }
        
        return $duplicates;
    }
    
    /**
     * Get most used template parts
     *
     * @return array
     */
    private function get_most_used_parts() {
        $parts = $this->template_parts;
        uasort($parts, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        return array_slice($parts, 0, 5, true);
    }
    
    /**
     * Get slowest template parts
     *
     * @return array
     */
    private function get_slowest_parts() {
        $parts = $this->template_parts;
        uasort($parts, function($a, $b) {
            return ($b['total_time'] ?? 0) <=> ($a['total_time'] ?? 0);
        });
        
        return array_slice($parts, 0, 5, true);
    }
    
    /**
     * Get memory intensive template parts
     *
     * @return array
     */
    private function get_memory_intensive_parts() {
        $parts = $this->template_parts;
        uasort($parts, function($a, $b) {
            return ($b['total_memory'] ?? 0) <=> ($a['total_memory'] ?? 0);
        });
        
        return array_slice($parts, 0, 5, true);
    }
    
    /**
     * Generate recommendations
     *
     * @return array
     */
    private function generate_recommendations() {
        $recommendations = [];
        
        // Check for too many template parts
        if (count($this->template_parts) > 20) {
            $recommendations[] = [
                'type' => 'warning',
                'message' => 'High number of template parts loaded (' . count($this->template_parts) . ')',
                'suggestion' => 'Consider consolidating template parts or implementing lazy loading'
            ];
        }
        
        // Check for duplicate loads
        $duplicate_count = count($this->find_duplicate_parts());
        if ($duplicate_count > 5) {
            $recommendations[] = [
                'type' => 'warning',
                'message' => 'Multiple template parts loaded repeatedly',
                'suggestion' => 'Implement template caching or memoization for frequently used parts'
            ];
        }
        
        // Check WooCommerce overrides
        if ($this->analysis['woo_overrides_count'] > 10) {
            $recommendations[] = [
                'type' => 'info',
                'message' => 'Large number of WooCommerce template overrides detected',
                'suggestion' => 'Review overrides for necessity and optimization opportunities'
            ];
        }
        
        // Check for slow templates
        foreach ($this->get_slowest_parts() as $part => $data) {
            if (($data['total_time'] ?? 0) > 0.1) {
                $recommendations[] = [
                    'type' => 'critical',
                    'message' => "Template part '{$part}' taking " . round($data['total_time'] * 1000, 2) . "ms",
                    'suggestion' => 'Optimize queries and processing in this template'
                ];
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Store mapping results
     */
    private function store_mapping() {
        $mapping = [
            'timestamp' => current_time('mysql'),
            'url' => $_SERVER['REQUEST_URI'] ?? '',
            'page_type' => $this->get_page_type(),
            'hierarchy' => $this->template_hierarchy,
            'loaded_templates' => $this->loaded_templates,
            'template_parts' => $this->template_parts,
            'woo_overrides' => $this->woo_overrides,
            'metrics' => $this->template_metrics,
            'analysis' => $this->analysis ?? []
        ];
        
        // Store in transient
        $mappings = get_transient('ipp_template_mappings') ?: [];
        array_unshift($mappings, $mapping);
        $mappings = array_slice($mappings, 0, 50);
        
        set_transient('ipp_template_mappings', $mappings, DAY_IN_SECONDS);
    }
    
    /**
     * Get page type
     *
     * @return string
     */
    private function get_page_type() {
        if (is_front_page()) return 'front_page';
        if (is_home()) return 'blog';
        if (function_exists('is_shop') && is_shop()) return 'shop';
        if (function_exists('is_product') && is_product()) return 'product';
        if (function_exists('is_cart') && is_cart()) return 'cart';
        if (function_exists('is_checkout') && is_checkout()) return 'checkout';
        if (is_singular()) return 'single';
        if (is_archive()) return 'archive';
        if (is_search()) return 'search';
        if (is_404()) return '404';
        return 'other';
    }
    
    /**
     * Get template statistics
     *
     * @return array
     */
    public function get_statistics() {
        $mappings = get_transient('ipp_template_mappings') ?: [];
        
        if (empty($mappings)) {
            return [];
        }
        
        $stats = [
            'total_pages_analyzed' => count($mappings),
            'avg_template_parts' => 0,
            'avg_load_time' => 0,
            'common_overrides' => [],
            'page_types' => []
        ];
        
        $total_parts = 0;
        $total_time = 0;
        $overrides = [];
        
        foreach ($mappings as $mapping) {
            $total_parts += count($mapping['template_parts'] ?? []);
            $total_time += $mapping['metrics']['total_time'] ?? 0;
            
            $page_type = $mapping['page_type'] ?? 'unknown';
            $stats['page_types'][$page_type] = ($stats['page_types'][$page_type] ?? 0) + 1;
            
            foreach ($mapping['woo_overrides'] ?? [] as $override_name => $override_data) {
                if ($override_data['is_override']) {
                    $overrides[$override_name] = ($overrides[$override_name] ?? 0) + 1;
                }
            }
        }
        
        $stats['avg_template_parts'] = round($total_parts / count($mappings), 2);
        $stats['avg_load_time'] = round(($total_time / count($mappings)) * 1000, 2);
        
        arsort($overrides);
        $stats['common_overrides'] = array_slice($overrides, 0, 10, true);
        
        return $stats;
    }
}