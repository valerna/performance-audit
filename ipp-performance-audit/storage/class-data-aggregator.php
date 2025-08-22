<?php
// File: ipp-performance-audit/storage/class-data-aggregator.php

/**
 * Data aggregation and analysis class
 */
class IPP_Data_Aggregator {
    
    /**
     * Aggregate metrics by time period
     */
    public static function aggregate_by_period($period = 'day', $start_date = null, $end_date = null) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Set default dates if not provided
        if (!$start_date) {
            $start_date = date('Y-m-d', strtotime('-30 days'));
        }
        if (!$end_date) {
            $end_date = date('Y-m-d');
        }
        
        // Determine grouping based on period
        switch ($period) {
            case 'hour':
                $date_format = '%Y-%m-%d %H:00:00';
                break;
            case 'day':
                $date_format = '%Y-%m-%d';
                break;
            case 'week':
                $date_format = '%Y-%u';
                break;
            case 'month':
                $date_format = '%Y-%m';
                break;
            default:
                $date_format = '%Y-%m-%d';
        }
        
        $query = $wpdb->prepare(
            "SELECT 
                DATE_FORMAT(timestamp, %s) as period,
                COUNT(*) as request_count,
                AVG(total_load_time) as avg_load_time,
                MAX(total_load_time) as max_load_time,
                MIN(total_load_time) as min_load_time,
                AVG(memory_peak) as avg_memory,
                AVG(query_count) as avg_queries,
                AVG(query_time) as avg_query_time,
                SUM(cache_hits) as total_cache_hits,
                SUM(cache_misses) as total_cache_misses
            FROM $table_name
            WHERE timestamp BETWEEN %s AND %s
            GROUP BY period
            ORDER BY period ASC",
            $date_format,
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        );
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get plugin impact scores
     */
    public static function calculate_plugin_impact() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_plugin_loads';
        
        $query = "SELECT 
            plugin_name,
            COUNT(*) as load_count,
            AVG(load_time) as avg_load_time,
            MAX(load_time) as max_load_time,
            AVG(memory_after - memory_before) as avg_memory_impact,
            MAX(memory_after - memory_before) as max_memory_impact,
            AVG(queries_run) as avg_queries,
            AVG(query_time) as avg_query_time,
            AVG(hooks_added) as avg_hooks
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY plugin_name";
        
        $results = $wpdb->get_results($query, ARRAY_A);
        
        // Calculate impact scores
        foreach ($results as &$plugin) {
            $plugin['impact_score'] = self::calculate_impact_score($plugin);
            $plugin['performance_grade'] = self::get_performance_grade($plugin['impact_score']);
        }
        
        // Sort by impact score
        usort($results, function($a, $b) {
            return $b['impact_score'] - $a['impact_score'];
        });
        
