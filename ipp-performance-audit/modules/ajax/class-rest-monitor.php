<?php
// /modules/ajax/

/**
 * REST Monitor Class
 *
 * Monitors REST API endpoints usage and performance,
 * especially for WooCommerce and custom endpoints
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Ajax
 */

namespace IPP_Performance_Audit\Modules\Ajax;

if (!defined('ABSPATH')) {
    exit;
}

class REST_Monitor {
    
    /**
     * Monitored requests
     *
     * @var array
     */
    private $requests = [];
    
    /**
     * Current request data
     *
     * @var array
     */
    private $current_request = [];
    
    /**
     * Performance thresholds
     *
     * @var array
     */
    private $thresholds = [
        'slow_request' => 1.0, // seconds
        'high_memory' => 10485760, // 10MB
        'large_payload' => 1048576 // 1MB
    ];
    
    /**
     * Initialize REST monitor
     */
    public function __construct() {
        add_filter('rest_pre_dispatch', [$this, 'start_monitoring'], 10, 3);
        add_filter('rest_post_dispatch', [$this, 'end_monitoring'], 99, 3);
        add_action('rest_api_init', [$this, 'register_monitor_endpoints']);
        add_filter('rest_request_before_callbacks', [$this, 'monitor_request_data'], 10, 3);
        add_filter('rest_request_after_callbacks', [$this, 'monitor_response_data'], 10, 3);
    }
    
    /**
     * Start monitoring REST request
     *
     * @param mixed $result Response
     * @param WP_REST_Server $server Server instance
     * @param WP_REST_Request $request Request object
     * @return mixed
     */
    public function start_monitoring($result, $server, $request) {
        if (!defined('REST_REQUEST') || !REST_REQUEST) {
            return $result;
        }
        
        $this->current_request = [
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(true),
            'route' => $request->get_route(),
            'method' => $request->get_method(),
            'params' => $this->sanitize_params($request->get_params()),
            'headers' => $request->get_headers(),
            'namespace' => $this->extract_namespace($request->get_route()),
            'endpoint_type' => $this->identify_endpoint_type($request->get_route()),
            'user_id' => get_current_user_id(),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ];
        
        return $result;
    }
    
