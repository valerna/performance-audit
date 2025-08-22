<?php

namespace IPP_Performance_Audit\Modules\Cache;

use IPP_Performance_Audit\Utilities\Benchmark;
use IPP_Performance_Audit\Utilities\Memory_Tracker;

/**
 * Dynamic Content Detector
 * 
 * Identifies dynamic content that shouldn't be cached,
 * monitors AJAX endpoints, and detects personalized content
 */
class Dynamic_Detector {
    
    /**
     * @var array Dynamic content patterns
     */
    private $dynamic_patterns = [];
    
    /**
     * @var array AJAX endpoints discovered
     */
    private $ajax_endpoints = [];
    
    /**
     * @var array Personalized content areas
     */
    private $personalized_sections = [];
    
    /**
     * @var array Nonce usage tracking
     */
    private $nonce_usage = [];
    
    /**
     * @var Benchmark
     */
    private $benchmark;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->benchmark = new Benchmark();
        $this->init_patterns();
    }
    
    /**
     * Initialize dynamic content patterns
     */
    private function init_patterns() {
        $this->dynamic_patterns = [
            'woocommerce' => [
                'cart' => [
                    'selectors' => ['.widget_shopping_cart', '.cart-contents', '.woocommerce-cart-form'],
                    'ajax_actions' => ['woocommerce_add_to_cart', 'woocommerce_remove_from_cart'],
                    'cookies' => ['woocommerce_cart_hash', 'woocommerce_items_in_cart']
                ],
                'checkout' => [
                    'selectors' => ['.woocommerce-checkout', '#payment', '.woocommerce-notices-wrapper'],
                    'ajax_actions' => ['woocommerce_checkout', 'woocommerce_update_order_review'],
                    'cookies' => ['wp_woocommerce_session_']
                ],
                'account' => [
                    'selectors' => ['.woocommerce-MyAccount', '.woocommerce-account'],
                    'user_specific' => true
                ],
                'product_options' => [
                    'selectors' => ['.tm-extra-product-options', '.tc-extra-product-options'],
                    'ajax_actions' => ['tm_load_product_options', 'tc_get_epo_options']
                ]
            ],
            'user_specific' => [
                'logged_in_content' => [
                    'selectors' => ['.logged-in-only', '[data-user-id]', '.user-welcome'],
                    'functions' => ['is_user_logged_in', 'wp_get_current_user', 'get_current_user_id']
                ],
                'admin_bar' => [
                    'selectors' => ['#wpadminbar'],
                    'condition' => 'is_admin_bar_showing'
                ]
            ],
            'forms' => [
                'contact_forms' => [
                    'selectors' => ['.wpcf7', '.gform_wrapper', '.wpforms-container'],
                    'nonce_fields' => ['_wpnonce', 'gform_ajax_nonce', 'wpforms[nonce]']
                ],
                'comments' => [
                    'selectors' => ['#commentform', '.comment-respond'],
                    'dynamic' => true
                ]
            ],
            'media' => [
                'zoomsounds' => [
                    'selectors' => ['.audioplayer', '.zoomsounds-wrapper', '[data-source]'],
                    'ajax_actions' => ['zoomsounds_ajax', 'dzsap_ajax'],
                    'dynamic_loading' => true
                ]
            ]
        ];
    }
    
    /**
     * Scan page for dynamic content
     * 
     * @param string $html Page HTML content
     * @param array $context Page context data
     * @return array Dynamic content analysis
     */
    public function scan_page($html, $context = []) {
        $this->benchmark->start('dynamic_scan');
        
        $results = [
            'is_cacheable' => true,
            'dynamic_elements' => [],
            'ajax_dependencies' => [],
            'personalization' => [],
            'cache_exclusions' => [],
            'recommendations' => []
        ];
        
        // Check for WooCommerce dynamic content
        if ($this->is_woocommerce_active()) {
            $woo_analysis = $this->analyze_woocommerce_content($html, $context);
            $results = array_merge_recursive($results, $woo_analysis);
        }
        
        // Check for user-specific content
        $user_analysis = $this->analyze_user_content($html, $context);
        $results = array_merge_recursive($results, $user_analysis);
        
        // Check for form nonces
        $nonce_analysis = $this->analyze_nonces($html);
        $results = array_merge_recursive($results, $nonce_analysis);
        
        // Check for AJAX endpoints
        $ajax_analysis = $this->analyze_ajax_usage($html);
        $results = array_merge_recursive($results, $ajax_analysis);
        
        // Check for dynamic media players
        $media_analysis = $this->analyze_media_players($html);
        $results = array_merge_recursive($results, $media_analysis);
        
        // Determine overall cacheability
        $results['is_cacheable'] = $this->determine_cacheability($results);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        $results['scan_time'] = $this->benchmark->end('dynamic_scan');
        
        return $results;
    }
    
    /**
     * Analyze WooCommerce dynamic content
     */
    private function analyze_woocommerce_content($html, $context) {
        $analysis = [
            'dynamic_elements' => [],
            'cache_exclusions' => []
        ];
        
        if (!function_exists('is_woocommerce')) {
            return $analysis;
        }
        
        // Cart fragments
        if (strpos($html, 'woocommerce-cart') !== false || strpos($html, 'cart-contents') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'woocommerce_cart',
                'reason' => 'Cart contents are user-specific and change frequently',
                'solution' => 'Use cart fragments API for dynamic loading'
            ];
            
            $analysis['cache_exclusions'][] = [
                'selector' => '.widget_shopping_cart',
                'method' => 'ajax_refresh'
            ];
        }
        
        // Checkout page
        if (is_checkout() || strpos($html, 'woocommerce-checkout') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'checkout_page',
                'reason' => 'Checkout must not be cached for security',
                'solution' => 'Exclude entire checkout page from cache'
            ];
            $analysis['is_cacheable'] = false;
        }
        
        // My Account pages
        if (is_account_page() || strpos($html, 'woocommerce-MyAccount') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'account_page',
                'reason' => 'Account pages contain personal information',
                'solution' => 'Exclude account pages from cache'
            ];
            $analysis['is_cacheable'] = false;
        }
        
        // TM Extra Product Options
        if (strpos($html, 'tm-extra-product-options') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'product_options',
                'reason' => 'Dynamic product options loaded via AJAX',
                'solution' => 'Cache page but refresh options via AJAX'
            ];
        }
        
        return $analysis;
    }
    
    /**
     * Analyze user-specific content
     */
    private function analyze_user_content($html, $context) {
        $analysis = [
            'personalization' => [],
            'cache_exclusions' => []
        ];
        
        // Check if user is logged in
        if (is_user_logged_in()) {
            // Admin bar
            if (strpos($html, 'wpadminbar') !== false) {
                $analysis['personalization'][] = [
                    'type' => 'admin_bar',
                    'impact' => 'low',
                    'solution' => 'Serve cached page and inject admin bar via JavaScript'
                ];
            }
            
            // User welcome messages
            if (preg_match('/Welcome\s+[A-Za-z0-9_]+|Hello\s+[A-Za-z0-9_]+/i', $html)) {
                $analysis['personalization'][] = [
                    'type' => 'welcome_message',
                    'impact' => 'medium',
                    'solution' => 'Use JavaScript to personalize cached content'
                ];
            }
            
            // User-specific data attributes
            if (preg_match('/data-user-id=["\'][0-9]+["\']/i', $html)) {
                $analysis['personalization'][] = [
                    'type' => 'user_data_attributes',
                    'impact' => 'high',
                    'solution' => 'Move user data to JavaScript variables'
                ];
            }
        }
        
        return $analysis;
    }
    
    /**
     * Analyze nonce usage
     */
    private function analyze_nonces($html) {
        $analysis = [
            'dynamic_elements' => [],
            'ajax_dependencies' => []
        ];
        
        // Find WordPress nonces
        preg_match_all('/name=["\']_wpnonce["\'].*?value=["\'](.*?)["\']/i', $html, $wp_nonces);
        preg_match_all('/var\s+\w+\s*=\s*["\'][a-f0-9]{10}["\']/i', $html, $js_nonces);
        
        $total_nonces = count($wp_nonces[0]) + count($js_nonces[0]);
        
        if ($total_nonces > 0) {
            $analysis['dynamic_elements'][] = [
                'type' => 'nonces',
                'count' => $total_nonces,
                'reason' => 'Nonces expire and must be refreshed',
                'solution' => 'Implement nonce refresh via AJAX or reduce cache TTL'
            ];
            
            // Track which forms use nonces
            if (strpos($html, 'wpcf7') !== false && $total_nonces > 0) {
                $analysis['ajax_dependencies'][] = 'contact_form_7_nonce_refresh';
            }
        }
        
        return $analysis;
    }
    
    /**
     * Analyze AJAX usage
     */
    private function analyze_ajax_usage($html) {
        $analysis = [
            'ajax_dependencies' => []
        ];
        
        // Check for AJAX URLs and actions
        if (strpos($html, 'admin-ajax.php') !== false) {
            preg_match_all('/action["\']?\s*:\s*["\'](.*?)["\']/i', $html, $actions);
            
            foreach ($actions[1] as $action) {
                $this->ajax_endpoints[] = $action;
                
                // Check if it's a known dynamic action
                foreach ($this->dynamic_patterns as $category => $patterns) {
                    foreach ($patterns as $pattern) {
                        if (isset($pattern['ajax_actions']) && in_array($action, $pattern['ajax_actions'])) {
                            $analysis['ajax_dependencies'][] = [
                                'action' => $action,
                                'category' => $category,
                                'cache_impact' => 'high'
                            ];
                        }
                    }
                }
            }
        }
        
        // Check for REST API usage
        if (strpos($html, 'wp-json') !== false) {
            $analysis['ajax_dependencies'][] = [
                'type' => 'rest_api',
                'cache_impact' => 'medium'
            ];
        }
        
        return $analysis;
    }
    
    /**
     * Analyze media players
     */
    private function analyze_media_players($html) {
        $analysis = [
            'dynamic_elements' => []
        ];
        
        // ZoomSounds players
        if (strpos($html, 'zoomsounds') !== false || strpos($html, 'audioplayer') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'audio_player',
                'plugin' => 'zoomsounds',
                'reason' => 'Dynamic audio loading and playback state',
                'solution' => 'Cache HTML but initialize players client-side'
            ];
        }
        
        // Video players
        if (strpos($html, 'video-js') !== false || strpos($html, 'wp-video') !== false) {
            $analysis['dynamic_elements'][] = [
                'type' => 'video_player',
                'reason' => 'Video players require dynamic initialization',
                'solution' => 'Lazy load video players after cache'
            ];
        }
        
        return $analysis;
    }
    
    /**
     * Determine overall cacheability
     */
    private function determine_cacheability($results) {
        // Pages that should never be cached
        $never_cache = ['checkout_page', 'account_page', 'cart_page'];
        
        foreach ($results['dynamic_elements'] as $element) {
            if (in_array($element['type'], $never_cache)) {
                return false;
            }
        }
        
        // High impact personalizations might affect cacheability
        foreach ($results['personalization'] as $personal) {
            if ($personal['impact'] === 'high' && !isset($personal['solution'])) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Generate optimization recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        if (!$results['is_cacheable']) {
            $recommendations[] = [
                'priority' => 'high',
                'type' => 'cache_exclusion',
                'message' => 'This page contains dynamic content that prevents caching',
                'action' => 'Add page to cache exclusion rules'
            ];
        }
        
        // Cart fragment recommendations
        if ($this->has_element_type($results['dynamic_elements'], 'woocommerce_cart')) {
            $recommendations[] = [
                'priority' => 'medium',
                'type' => 'cart_optimization',
                'message' => 'Cart contents can be loaded dynamically',
                'action' => 'Enable WooCommerce cart fragments and AJAX cart updates'
            ];
        }
        
        // Nonce handling
        if ($this->has_element_type($results['dynamic_elements'], 'nonces')) {
            $recommendations[] = [
                'priority' => 'medium',
                'type' => 'nonce_refresh',
                'message' => 'Forms contain nonces that expire',
                'action' => 'Implement AJAX nonce refresh or reduce cache TTL to 12 hours'
            ];
        }
        
        // User personalization
        if (!empty($results['personalization'])) {
            $recommendations[] = [
                'priority' => 'low',
                'type' => 'edge_side_includes',
                'message' => 'Page contains user-specific content',
                'action' => 'Consider Edge Side Includes or JavaScript personalization'
            ];
        }
        
        // Media player optimization
        if ($this->has_element_type($results['dynamic_elements'], 'audio_player')) {
            $recommendations[] = [
                'priority' => 'low',
                'type' => 'lazy_load_media',
                'message' => 'Media players can be initialized after page load',
                'action' => 'Implement lazy loading for audio/video players'
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Helper to check if element type exists
     */
    private function has_element_type($elements, $type) {
        foreach ($elements as $element) {
            if ($element['type'] === $type) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Check if WooCommerce is active
     */
    private function is_woocommerce_active() {
        return class_exists('WooCommerce');
    }
    
    /**
     * Get cache rules for current page
     */
    public function get_cache_rules($url = null) {
        $rules = [
            'cache_enabled' => true,
            'ttl' => 86400, // 24 hours default
            'vary_headers' => [],
            'exclusions' => [],
            'edge_rules' => []
        ];
        
        $url = $url ?: $_SERVER['REQUEST_URI'];
        
        // Check URL patterns
        $never_cache_patterns = [
            '/checkout',
            '/cart',
            '/my-account',
            '/wp-admin',
            '/wp-login.php'
        ];
        
        foreach ($never_cache_patterns as $pattern) {
            if (strpos($url, $pattern) !== false) {
                $rules['cache_enabled'] = false;
                return $rules;
            }
        }
        
        // Check cookies
        if (isset($_COOKIE['wordpress_logged_in_'])) {
            $rules['vary_headers'][] = 'Cookie';
            $rules['ttl'] = 3600; // 1 hour for logged-in users
        }
        
        // WooCommerce session
        if (isset($_COOKIE['wp_woocommerce_session_'])) {
            $rules['vary_headers'][] = 'Cookie';
            $rules['ttl'] = 1800; // 30 minutes for active sessions
        }
        
        return $rules;
    }
    
    /**
     * Generate cache key for current request
     */
    public function generate_cache_key($url = null, $params = []) {
        $url = $url ?: $_SERVER['REQUEST_URI'];
        
        $key_parts = [
            'url' => $url,
            'mobile' => wp_is_mobile() ? 'mobile' : 'desktop',
            'logged_in' => is_user_logged_in() ? 'user' : 'guest'
        ];
        
        // Add WooCommerce variations
        if ($this->is_woocommerce_active()) {
            if (WC()->cart && WC()->cart->get_cart_contents_count() > 0) {
                $key_parts['cart'] = 'has_items';
            }
            
            if (WC()->session && WC()->session->get_customer_id()) {
                $key_parts['customer'] = md5(WC()->session->get_customer_id());
            }
        }
        
        // Merge with custom params
        $key_parts = array_merge($key_parts, $params);
        
        return 'ipp_' . md5(serialize($key_parts));
    }
}