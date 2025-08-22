<?php
// File: ipp-performance-audit/modules/reporting/class-recommendations.php

/**
 * Optimization recommendations module
 */
class IPP_Recommendations {
    
    /**
     * Generated recommendations
     */
    private $recommendations = array();
    
    /**
     * Priority scores
     */
    private $priority_scores = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        // Initialize
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        $loader->add_action('ipp_audit_analyze_trends', $this, 'generate_recommendations');
        $loader->add_action('wp_ajax_ipp_get_recommendations', $this, 'ajax_get_recommendations');
        $loader->add_action('wp_ajax_ipp_resolve_recommendation', $this, 'ajax_resolve_recommendation');
    }
    
    /**
     * Generate recommendations
     */
    public function generate_recommendations() {
        // Clear old recommendations
        $this->recommendations = array();
        
        // Analyze different aspects
        $this->analyze_performance_metrics();
        $this->analyze_plugin_performance();
        $this->analyze_database_performance();
        $this->analyze_asset_optimization();
        $this->analyze_cache_configuration();
        $this->analyze_server_configuration();
        $this->analyze_code_quality();
        $this->analyze_security_performance();
        
        // Prioritize recommendations
        $this->prioritize_recommendations();
        
        // Save to database
        $this->save_recommendations();
    }
    
    /**
     * Analyze performance metrics
     */
    private function analyze_performance_metrics() {
        global $wpdb;
        
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Get average metrics for last 7 days
        $avg_metrics = $wpdb->get_row(
            "SELECT 
                AVG(total_load_time) as avg_load_time,
                MAX(total_load_time) as max_load_time,
                AVG(memory_peak) as avg_memory,
                MAX(memory_peak) as max_memory,
                AVG(query_count) as avg_queries,
                MAX(query_count) as max_queries
            FROM $metrics_table
            WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            ARRAY_A
        );
        
        // Load time recommendations
        if ($avg_metrics['avg_load_time'] > 3.0) {
            $this->recommendations[] = array(
                'type' => 'performance',
                'category' => 'load_time',
                'severity' => $avg_metrics['avg_load_time'] > 5.0 ? 'critical' : 'high',
                'title' => 'High Average Load Time',
                'description' => sprintf(
                    'Average page load time is %.2f seconds (max: %.2f). Target should be under 3 seconds.',
                    $avg_metrics['avg_load_time'],
                    $avg_metrics['max_load_time']
                ),
                'impact_score' => min(100, $avg_metrics['avg_load_time'] * 20),
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Enable page caching',
                    'Optimize database queries',
                    'Reduce plugin count',
                    'Implement CDN',
                    'Optimize images and assets'
                ),
                'estimated_improvement' => '40-60% reduction in load time'
            );
        }
        
        // Memory usage recommendations
        if ($avg_metrics['avg_memory'] > 128) {
            $this->recommendations[] = array(
                'type' => 'performance',
                'category' => 'memory',
                'severity' => $avg_metrics['avg_memory'] > 256 ? 'critical' : 'high',
                'title' => 'High Memory Usage',
                'description' => sprintf(
                    'Average memory usage is %.2fMB (max: %.2fMB). This may cause out-of-memory errors.',
                    $avg_metrics['avg_memory'],
                    $avg_metrics['max_memory']
                ),
                'impact_score' => min(100, ($avg_metrics['avg_memory'] / 256) * 100),
                'fix_difficulty' => 'hard',
                'solution' => array(
                    'Increase PHP memory limit',
                    'Optimize plugin memory usage',
                    'Implement object caching',
                    'Review and optimize custom code',
                    'Consider upgrading hosting'
                ),
                'estimated_improvement' => '30-50% memory reduction'
            );
        }
        
        // Query count recommendations
        if ($avg_metrics['avg_queries'] > 100) {
            $this->recommendations[] = array(
                'type' => 'performance',
                'category' => 'database',
                'severity' => $avg_metrics['avg_queries'] > 200 ? 'high' : 'medium',
                'title' => 'Excessive Database Queries',
                'description' => sprintf(
                    'Pages average %d queries (max: %d). This impacts performance significantly.',
                    $avg_metrics['avg_queries'],
                    $avg_metrics['max_queries']
                ),
                'impact_score' => min(100, $avg_metrics['avg_queries'] / 2),
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Enable object caching (Redis/Memcached)',
                    'Implement query caching',
                    'Optimize database indexes',
                    'Review plugin database usage',
                    'Use transients for expensive queries'
                ),
                'estimated_improvement' => '50-70% query reduction'
            );
        }
    }
    
    /**
     * Analyze plugin performance
     */
    private function analyze_plugin_performance() {
        $plugin_impact = IPP_Data_Aggregator::calculate_plugin_impact();
        
        foreach ($plugin_impact as $plugin) {
            // Slow loading plugins
            if ($plugin['avg_load_time'] > 0.5) {
                $this->recommendations[] = array(
                    'type' => 'plugin',
                    'category' => 'performance',
                    'severity' => $plugin['avg_load_time'] > 1.0 ? 'high' : 'medium',
                    'plugin_name' => $plugin['plugin_name'],
                    'title' => sprintf('Slow Plugin: %s', $plugin['plugin_name']),
                    'description' => sprintf(
                        'Plugin "%s" takes %.2f seconds to load on average.',
                        $plugin['plugin_name'],
                        $plugin['avg_load_time']
                    ),
                    'impact_score' => $plugin['impact_score'],
                    'fix_difficulty' => 'medium',
                    'solution' => array(
                        'Update plugin to latest version',
                        'Check plugin configuration',
                        'Consider alternative plugins',
                        'Contact plugin support',
                        'Implement conditional loading'
                    ),
                    'estimated_improvement' => sprintf('%.2f second reduction', $plugin['avg_load_time'] * 0.5)
                );
            }
            
            // Memory intensive plugins
            if ($plugin['avg_memory_impact'] > 10485760) { // 10MB
                $this->recommendations[] = array(
                    'type' => 'plugin',
                    'category' => 'memory',
                    'severity' => $plugin['avg_memory_impact'] > 52428800 ? 'high' : 'medium',
                    'plugin_name' => $plugin['plugin_name'],
                    'title' => sprintf('Memory Intensive Plugin: %s', $plugin['plugin_name']),
                    'description' => sprintf(
                        'Plugin "%s" uses %.2fMB of memory on average.',
                        $plugin['plugin_name'],
                        $plugin['avg_memory_impact'] / 1048576
                    ),
                    'impact_score' => min(100, ($plugin['avg_memory_impact'] / 1048576) / 2),
                    'fix_difficulty' => 'hard',
                    'solution' => array(
                        'Review plugin settings',
                        'Limit plugin functionality',
                        'Find lighter alternative',
                        'Optimize plugin database usage'
                    ),
                    'estimated_improvement' => '30-50% memory reduction'
                );
            }
        }
        
        // Check for plugin conflicts
        $this->check_plugin_conflicts();
        
        // Check for unnecessary plugins
        $this->check_unnecessary_plugins();
    }
    
    /**
     * Check plugin conflicts
     */
    private function check_plugin_conflicts() {
        $active_plugins = get_option('active_plugins', array());
        $cache_plugins = array();
        $seo_plugins = array();
        $security_plugins = array();
        
        foreach ($active_plugins as $plugin) {
            if (IPP_Audit_Constants::is_cache_plugin($plugin)) {
                $cache_plugins[] = $plugin;
            }
            
            if (strpos(strtolower($plugin), 'seo') !== false) {
                $seo_plugins[] = $plugin;
            }
            
            if (strpos(strtolower($plugin), 'security') !== false || 
                strpos(strtolower($plugin), 'wordfence') !== false ||
                strpos(strtolower($plugin), 'sucuri') !== false) {
                $security_plugins[] = $plugin;
            }
        }
        
        // Multiple cache plugins
        if (count($cache_plugins) > 1) {
            $this->recommendations[] = array(
                'type' => 'conflict',
                'category' => 'plugin',
                'severity' => 'high',
                'title' => 'Multiple Cache Plugins Detected',
                'description' => 'Having multiple cache plugins can cause conflicts and degrade performance.',
                'impact_score' => 80,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Keep only one cache plugin',
                    'Recommended: ' . IPP_Audit_Constants::CACHE_PLUGINS[$cache_plugins[0]]
                ),
                'plugins_involved' => $cache_plugins
            );
        }
        
        // Multiple SEO plugins
        if (count($seo_plugins) > 1) {
            $this->recommendations[] = array(
                'type' => 'conflict',
                'category' => 'plugin',
                'severity' => 'medium',
                'title' => 'Multiple SEO Plugins Detected',
                'description' => 'Multiple SEO plugins can duplicate functionality and slow down your site.',
                'impact_score' => 60,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Keep only one SEO plugin',
                    'Migrate settings before deactivating'
                ),
                'plugins_involved' => $seo_plugins
            );
        }
    }
    
    /**
     * Check unnecessary plugins
     */
    private function check_unnecessary_plugins() {
        $active_plugins = get_option('active_plugins', array());
        
        // Check for development plugins on production
        $dev_plugins = array(
            'query-monitor/query-monitor.php',
            'debug-bar/debug-bar.php',
            'developer/developer.php',
            'theme-check/theme-check.php'
        );
        
        $found_dev_plugins = array_intersect($active_plugins, $dev_plugins);
        
        if (!empty($found_dev_plugins) && !defined('WP_DEBUG')) {
            $this->recommendations[] = array(
                'type' => 'optimization',
                'category' => 'plugin',
                'severity' => 'medium',
                'title' => 'Development Plugins on Production',
                'description' => 'Development/debugging plugins are active on a production site.',
                'impact_score' => 40,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Deactivate development plugins on production',
                    'Use these plugins only on staging/development'
                ),
                'plugins_involved' => $found_dev_plugins
            );
        }
        
        // Check for inactive functionality
        if (count($active_plugins) > 30) {
            $this->recommendations[] = array(
                'type' => 'optimization',
                'category' => 'plugin',
                'severity' => 'medium',
                'title' => 'Too Many Active Plugins',
                'description' => sprintf('%d plugins are active. Each plugin adds overhead.', count($active_plugins)),
                'impact_score' => min(100, count($active_plugins) * 2),
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Audit plugin usage',
                    'Deactivate unused plugins',
                    'Combine functionality where possible',
                    'Consider custom development for simple features'
                )
            );
        }
    }
    
    /**
     * Analyze database performance
     */
    private function analyze_database_performance() {
        global $wpdb;
        
        // Check for slow queries
        $slow_queries = IPP_Data_Aggregator::analyze_slow_queries();
        
        if (count($slow_queries) > 0) {
            $slowest = $slow_queries[0];
            
            $this->recommendations[] = array(
                'type' => 'database',
                'category' => 'performance',
                'severity' => $slowest['avg_time'] > 1.0 ? 'high' : 'medium',
                'title' => 'Slow Database Queries',
                'description' => sprintf(
                    'Found %d slow queries. Slowest query takes %.2f seconds on average.',
                    count($slow_queries),
                    $slowest['avg_time']
                ),
                'impact_score' => min(100, count($slow_queries) * 10),
                'fix_difficulty' => 'hard',
                'solution' => array(
                    'Add database indexes',
                    'Optimize query structure',
                    'Implement query caching',
                    'Review plugin database usage'
                ),
                'queries' => array_slice($slow_queries, 0, 5)
            );
        }
        
        // Check database size
        $this->check_database_size();
        
        // Check for missing indexes
        $this->check_missing_indexes();
    }
    
    /**
     * Check database size
     */
    private function check_database_size() {
        global $wpdb;
        
        $db_size = $wpdb->get_var(
            "SELECT SUM(data_length + index_length) 
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()"
        );
        
        if ($db_size > 1073741824) { // 1GB
            $this->recommendations[] = array(
                'type' => 'database',
                'category' => 'maintenance',
                'severity' => $db_size > 5368709120 ? 'high' : 'medium',
                'title' => 'Large Database Size',
                'description' => sprintf('Database size is %s. Large databases impact performance.', size_format($db_size)),
                'impact_score' => min(100, ($db_size / 1073741824) * 10),
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Clean up post revisions',
                    'Remove spam comments',
                    'Optimize database tables',
                    'Clean transient data',
                    'Archive old data'
                )
            );
        }
        
        // Check specific tables
        $large_tables = $wpdb->get_results(
            "SELECT 
                table_name,
                table_rows,
                data_length + index_length as size
            FROM information_schema.TABLES
            WHERE table_schema = DATABASE()
            AND data_length + index_length > 104857600
            ORDER BY size DESC
            LIMIT 5",
            ARRAY_A
        );
        
        foreach ($large_tables as $table) {
            if (strpos($table['table_name'], 'audit') === false) { // Skip our own tables
                $this->recommendations[] = array(
                    'type' => 'database',
                    'category' => 'optimization',
                    'severity' => 'low',
                    'title' => sprintf('Large Table: %s', $table['table_name']),
                    'description' => sprintf(
                        'Table %s has %s rows and is %s in size.',
                        $table['table_name'],
                        number_format($table['table_rows']),
                        size_format($table['size'])
                    ),
                    'impact_score' => min(100, ($table['size'] / 104857600) * 10),
                    'fix_difficulty' => 'medium',
                    'solution' => array(
                        'Optimize table',
                        'Archive old data',
                        'Add appropriate indexes',
                        'Consider partitioning'
                    )
                );
            }
        }
    }
    
    /**
     * Check missing indexes
     */
    private function check_missing_indexes() {
        global $wpdb;
        
        // Check for common missing indexes
        $tables_to_check = array(
            $wpdb->postmeta => array('meta_key', 'meta_value(20)'),
            $wpdb->usermeta => array('meta_key', 'meta_value(20)'),
            $wpdb->options => array('autoload')
        );
        
        foreach ($tables_to_check as $table => $columns) {
            foreach ($columns as $column) {
                $index_exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) 
                    FROM information_schema.STATISTICS 
                    WHERE table_schema = DATABASE() 
                    AND table_name = %s 
                    AND column_name = %s",
                    $table,
                    str_replace('(20)', '', $column)
                ));
                
                if (!$index_exists) {
                    $this->recommendations[] = array(
                        'type' => 'database',
                        'category' => 'index',
                        'severity' => 'medium',
                        'title' => sprintf('Missing Index on %s.%s', $table, $column),
                        'description' => sprintf(
                            'Adding an index on %s.%s could improve query performance.',
                            $table,
                            $column
                        ),
                        'impact_score' => 30,
                        'fix_difficulty' => 'easy',
                        'solution' => array(
                            sprintf('CREATE INDEX idx_%s ON %s (%s)', 
                                str_replace('(20)', '', $column), 
                                $table, 
                                $column
                            )
                        )
                    );
                }
            }
        }
    }
    
    /**
     * Analyze asset optimization
     */
    private function analyze_asset_optimization() {
        global $wpdb;
        
        $assets_table = $wpdb->prefix . 'ipp_audit_assets';
        
        // Check for unminified assets
        $unminified = $wpdb->get_var(
            "SELECT COUNT(*) FROM $assets_table 
            WHERE (asset_type = 'js' OR asset_type = 'css') 
            AND src NOT LIKE '%.min.%'
            AND is_external = 0"
        );
        
        if ($unminified > 5) {
            $this->recommendations[] = array(
                'type' => 'assets',
                'category' => 'optimization',
                'severity' => 'medium',
                'title' => 'Unminified Assets',
                'description' => sprintf('%d CSS/JS files are not minified.', $unminified),
                'impact_score' => min(100, $unminified * 5),
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Enable asset minification',
                    'Use a performance plugin like Autoptimize',
                    'Minify files during build process'
                )
            );
        }
        
        // Check for render-blocking resources
        $render_blocking = $wpdb->get_var(
            "SELECT COUNT(*) FROM $assets_table 
            WHERE is_render_blocking = 1"
        );
        
        if ($render_blocking > 5) {
            $this->recommendations[] = array(
                'type' => 'assets',
                'category' => 'performance',
                'severity' => 'high',
                'title' => 'Render-Blocking Resources',
                'description' => sprintf('%d resources block page rendering.', $render_blocking),
                'impact_score' => min(100, $render_blocking * 8),
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Defer non-critical JavaScript',
                    'Inline critical CSS',
                    'Use async/defer attributes',
                    'Load scripts in footer'
                )
            );
        }
    }
    
    /**
     * Analyze cache configuration
     */
    private function analyze_cache_configuration() {
        // Check if caching is enabled
        if (!defined('WP_CACHE') || !WP_CACHE) {
            $this->recommendations[] = array(
                'type' => 'cache',
                'category' => 'configuration',
                'severity' => 'high',
                'title' => 'Page Caching Not Enabled',
                'description' => 'WP_CACHE is not defined or disabled in wp-config.php',
                'impact_score' => 90,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    "Add define('WP_CACHE', true); to wp-config.php",
                    'Install and configure a cache plugin',
                    'Clear cache after enabling'
                )
            );
        }
        
        // Check for object cache
        if (!wp_using_ext_object_cache()) {
            $this->recommendations[] = array(
                'type' => 'cache',
                'category' => 'performance',
                'severity' => 'high',
                'title' => 'No Object Cache',
                'description' => 'No persistent object cache detected (Redis/Memcached)',
                'impact_score' => 70,
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Install Redis or Memcached',
                    'Install object cache drop-in',
                    'Configure cache settings'
                )
            );
        }
    }
    
    /**
     * Analyze server configuration
     */
    private function analyze_server_configuration() {
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            $this->recommendations[] = array(
                'type' => 'server',
                'category' => 'configuration',
                'severity' => 'high',
                'title' => 'Outdated PHP Version',
                'description' => sprintf('PHP %s is outdated. PHP 7.4+ offers significant performance improvements.', PHP_VERSION),
                'impact_score' => 80,
                'fix_difficulty' => 'medium',
                'solution' => array(
                    'Upgrade to PHP 8.0 or higher',
                    'Test compatibility before upgrading',
                    'Update plugins and themes first'
                )
            );
        }
        
        // Check memory limit
        $memory_limit = $this->convert_to_bytes(ini_get('memory_limit'));
        if ($memory_limit < 268435456) { // 256MB
            $this->recommendations[] = array(
                'type' => 'server',
                'category' => 'configuration',
                'severity' => 'medium',
                'title' => 'Low PHP Memory Limit',
                'description' => sprintf('PHP memory limit is %s. Recommended: 256MB or higher.', ini_get('memory_limit')),
                'impact_score' => 50,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Increase memory_limit in php.ini',
                    "Or add define('WP_MEMORY_LIMIT', '256M'); to wp-config.php"
                )
            );
        }
    }
    
    /**
     * Analyze code quality
     */
    private function analyze_code_quality() {
        // Check for debug mode in production
        if (defined('WP_DEBUG') && WP_DEBUG && !defined('WP_DEBUG_DISPLAY')) {
            $this->recommendations[] = array(
                'type' => 'code',
                'category' => 'configuration',
                'severity' => 'medium',
                'title' => 'Debug Mode Enabled',
                'description' => 'WP_DEBUG is enabled which can impact performance.',
                'impact_score' => 30,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    "Set define('WP_DEBUG', false); in wp-config.php",
                    'Or use WP_DEBUG_DISPLAY false for logging only'
                )
            );
        }
    }
    
    /**
     * Analyze security performance
     */
    private function analyze_security_performance() {
        // Check for XML-RPC
        if (!defined('XMLRPC_REQUEST')) {
            $this->recommendations[] = array(
                'type' => 'security',
                'category' => 'performance',
                'severity' => 'low',
                'title' => 'XML-RPC Enabled',
                'description' => 'XML-RPC can be targeted by attacks and impact performance.',
                'impact_score' => 20,
                'fix_difficulty' => 'easy',
                'solution' => array(
                    'Disable XML-RPC if not needed',
                    'Use a security plugin to block XML-RPC',
                    'Add filters to disable XML-RPC'
                )
            );
        }
    }
    
    /**
     * Prioritize recommendations
     */
    private function prioritize_recommendations() {
        // Calculate priority scores
        foreach ($this->recommendations as &$rec) {
            $priority = 0;
            
            // Impact score (0-100)
            $priority += $rec['impact_score'];
            
            // Severity multiplier
            switch ($rec['severity']) {
                case 'critical':
                    $priority *= 2;
                    break;
                case 'high':
                    $priority *= 1.5;
                    break;
                case 'medium':
                    $priority *= 1;
                    break;
                case 'low':
                    $priority *= 0.5;
                    break;
            }
            
            // Difficulty modifier
            switch ($rec['fix_difficulty']) {
                case 'easy':
                    $priority += 20;
                    break;
                case 'medium':
                    $priority += 10;
                    break;
                case 'hard':
                    $priority += 0;
                    break;
            }
            
            $rec['priority_score'] = $priority;
        }
        
        // Sort by priority
        usort($this->recommendations, function($a, $b) {
            return $b['priority_score'] - $a['priority_score'];
        });
    }
    
    /**
     * Save recommendations
     */
    private function save_recommendations() {
        foreach ($this->recommendations as $rec) {
            IPP_Data_Store::save_recommendation(array(
                'type' => $rec['type'],
                'severity' => $rec['severity'],
                'plugin_name' => isset($rec['plugin_name']) ? $rec['plugin_name'] : null,
                'title' => $rec['title'],
                'description' => $rec['description'],
                'impact_score' => $rec['impact_score'],
                'fix_difficulty' => $rec['fix_difficulty'],
                'data' => $rec
            ));
        }
    }
    
    /**
     * Convert to bytes
     */
    private function convert_to_bytes($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value)-1]);
        $value = (int)$value;
        
        switch($last) {
            case 'g':
                $value *= 1024;
            case 'm':
                $value *= 1024;
            case 'k':
                $value *= 1024;
        }
        
        return $value;
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return $this->recommendations;
    }
}