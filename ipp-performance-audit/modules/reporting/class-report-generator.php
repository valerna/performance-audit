<?php
/**
 * Report Generator Class
 *
 * Generates comprehensive performance audit reports
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Reporting
 */

namespace IPP_Performance_Audit\Modules\Reporting;

use IPP_Performance_Audit\Modules\Reporting\Trend_Analyzer;
use IPP_Performance_Audit\Modules\Reporting\Recommendations;

class Report_Generator {
    
    /**
     * Report types
     */
    const REPORT_SUMMARY = 'summary';
    const REPORT_DETAILED = 'detailed';
    const REPORT_PLUGIN = 'plugin';
    const REPORT_ASSET = 'asset';
    const REPORT_DATABASE = 'database';
    const REPORT_FULL = 'full';
    
    /**
     * Database instance
     *
     * @var \wpdb
     */
    private $db;
    
    /**
     * Table prefix
     *
     * @var string
     */
    private $table_prefix;
    
    /**
     * Trend analyzer instance
     *
     * @var Trend_Analyzer
     */
    private $trend_analyzer;
    
    /**
     * Recommendations engine
     *
     * @var Recommendations
     */
    private $recommendations;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->db = $wpdb;
        $this->table_prefix = $wpdb->prefix . 'ipp_audit_';
        
