<?php
// File: ipp-performance-audit/modules/cache/class-cache-compatibility.php

/**
 * Cache system compatibility checker module
 */
class IPP_Cache_Compatibility {
    
    /**
     * Detected cache systems
     */
    private $cache_systems = array();
    
    /**
     * Cache conflicts
     */
    private $conflicts = array();
    
    /**
     * Cache effectiveness
     */
    private $cache_effectiveness = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->detect_cache_systems();
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        $loader->add_action('init', $this, 'analyze_cache_configuration', 999);
        $loader->add_action('wp_loaded', $this, 'test_cache_effectiveness', 999);
        $loader->add_filter('wp_cache_get', $this, 'track_cache_get', 10, 2);
        $loader->add_filter('wp_cache_set', $this, 'track_cache_set', 10, 3);
        $loader->add_action('shutdown', $this, 'analyze_cache_performance', 992);
    }
    
    /**
     * Detect cache systems
     */
    private function detect_cache_systems() {
        // Check for object cache
        if (wp_using_ext_object_cache()) {
            $this->cache_systems['object_cache'] = array(
                'type' => 'object',
                'active' => true,
                'drop_in' => $this->detect_object_cache_drop_in()
            );
        }
        
        // Check for page cache plugins
        $active_plugins = get_option('active_plugins', array());
        foreach ($active_plugins as $plugin) {
            if (IPP_Audit_Constants::is_cache_plugin($plugin)) {
                $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin);
                $this->cache_systems['page_cache'][] = array(
                    'name' => $plugin_data['Name'],
                    'file' => $plugin,
                    'type' => 'page'
                );
            }
        }
        
        // Check for WPEngine cache
        if (defined('WPE_APIKEY')) {
            $this->cache_systems['wpengine'] = array(
                'type' => 'hosting',
                'name' => 'WPEngine Cache',
                'features' => array(
                    'page_cache' => true,
                    'object_cache' => class_exists('WpeCommon'),
                    'cdn' => defined('WPE_CDN_DOMAIN'),
                    'nitropack' => $this->detect_wpengine_nitropack()
                )
            );
        }
        
        // Check for browser cache headers
        $this->cache_systems['browser_cache'] = $this->check_browser_cache_headers();
        
        // Check for CDN
        $this->cache_systems['cdn'] = $this->detect_cdn();
        
        // Check for database query cache
        $this->cache_systems['query_cache'] = $this->check_query_cache();
        
        // Check for transient cache
        $this->cache_systems['transient_cache'] = $this->analyze_transient_usage();
    }
    
    /**
     * Detect object cache drop-in
     */
    private function detect_object_cache_drop_in() {
        $drop_in_file = WP_CONTENT_DIR . '/object-cache.php';
        
        if (file_exists($drop_in_file)) {
            $content = file_get_contents($drop_in_file);
            
            // Detect type by content
            if (strpos($content, 'Redis') !== false) {
                return 'Redis';
            } elseif (strpos($content, 'Memcached') !== false) {
                return 'Memcached';
            } elseif (strpos($content, 'APCu') !== false) {
                return 'APCu';
            } elseif (strpos($content, 'WpeCommon') !== false) {
                return 'WPEngine';
            }
            
            return 'Unknown';
        }
        
        return false;
    }
    
    /**
     * Detect WPEngine NitroPack
     */
    private function detect_wpengine_nitropack() {
        // Check for NitroPack specific constants or classes
        return defined('NITROPACK_VERSION') || class_exists('NitroPack');
    }
    
    /**
     * Check browser cache headers
     */
    private function check_browser_cache_headers() {
        $headers = headers_list();
        $cache_control = null;
        $expires = null;
        $etag = null;
        
        foreach ($headers as $header) {
            if (stripos($header, 'cache-control:') === 0) {
                $cache_control = substr($header, 14);
            } elseif (stripos($header, 'expires:') === 0) {
                $expires = substr($header, 8);
            } elseif (stripos($header, 'etag:') === 0) {
                $etag = substr($header, 5);
            }
        }
        
        return array(
            'cache_control' => $cache_control,
            'expires' => $expires,
            'etag' => $etag,
            'configured' => $cache_control || $expires || $etag
        );
    }
    
    /**
     * Detect CDN
     */
    private function detect_cdn() {
        $cdn_info = array(
            'active' => false,
            'provider' => 'none'
        );
        
        // Check for common CDN plugins
        $cdn_plugins = array(
            'cdn-enabler/cdn-enabler.php' => 'CDN Enabler',
            'wp-cloudflare/cloudflare.php' => 'Cloudflare',
            'cloudflare/cloudflare.php' => 'Cloudflare',
            'wp-super-cache-cdn/wp-super-cache-cdn.php' => 'WP Super Cache CDN'
        );
        
        $active_plugins = get_option('active_plugins', array());
        foreach ($cdn_plugins as $plugin => $name) {
            if (in_array($plugin, $active_plugins)) {
                $cdn_info['active'] = true;
                $cdn_info['provider'] = $name;
                break;
            }
        }
        
        // Check for WPEngine CDN
        if (defined('WPE_CDN_DOMAIN')) {
            $cdn_info['active'] = true;
            $cdn_info['provider'] = 'WPEngine CDN';
            $cdn_info['domain'] = WPE_CDN_DOMAIN;
        }
        
        // Check if assets are served from different domain
        $site_host = parse_url(site_url(), PHP_URL_HOST);
        $content_host = parse_url(content_url(), PHP_URL_HOST);
        
        if ($site_host !== $content_host) {
            $cdn_info['active'] = true;
            if ($cdn_info['provider'] === 'none') {
                $cdn_info['provider'] = 'Custom CDN';
            }
            $cdn_info['content_domain'] = $content_host;
        }
        
        return $cdn_info;
    }
    
    /**
     * Check query cache
     */
    private function check_query_cache() {
        global $wpdb;
        
        $query_cache = array(
            'enabled' => false,
            'type' => 'none'
        );
        
        // Check MySQL query cache
        $result = $wpdb->get_row("SHOW VARIABLES LIKE 'query_cache_type'");
        if ($result && $result->Value !== 'OFF') {
            $query_cache['enabled'] = true;
            $query_cache['type'] = 'MySQL';
            
            // Get cache stats
            $stats = $wpdb->get_results("SHOW STATUS LIKE 'Qcache%'");
            foreach ($stats as $stat) {
                $query_cache['stats'][strtolower($stat->Variable_name)] = $stat->Value;
            }
        }
        
        return $query_cache;
    }
    
    /**
     * Analyze transient usage
     */
    private function analyze_transient_usage() {
        global $wpdb;
        
        // Count transients
        $transient_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_%' 
            AND option_name NOT LIKE '_transient_timeout_%'"
        );
        
        // Count expired transients
        $expired_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_timeout_%' 
            AND option_value < UNIX_TIMESTAMP()"
        );
        
        // Get size of transient data
        $transient_size = $wpdb->get_var(
            "SELECT SUM(LENGTH(option_value)) 
            FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_%'"
        );
        
        return array(
            'count' => $transient_count,
            'expired' => $expired_count,
            'size' => $transient_size,
            'size_formatted' => size_format($transient_size)
        );
    }
    
    /**
     * Analyze cache configuration
     */
    public function analyze_cache_configuration() {
        // Check for conflicts
        $this->detect_cache_conflicts();
        
        // Check cache configuration issues
        $this->check_cache_configuration();
        
        // Test cache headers
        $this->test_cache_headers();
    }
    
    /**
     * Detect cache conflicts
     */
    private function detect_cache_conflicts() {
        // Multiple page cache plugins
        if (isset($this->cache_systems['page_cache']) && count($this->cache_systems['page_cache']) > 1) {
            $this->conflicts[] = array(
                'type' => 'multiple_page_cache',
                'severity' => 'high',
                'plugins' => array_column($this->cache_systems['page_cache'], 'name'),
                'message' => 'Multiple page cache plugins detected. This can cause conflicts and performance issues.'
            );
        }
        
        // WPEngine with other cache plugins
        if (isset($this->cache_systems['wpengine']) && isset($this->cache_systems['page_cache'])) {
            $this->conflicts[] = array(
                'type' => 'wpengine_conflict',
                'severity' => 'medium',
                'message' => 'WPEngine has built-in caching. Additional cache plugins may conflict.'
            );
        }
        
        // No object cache with high traffic
        if (!isset($this->cache_systems['object_cache']) || !$this->cache_systems['object_cache']['active']) {
            global $wpdb;
            $query_count = get_num_queries();
            
            if ($query_count > 50) {
                $this->conflicts[] = array(
                    'type' => 'no_object_cache',
                    'severity' => 'medium',
                    'message' => sprintf('No object cache detected with %d queries. Consider enabling object caching.', $query_count)
                );
            }
        }
    }
    
    /**
     * Check cache configuration
     */
    private function check_cache_configuration() {
        $issues = array();
        
        // Check if WP_CACHE is defined
        if (!defined('WP_CACHE') || !WP_CACHE) {
            $issues[] = array(
                'type' => 'wp_cache_disabled',
                'severity' => 'medium',
                'message' => 'WP_CACHE is not enabled in wp-config.php'
            );
        }
        
        // Check browser cache configuration
        if (!$this->cache_systems['browser_cache']['configured']) {
            $issues[] = array(
                'type' => 'no_browser_cache',
                'severity' => 'low',
                'message' => 'Browser caching headers are not configured'
            );
        }
        
        // Check for expired transients
        if ($this->cache_systems['transient_cache']['expired'] > 100) {
            $issues[] = array(
                'type' => 'expired_transients',
                'severity' => 'low',
                'message' => sprintf('%d expired transients found. Clean up to improve database performance.', 
                    $this->cache_systems['transient_cache']['expired'])
            );
        }
        
        $this->conflicts = array_merge($this->conflicts, $issues);
    }
    
    /**
     * Test cache headers
     */
    private function test_cache_headers() {
        // This would normally make a test request to check headers
        // For now, we'll analyze current headers
        
        $headers = $this->cache_systems['browser_cache'];
        
        if ($headers['cache_control']) {
            // Parse cache-control header
            $directives = explode(',', $headers['cache_control']);
            $parsed = array();
            
            foreach ($directives as $directive) {
                $directive = trim($directive);
                if (strpos($directive, '=') !== false) {
                    list($key, $value) = explode('=', $directive, 2);
                    $parsed[trim($key)] = trim($value);
                } else {
                    $parsed[trim($directive)] = true;
                }
            }
            
            // Check for issues
            if (isset($parsed['no-cache']) || isset($parsed['no-store'])) {
                $this->conflicts[] = array(
                    'type' => 'cache_disabled',
                    'severity' => 'high',
                    'message' => 'Cache-Control header is set to no-cache or no-store'
                );
            }
            
            if (isset($parsed['max-age']) && $parsed['max-age'] < 3600) {
                $this->conflicts[] = array(
                    'type' => 'short_cache_time',
                    'severity' => 'low',
                    'message' => sprintf('Cache max-age is only %d seconds', $parsed['max-age'])
                );
            }
        }
    }
    
    /**
     * Test cache effectiveness
     */
    public function test_cache_effectiveness() {
        // Initialize tracking
        $this->cache_effectiveness = array(
            'hits' => 0,
            'misses' => 0,
            'sets' => 0,
            'deletes' => 0
        );
    }
    
    /**
     * Track cache get
     */
    public function track_cache_get($value, $key) {
        if ($value === false) {
            $this->cache_effectiveness['misses']++;
            
            IPP_Data_Store::save_cache_event(array(
                'cache_type' => 'object',
                'cache_key' => $key,
                'hit_miss' => 'miss'
            ));
        } else {
            $this->cache_effectiveness['hits']++;
            
            IPP_Data_Store::save_cache_event(array(
                'cache_type' => 'object',
                'cache_key' => $key,
                'hit_miss' => 'hit'
            ));
        }
        
        return $value;
    }
    
    /**
     * Track cache set
     */
    public function track_cache_set($value, $key, $group) {
        $this->cache_effectiveness['sets']++;
        return $value;
    }
    
    /**
     * Analyze cache performance
     */
    public function analyze_cache_performance() {
        $analysis = array(
            'cache_systems' => $this->cache_systems,
            'conflicts' => $this->conflicts,
            'effectiveness' => $this->calculate_effectiveness(),
            'recommendations' => $this->generate_cache_recommendations()
        );
        
        // Store analysis
        set_transient('ipp_audit_cache_analysis', $analysis, 300);
        
        // Save recommendations
        $this->save_cache_recommendations($analysis);
    }
    
    /**
     * Calculate cache effectiveness
     */
    private function calculate_effectiveness() {
        $total = $this->cache_effectiveness['hits'] + $this->cache_effectiveness['misses'];
        
        if ($total > 0) {
            $hit_rate = ($this->cache_effectiveness['hits'] / $total) * 100;
        } else {
            $hit_rate = 0;
        }
        
        return array(
            'hit_rate' => $hit_rate,
            'hits' => $this->cache_effectiveness['hits'],
            'misses' => $this->cache_effectiveness['misses'],
            'sets' => $this->cache_effectiveness['sets'],
            'total_requests' => $total
        );
    }
    
    /**
     * Generate cache recommendations
     */
    private function generate_cache_recommendations() {
        $recommendations = array();
        
        // Check for cache conflicts
        foreach ($this->conflicts as $conflict) {
            $recommendations[] = array(
                'type' => $conflict['type'],
                'severity' => $conflict['severity'],
                'message' => $conflict['message']
            );
        }
        
        // Check cache effectiveness
        $effectiveness = $this->calculate_effectiveness();
        if ($effectiveness['hit_rate'] < 50 && $effectiveness['total_requests'] > 10) {
            $recommendations[] = array(
                'type' => 'low_hit_rate',
                'severity' => 'medium',
                'message' => sprintf('Cache hit rate is only %.1f%%. Review cache configuration.', $effectiveness['hit_rate'])
            );
        }
        
        // Check for missing cache systems
        if (!isset($this->cache_systems['object_cache']) || !$this->cache_systems['object_cache']['active']) {
            $recommendations[] = array(
                'type' => 'no_object_cache',
                'severity' => 'high',
                'message' => 'No object cache detected. Enable Redis or Memcached for better performance.'
            );
        }
        
        if (!isset($this->cache_systems['page_cache']) || empty($this->cache_systems['page_cache'])) {
            if (!isset($this->cache_systems['wpengine'])) {
                $recommendations[] = array(
                    'type' => 'no_page_cache',
                    'severity' => 'high',
                    'message' => 'No page cache plugin detected. Install a caching plugin for better performance.'
                );
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Save cache recommendations
     */
    private function save_cache_recommendations($analysis) {
        foreach ($this->conflicts as $conflict) {
            if ($conflict['severity'] === 'high' || $conflict['severity'] === 'medium') {
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'cache_configuration',
                    'severity' => $conflict['severity'],
                    'title' => $this->get_conflict_title($conflict['type']),
                    'description' => $conflict['message'],
                    'impact_score' => $this->get_conflict_impact($conflict),
                    'fix_difficulty' => 'easy',
                    'data' => $conflict
                ));
            }
        }
        
        // Low cache hit rate
        $effectiveness = $this->calculate_effectiveness();
        if ($effectiveness['hit_rate'] < 50 && $effectiveness['total_requests'] > 10) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'cache_effectiveness',
                'severity' => 'medium',
                'title' => 'Low Cache Hit Rate',
                'description' => sprintf(
                    'Object cache hit rate is only %.1f%% (%d hits, %d misses). This indicates cache configuration issues.',
                    $effectiveness['hit_rate'],
                    $effectiveness['hits'],
                    $effectiveness['misses']
                ),
                'impact_score' => 100 - $effectiveness['hit_rate'],
                'fix_difficulty' => 'medium'
            ));
        }
    }
    
    /**
     * Get conflict title
     */
    private function get_conflict_title($type) {
        $titles = array(
            'multiple_page_cache' => 'Multiple Cache Plugins Conflict',
            'wpengine_conflict' => 'Cache Plugin Conflicts with WPEngine',
            'no_object_cache' => 'Object Cache Not Configured',
            'wp_cache_disabled' => 'WP_CACHE Constant Disabled',
            'no_browser_cache' => 'Browser Caching Not Configured',
            'expired_transients' => 'Expired Transients Need Cleanup',
            'cache_disabled' => 'Caching Disabled by Headers',
            'short_cache_time' => 'Short Cache Duration'
        );
        
        return isset($titles[$type]) ? $titles[$type] : 'Cache Configuration Issue';
    }
    
    /**
     * Get conflict impact score
     */
    private function get_conflict_impact($conflict) {
        switch ($conflict['severity']) {
            case 'high':
                return 80;
            case 'medium':
                return 50;
            case 'low':
                return 20;
            default:
                return 30;
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'cache_systems' => $this->cache_systems,
            'conflicts' => $this->conflicts,
            'effectiveness' => $this->calculate_effectiveness()
        );
    }
}