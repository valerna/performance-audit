<?php
/**
 * Conditional Loader Class
 *
 * Analyzes plugin and theme loading patterns to identify
 * unnecessary resource loading on specific pages
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Context
 */

namespace IPP_Performance_Audit\Modules\Context;

if (!defined('ABSPATH')) {
    exit;
}

class Conditional_Loader {
    
    /**
     * Tracked loading patterns
     *
     * @var array
     */
    private $loading_patterns = [];
    
    /**
     * Current page context
     *
     * @var array
     */
    private $current_context = [];
    
    /**
     * Unnecessary loads detected
     *
     * @var array
     */
    private $unnecessary_loads = [];
    
    /**
     * Initialize the conditional loader
     */
    public function __construct() {
        add_action('init', [$this, 'start_tracking'], 1);
        add_action('wp', [$this, 'determine_context']);
        add_action('wp_enqueue_scripts', [$this, 'track_frontend_assets'], 999);
        add_action('admin_enqueue_scripts', [$this, 'track_admin_assets'], 999);
        add_action('shutdown', [$this, 'analyze_loading_patterns']);
    }
    
    /**
     * Start tracking loading patterns
     */
    public function start_tracking() {
        $this->loading_patterns = [
            'plugins' => [],
            'themes' => [],
            'assets' => [],
            'hooks' => []
        ];
        
        // Track active plugins
        $this->track_plugin_loads();
        
        // Track theme loads
        $this->track_theme_loads();
    }
    
    /**
     * Determine current page context
     */
    public function determine_context() {
        global $wp_query;
        
        $this->current_context = [
            'type' => $this->get_page_type(),
            'is_woocommerce' => class_exists('WooCommerce') && is_woocommerce(),
            'is_shop' => function_exists('is_shop') && is_shop(),
            'is_product' => function_exists('is_product') && is_product(),
            'is_cart' => function_exists('is_cart') && is_cart(),
            'is_checkout' => function_exists('is_checkout') && is_checkout(),
            'is_account' => function_exists('is_account_page') && is_account_page(),
            'is_ajax' => wp_doing_ajax(),
            'is_rest' => defined('REST_REQUEST') && REST_REQUEST,
            'template' => get_page_template_slug(),
            'post_type' => get_post_type(),
            'taxonomy' => is_tax() ? get_queried_object()->taxonomy : null,
            'url' => $_SERVER['REQUEST_URI'] ?? '',
            'memory_usage' => memory_get_usage(true)
        ];
    }
    
    /**
     * Get page type
     *
     * @return string
     */
    private function get_page_type() {
        if (is_front_page()) return 'front_page';
        if (is_home()) return 'blog_home';
        if (is_singular()) return 'single';
        if (is_archive()) return 'archive';
        if (is_search()) return 'search';
        if (is_404()) return '404';
        return 'other';
    }
    
    /**
     * Track plugin loads
     */
    private function track_plugin_loads() {
        $active_plugins = get_option('active_plugins', []);
        
        foreach ($active_plugins as $plugin) {
            $plugin_data = $this->get_plugin_loading_data($plugin);
            
            // Check if plugin should load on this page type
            $this->loading_patterns['plugins'][$plugin] = [
                'name' => $plugin,
                'always_loads' => true,
                'contexts_used' => [],
                'contexts_unused' => [],
                'hooks_registered' => $this->count_plugin_hooks($plugin),
                'memory_impact' => 0,
                'assets_loaded' => []
            ];
        }
    }
    
    /**
     * Get plugin loading data
     *
     * @param string $plugin Plugin file
     * @return array
     */
    private function get_plugin_loading_data($plugin) {
        $plugin_dir = dirname($plugin);
        
        // Special handling for known plugins
        $conditional_plugins = [
            'woocommerce' => [
                'contexts' => ['shop', 'product', 'cart', 'checkout', 'account'],
                'can_defer' => ['blog_home', '404', 'search']
            ],
            'zoomsounds' => [
                'contexts' => ['single', 'product'],
                'can_defer' => ['archive', 'search', '404', 'cart', 'checkout']
            ],
            'perfmatters' => [
                'contexts' => 'all', // Performance plugin, needed everywhere
                'can_defer' => []
            ],
            'yoast' => [
                'contexts' => 'all', // SEO needed on all public pages
                'can_defer' => ['cart', 'checkout', 'account']
            ]
        ];
        
        foreach ($conditional_plugins as $key => $config) {
            if (strpos($plugin, $key) !== false) {
                return $config;
            }
        }
        
        return ['contexts' => 'all', 'can_defer' => []];
    }
    