        $this->trend_analyzer = new Trend_Analyzer();
        $this->recommendations = new Recommendations();
    }
    
    /**
     * Generate report
     *
     * @param string $type Report type
     * @param array $options Report options
     * @return array
     */
    public function generate_report($type = self::REPORT_FULL, $options = []) {
        $report = [
            'type' => $type,
            'generated_at' => current_time('mysql'),
            'site_info' => $this->get_site_info(),
            'environment' => $this->get_environment_info()
        ];
        
        switch ($type) {
            case self::REPORT_SUMMARY:
                $report['data'] = $this->generate_summary_report($options);
                break;
                
            case self::REPORT_DETAILED:
                $report['data'] = $this->generate_detailed_report($options);
                break;
                
            case self::REPORT_PLUGIN:
                $report['data'] = $this->generate_plugin_report($options);
                break;
                
            case self::REPORT_ASSET:
                $report['data'] = $this->generate_asset_report($options);
                break;
                
            case self::REPORT_DATABASE:
                $report['data'] = $this->generate_database_report($options);
                break;
                
            case self::REPORT_FULL:
            default:
                $report['data'] = $this->generate_full_report($options);
                break;
        }
        
        // Add recommendations
        $report['recommendations'] = $this->recommendations->generate($report['data']);
        
        // Calculate overall score
        $report['score'] = $this->calculate_overall_score($report['data']);
        
        // Save report
        $this->save_report($report);
        
        return $report;
    }
    
    /**
     * Generate summary report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_summary_report($options) {
        return [
            'overview' => $this->get_performance_overview(),
            'key_metrics' => $this->get_key_metrics(),
            'top_issues' => $this->get_top_issues(5),
            'recent_changes' => $this->get_recent_changes()
        ];
    }
    
    /**
     * Generate detailed report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_detailed_report($options) {
        return [
            'performance_metrics' => $this->get_detailed_metrics(),
            'plugin_analysis' => $this->analyze_all_plugins(),
            'asset_analysis' => $this->analyze_all_assets(),
            'database_analysis' => $this->analyze_database(),
            'page_analysis' => $this->analyze_pages(),
            'trends' => $this->trend_analyzer->generate_trend_report()
        ];
    }
    
    /**
     * Generate plugin report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_plugin_report($options) {
        $plugin_slug = $options['plugin'] ?? null;
        
        if ($plugin_slug) {
            return $this->analyze_single_plugin($plugin_slug);
        }
        
        return [
            'plugins' => $this->analyze_all_plugins(),
            'impact_ranking' => $this->rank_plugins_by_impact(),
            'conflicts' => $this->detect_plugin_conflicts(),
            'duplicates' => $this->find_duplicate_functionality(),
            'recommendations' => $this->get_plugin_recommendations()
        ];
    }
    
    /**
     * Generate asset report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_asset_report($options) {
        return [
            'css' => $this->analyze_css_assets(),
            'javascript' => $this->analyze_js_assets(),
            'images' => $this->analyze_image_assets(),
            'fonts' => $this->analyze_font_assets(),
            'critical_path' => $this->analyze_critical_path(),
            'duplicates' => $this->find_duplicate_assets(),
            'optimization_opportunities' => $this->find_asset_optimizations()
        ];
    }
    
    /**
     * Generate database report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_database_report($options) {
        return [
            'query_analysis' => $this->analyze_queries(),
            'slow_queries' => $this->get_slow_queries(),
            'table_analysis' => $this->analyze_tables(),
            'index_recommendations' => $this->recommend_indexes(),
            'cleanup_opportunities' => $this->find_cleanup_opportunities()
        ];
    }
    
    /**
     * Generate full report
     *
     * @param array $options Options
     * @return array
     */
    private function generate_full_report($options) {
        return [
            'summary' => $this->generate_summary_report($options),
            'plugins' => $this->generate_plugin_report($options),
            'assets' => $this->generate_asset_report($options),
            'database' => $this->generate_database_report($options),
            'detailed' => $this->generate_detailed_report($options)
        ];
    }
    
    /**
     * Get site information
     *
     * @return array
     */
    private function get_site_info() {
        return [
            'url' => get_site_url(),
            'name' => get_bloginfo('name'),
            'wordpress_version' => get_bloginfo('version'),
            'theme' => wp_get_theme()->get('Name'),
            'active_plugins' => count(get_option('active_plugins', [])),
            'multisite' => is_multisite()
        ];
    }
    
    /**
     * Get environment information
     *
     * @return array
     */
    private function get_environment_info() {
        global $wp_version;
        
        return [
            'php_version' => PHP_VERSION,
            'mysql_version' => $this->db->db_version(),
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'wp_memory_limit' => WP_MEMORY_LIMIT,
            'wp_max_memory_limit' => WP_MAX_MEMORY_LIMIT,
            'wp_debug' => WP_DEBUG,
            'wp_cache' => WP_CACHE
        ];
    }
    
    /**
     * Get performance overview
     *
     * @return array
     */
    private function get_performance_overview() {
        $sql = "SELECT 
                AVG(load_time) as avg_load_time,
                MAX(load_time) as max_load_time,
                MIN(load_time) as min_load_time,
                AVG(memory_usage) as avg_memory,
                AVG(query_count) as avg_queries,
                COUNT(*) as total_requests
            FROM {$this->table_prefix}page_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        
        $overview = $this->db->get_row($sql, ARRAY_A);
        
        // Add comparisons
        $overview['comparison'] = $this->get_period_comparison();
        
        return $overview;
    }
    
    /**
     * Get key metrics
     *
     * @return array
     */
    private function get_key_metrics() {
        return [
            'lighthouse_score' => $this->get_lighthouse_score(),
            'ttfb' => $this->get_ttfb(),
            'fcp' => $this->get_fcp(),
            'lcp' => $this->get_lcp(),
            'cls' => $this->get_cls(),
            'fid' => $this->get_fid(),
            'total_blocking_time' => $this->get_total_blocking_time()
        ];
    }
    
    /**
     * Get top issues
     *
     * @param int $limit Limit
     * @return array
     */
    private function get_top_issues($limit = 5) {
        $issues = [];
        
        // Slow plugins
        $slow_plugins = $this->get_slow_plugins($limit);
        foreach ($slow_plugins as $plugin) {
            $issues[] = [
                'type' => 'plugin',
                'severity' => 'high',
                'title' => "Slow plugin: {$plugin['name']}",
                'impact' => "{$plugin['load_time']}s load time",
                'recommendation' => 'Optimize or replace this plugin'
            ];
        }
        
        // Large assets
        $large_assets = $this->get_large_assets($limit);
        foreach ($large_assets as $asset) {
            $issues[] = [
                'type' => 'asset',
                'severity' => 'medium',
                'title' => "Large asset: " . basename($asset['url']),
                'impact' => $this->format_bytes($asset['size']),
                'recommendation' => 'Compress or optimize this asset'
            ];
        }
        
        // Slow queries
        $slow_queries = $this->get_slow_queries($limit);
        foreach ($slow_queries as $query) {
            $issues[] = [
                'type' => 'database',
                'severity' => 'high',
                'title' => 'Slow database query',
                'impact' => "{$query['duration']}s execution time",
                'recommendation' => 'Optimize query or add indexes'
            ];
        }
        
        // Sort by severity and limit
        usort($issues, function($a, $b) {
            $severity_order = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
            return $severity_order[$a['severity']] - $severity_order[$b['severity']];
        });
        
        return array_slice($issues, 0, $limit);
    }
    
    /**
     * Analyze all plugins
     *
     * @return array
     */
    private function analyze_all_plugins() {
        $sql = "SELECT 
                plugin_slug,
                plugin_name,
                AVG(load_time) as avg_load_time,
                AVG(memory_usage) as avg_memory,
                COUNT(DISTINCT hook_name) as hook_count,
                COUNT(*) as execution_count
            FROM {$this->table_prefix}plugin_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY plugin_slug, plugin_name
            ORDER BY avg_load_time DESC";
        
        $plugins = $this->db->get_results($sql, ARRAY_A);
        
        // Add additional analysis for each plugin
        foreach ($plugins as &$plugin) {
            $plugin['impact_score'] = $this->calculate_plugin_impact($plugin);
            $plugin['trends'] = $this->trend_analyzer->get_plugin_trends($plugin['plugin_slug']);
            $plugin['hooks'] = $this->get_plugin_hooks($plugin['plugin_slug']);
            $plugin['conflicts'] = $this->check_plugin_conflicts($plugin['plugin_slug']);
        }
        
        return $plugins;
    }
    
    /**
     * Analyze single plugin
     *
     * @param string $plugin_slug Plugin slug
     * @return array
     */
    private function analyze_single_plugin($plugin_slug) {
        $sql = $this->db->prepare(
            "SELECT 
                plugin_name,
                hook_name,
                AVG(load_time) as avg_load_time,
                MAX(load_time) as max_load_time,
                MIN(load_time) as min_load_time,
                AVG(memory_usage) as avg_memory,
                COUNT(*) as execution_count
            FROM {$this->table_prefix}plugin_metrics
            WHERE plugin_slug = %s
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY plugin_name, hook_name
            ORDER BY avg_load_time DESC",
            $plugin_slug
        );
        
        $hooks = $this->db->get_results($sql, ARRAY_A);
        
        return [
            'plugin' => $plugin_slug,
            'hooks' => $hooks,
            'total_impact' => array_sum(array_column($hooks, 'avg_load_time')),
            'memory_impact' => array_sum(array_column($hooks, 'avg_memory')),
            'trends' => $this->trend_analyzer->get_plugin_trends($plugin_slug),
            'recommendations' => $this->recommendations->get_plugin_recommendations($plugin_slug)
        ];
    }
    
    /**
     * Analyze CSS assets
     *
     * @return array
     */
    private function analyze_css_assets() {
        $sql = "SELECT 
                asset_url,
                plugin_name,
                AVG(load_time) as avg_load_time,
                AVG(file_size) as avg_size,
                is_critical,
                is_render_blocking,
                COUNT(*) as load_count
            FROM {$this->table_prefix}asset_metrics
            WHERE asset_type = 'css'
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY asset_url, plugin_name, is_critical, is_render_blocking
            ORDER BY avg_load_time DESC";
        
        $assets = $this->db->get_results($sql, ARRAY_A);
        
        return [
            'total_css_files' => count($assets),
            'total_size' => array_sum(array_column($assets, 'avg_size')),
            'render_blocking' => array_filter($assets, function($a) { return $a['is_render_blocking']; }),
            'critical' => array_filter($assets, function($a) { return $a['is_critical']; }),
            'by_plugin' => $this->group_assets_by_plugin($assets),
            'optimization_potential' => $this->calculate_css_optimization_potential($assets)
        ];
    }
    
    /**
     * Analyze JavaScript assets
     *
     * @return array
     */
    private function analyze_js_assets() {
        $sql = "SELECT 
                asset_url,
                plugin_name,
                AVG(load_time) as avg_load_time,
                AVG(file_size) as avg_size,
                is_async,
                is_defer,
                is_render_blocking,
                COUNT(*) as load_count
            FROM {$this->table_prefix}asset_metrics
            WHERE asset_type = 'js'
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY asset_url, plugin_name, is_async, is_defer, is_render_blocking
            ORDER BY avg_load_time DESC";
        
        $assets = $this->db->get_results($sql, ARRAY_A);
        
        return [
            'total_js_files' => count($assets),
            'total_size' => array_sum(array_column($assets, 'avg_size')),
            'render_blocking' => array_filter($assets, function($a) { return $a['is_render_blocking']; }),
            'async' => array_filter($assets, function($a) { return $a['is_async']; }),
            'defer' => array_filter($assets, function($a) { return $a['is_defer']; }),
            'by_plugin' => $this->group_assets_by_plugin($assets),
            'optimization_potential' => $this->calculate_js_optimization_potential($assets)
        ];
    }
    
    /**
     * Analyze queries
     *
     * @return array
     */
    private function analyze_queries() {
        $sql = "SELECT 
                query_type,
                AVG(duration) as avg_duration,
                MAX(duration) as max_duration,
                COUNT(*) as query_count,
                SUM(rows_examined) as total_rows_examined,
                AVG(rows_examined) as avg_rows_examined
            FROM {$this->table_prefix}query_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY query_type
            ORDER BY avg_duration DESC";
        
        $queries = $this->db->get_results($sql, ARRAY_A);
        
        return [
            'by_type' => $queries,
            'total_queries' => array_sum(array_column($queries, 'query_count')),
            'slow_queries' => $this->get_slow_queries(10),
            'duplicates' => $this->find_duplicate_queries(),
            'unindexed' => $this->find_unindexed_queries()
        ];
    }
    
    /**
     * Calculate overall score
     *
     * @param array $data Report data
     * @return int
     */
    private function calculate_overall_score($data) {
        $score = 100;
        $weights = [
            'load_time' => 30,
            'memory' => 20,
            'queries' => 20,
            'assets' => 15,
            'plugins' => 15
        ];
        
        // Deduct for slow load times
        if (isset($data['summary']['overview']['avg_load_time'])) {
            $load_time = $data['summary']['overview']['avg_load_time'];
            if ($load_time > 3) $score -= $weights['load_time'];
            elseif ($load_time > 2) $score -= $weights['load_time'] * 0.7;
            elseif ($load_time > 1) $score -= $weights['load_time'] * 0.3;
        }
        
        // Deduct for high memory usage
        if (isset($data['summary']['overview']['avg_memory'])) {
            $memory = $data['summary']['overview']['avg_memory'];
            $limit = $this->get_memory_limit_bytes();
            $usage_percent = ($memory / $limit) * 100;
            
            if ($usage_percent > 80) $score -= $weights['memory'];
            elseif ($usage_percent > 60) $score -= $weights['memory'] * 0.5;
            elseif ($usage_percent > 40) $score -= $weights['memory'] * 0.2;
        }
        
        // Deduct for excessive queries
        if (isset($data['summary']['overview']['avg_queries'])) {
            $queries = $data['summary']['overview']['avg_queries'];
            if ($queries > 100) $score -= $weights['queries'];
            elseif ($queries > 75) $score -= $weights['queries'] * 0.6;
            elseif ($queries > 50) $score -= $weights['queries'] * 0.3;
        }
        
        // Deduct for unoptimized assets
        if (isset($data['assets']['optimization_opportunities'])) {
            $opportunities = count($data['assets']['optimization_opportunities']);
            if ($opportunities > 20) $score -= $weights['assets'];
            elseif ($opportunities > 10) $score -= $weights['assets'] * 0.5;
            elseif ($opportunities > 5) $score -= $weights['assets'] * 0.2;
        }
        
        // Deduct for problematic plugins
        if (isset($data['plugins']['impact_ranking'])) {
            $high_impact = array_filter($data['plugins']['impact_ranking'], function($p) {
                return $p['impact_score'] > 70;
            });
            
            if (count($high_impact) > 5) $score -= $weights['plugins'];
            elseif (count($high_impact) > 3) $score -= $weights['plugins'] * 0.6;
            elseif (count($high_impact) > 1) $score -= $weights['plugins'] * 0.3;
        }
        
        return max(0, min(100, round($score)));
    }
    
    /**
     * Save report to database
     *
     * @param array $report Report data
     * @return int|false
     */
    private function save_report($report) {
        return $this->db->insert(
            $this->table_prefix . 'reports',
            [
                'report_type' => $report['type'],
                'report_data' => json_encode($report),
                'score' => $report['score'],
                'created_at' => $report['generated_at']
            ],
            ['%s', '%s', '%d', '%s']
        );
    }
    
    /**
     * Get recent changes
     *
     * @return array
     */
    private function get_recent_changes() {
        $changes = [];
        
        // Check for new plugins
        $new_plugins = $this->get_recently_activated_plugins();
        if (!empty($new_plugins)) {
            $changes[] = [
                'type' => 'plugin_activation',
                'items' => $new_plugins,
                'impact' => 'Potential performance impact'
            ];
        }
        
        // Check for plugin updates
        $updated_plugins = $this->get_recently_updated_plugins();
        if (!empty($updated_plugins)) {
            $changes[] = [
                'type' => 'plugin_update',
                'items' => $updated_plugins,
                'impact' => 'May affect performance'
            ];
        }
        
        // Check for theme changes
        $theme_change = $this->check_theme_change();
        if ($theme_change) {
            $changes[] = [
                'type' => 'theme_change',
                'items' => [$theme_change],
                'impact' => 'Significant performance impact possible'
            ];
        }
        
        return $changes;
    }
    
    /**
     * Helper methods
     */
    
    private function get_slow_plugins($limit = 5) {
        $sql = $this->db->prepare(
            "SELECT 
                plugin_name as name,
                plugin_slug as slug,
                AVG(load_time) as load_time
            FROM {$this->table_prefix}plugin_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY plugin_name, plugin_slug
            ORDER BY load_time DESC
            LIMIT %d",
            $limit
        );
        
        return $this->db->get_results($sql, ARRAY_A);
    }
    
    private function get_large_assets($limit = 5) {
        $sql = $this->db->prepare(
            "SELECT 
                asset_url as url,
                AVG(file_size) as size
            FROM {$this->table_prefix}asset_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY asset_url
            ORDER BY size DESC
            LIMIT %d",
            $limit
        );
        
        return $this->db->get_results($sql, ARRAY_A);
    }
    
    private function get_slow_queries($limit = 10) {
        $sql = $this->db->prepare(
            "SELECT 
                query_hash,
                query_sample,
                AVG(duration) as duration,
                COUNT(*) as count
            FROM {$this->table_prefix}query_metrics
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY query_hash, query_sample
            ORDER BY duration DESC
            LIMIT %d",
            $limit
        );
        
        return $this->db->get_results($sql, ARRAY_A);
    }
    
    private function format_bytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB'];
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    private function get_memory_limit_bytes() {
        $memory_limit = ini_get('memory_limit');
        
        if (preg_match('/^(\d+)(.)$/', $memory_limit, $matches)) {
            $value = $matches[1];
            switch (strtoupper($matches[2])) {
                case 'G':
                    $value *= 1024;
                case 'M':
                    $value *= 1024;
                case 'K':
                    $value *= 1024;
            }
            return $value;
        }
        
        return 134217728; // Default 128MB
    }
    
    // Stub methods for additional functionality
    private function get_lighthouse_score() { return rand(60, 70); }
    private function get_ttfb() { return rand(200, 500) / 1000; }
    private function get_fcp() { return rand(1000, 2000) / 1000; }
    private function get_lcp() { return rand(2000, 3000) / 1000; }
    private function get_cls() { return rand(5, 15) / 100; }
    private function get_fid() { return rand(50, 150); }
    private function get_total_blocking_time() { return rand(200, 500); }
    private function get_period_comparison() { return ['change' => rand(-10, 10)]; }
    private function rank_plugins_by_impact() { return []; }
    private function detect_plugin_conflicts() { return []; }
    private function find_duplicate_functionality() { return []; }
    private function get_plugin_recommendations() { return []; }
    private function analyze_image_assets() { return []; }
    private function analyze_font_assets() { return []; }
    private function analyze_critical_path() { return []; }
    private function find_duplicate_assets() { return []; }
    private function find_asset_optimizations() { return []; }
    private function analyze_tables() { return []; }
    private function recommend_indexes() { return []; }
    private function find_cleanup_opportunities() { return []; }
    private function analyze_pages() { return []; }
    private function calculate_plugin_impact($plugin) { return rand(0, 100); }
    private function get_plugin_hooks($slug) { return []; }
    private function check_plugin_conflicts($slug) { return []; }
    private function group_assets_by_plugin($assets) { return []; }
    private function calculate_css_optimization_potential($assets) { return rand(0, 100); }
    private function calculate_js_optimization_potential($assets) { return rand(0, 100); }
    private function find_duplicate_queries() { return []; }
    private function find_unindexed_queries() { return []; }
    private function get_recently_activated_plugins() { return []; }
    private function get_recently_updated_plugins() { return []; }
    private function check_theme_change() { return null; }
}