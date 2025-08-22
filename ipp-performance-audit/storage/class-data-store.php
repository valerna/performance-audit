<?php
// File: ipp-performance-audit/storage/class-data-store.php

/**
 * Data storage management class
 */
class IPP_Data_Store {
    
    /**
     * Current request ID
     */
    private static $request_id = null;
    
    /**
     * Batch insert buffer
     */
    private static $batch_buffer = array();
    
    /**
     * Buffer size threshold
     */
    const BATCH_SIZE = 50;
    
    /**
     * Get or generate request ID
     */
    public static function get_request_id() {
        if (self::$request_id === null) {
            self::$request_id = md5(uniqid('ipp_audit_', true));
        }
        return self::$request_id;
    }
    
    /**
     * Save metrics data
     */
    public static function save_metrics($data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        $defaults = array(
            'request_id' => self::get_request_id(),
            'page_type' => IPP_Audit_Constants::get_current_page_type(),
            'url' => self::get_current_url(),
            'total_load_time' => 0,
            'memory_peak' => memory_get_peak_usage(true) / 1048576,
            'memory_usage' => memory_get_usage(true) / 1048576,
            'query_count' => get_num_queries(),
            'query_time' => 0,
            'plugin_count' => count(get_option('active_plugins', array())),
            'asset_count' => 0,
            'cache_hits' => 0,
            'cache_misses' => 0,
            'user_id' => get_current_user_id(),
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($data, $defaults);
        
        return $wpdb->insert($table_name, $data);
    }
    
    /**
     * Save plugin load data
     */
    public static function save_plugin_load($plugin_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_plugin_loads';
        
        $defaults = array(
            'request_id' => self::get_request_id(),
            'plugin_name' => '',
            'plugin_file' => '',
            'load_time' => 0,
            'memory_before' => 0,
            'memory_after' => 0,
            'hooks_added' => 0,
            'queries_run' => 0,
            'query_time' => 0,
            'assets_enqueued' => '',
            'load_order' => 0,
            'is_active' => true,
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($plugin_data, $defaults);
        
        // Convert assets array to JSON if needed
        if (is_array($data['assets_enqueued'])) {
            $data['assets_enqueued'] = json_encode($data['assets_enqueued']);
        }
        
        return $wpdb->insert($table_name, $data);
    }
    
    /**
     * Save asset data
     */
    public static function save_asset($asset_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_assets';
        
        $defaults = array(
            'request_id' => self::get_request_id(),
            'asset_type' => 'other',
            'handle' => null,
            'src' => '',
            'plugin_name' => null,
            'size' => null,
            'load_time' => null,
            'is_external' => false,
            'is_render_blocking' => false,
            'is_duplicate' => false,
            'duplicate_of' => null,
            'in_footer' => false,
            'dependencies' => null,
            'version' => null,
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($asset_data, $defaults);
        
        // Convert dependencies array to JSON if needed
        if (is_array($data['dependencies'])) {
            $data['dependencies'] = json_encode($data['dependencies']);
        }
        
        // Add to batch buffer
        self::add_to_batch('assets', $data);
        
        return true;
    }
    
    /**
     * Save query data
     */
    public static function save_query($query_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_queries';
        
        $defaults = array(
            'request_id' => self::get_request_id(),
            'query_hash' => '',
            'query_sql' => '',
            'calling_function' => '',
            'plugin_name' => null,
            'execution_time' => 0,
            'rows_examined' => null,
            'rows_affected' => null,
            'is_slow' => false,
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($query_data, $defaults);
        
        // Generate query hash if not provided
        if (empty($data['query_hash'])) {
            $data['query_hash'] = md5($data['query_sql']);
        }
        
        // Determine if query is slow
        $slow_threshold = get_option('ipp_audit_slow_query_threshold', 0.05);
        if ($data['execution_time'] > $slow_threshold) {
            $data['is_slow'] = true;
        }
        
        // Add to batch buffer
        self::add_to_batch('queries', $data);
        
        return true;
    }
    
    /**
     * Save AJAX call data
     */
    public static function save_ajax_call($ajax_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_ajax_calls';
        
        $defaults = array(
            'action' => '',
            'plugin_name' => null,
            'execution_time' => 0,
            'memory_usage' => memory_get_usage(true) / 1048576,
            'response_size' => null,
            'query_count' => get_num_queries(),
            'is_admin' => is_admin(),
            'user_id' => get_current_user_id(),
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($ajax_data, $defaults);
        
        return $wpdb->insert($table_name, $data);
    }
    
    /**
     * Save cache hit/miss data
     */
    public static function save_cache_event($cache_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_cache_hits';
        
        $defaults = array(
            'request_id' => self::get_request_id(),
            'cache_type' => 'object',
            'cache_key' => '',
            'hit_miss' => 'miss',
            'plugin_name' => null,
            'size' => null,
            'timestamp' => current_time('mysql')
        );
        
        $data = wp_parse_args($cache_data, $defaults);
        
        // Add to batch buffer
        self::add_to_batch('cache', $data);
        
        return true;
    }
    
    /**
     * Save recommendation
     */
    public static function save_recommendation($recommendation_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        // Check if similar recommendation already exists
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_name 
            WHERE type = %s AND plugin_name = %s AND is_resolved = 0 AND title = %s",
            $recommendation_data['type'],
            $recommendation_data['plugin_name'],
            $recommendation_data['title']
        ));
        
        if ($existing) {
            // Update existing recommendation
            return $wpdb->update(
                $table_name,
                array(
                    'description' => $recommendation_data['description'],
                    'impact_score' => $recommendation_data['impact_score'],
                    'data' => isset($recommendation_data['data']) ? json_encode($recommendation_data['data']) : null,
                    'updated_at' => current_time('mysql')
                ),
                array('id' => $existing)
            );
        }
        
        $defaults = array(
            'type' => '',
            'severity' => 'medium',
            'plugin_name' => null,
            'title' => '',
            'description' => '',
            'impact_score' => 0,
            'fix_difficulty' => 'medium',
            'is_resolved' => false,
            'resolved_at' => null,
            'data' => null,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        );
        
        $data = wp_parse_args($recommendation_data, $defaults);
        
        // Convert data array to JSON if needed
        if (is_array($data['data'])) {
            $data['data'] = json_encode($data['data']);
        }
        
        return $wpdb->insert($table_name, $data);
    }
    
    /**
     * Save report
     */
    public static function save_report($report_data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_reports';
        
        $defaults = array(
            'report_type' => 'custom',
            'title' => '',
            'data' => '',
            'generated_by' => get_current_user_id(),
            'created_at' => current_time('mysql')
        );
        
        $data = wp_parse_args($report_data, $defaults);
        
        // Convert data array to JSON if needed
        if (is_array($data['data']) || is_object($data['data'])) {
            $data['data'] = json_encode($data['data']);
        }
        
        $result = $wpdb->insert($table_name, $data);
        
        if ($result) {
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    /**
     * Add data to batch buffer
     */
    private static function add_to_batch($type, $data) {
        if (!isset(self::$batch_buffer[$type])) {
            self::$batch_buffer[$type] = array();
        }
        
        self::$batch_buffer[$type][] = $data;
        
        // Flush if buffer is full
        if (count(self::$batch_buffer[$type]) >= self::BATCH_SIZE) {
            self::flush_batch($type);
        }
    }
    
    /**
     * Flush batch buffer
     */
    public static function flush_batch($type = null) {
        global $wpdb;
        
        if ($type === null) {
            // Flush all buffers
            foreach (self::$batch_buffer as $buffer_type => $buffer_data) {
                self::flush_batch($buffer_type);
            }
            return;
        }
        
        if (!isset(self::$batch_buffer[$type]) || empty(self::$batch_buffer[$type])) {
            return;
        }
        
        $table_map = array(
            'assets' => $wpdb->prefix . 'ipp_audit_assets',
            'queries' => $wpdb->prefix . 'ipp_audit_queries',
            'cache' => $wpdb->prefix . 'ipp_audit_cache_hits'
        );
        
        if (!isset($table_map[$type])) {
            return;
        }
        
        $table_name = $table_map[$type];
        $data = self::$batch_buffer[$type];
        
        // Build batch insert query
        $values = array();
        $place_holders = array();
        
        foreach ($data as $row) {
            $place_holders[] = '(' . implode(', ', array_fill(0, count($row), '%s')) . ')';
            $values = array_merge($values, array_values($row));
        }
        
        $columns = implode('`, `', array_keys($data[0]));
        $sql = "INSERT INTO $table_name (`$columns`) VALUES " . implode(', ', $place_holders);
        
        $wpdb->query($wpdb->prepare($sql, $values));
        
        // Clear buffer
        self::$batch_buffer[$type] = array();
    }
    
    /**
     * Get metrics for time period
     */
    public static function get_metrics($start_date = null, $end_date = null, $page_type = null) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_metrics';
        
        $where = array();
        $values = array();
        
        if ($start_date) {
            $where[] = 'timestamp >= %s';
            $values[] = $start_date;
        }
        
        if ($end_date) {
            $where[] = 'timestamp <= %s';
            $values[] = $end_date;
        }
        
        if ($page_type) {
            $where[] = 'page_type = %s';
            $values[] = $page_type;
        }
        
        $where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        $query = "SELECT * FROM $table_name $where_clause ORDER BY timestamp DESC";
        
        if (!empty($values)) {
            $query = $wpdb->prepare($query, $values);
        }
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get plugin performance data
     */
    public static function get_plugin_performance($plugin_name = null, $limit = 100) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_plugin_loads';
        
        if ($plugin_name) {
            $query = $wpdb->prepare(
                "SELECT * FROM $table_name WHERE plugin_name = %s ORDER BY timestamp DESC LIMIT %d",
                $plugin_name,
                $limit
            );
        } else {
            $query = $wpdb->prepare(
                "SELECT plugin_name, 
                    AVG(load_time) as avg_load_time,
                    MAX(load_time) as max_load_time,
                    MIN(load_time) as min_load_time,
                    AVG(memory_after - memory_before) as avg_memory,
                    COUNT(*) as sample_count
                FROM $table_name 
                GROUP BY plugin_name 
                ORDER BY avg_load_time DESC 
                LIMIT %d",
                $limit
            );
        }
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get current URL
     */
    private static function get_current_url() {
        if (wp_doing_ajax()) {
            return admin_url('admin-ajax.php');
        }
        
        if (wp_doing_cron()) {
            return site_url('/wp-cron.php');
        }
        
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        return $protocol . '://' . $host . $uri;
    }
    
    /**
     * Clean old data
     */
    public static function cleanup_old_data($days = 30) {
        global $wpdb;
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
        
        $tables = array(
            $wpdb->prefix . 'ipp_audit_metrics',
            $wpdb->prefix . 'ipp_audit_plugin_loads',
            $wpdb->prefix . 'ipp_audit_assets',
            $wpdb->prefix . 'ipp_audit_queries',
            $wpdb->prefix . 'ipp_audit_ajax_calls',
            $wpdb->prefix . 'ipp_audit_cache_hits'
        );
        
        foreach ($tables as $table) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM $table WHERE timestamp < %s",
                $cutoff_date
            ));
        }
        
        // Optimize tables
        foreach ($tables as $table) {
            $wpdb->query("OPTIMIZE TABLE $table");
        }
    }
}