    /**
     * Count hooks registered by plugin
     *
     * @param string $plugin Plugin identifier
     * @return int
     */
    private function count_plugin_hooks($plugin) {
        global $wp_filter;
        $count = 0;
        
        foreach ($wp_filter as $hook => $callbacks) {
            foreach ($callbacks as $priority => $functions) {
                foreach ($functions as $function) {
                    if (is_array($function['function']) && is_object($function['function'][0])) {
                        $class = get_class($function['function'][0]);
                        if (strpos($class, $plugin) !== false) {
                            $count++;
                        }
                    }
                }
            }
        }
        
        return $count;
    }
    
    /**
     * Track theme loads
     */
    private function track_theme_loads() {
        $theme = wp_get_theme();
        
        $this->loading_patterns['themes'] = [
            'name' => $theme->get('Name'),
            'template' => $theme->get_template(),
            'stylesheet' => $theme->get_stylesheet(),
            'parent_theme' => $theme->parent() ? $theme->parent()->get('Name') : null,
            'template_files' => $this->get_loaded_template_files(),
            'memory_impact' => 0
        ];
    }
    
    /**
     * Get loaded template files
     *
     * @return array
     */
    private function get_loaded_template_files() {
        $included_files = get_included_files();
        $theme_root = get_theme_root();
        $template_files = [];
        
        foreach ($included_files as $file) {
            if (strpos($file, $theme_root) !== false) {
                $template_files[] = str_replace($theme_root, '', $file);
            }
        }
        
        return $template_files;
    }
    
    /**
     * Track frontend assets
     */
    public function track_frontend_assets() {
        if (is_admin()) {
            return;
        }
        
        global $wp_scripts, $wp_styles;
        
        // Track scripts
        if ($wp_scripts) {
            foreach ($wp_scripts->queue as $handle) {
                $this->track_asset('script', $handle, $wp_scripts->registered[$handle] ?? null);
            }
        }
        
        // Track styles
        if ($wp_styles) {
            foreach ($wp_styles->queue as $handle) {
                $this->track_asset('style', $handle, $wp_styles->registered[$handle] ?? null);
            }
        }
    }
    
    /**
     * Track admin assets
     */
    public function track_admin_assets($hook) {
        global $wp_scripts, $wp_styles;
        
        $this->current_context['admin_page'] = $hook;
        
        // Track scripts
        if ($wp_scripts) {
            foreach ($wp_scripts->queue as $handle) {
                $this->track_asset('admin_script', $handle, $wp_scripts->registered[$handle] ?? null);
            }
        }
        
        // Track styles
        if ($wp_styles) {
            foreach ($wp_styles->queue as $handle) {
                $this->track_asset('admin_style', $handle, $wp_styles->registered[$handle] ?? null);
            }
        }
    }
    
    /**
     * Track individual asset
     *
     * @param string $type Asset type
     * @param string $handle Asset handle
     * @param object $asset Asset object
     */
    private function track_asset($type, $handle, $asset) {
        if (!$asset) {
            return;
        }
        
        $this->loading_patterns['assets'][] = [
            'type' => $type,
            'handle' => $handle,
            'src' => $asset->src ?? '',
            'deps' => $asset->deps ?? [],
            'ver' => $asset->ver ?? '',
            'context' => $this->current_context['type'],
            'plugin_source' => $this->identify_asset_source($asset->src ?? ''),
            'is_conditional' => $this->is_asset_conditional($handle, $type)
        ];
    }
    
    /**
     * Identify asset source plugin
     *
     * @param string $src Asset source URL
     * @return string|null
     */
    private function identify_asset_source($src) {
        if (empty($src)) {
            return null;
        }
        
        $plugins_url = plugins_url();
        if (strpos($src, $plugins_url) !== false) {
            $path = str_replace($plugins_url . '/', '', $src);
            $parts = explode('/', $path);
            return $parts[0] ?? null;
        }
        
        return null;
    }
    
