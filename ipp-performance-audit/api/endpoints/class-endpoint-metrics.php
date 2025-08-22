<?php

namespace IPPAudit\API\Endpoints;

use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Request;
use WP_Error;

class Endpoint_Metrics extends WP_REST_Controller {
    
    protected $namespace = 'ipp-audit/v1';
    protected $rest_base = 'metrics';
    
    public function register_routes() {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'get_metrics'],
                'permission_callback' => [$this, 'get_metrics_permissions_check'],
                'args'               => $this->get_collection_params(),
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<metric>[\w-]+)', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'get_specific_metric'],
                'permission_callback' => [$this, 'get_metrics_permissions_check'],
                'args'               => [
                    'metric' => [
                        'required' => true,
                        'type'     => 'string',
                        'enum'     => ['plugins', 'database', 'assets', 'ajax', 'cache', 'memory'],
                    ],
                ],
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/realtime', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'get_realtime_metrics'],
                'permission_callback' => [$this, 'get_metrics_permissions_check'],
            ],
        ]);
    }
    
    public function get_metrics($request) {
        global $wpdb;
        
        $params = $request->get_params();
        $timeframe = isset($params['timeframe']) ? $params['timeframe'] : '24h';
        $page_type = isset($params['page_type']) ? $params['page_type'] : 'all';
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        $where_clause = $this->build_where_clause($timeframe, $page_type);
        
        $metrics = $wpdb->get_results(
            "SELECT 
                metric_type,
                AVG(value) as avg_value,
                MAX(value) as max_value,
                MIN(value) as min_value,
                COUNT(*) as sample_count,
                MAX(created_at) as last_recorded
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY metric_type
            ORDER BY metric_type ASC"
        );
        
        $formatted_metrics = $this->format_metrics($metrics);
        
        // Add plugin-specific metrics
        $formatted_metrics['plugins'] = $this->get_plugin_metrics($timeframe);
        $formatted_metrics['database'] = $this->get_database_metrics($timeframe);
        $formatted_metrics['assets'] = $this->get_asset_metrics($timeframe);
        
        return new WP_REST_Response($formatted_metrics, 200);
    }
    
    public function get_specific_metric($request) {
        $metric = $request->get_param('metric');
        $timeframe = $request->get_param('timeframe') ?: '24h';
        
        $method_map = [
            'plugins'  => 'get_plugin_metrics',
            'database' => 'get_database_metrics',
            'assets'   => 'get_asset_metrics',
            'ajax'     => 'get_ajax_metrics',
            'cache'    => 'get_cache_metrics',
            'memory'   => 'get_memory_metrics',
        ];
        
        if (!isset($method_map[$metric])) {
            return new WP_Error('invalid_metric', 'Invalid metric type', ['status' => 400]);
        }
        
        $method = $method_map[$metric];
        $data = $this->$method($timeframe);
        
        return new WP_REST_Response([
            'metric' => $metric,
            'data'   => $data,
            'timeframe' => $timeframe,
            'timestamp' => current_time('mysql'),
        ], 200);
    }
    
    public function get_realtime_metrics($request) {
        $metrics = [
            'memory' => [
                'current' => memory_get_usage(true),
                'peak'    => memory_get_peak_usage(true),
                'limit'   => ini_get('memory_limit'),
            ],
            'database' => [
                'queries' => get_num_queries(),
                'time'    => timer_stop(0, 3),
            ],
            'hooks' => [
                'actions' => count($GLOBALS['wp_actions']),
                'filters' => count($GLOBALS['wp_filter']),
            ],
            'cache' => [
                'hits'   => wp_cache_get('hits', 'ipp_audit') ?: 0,
                'misses' => wp_cache_get('misses', 'ipp_audit') ?: 0,
            ],
            'timestamp' => current_time('mysql'),
        ];
        
        return new WP_REST_Response($metrics, 200);
    }
    
    protected function get_plugin_metrics($timeframe) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_plugin_metrics';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        $results = $wpdb->get_results(
            "SELECT 
                plugin_name,
                AVG(load_time) as avg_load_time,
                MAX(load_time) as max_load_time,
                AVG(memory_usage) as avg_memory,
                MAX(memory_usage) as peak_memory,
                COUNT(DISTINCT hook_name) as hook_count,
                COUNT(*) as executions
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY plugin_name
            ORDER BY avg_load_time DESC
            LIMIT 50"
        );
        
        return array_map(function($row) {
            return [
                'name' => $row->plugin_name,
                'performance' => [
                    'avg_load_time' => round($row->avg_load_time, 4),
                    'max_load_time' => round($row->max_load_time, 4),
                ],
                'memory' => [
                    'average' => $this->format_bytes($row->avg_memory),
                    'peak'    => $this->format_bytes($row->peak_memory),
                ],
                'hooks' => $row->hook_count,
                'executions' => $row->executions,
            ];
        }, $results);
    }
    
    protected function get_database_metrics($timeframe) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_query_log';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        $stats = $wpdb->get_row(
            "SELECT 
                COUNT(*) as total_queries,
                AVG(query_time) as avg_time,
                MAX(query_time) as max_time,
                SUM(CASE WHEN query_time > 0.05 THEN 1 ELSE 0 END) as slow_queries
            FROM {$table_name}
            WHERE {$where_clause}"
        );
        
        $by_type = $wpdb->get_results(
            "SELECT 
                query_type,
                COUNT(*) as count,
                AVG(query_time) as avg_time
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY query_type"
        );
        
        $by_plugin = $wpdb->get_results(
            "SELECT 
                calling_plugin,
                COUNT(*) as query_count,
                AVG(query_time) as avg_time,
                SUM(query_time) as total_time
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY calling_plugin
            ORDER BY total_time DESC
            LIMIT 20"
        );
        
        return [
            'summary' => [
                'total_queries' => $stats->total_queries,
                'avg_time'      => round($stats->avg_time, 4),
                'max_time'      => round($stats->max_time, 4),
                'slow_queries'  => $stats->slow_queries,
            ],
            'by_type' => $by_type,
            'by_plugin' => $by_plugin,
        ];
    }
    
    protected function get_asset_metrics($timeframe) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_assets';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        $results = $wpdb->get_results(
            "SELECT 
                asset_type,
                COUNT(*) as count,
                SUM(file_size) as total_size,
                AVG(load_time) as avg_load_time,
                SUM(CASE WHEN is_render_blocking = 1 THEN 1 ELSE 0 END) as render_blocking
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY asset_type"
        );
        
        $duplicates = $wpdb->get_results(
            "SELECT 
                library_name,
                COUNT(DISTINCT version) as version_count,
                COUNT(*) as instance_count
            FROM {$table_name}
            WHERE {$where_clause} AND library_name IS NOT NULL
            GROUP BY library_name
            HAVING version_count > 1"
        );
        
        return [
            'by_type' => $results,
            'duplicates' => $duplicates,
            'total_size' => array_sum(array_column($results, 'total_size')),
            'render_blocking_count' => array_sum(array_column($results, 'render_blocking')),
        ];
    }
    
    protected function get_ajax_metrics($timeframe) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_ajax';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        return $wpdb->get_results(
            "SELECT 
                action_name,
                COUNT(*) as call_count,
                AVG(response_time) as avg_response_time,
                MAX(response_time) as max_response_time,
                AVG(payload_size) as avg_payload_size
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY action_name
            ORDER BY call_count DESC
            LIMIT 50"
        );
    }
    
    protected function get_cache_metrics($timeframe) {
        global $wpdb, $wp_object_cache;
        
        $cache_info = [
            'type' => 'native',
            'stats' => [],
        ];
        
        // Detect cache type
        if (defined('WP_REDIS_HOST')) {
            $cache_info['type'] = 'redis';
        } elseif (class_exists('Memcached')) {
            $cache_info['type'] = 'memcached';
        }
        
        // Get cache statistics
        if (method_exists($wp_object_cache, 'stats')) {
            $cache_info['stats'] = $wp_object_cache->stats();
        }
        
        // Get CDN metrics
        $cdn_table = $wpdb->prefix . 'ipp_audit_cdn_metrics';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        $cdn_stats = $wpdb->get_results(
            "SELECT 
                cdn_provider,
                COUNT(*) as requests,
                AVG(response_time) as avg_response_time,
                SUM(bandwidth_saved) as total_bandwidth_saved
            FROM {$cdn_table}
            WHERE {$where_clause}
            GROUP BY cdn_provider"
        );
        
        $cache_info['cdn'] = $cdn_stats;
        
        return $cache_info;
    }
    
    protected function get_memory_metrics($timeframe) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_memory_snapshots';
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        $results = $wpdb->get_results(
            "SELECT 
                page_type,
                AVG(memory_usage) as avg_memory,
                MAX(memory_usage) as peak_memory,
                AVG(execution_time) as avg_execution_time
            FROM {$table_name}
            WHERE {$where_clause}
            GROUP BY page_type"
        );
        
        return [
            'by_page_type' => $results,
            'current' => [
                'usage' => memory_get_usage(true),
                'peak'  => memory_get_peak_usage(true),
                'limit' => $this->parse_size(ini_get('memory_limit')),
            ],
        ];
    }
    
    protected function build_where_clause($timeframe, $page_type) {
        $where_parts = [];
        
        $where_parts[] = $this->build_timeframe_clause($timeframe);
        
        if ($page_type !== 'all') {
            $where_parts[] = $wpdb->prepare("page_type = %s", $page_type);
        }
        
        return implode(' AND ', $where_parts);
    }
    
    protected function build_timeframe_clause($timeframe) {
        $intervals = [
            '1h'  => '1 HOUR',
            '6h'  => '6 HOUR',
            '24h' => '24 HOUR',
            '7d'  => '7 DAY',
            '30d' => '30 DAY',
        ];
        
        $interval = isset($intervals[$timeframe]) ? $intervals[$timeframe] : '24 HOUR';
        
        return "created_at > DATE_SUB(NOW(), INTERVAL {$interval})";
    }
    
    protected function format_metrics($raw_metrics) {
        $formatted = [];
        
        foreach ($raw_metrics as $metric) {
            $formatted[$metric->metric_type] = [
                'average'     => round($metric->avg_value, 4),
                'maximum'     => round($metric->max_value, 4),
                'minimum'     => round($metric->min_value, 4),
                'samples'     => $metric->sample_count,
                'last_update' => $metric->last_recorded,
            ];
        }
        
        return $formatted;
    }
    
    protected function format_bytes($bytes) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    protected function parse_size($size) {
        $unit = preg_replace('/[^bkmgtpezy]/i', '', $size);
        $size = preg_replace('/[^0-9\.]/', '', $size);
        return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
    }
    
    public function get_collection_params() {
        return [
            'timeframe' => [
                'description' => 'Time period for metrics',
                'type'        => 'string',
                'default'     => '24h',
                'enum'        => ['1h', '6h', '24h', '7d', '30d'],
            ],
            'page_type' => [
                'description' => 'Filter by page type',
                'type'        => 'string',
                'default'     => 'all',
            ],
            'per_page' => [
                'description' => 'Maximum number of items per page',
                'type'        => 'integer',
                'default'     => 100,
                'minimum'     => 1,
                'maximum'     => 100,
            ],
        ];
    }
    
    public function get_metrics_permissions_check($request) {
        return current_user_can('manage_options');
    }
}