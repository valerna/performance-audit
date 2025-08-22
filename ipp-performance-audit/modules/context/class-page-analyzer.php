<?php
// File: ipp-performance-audit/modules/context/class-page-analyzer.php

/**
 * Page context analysis module
 */
class IPP_Page_Analyzer {
    
    /**
     * Current page data
     */
    private $page_data = array();
    
    /**
     * Active plugins for this page
     */
    private $active_plugins = array();
    
    /**
     * Conditional loading opportunities
     */
    private $conditional_opportunities = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->analyze_current_page();
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        // Analyze page context
        $loader->add_action('wp', $this, 'analyze_page_context', 1);
        $loader->add_action('template_redirect', $this, 'analyze_template', 1);
        
        // Track plugin activity per page
        $loader->add_action('plugins_loaded', $this, 'track_plugin_activity', 999);
        $loader->add_action('init', $this, 'analyze_init_activity', 999);
        
        // Analyze at shutdown
        $loader->add_action('shutdown', $this, 'finalize_analysis', 996);
    }
    
    /**
     * Analyze current page
     */
    private function analyze_current_page() {
        $this->page_data = array(
            'page_type' => IPP_Audit_Constants::get_current_page_type(),
            'url' => $this->get_current_url(),
            'is_admin' => is_admin(),
            'is_ajax' => wp_doing_ajax(),
            'is_cron' => wp_doing_cron(),
            'is_rest' => defined('REST_REQUEST') && REST_REQUEST,
            'user_logged_in' => is_user_logged_in(),
            'user_role' => $this->get_user_role()
        );
    }
    
    /**
     * Analyze page context
     */
    public function analyze_page_context() {
        global $wp_query;
        
        $this->page_data['context'] = array(
            'is_home' => is_home(),
            'is_front_page' => is_front_page(),
            'is_single' => is_single(),
            'is_page' => is_page(),
            'is_archive' => is_archive(),
            'is_category' => is_category(),
            'is_tag' => is_tag(),
            'is_author' => is_author(),
            'is_search' => is_search(),
            'is_404' => is_404(),
            'is_attachment' => is_attachment(),
            'is_singular' => is_singular(),
            'is_feed' => is_feed(),
            'is_trackback' => is_trackback(),
            'is_preview' => is_preview(),
            'is_robots' => is_robots(),
            'is_favicon' => is_favicon()
        );
        
        // WooCommerce specific
        if (class_exists('WooCommerce')) {
            $this->page_data['woocommerce'] = array(
                'is_shop' => function_exists('is_shop') && is_shop(),
                'is_product' => function_exists('is_product') && is_product(),
                'is_product_category' => function_exists('is_product_category') && is_product_category(),
                'is_product_tag' => function_exists('is_product_tag') && is_product_tag(),
                'is_cart' => function_exists('is_cart') && is_cart(),
                'is_checkout' => function_exists('is_checkout') && is_checkout(),
                'is_account_page' => function_exists('is_account_page') && is_account_page(),
                'is_wc_endpoint_url' => function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()
            );
        }
        
        // Get queried object
        if ($wp_query->queried_object) {
            $this->page_data['queried_object'] = array(
                'type' => get_class($wp_query->queried_object),
                'id' => isset($wp_query->queried_object->ID) ? $wp_query->queried_object->ID : null
            );
        }
        
        // Analyze which plugins are needed for this page
        $this->analyze_plugin_necessity();
    }
    
    /**
     * Analyze template
     */
    public function analyze_template() {
        global $template;
        
        $this->page_data['template'] = array(
            'file' => basename($template),
            'path' => str_replace(ABSPATH, '', $template),
            'type' => $this->get_template_type($template),
            'theme' => get_template(),
            'child_theme' => get_stylesheet() !== get_template() ? get_stylesheet() : null
        );
        
        // Get template hierarchy
        $this->page_data['template']['hierarchy'] = $this->get_template_hierarchy();
    }
    
    /**
     * Track plugin activity
     */
    public function track_plugin_activity() {
        $all_plugins = get_option('active_plugins', array());
        
        foreach ($all_plugins as $plugin_file) {
            $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file);
            
            $this->active_plugins[$plugin_file] = array(
                'name' => $plugin_data['Name'],
                'file' => $plugin_file,
                'hooks_added' => 0,
                'functions_called' => array(),
                'necessary' => false,
                'reason' => 'Unknown'
            );
        }
    }
    
    /**
     * Analyze init activity
     */
    public function analyze_init_activity() {
        global $wp_filter;
        
        // Check which plugins have added hooks
        foreach ($wp_filter as $hook_name => $hook) {
            if (is_object($hook)) {
                foreach ($hook->callbacks as $priority => $callbacks) {
                    foreach ($callbacks as $callback) {
                        $plugin = $this->identify_callback_plugin($callback['function']);
                        if ($plugin && isset($this->active_plugins[$plugin])) {
                            $this->active_plugins[$plugin]['hooks_added']++;
                        }
                    }
                }
            }
        }
    }
    
    /**
     * Analyze plugin necessity
     */
    private function analyze_plugin_necessity() {
        $page_type = $this->page_data['page_type'];
        
        foreach ($this->active_plugins as $plugin_file => &$plugin_data) {
            // Check if plugin is necessary for this page type
            $necessity = $this->check_plugin_necessity($plugin_file, $page_type);
            
            $plugin_data['necessary'] = $necessity['needed'];
            $plugin_data['reason'] = $necessity['reason'];
            
            if (!$necessity['needed']) {
                $this->conditional_opportunities[] = array(
                    'plugin' => $plugin_data['name'],
                    'file' => $plugin_file,
                    'page_type' => $page_type,
                    'reason' => $necessity['reason']
                );
            }
        }
    }
    
    /**
     * Check plugin necessity
     */
    private function check_plugin_necessity($plugin_file, $page_type) {
        $plugin_slug = dirname($plugin_file);
        
        // WooCommerce - only needed on shop pages
        if (strpos($plugin_file, 'woocommerce') !== false) {
            if (isset($this->page_data['woocommerce'])) {
                $wc_pages = array_filter($this->page_data['woocommerce']);
                if (empty($wc_pages) && $page_type !== 'admin') {
                    return array('needed' => false, 'reason' => 'Not a WooCommerce page');
                }
            }
            return array('needed' => true, 'reason' => 'WooCommerce page');
        }
        
        // Contact form plugins - only needed on pages with forms
        if (preg_match('/(contact-form|wpforms|gravity-forms|ninja-forms)/i', $plugin_file)) {
            if ($page_type === 'admin') {
                return array('needed' => true, 'reason' => 'Admin page');
            }
            
            // Check if page has shortcodes for forms
            global $post;
            if ($post && (
                has_shortcode($post->post_content, 'contact-form-7') ||
                has_shortcode($post->post_content, 'wpforms') ||
                has_shortcode($post->post_content, 'gravityform') ||
                has_shortcode($post->post_content, 'ninja_form')
            )) {
                return array('needed' => true, 'reason' => 'Page contains form shortcode');
            }
            
            return array('needed' => false, 'reason' => 'No forms on this page');
        }
        
        // Social sharing plugins - mainly needed on single posts
        if (preg_match('/(social|share|facebook|twitter|pinterest)/i', $plugin_file)) {
            if (in_array($page_type, array('single', 'page', 'product'))) {
                return array('needed' => true, 'reason' => 'Content page');
            }
            return array('needed' => false, 'reason' => 'Not a content page');
        }
        
        // SEO plugins - needed on most frontend pages
        if (preg_match('/(yoast|seo|sitemap)/i', $plugin_file)) {
            if ($page_type === 'admin' || !is_admin()) {
                return array('needed' => true, 'reason' => 'SEO functionality');
            }
            return array('needed' => false, 'reason' => 'Not needed for this context');
        }
        
        // Gallery/Media plugins
        if (preg_match('/(gallery|slider|carousel|lightbox)/i', $plugin_file)) {
            global $post;
            if ($post && (
                has_shortcode($post->post_content, 'gallery') ||
                strpos($post->post_content, 'wp-image') !== false ||
                strpos($post->post_content, '<img') !== false
            )) {
                return array('needed' => true, 'reason' => 'Page contains media');
            }
            return array('needed' => false, 'reason' => 'No media on this page');
        }
        
        // Analytics plugins - needed on all frontend pages
        if (preg_match('/(analytics|statistics|tracking|pixel)/i', $plugin_file)) {
            if (!is_admin()) {
                return array('needed' => true, 'reason' => 'Frontend tracking');
            }
            return array('needed' => false, 'reason' => 'Admin page');
        }
        
        // Default: assume needed
        return array('needed' => true, 'reason' => 'Default - assumed necessary');
    }
    
    /**
     * Identify callback plugin
     */
    private function identify_callback_plugin($callback) {
        if (is_array($callback) && isset($callback[0])) {
            if (is_object($callback[0])) {
                $class = get_class($callback[0]);
                
                // Try to match class name to plugin
                foreach ($this->active_plugins as $plugin_file => $plugin_data) {
                    $plugin_slug = dirname($plugin_file);
                    if (stripos($class, $plugin_slug) !== false) {
                        return $plugin_file;
                    }
                }
            }
        } elseif (is_string($callback)) {
            // Try to match function name to plugin
            foreach ($this->active_plugins as $plugin_file => $plugin_data) {
                $plugin_slug = dirname($plugin_file);
                if (stripos($callback, $plugin_slug) !== false) {
                    return $plugin_file;
                }
            }
        }
        
        return null;
    }
    
    /**
     * Get template type
     */
    private function get_template_type($template) {
        $template_name = basename($template);
        
        $template_types = array(
            'index.php' => 'index',
            'home.php' => 'home',
            'front-page.php' => 'front-page',
            'single.php' => 'single',
            'page.php' => 'page',
            'archive.php' => 'archive',
            'category.php' => 'category',
            'tag.php' => 'tag',
            'author.php' => 'author',
            'search.php' => 'search',
            '404.php' => '404',
            'attachment.php' => 'attachment',
            'singular.php' => 'singular'
        );
        
        if (isset($template_types[$template_name])) {
            return $template_types[$template_name];
        }
        
        // Check for custom post type templates
        if (preg_match('/single-(.+)\.php/', $template_name, $matches)) {
            return 'single-' . $matches[1];
        }
        
        if (preg_match('/archive-(.+)\.php/', $template_name, $matches)) {
            return 'archive-' . $matches[1];
        }
        
        if (preg_match('/taxonomy-(.+)\.php/', $template_name, $matches)) {
            return 'taxonomy-' . $matches[1];
        }
        
        return 'custom';
    }
    
    /**
     * Get template hierarchy
     */
    private function get_template_hierarchy() {
        $hierarchy = array();
        
        if (is_home()) {
            $hierarchy = array('home.php', 'index.php');
        } elseif (is_front_page()) {
            $hierarchy = array('front-page.php', 'home.php', 'index.php');
        } elseif (is_single()) {
            global $post;
            $hierarchy = array(
                'single-' . $post->post_type . '.php',
                'single.php',
                'singular.php',
                'index.php'
            );
        } elseif (is_page()) {
            global $post;
            $hierarchy = array(
                'page-' . $post->post_name . '.php',
                'page-' . $post->ID . '.php',
                'page.php',
                'singular.php',
                'index.php'
            );
        } elseif (is_category()) {
            $category = get_queried_object();
            $hierarchy = array(
                'category-' . $category->slug . '.php',
                'category-' . $category->term_id . '.php',
                'category.php',
                'archive.php',
                'index.php'
            );
        } elseif (is_tag()) {
            $tag = get_queried_object();
            $hierarchy = array(
                'tag-' . $tag->slug . '.php',
                'tag-' . $tag->term_id . '.php',
                'tag.php',
                'archive.php',
                'index.php'
            );
        } elseif (is_author()) {
            $author = get_queried_object();
            $hierarchy = array(
                'author-' . $author->user_nicename . '.php',
                'author-' . $author->ID . '.php',
                'author.php',
                'archive.php',
                'index.php'
            );
        } elseif (is_archive()) {
            $hierarchy = array('archive.php', 'index.php');
        } elseif (is_search()) {
            $hierarchy = array('search.php', 'index.php');
        } elseif (is_404()) {
            $hierarchy = array('404.php', 'index.php');
        }
        
        return $hierarchy;
    }
    
    /**
     * Get current URL
     */
    private function get_current_url() {
        global $wp;
        
        if (!empty($wp->request)) {
            return home_url($wp->request);
        }
        
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        return $protocol . '://' . $host . $uri;
    }
    
    /**
     * Get user role
     */
    private function get_user_role() {
        if (!is_user_logged_in()) {
            return 'guest';
        }
        
        $user = wp_get_current_user();
        $roles = $user->roles;
        
        return !empty($roles) ? $roles[0] : 'subscriber';
    }
    
    /**
     * Finalize analysis
     */
    public function finalize_analysis() {
        // Save page context data
        $metrics = array(
            'page_type' => $this->page_data['page_type'],
            'url' => $this->page_data['url'],
            'total_load_time' => microtime(true) - (defined('WP_START_TIMESTAMP') ? WP_START_TIMESTAMP : $_SERVER['REQUEST_TIME_FLOAT']),
            'plugin_count' => count($this->active_plugins),
            'unnecessary_plugins' => count($this->conditional_opportunities)
        );
        
        IPP_Data_Store::save_metrics($metrics);
        
        // Generate recommendations
        $this->generate_page_recommendations();
        
        // Store analysis
        set_transient('ipp_audit_page_analysis', array(
            'page_data' => $this->page_data,
            'active_plugins' => $this->active_plugins,
            'conditional_opportunities' => $this->conditional_opportunities
        ), 300);
    }
    
    /**
     * Generate page recommendations
     */
    private function generate_page_recommendations() {
        // Conditional loading opportunities
        if (count($this->conditional_opportunities) > 3) {
            $plugin_names = array_column($this->conditional_opportunities, 'plugin');
            
            IPP_Data_Store::save_recommendation(array(
                'type' => 'conditional_loading',
                'severity' => 'medium',
                'title' => 'Plugins Loading Unnecessarily',
                'description' => sprintf(
                    '%d plugins are loading on this page type (%s) but may not be needed: %s. Consider implementing conditional loading.',
                    count($this->conditional_opportunities),
                    $this->page_data['page_type'],
                    implode(', ', array_slice($plugin_names, 0, 3)) . (count($plugin_names) > 3 ? '...' : '')
                ),
                'impact_score' => count($this->conditional_opportunities) * 15,
                'fix_difficulty' => 'medium',
                'data' => $this->conditional_opportunities
            ));
        }
        
        // Page-specific recommendations
        $page_type = $this->page_data['page_type'];
        
        if ($page_type === 'home' && count($this->active_plugins) > 30) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'homepage_optimization',
                'severity' => 'high',
                'title' => 'Homepage Plugin Overload',
                'description' => sprintf(
                    'Your homepage is loading %d plugins. Homepage performance is critical for user experience. Consider reducing plugin usage on the homepage.',
                    count($this->active_plugins)
                ),
                'impact_score' => 80,
                'fix_difficulty' => 'medium'
            ));
        }
        
        if (isset($this->page_data['woocommerce']) && $this->page_data['woocommerce']['is_checkout']) {
            $unnecessary = count($this->conditional_opportunities);
            if ($unnecessary > 5) {
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'checkout_optimization',
                    'severity' => 'critical',
                    'title' => 'Checkout Page Performance',
                    'description' => sprintf(
                        'Your checkout page has %d unnecessary plugins loading. Checkout performance directly impacts conversion rates.',
                        $unnecessary
                    ),
                    'impact_score' => 95,
                    'fix_difficulty' => 'medium'
                ));
            }
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'page_data' => $this->page_data,
            'active_plugins' => count($this->active_plugins),
            'unnecessary_plugins' => count($this->conditional_opportunities),
            'conditional_opportunities' => $this->conditional_opportunities,
            'recommendations' => count($this->conditional_opportunities) > 0 ? 
                'Found ' . count($this->conditional_opportunities) . ' plugins that could be conditionally loaded' : 
                'All plugins appear necessary for this page type'
        );
    }
}