    /**
     * Check if asset should be conditional
     *
     * @param string $handle Asset handle
     * @param string $type Asset type
     * @return bool
     */
    private function is_asset_conditional($handle, $type) {
        // WooCommerce assets
        $woo_assets = ['woocommerce', 'wc-', 'select2', 'prettyPhoto'];
        foreach ($woo_assets as $prefix) {
            if (strpos($handle, $prefix) !== false) {
                return !$this->current_context['is_woocommerce'];
            }
        }
        
        // Zoomsounds assets
        if (strpos($handle, 'zoomsounds') !== false || strpos($handle, 'dzsap') !== false) {
            return !in_array($this->current_context['type'], ['single', 'product']);
        }
        
        // TM Extra Product Options
        if (strpos($handle, 'tm-epo') !== false) {
            return !$this->current_context['is_product'];
        }
        
        return false;
    }
    
    /**
     * Analyze loading patterns
     */
    public function analyze_loading_patterns() {
        if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        
        // Identify unnecessary loads
        $this->identify_unnecessary_loads();
        
        // Store analysis
        $this->store_analysis();
    }
    
    /**
     * Identify unnecessary loads
     */
    private function identify_unnecessary_loads() {
        // Check for plugins loading unnecessarily
        foreach ($this->loading_patterns['plugins'] as $plugin => $data) {
            $plugin_config = $this->get_plugin_loading_data($plugin);
            
            if (isset($plugin_config['can_defer']) && 
                in_array($this->current_context['type'], $plugin_config['can_defer'])) {
                $this->unnecessary_loads['plugins'][] = [
                    'plugin' => $plugin,
                    'context' => $this->current_context['type'],
                    'hooks_count' => $data['hooks_registered'],
                    'recommendation' => 'Consider deferring or conditionally loading this plugin on ' . $this->current_context['type'] . ' pages'
                ];
            }
        }
        
        // Check for unnecessary assets
        foreach ($this->loading_patterns['assets'] as $asset) {
            if ($asset['is_conditional']) {
                $this->unnecessary_loads['assets'][] = [
                    'handle' => $asset['handle'],
                    'type' => $asset['type'],
                    'source' => $asset['plugin_source'],
                    'context' => $asset['context'],
                    'recommendation' => 'This asset should not load on ' . $asset['context'] . ' pages'
                ];
            }
        }
    }
    
    /**
     * Store analysis results
     */
    private function store_analysis() {
        $analysis = [
            'timestamp' => current_time('mysql'),
            'context' => $this->current_context,
            'loading_patterns' => $this->loading_patterns,
            'unnecessary_loads' => $this->unnecessary_loads,
            'memory_peak' => memory_get_peak_usage(true)
        ];
        
        // Store in transient for dashboard display
        $analyses = get_transient('ipp_conditional_loading_analysis') ?: [];
        array_unshift($analyses, $analysis);
        $analyses = array_slice($analyses, 0, 100); // Keep last 100 analyses
        
        set_transient('ipp_conditional_loading_analysis', $analyses, DAY_IN_SECONDS);
    }
    
    /**
     * Get recommendations
     *
     * @return array
     */
    public function get_recommendations() {
        $analyses = get_transient('ipp_conditional_loading_analysis') ?: [];
        $recommendations = [];
        
        // Aggregate unnecessary loads
        $plugin_issues = [];
        $asset_issues = [];
        
        foreach ($analyses as $analysis) {
            if (isset($analysis['unnecessary_loads']['plugins'])) {
                foreach ($analysis['unnecessary_loads']['plugins'] as $issue) {
                    $key = $issue['plugin'] . '_' . $issue['context'];
                    if (!isset($plugin_issues[$key])) {
                        $plugin_issues[$key] = $issue;
                        $plugin_issues[$key]['count'] = 0;
                    }
                    $plugin_issues[$key]['count']++;
                }
            }
            
            if (isset($analysis['unnecessary_loads']['assets'])) {
                foreach ($analysis['unnecessary_loads']['assets'] as $issue) {
                    $key = $issue['handle'] . '_' . $issue['context'];
                    if (!isset($asset_issues[$key])) {
                        $asset_issues[$key] = $issue;
                        $asset_issues[$key]['count'] = 0;
                    }
                    $asset_issues[$key]['count']++;
                }
            }
        }
        
        // Sort by frequency
        uasort($plugin_issues, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        uasort($asset_issues, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        return [
            'plugin_issues' => array_slice($plugin_issues, 0, 10),
            'asset_issues' => array_slice($asset_issues, 0, 20)
        ];
    }
}