    /**
     * End monitoring REST request
     *
     * @param WP_REST_Response $response Response object
     * @param WP_REST_Server $server Server instance
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function end_monitoring($response, $server, $request) {
        if (empty($this->current_request)) {
            return $response;
        }
        
        $end_time = microtime(true);
        $end_memory = memory_get_usage(true);
        
        $this->current_request['end_time'] = $end_time;
        $this->current_request['end_memory'] = $end_memory;
        $this->current_request['duration'] = $end_time - $this->current_request['start_time'];
        $this->current_request['memory_used'] = $end_memory - $this->current_request['start_memory'];
        $this->current_request['peak_memory'] = memory_get_peak_usage(true);
        $this->current_request['status'] = $response->get_status();
        $this->current_request['response_size'] = strlen(wp_json_encode($response->get_data()));
        
        // Analyze performance
        $this->current_request['performance'] = $this->analyze_performance();
        
        // Store request data
        $this->store_request_data();
        
        // Add performance headers if in debug mode
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $response->header('X-REST-Duration', round($this->current_request['duration'] * 1000, 2) . 'ms');
            $response->header('X-REST-Memory', size_format($this->current_request['memory_used']));
        }
        
        $this->current_request = [];
        
        return $response;
    }
    
    /**
     * Sanitize request parameters
     *
     * @param array $params Parameters
     * @return array
     */
    private function sanitize_params($params) {
        $sanitized = [];
        
        foreach ($params as $key => $value) {
            // Skip sensitive data
            if (in_array($key, ['password', 'pass', 'pwd', 'secret', 'token', 'key'])) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitize_params($value);
            } elseif (is_string($value) && strlen($value) > 1000) {
                $sanitized[$key] = substr($value, 0, 1000) . '...[TRUNCATED]';
            } else {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Extract namespace from route
     *
     * @param string $route Route
     * @return string
     */
    private function extract_namespace($route) {
        $parts = explode('/', trim($route, '/'));
        return isset($parts[0]) && isset($parts[1]) ? $parts[0] . '/' . $parts[1] : 'unknown';
    }
    
    /**
     * Identify endpoint type
     *
     * @param string $route Route
     * @return string
     */
    private function identify_endpoint_type($route) {
        if (strpos($route, '/wc/') !== false) {
            if (strpos($route, '/products') !== false) return 'woocommerce_products';
            if (strpos($route, '/orders') !== false) return 'woocommerce_orders';
            if (strpos($route, '/customers') !== false) return 'woocommerce_customers';
            if (strpos($route, '/cart') !== false) return 'woocommerce_cart';
            if (strpos($route, '/checkout') !== false) return 'woocommerce_checkout';
            return 'woocommerce_other';
        }
        
        if (strpos($route, '/wp/v2/') !== false) {
            if (strpos($route, '/posts') !== false) return 'core_posts';
            if (strpos($route, '/pages') !== false) return 'core_pages';
            if (strpos($route, '/media') !== false) return 'core_media';
            if (strpos($route, '/users') !== false) return 'core_users';
            if (strpos($route, '/comments') !== false) return 'core_comments';
            return 'core_other';
        }
        
        if (strpos($route, '/ipp-audit/') !== false) {
            return 'ipp_audit';
        }
        
        return 'custom';
    }
    
    /**
     * Monitor request data before callbacks
     *
     * @param WP_REST_Response $response Response
     * @param array $handler Route handler
     * @param WP_REST_Request $request Request
     * @return WP_REST_Response
     */
    public function monitor_request_data($response, $handler, $request) {
        if (!empty($this->current_request)) {
            $this->current_request['handler'] = [
                'callback' => $this->get_callback_name($handler['callback']),
                'permission_callback' => $this->get_callback_name($handler['permission_callback'] ?? null),
                'args' => array_keys($handler['args'] ?? [])
            ];
            
            // Track database queries before
            if (defined('SAVEQUERIES') && SAVEQUERIES) {
                global $wpdb;
                $this->current_request['queries_before'] = count($wpdb->queries);
            }
        }
        
        return $response;
    }
    
    /**
     * Monitor response data after callbacks
     *
     * @param WP_REST_Response $response Response
     * @param array $handler Route handler
     * @param WP_REST_Request $request Request
     * @return WP_REST_Response
     */
    public function monitor_response_data($response, $handler, $request) {
        if (!empty($this->current_request)) {
            // Track database queries after
            if (defined('SAVEQUERIES') && SAVEQUERIES) {
                global $wpdb;
                $queries_after = count($wpdb->queries);
                $this->current_request['queries_count'] = $queries_after - ($this->current_request['queries_before'] ?? 0);
                
                // Get query details for slow requests
                if ($this->current_request['duration'] > $this->thresholds['slow_request']) {
                    $this->current_request['slow_queries'] = $this->get_slow_queries();
                }
            }
        }
        
        return $response;
    }
    
    /**
     * Get callback name
     *
     * @param mixed $callback Callback
     * @return string
     */
    private function get_callback_name($callback) {
        if (is_string($callback)) {
            return $callback;
        }
        
        if (is_array($callback)) {
            if (is_object($callback[0])) {
                return get_class($callback[0]) . '::' . $callback[1];
            }
            return implode('::', $callback);
        }
        
        if (is_object($callback) && $callback instanceof \Closure) {
            return 'Closure';
        }
        
        return 'unknown';
    }
    
    /**
     * Get slow queries
     *
     * @return array
     */
    private function get_slow_queries() {
        global $wpdb;
        
        if (!defined('SAVEQUERIES') || !SAVEQUERIES) {
            return [];
        }
        
        $slow_queries = [];
        $threshold = 0.05; // 50ms
        
        foreach ($wpdb->queries as $query) {
            if ($query[1] > $threshold) {
                $slow_queries[] = [
                    'sql' => $query[0],
                    'time' => $query[1],
                    'stack' => $query[2] ?? ''
                ];
            }
        }
        
        return array_slice($slow_queries, 0, 10); // Limit to 10 slowest
    }
    
    /**
     * Analyze performance
     *
     * @return array
     */
    private function analyze_performance() {
        $issues = [];
        
        // Check duration
        if ($this->current_request['duration'] > $this->thresholds['slow_request']) {
            $issues[] = [
                'type' => 'slow_request',
                'message' => 'Request took ' . round($this->current_request['duration'], 2) . ' seconds',
                'severity' => $this->current_request['duration'] > 3 ? 'critical' : 'warning'
            ];
        }
        
        // Check memory usage
        if ($this->current_request['memory_used'] > $this->thresholds['high_memory']) {
            $issues[] = [
                'type' => 'high_memory',
                'message' => 'Request used ' . size_format($this->current_request['memory_used']),
                'severity' => $this->current_request['memory_used'] > 20971520 ? 'critical' : 'warning'
            ];
        }
        
        // Check response size
        if ($this->current_request['response_size'] > $this->thresholds['large_payload']) {
            $issues[] = [
                'type' => 'large_payload',
                'message' => 'Response size is ' . size_format($this->current_request['response_size']),
                'severity' => 'warning'
            ];
        }
        
        // Check query count
        if (isset($this->current_request['queries_count']) && $this->current_request['queries_count'] > 50) {
            $issues[] = [
                'type' => 'excessive_queries',
                'message' => 'Request executed ' . $this->current_request['queries_count'] . ' database queries',
                'severity' => $this->current_request['queries_count'] > 100 ? 'critical' : 'warning'
            ];
        }
        
        return [
            'score' => $this->calculate_performance_score(),
            'issues' => $issues
        ];
    }
    
    /**
     * Calculate performance score
     *
     * @return int
     */
    private function calculate_performance_score() {
        $score = 100;
        
        // Duration penalty
        if ($this->current_request['duration'] > 0.5) {
            $score -= min(30, $this->current_request['duration'] * 10);
        }
        
        // Memory penalty
        if ($this->current_request['memory_used'] > 5242880) {
            $score -= min(20, $this->current_request['memory_used'] / 1048576);
        }
        
        // Query penalty
        if (isset($this->current_request['queries_count']) && $this->current_request['queries_count'] > 20) {
            $score -= min(20, $this->current_request['queries_count'] / 5);
        }
        
        // Response size penalty
        if ($this->current_request['response_size'] > 524288) {
            $score -= min(10, $this->current_request['response_size'] / 524288);
        }
        
        return max(0, round($score));
    }
    
    /**
     * Store request data
     */
    private function store_request_data() {
        // Get existing data
        $data = get_transient('ipp_rest_monitor_data') ?: [];
        
        // Add current request
        $data[] = [
            'timestamp' => current_time('mysql'),
            'route' => $this->current_request['route'],
            'method' => $this->current_request['method'],
            'namespace' => $this->current_request['namespace'],
            'endpoint_type' => $this->current_request['endpoint_type'],
            'duration' => $this->current_request['duration'],
            'memory_used' => $this->current_request['memory_used'],
            'queries_count' => $this->current_request['queries_count'] ?? 0,
            'status' => $this->current_request['status'],
            'response_size' => $this->current_request['response_size'],
            'performance' => $this->current_request['performance']
        ];
        
        // Keep last 500 requests
        $data = array_slice($data, -500);
        
        // Store data
        set_transient('ipp_rest_monitor_data', $data, DAY_IN_SECONDS);
        
        // Update statistics
        $this->update_statistics();
    }
    
    /**
     * Update statistics
     */
    private function update_statistics() {
        $stats = get_option('ipp_rest_monitor_stats', []);
        
        $date = current_time('Y-m-d');
        if (!isset($stats[$date])) {
            $stats[$date] = [
                'total_requests' => 0,
                'total_duration' => 0,
                'total_memory' => 0,
                'endpoints' => [],
                'errors' => 0,
                'slow_requests' => 0
            ];
        }
        
        $stats[$date]['total_requests']++;
        $stats[$date]['total_duration'] += $this->current_request['duration'];
        $stats[$date]['total_memory'] += $this->current_request['memory_used'];
        
        $endpoint = $this->current_request['endpoint_type'];
        if (!isset($stats[$date]['endpoints'][$endpoint])) {
            $stats[$date]['endpoints'][$endpoint] = 0;
        }
        $stats[$date]['endpoints'][$endpoint]++;
        
        if ($this->current_request['status'] >= 400) {
            $stats[$date]['errors']++;
        }
        
        if ($this->current_request['duration'] > $this->thresholds['slow_request']) {
            $stats[$date]['slow_requests']++;
        }
        
        // Keep only last 30 days
        $stats = array_slice($stats, -30, 30, true);
        
        update_option('ipp_rest_monitor_stats', $stats);
    }
    
    /**
     * Register monitor endpoints
     */
    public function register_monitor_endpoints() {
        register_rest_route('ipp-audit/v1', '/rest-monitor/stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_rest_stats'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);
        
        register_rest_route('ipp-audit/v1', '/rest-monitor/recent', [
            'methods' => 'GET',
            'callback' => [$this, 'get_recent_requests'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);
    }
    
    /**
     * Get REST statistics
     *
     * @param WP_REST_Request $request Request
     * @return WP_REST_Response
     */
    public function get_rest_stats($request) {
        $stats = get_option('ipp_rest_monitor_stats', []);
        $recent_data = get_transient('ipp_rest_monitor_data') ?: [];
        
        // Calculate aggregates
        $aggregates = [
            'total_requests' => 0,
            'avg_duration' => 0,
            'avg_memory' => 0,
            'endpoint_breakdown' => [],
            'slowest_endpoints' => [],
            'error_rate' => 0
        ];
        
        foreach ($stats as $date => $day_stats) {
            $aggregates['total_requests'] += $day_stats['total_requests'];
        }
        
        // Get endpoint performance
        $endpoint_performance = [];
        foreach ($recent_data as $req) {
            $route = $req['route'];
            if (!isset($endpoint_performance[$route])) {
                $endpoint_performance[$route] = [
                    'count' => 0,
                    'total_duration' => 0,
                    'avg_duration' => 0
                ];
            }
            $endpoint_performance[$route]['count']++;
            $endpoint_performance[$route]['total_duration'] += $req['duration'];
        }
        
        foreach ($endpoint_performance as $route => &$perf) {
            $perf['avg_duration'] = $perf['total_duration'] / $perf['count'];
        }
        
        uasort($endpoint_performance, function($a, $b) {
            return $b['avg_duration'] <=> $a['avg_duration'];
        });
        
        $aggregates['slowest_endpoints'] = array_slice($endpoint_performance, 0, 10, true);
        
        return rest_ensure_response([
            'daily_stats' => $stats,
            'aggregates' => $aggregates
        ]);
    }
    
    /**
     * Get recent requests
     *
     * @param WP_REST_Request $request Request
     * @return WP_REST_Response
     */
    public function get_recent_requests($request) {
        $data = get_transient('ipp_rest_monitor_data') ?: [];
        
        // Get last 50 requests
        $recent = array_slice($data, -50);
        
        return rest_ensure_response($recent);
    }
}