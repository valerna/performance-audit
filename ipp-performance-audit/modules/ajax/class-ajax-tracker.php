<?php
// File: ipp-performance-audit/modules/ajax/class-ajax-tracker.php

/**
 * AJAX call tracking module
 */
class IPP_Ajax_Tracker {
    
    /**
     * Tracked AJAX calls
     */
    private $ajax_calls = array();
    
    /**
     * Current AJAX action
     */
    private $current_action = null;
    
    /**
     * AJAX start time
     */
    private $ajax_start_time = null;
    
    /**
     * AJAX start memory
     */
    private $ajax_start_memory = null;
    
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
        // Track all AJAX actions
        $loader->add_action('admin_init', $this, 'setup_ajax_tracking', 1);
        $loader->add_action('wp_ajax_nopriv_heartbeat', $this, 'track_heartbeat', 1);
        $loader->add_action('wp_ajax_heartbeat', $this, 'track_heartbeat', 1);
        
        // Track custom AJAX handlers
        $this->track_all_ajax_actions($loader);
        
        // Analyze on shutdown
        $loader->add_action('shutdown', $this, 'analyze_ajax_performance', 993);
    }
    
    /**
     * Setup AJAX tracking
     */
    public function setup_ajax_tracking() {
        if (!wp_doing_ajax()) {
            return;
        }
        
        // Get the AJAX action
        $this->current_action = isset($_REQUEST['action']) ? $_REQUEST['action'] : 'unknown';
        $this->ajax_start_time = microtime(true);
        $this->ajax_start_memory = memory_get_usage(true);
        
        // Track the start
        $this->ajax_calls[$this->current_action] = array(
            'action' => $this->current_action,
            'start_time' => $this->ajax_start_time,
            'start_memory' => $this->ajax_start_memory,
            'method' => $_SERVER['REQUEST_METHOD'],
            'is_admin' => is_admin(),
            'user_id' => get_current_user_id(),
            'nonce' => $this->get_ajax_nonce(),
            'referer' => wp_get_referer(),
            'data_size' => $this->calculate_request_size()
        );
        
        // Hook into the specific action to track it
        add_action('wp_ajax_' . $this->current_action, array($this, 'track_ajax_start'), 1);
        add_action('wp_ajax_nopriv_' . $this->current_action, array($this, 'track_ajax_start'), 1);
        add_action('wp_ajax_' . $this->current_action, array($this, 'track_ajax_end'), 9999);
        add_action('wp_ajax_nopriv_' . $this->current_action, array($this, 'track_ajax_end'), 9999);
    }
    
    /**
     * Track all AJAX actions
     */
    private function track_all_ajax_actions($loader) {
        // Get all registered AJAX actions
        $ajax_actions = $this->get_registered_ajax_actions();
        
        foreach ($ajax_actions as $action) {
            $loader->add_action('wp_ajax_' . $action, $this, 'track_ajax_handler', 1);
            $loader->add_action('wp_ajax_nopriv_' . $action, $this, 'track_ajax_handler', 1);
        }
    }
    
    /**
     * Get registered AJAX actions
     */
    private function get_registered_ajax_actions() {
        global $wp_filter;
        
        $ajax_actions = array();
        
        foreach ($wp_filter as $hook => $callbacks) {
            if (strpos($hook, 'wp_ajax_') === 0) {
                $action = str_replace(array('wp_ajax_', 'wp_ajax_nopriv_'), '', $hook);
                if (!in_array($action, $ajax_actions)) {
                    $ajax_actions[] = $action;
                }
            }
        }
        
        return $ajax_actions;
    }
    
    /**
     * Track AJAX start
     */
    public function track_ajax_start() {
        if ($this->current_action) {
            $this->ajax_calls[$this->current_action]['handler_start'] = microtime(true);
            $this->ajax_calls[$this->current_action]['handler_memory'] = memory_get_usage(true);
        }
    }
    
    /**
     * Track AJAX end
     */
    public function track_ajax_end() {
        if ($this->current_action && isset($this->ajax_calls[$this->current_action])) {
            $end_time = microtime(true);
            $end_memory = memory_get_usage(true);
            
            $this->ajax_calls[$this->current_action]['end_time'] = $end_time;
            $this->ajax_calls[$this->current_action]['end_memory'] = $end_memory;
            $this->ajax_calls[$this->current_action]['execution_time'] = $end_time - $this->ajax_start_time;
            $this->ajax_calls[$this->current_action]['memory_used'] = $end_memory - $this->ajax_start_memory;
            $this->ajax_calls[$this->current_action]['peak_memory'] = memory_get_peak_usage(true);
            $this->ajax_calls[$this->current_action]['queries'] = get_num_queries();
            
            // Try to capture response size
            $this->ajax_calls[$this->current_action]['response_size'] = $this->estimate_response_size();
            
            // Detect plugin
            $this->ajax_calls[$this->current_action]['plugin'] = $this->detect_ajax_plugin($this->current_action);
            
            // Save to database
            $this->save_ajax_call($this->ajax_calls[$this->current_action]);
        }
    }
    
    /**
     * Track AJAX handler
     */
    public function track_ajax_handler() {
        $action = current_filter();
        $action = str_replace(array('wp_ajax_', 'wp_ajax_nopriv_'), '', $action);
        
        if (!isset($this->ajax_calls[$action])) {
            $this->ajax_calls[$action] = array(
                'action' => $action,
                'count' => 0,
                'total_time' => 0,
                'total_memory' => 0
            );
        }
        
        $this->ajax_calls[$action]['count']++;
    }
    
    /**
     * Track heartbeat
     */
    public function track_heartbeat() {
        static $heartbeat_count = 0;
        $heartbeat_count++;
        
        $this->ajax_calls['heartbeat_summary'] = array(
            'count' => $heartbeat_count,
            'interval' => apply_filters('heartbeat_settings', array())
        );
    }
    
    /**
     * Get AJAX nonce
     */
    private function get_ajax_nonce() {
        // Check common nonce fields
        $nonce_fields = array('_wpnonce', '_ajax_nonce', 'nonce', 'security');
        
        foreach ($nonce_fields as $field) {
            if (isset($_REQUEST[$field])) {
                return $_REQUEST[$field];
            }
        }
        
        return null;
    }
    
    /**
     * Calculate request size
     */
    private function calculate_request_size() {
        $size = 0;
        
        // POST data
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $size += strlen(file_get_contents('php://input'));
        }
        
        // GET data
        if (!empty($_GET)) {
            $size += strlen(http_build_query($_GET));
        }
        
        return $size;
    }
    
    /**
     * Estimate response size
     */
    private function estimate_response_size() {
        // Get output buffer content if available
        $buffers = ob_get_status(true);
        $total_size = 0;
        
        foreach ($buffers as $buffer) {
            if (isset($buffer['size'])) {
                $total_size += $buffer['size'];
            }
        }
        
        return $total_size;
    }
    
    /**
     * Detect AJAX plugin
     */
    private function detect_ajax_plugin($action) {
        global $wp_filter;
        
        $hook = 'wp_ajax_' . $action;
        
        if (isset($wp_filter[$hook])) {
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $plugin = $this->get_callback_plugin($callback['function']);
                    if ($plugin) {
                        return $plugin;
                    }
                }
            }
        }
        
        // Check nopriv version
        $hook = 'wp_ajax_nopriv_' . $action;
        if (isset($wp_filter[$hook])) {
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $plugin = $this->get_callback_plugin($callback['function']);
                    if ($plugin) {
                        return $plugin;
                    }
                }
            }
        }
        
        return null;
    }
    
    /**
     * Get callback plugin
     */
    private function get_callback_plugin($callback) {
        if (is_array($callback)) {
            if (is_object($callback[0])) {
                $class = get_class($callback[0]);
                $reflection = new ReflectionClass($class);
                $file = $reflection->getFileName();
            } else {
                // Static method
                try {
                    $reflection = new ReflectionMethod($callback[0], $callback[1]);
                    $file = $reflection->getFileName();
                } catch (Exception $e) {
                    return null;
                }
            }
        } elseif (is_string($callback)) {
            if (function_exists($callback)) {
                $reflection = new ReflectionFunction($callback);
                $file = $reflection->getFileName();
            } else {
                return null;
            }
        } else {
            return null;
        }
        
        if (isset($file)) {
            $plugin_info = IPP_Plugin_Detector::detect_plugin_from_file($file);
            if ($plugin_info) {
                return $plugin_info['name'];
            }
        }
        
        return null;
    }
    
    /**
     * Save AJAX call data
     */
    private function save_ajax_call($data) {
        IPP_Data_Store::save_ajax_call(array(
            'action' => $data['action'],
            'plugin_name' => isset($data['plugin']) ? $data['plugin'] : null,
            'execution_time' => $data['execution_time'],
            'memory_usage' => $data['memory_used'] / 1048576, // Convert to MB
            'response_size' => isset($data['response_size']) ? $data['response_size'] : null,
            'query_count' => isset($data['queries']) ? $data['queries'] : 0,
            'is_admin' => $data['is_admin'],
            'user_id' => $data['user_id']
        ));
    }
    
    /**
     * Analyze AJAX performance
     */
    public function analyze_ajax_performance() {
        if (!wp_doing_ajax()) {
            return;
        }
        
        $analysis = array(
            'current_action' => $this->current_action,
            'ajax_calls' => $this->ajax_calls,
            'performance_issues' => $this->identify_performance_issues(),
            'recommendations' => $this->generate_ajax_recommendations()
        );
        
        // Store analysis
        set_transient('ipp_audit_ajax_analysis_' . $this->current_action, $analysis, 300);
        
        // Save recommendations
        $this->save_ajax_recommendations($analysis);
    }
    
    /**
     * Identify performance issues
     */
    private function identify_performance_issues() {
        $issues = array();
        
        foreach ($this->ajax_calls as $action => $data) {
            if (!isset($data['execution_time'])) {
                continue;
            }
            
            // Slow AJAX calls (> 1 second)
            if ($data['execution_time'] > 1.0) {
                $issues[] = array(
                    'type' => 'slow_ajax',
                    'action' => $action,
                    'execution_time' => $data['execution_time'],
                    'severity' => $data['execution_time'] > 3.0 ? 'high' : 'medium'
                );
            }
            
            // High memory usage (> 32MB)
            if (isset($data['memory_used']) && $data['memory_used'] > 33554432) {
                $issues[] = array(
                    'type' => 'high_memory',
                    'action' => $action,
                    'memory_used' => $data['memory_used'],
                    'severity' => $data['memory_used'] > 67108864 ? 'high' : 'medium'
                );
            }
            
            // Excessive queries (> 50)
            if (isset($data['queries']) && $data['queries'] > 50) {
                $issues[] = array(
                    'type' => 'excessive_queries',
                    'action' => $action,
                    'query_count' => $data['queries'],
                    'severity' => $data['queries'] > 100 ? 'high' : 'medium'
                );
            }
            
            // Large responses (> 1MB)
            if (isset($data['response_size']) && $data['response_size'] > 1048576) {
                $issues[] = array(
                    'type' => 'large_response',
                    'action' => $action,
                    'response_size' => $data['response_size'],
                    'severity' => $data['response_size'] > 5242880 ? 'high' : 'medium'
                );
            }
        }
        
        return $issues;
    }
    
    /**
     * Generate AJAX recommendations
     */
    private function generate_ajax_recommendations() {
        $recommendations = array();
        $issues = $this->identify_performance_issues();
        
        foreach ($issues as $issue) {
            switch ($issue['type']) {
                case 'slow_ajax':
                    $recommendations[] = array(
                        'type' => 'optimization',
                        'message' => sprintf(
                            'AJAX action "%s" is taking %.2f seconds. Consider implementing caching or optimizing the handler.',
                            $issue['action'],
                            $issue['execution_time']
                        ),
                        'severity' => $issue['severity']
                    );
                    break;
                    
                case 'high_memory':
                    $recommendations[] = array(
                        'type' => 'memory',
                        'message' => sprintf(
                            'AJAX action "%s" uses %s of memory. Review data processing and consider pagination.',
                            $issue['action'],
                            size_format($issue['memory_used'])
                        ),
                        'severity' => $issue['severity']
                    );
                    break;
                    
                case 'excessive_queries':
                    $recommendations[] = array(
                        'type' => 'database',
                        'message' => sprintf(
                            'AJAX action "%s" executes %d queries. Implement query caching or batch operations.',
                            $issue['action'],
                            $issue['query_count']
                        ),
                        'severity' => $issue['severity']
                    );
                    break;
                    
                case 'large_response':
                    $recommendations[] = array(
                        'type' => 'response_size',
                        'message' => sprintf(
                            'AJAX action "%s" returns %s of data. Consider pagination or data compression.',
                            $issue['action'],
                            size_format($issue['response_size'])
                        ),
                        'severity' => $issue['severity']
                    );
                    break;
            }
        }
        
        // Check for heartbeat optimization
        if (isset($this->ajax_calls['heartbeat_summary'])) {
            $heartbeat = $this->ajax_calls['heartbeat_summary'];
            if ($heartbeat['count'] > 10) {
                $recommendations[] = array(
                    'type' => 'heartbeat',
                    'message' => 'Consider adjusting WordPress Heartbeat API frequency to reduce server load.',
                    'severity' => 'low'
                );
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Save AJAX recommendations
     */
    private function save_ajax_recommendations($analysis) {
        foreach ($analysis['performance_issues'] as $issue) {
            $title = '';
            $description = '';
            
            switch ($issue['type']) {
                case 'slow_ajax':
                    $title = sprintf('Slow AJAX: %s', $issue['action']);
                    $description = sprintf(
                        'AJAX action "%s" takes %.2f seconds to complete. This delays user interactions.',
                        $issue['action'],
                        $issue['execution_time']
                    );
                    break;
                    
                case 'high_memory':
                    $title = sprintf('High Memory AJAX: %s', $issue['action']);
                    $description = sprintf(
                        'AJAX action "%s" uses %s of memory, which may cause memory limit issues.',
                        $issue['action'],
                        size_format($issue['memory_used'])
                    );
                    break;
                    
                case 'excessive_queries':
                    $title = sprintf('Query Heavy AJAX: %s', $issue['action']);
                    $description = sprintf(
                        'AJAX action "%s" runs %d database queries, causing database strain.',
                        $issue['action'],
                        $issue['query_count']
                    );
                    break;
            }
            
            if ($title) {
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'ajax_performance',
                    'severity' => $issue['severity'],
                    'title' => $title,
                    'description' => $description,
                    'impact_score' => $this->calculate_impact_score($issue),
                    'fix_difficulty' => 'medium',
                    'data' => $issue
                ));
            }
        }
    }
    
    /**
     * Calculate impact score
     */
    private function calculate_impact_score($issue) {
        switch ($issue['type']) {
            case 'slow_ajax':
                return min(100, $issue['execution_time'] * 20);
            case 'high_memory':
                return min(100, ($issue['memory_used'] / 1048576) / 2);
            case 'excessive_queries':
                return min(100, $issue['query_count'] / 2);
            case 'large_response':
                return min(100, ($issue['response_size'] / 1048576) * 10);
            default:
                return 50;
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'ajax_calls' => $this->ajax_calls,
            'current_action' => $this->current_action,
            'performance_issues' => $this->identify_performance_issues(),
            'total_calls' => count($this->ajax_calls)
        );
    }
}