        return $results;
    }
    
    /**
     * Calculate impact score for a plugin
     */
    private static function calculate_impact_score($plugin_data) {
        $score = 0;
        
        // Load time impact (0-40 points)
        if ($plugin_data['avg_load_time'] < 0.01) {
            $load_score = 0;
        } elseif ($plugin_data['avg_load_time'] < 0.05) {
            $load_score = 10;
        } elseif ($plugin_data['avg_load_time'] < 0.1) {
            $load_score = 20;
        } elseif ($plugin_data['avg_load_time'] < 0.5) {
            $load_score = 30;
        } else {
            $load_score = 40;
        }
        $score += $load_score;
        
        // Memory impact (0-30 points)
        $memory_mb = $plugin_data['avg_memory_impact'] / 1048576;
        if ($memory_mb < 1) {
            $memory_score = 0;
        } elseif ($memory_mb < 5) {
            $memory_score = 10;
        } elseif ($memory_mb < 10) {
            $memory_score = 20;
        } else {
            $memory_score = 30;
        }
        $score += $memory_score;
        
        // Query impact (0-30 points)
        if ($plugin_data['avg_queries'] < 5) {
            $query_score = 0;
        } elseif ($plugin_data['avg_queries'] < 20) {
            $query_score = 10;
        } elseif ($plugin_data['avg_queries'] < 50) {
            $query_score = 20;
        } else {
            $query_score = 30;
        }
        $score += $query_score;
        
        return $score;
    }
    
    /**
     * Get performance grade based on impact score
     */
    private static function get_performance_grade($score) {
        if ($score < 20) return 'A';
        if ($score < 40) return 'B';
        if ($score < 60) return 'C';
        if ($score < 80) return 'D';
        return 'F';
    }
    
    /**
     * Get page type statistics
     */
    public static function get_page_type_stats() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        $query = "SELECT 
            page_type,
            COUNT(*) as request_count,
            AVG(total_load_time) as avg_load_time,
            AVG(memory_peak) as avg_memory,
            AVG(query_count) as avg_queries,
            AVG(asset_count) as avg_assets
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY page_type
        ORDER BY request_count DESC";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get slow queries analysis
     */
    public static function analyze_slow_queries() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_queries';
        
        $query = "SELECT 
            query_hash,
            LEFT(query_sql, 100) as query_preview,
            plugin_name,
            COUNT(*) as execution_count,
            AVG(execution_time) as avg_time,
            MAX(execution_time) as max_time,
            SUM(execution_time) as total_time
        FROM $table_name
        WHERE is_slow = 1 AND timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY query_hash
        ORDER BY total_time DESC
        LIMIT 20";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get duplicate assets analysis
     */
    public static function analyze_duplicate_assets() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_assets';
        
        $query = "SELECT 
            src,
            handle,
            asset_type,
            COUNT(DISTINCT plugin_name) as plugin_count,
            GROUP_CONCAT(DISTINCT plugin_name) as plugins,
            AVG(size) as avg_size
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 1 DAY)
        GROUP BY src
        HAVING plugin_count > 1
        ORDER BY plugin_count DESC";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get cache effectiveness
     */
    public static function analyze_cache_effectiveness() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_cache_hits';
        
        $query = "SELECT 
            cache_type,
            COUNT(CASE WHEN hit_miss = 'hit' THEN 1 END) as hits,
            COUNT(CASE WHEN hit_miss = 'miss' THEN 1 END) as misses,
            COUNT(*) as total,
            (COUNT(CASE WHEN hit_miss = 'hit' THEN 1 END) * 100.0 / COUNT(*)) as hit_rate
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY cache_type";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get AJAX performance stats
     */
    public static function analyze_ajax_performance() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_ajax_calls';
        
        $query = "SELECT 
            action,
            plugin_name,
            COUNT(*) as call_count,
            AVG(execution_time) as avg_time,
            MAX(execution_time) as max_time,
            AVG(memory_usage) as avg_memory,
            AVG(query_count) as avg_queries
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY action
        ORDER BY call_count DESC
        LIMIT 20";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get performance trends
     */
    public static function get_performance_trends($days = 30) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Get daily averages
        $query = $wpdb->prepare(
            "SELECT 
                DATE(timestamp) as date,
                AVG(total_load_time) as avg_load_time,
                AVG(memory_peak) as avg_memory,
                AVG(query_count) as avg_queries,
                COUNT(*) as sample_size
            FROM $table_name
            WHERE timestamp >= DATE_SUB(NOW(), INTERVAL %d DAY)
            GROUP BY DATE(timestamp)
            ORDER BY date ASC",
            $days
        );
        
        $daily_data = $wpdb->get_results($query, ARRAY_A);
        
        // Calculate trends
        $trends = array(
            'load_time' => self::calculate_trend($daily_data, 'avg_load_time'),
            'memory' => self::calculate_trend($daily_data, 'avg_memory'),
            'queries' => self::calculate_trend($daily_data, 'avg_queries')
        );
        
        return array(
            'daily_data' => $daily_data,
            'trends' => $trends
        );
    }
    
    /**
     * Calculate trend from time series data
     */
    private static function calculate_trend($data, $field) {
        if (count($data) < 2) {
            return array('direction' => 'stable', 'change' => 0);
        }
        
        $values = array_column($data, $field);
        $n = count($values);
        
        // Simple linear regression
        $x_sum = 0;
        $y_sum = 0;
        $xy_sum = 0;
        $x2_sum = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $x_sum += $i;
            $y_sum += $values[$i];
            $xy_sum += $i * $values[$i];
            $x2_sum += $i * $i;
        }
        
        $slope = ($n * $xy_sum - $x_sum * $y_sum) / ($n * $x2_sum - $x_sum * $x_sum);
        
        // Calculate percentage change
        $first_value = $values[0];
        $last_value = $values[$n - 1];
        $change = $first_value > 0 ? (($last_value - $first_value) / $first_value) * 100 : 0;
        
        // Determine direction
        if ($slope > 0.01) {
            $direction = 'increasing';
        } elseif ($slope < -0.01) {
            $direction = 'decreasing';
        } else {
            $direction = 'stable';
        }
        
        return array(
            'direction' => $direction,
            'change' => round($change, 2),
            'slope' => $slope
        );
    }
    
    /**
     * Get hourly load distribution
     */
    public static function get_hourly_distribution() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        $query = "SELECT 
            HOUR(timestamp) as hour,
            COUNT(*) as request_count,
            AVG(total_load_time) as avg_load_time
        FROM $table_name
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY HOUR(timestamp)
        ORDER BY hour";
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get plugin combinations analysis
     */
    public static function analyze_plugin_combinations() {
        global $wpdb;
        
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        $plugins_table = $wpdb->prefix . 'ipp_audit_plugin_loads';
        
        // Get metrics with their associated plugins
        $query = "SELECT 
            m.request_id,
            m.total_load_time,
            GROUP_CONCAT(p.plugin_name ORDER BY p.plugin_name) as plugin_combo
        FROM $metrics_table m
        JOIN $plugins_table p ON m.request_id = p.request_id
        WHERE m.timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY m.request_id";
        
        $results = $wpdb->get_results($query, ARRAY_A);
        
        // Analyze combinations
        $combinations = array();
        
        foreach ($results as $result) {
            $combo = $result['plugin_combo'];
            
            if (!isset($combinations[$combo])) {
                $combinations[$combo] = array(
                    'plugins' => explode(',', $combo),
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0
                );
            }
            
            $combinations[$combo]['count']++;
            $combinations[$combo]['total_time'] += $result['total_load_time'];
        }
        
        // Calculate averages
        foreach ($combinations as &$combo) {
            $combo['avg_time'] = $combo['total_time'] / $combo['count'];
            $combo['plugin_count'] = count($combo['plugins']);
        }
        
        // Sort by frequency
        uasort($combinations, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        return array_slice($combinations, 0, 10);
    }
    
    /**
     * Export aggregated data
     */
    public static function export_aggregated_data($type = 'all') {
        $data = array();
        
        switch ($type) {
            case 'plugin_impact':
                $data = self::calculate_plugin_impact();
                break;
            case 'page_stats':
                $data = self::get_page_type_stats();
                break;
            case 'trends':
                $data = self::get_performance_trends();
                break;
            case 'all':
                $data = array(
                    'plugin_impact' => self::calculate_plugin_impact(),
                    'page_stats' => self::get_page_type_stats(),
                    'slow_queries' => self::analyze_slow_queries(),
                    'duplicate_assets' => self::analyze_duplicate_assets(),
                    'cache_effectiveness' => self::analyze_cache_effectiveness(),
                    'ajax_performance' => self::analyze_ajax_performance(),
                    'trends' => self::get_performance_trends()
                );
                break;
        }
        
        return $data;
    }
}