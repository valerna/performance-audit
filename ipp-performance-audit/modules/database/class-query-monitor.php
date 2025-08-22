<?php
// File: ipp-performance-audit/modules/database/class-query-monitor.php

/**
 * Database query monitoring module
 */
class IPP_Query_Monitor {
    
    /**
     * Tracked queries
     */
    private $queries = array();
    
    /**
     * Query start times
     */
    private $query_starts = array();
    
    /**
     * Duplicate queries
     */
    private $duplicate_queries = array();
    
    /**
     * Slow queries
     */
    private $slow_queries = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        // Enable query tracking if not already enabled
        if (!defined('SAVEQUERIES')) {
            define('SAVEQUERIES', true);
        }
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        // Monitor queries
        $loader->add_filter('query', $this, 'log_query_start', 1);
        $loader->add_filter('query', $this, 'log_query_end', 999999);
        
        // Analyze at shutdown
        $loader->add_action('shutdown', $this, 'analyze_queries', 997);
        
        // Hook into specific query types
        $loader->add_action('pre_get_posts', $this, 'monitor_wp_query', 10);
        $loader->add_filter('posts_request', $this, 'monitor_posts_query', 10, 2);
        $loader->add_filter('terms_pre_query', $this, 'monitor_terms_query', 10, 2);
        $loader->add_filter('pre_get_users', $this, 'monitor_users_query', 10);
    }
    
    /**
     * Log query start
     */
    public function log_query_start($query) {
        $hash = md5($query);
        $this->query_starts[$hash] = microtime(true);
        return $query;
    }
    
    /**
     * Log query end
     */
    public function log_query_end($query) {
        $hash = md5($query);
        $execution_time = 0;
        
        if (isset($this->query_starts[$hash])) {
            $execution_time = microtime(true) - $this->query_starts[$hash];
            unset($this->query_starts[$hash]);
        }
        
        // Get calling function
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        $caller = $this->get_query_caller($trace);
        
        // Detect plugin
        $plugin = $this->detect_query_plugin($trace);
        
        // Store query data
        $query_data = array(
            'sql' => $query,
            'hash' => $hash,
            'time' => $execution_time,
            'caller' => $caller,
            'plugin' => $plugin,
            'type' => $this->get_query_type($query),
            'timestamp' => microtime(true)
        );
        
        $this->queries[] = $query_data;
        
        // Track duplicates
        if (!isset($this->duplicate_queries[$hash])) {
            $this->duplicate_queries[$hash] = array(
                'query' => $query,
                'count' => 0,
                'total_time' => 0,
                'callers' => array()
            );
        }
        
        $this->duplicate_queries[$hash]['count']++;
        $this->duplicate_queries[$hash]['total_time'] += $execution_time;
        $this->duplicate_queries[$hash]['callers'][] = $caller;
        
        // Track slow queries
        $slow_threshold = get_option('ipp_audit_slow_query_threshold', 0.05);
        if ($execution_time > $slow_threshold) {
            $this->slow_queries[] = $query_data;
        }
        
        return $query;
    }
    
    /**
     * Get query caller from trace
     */
    private function get_query_caller($trace) {
        $caller = 'Unknown';
        
        foreach ($trace as $call) {
            // Skip database abstraction layer
            if (isset($call['class']) && in_array($call['class'], array('wpdb', 'W3_Db'))) {
                continue;
            }
            
            // Skip our own monitoring
            if (isset($call['class']) && strpos($call['class'], 'IPP_') === 0) {
                continue;
            }
            
            if (isset($call['class']) && isset($call['function'])) {
                $caller = $call['class'] . '::' . $call['function'];
                break;
            } elseif (isset($call['function'])) {
                $caller = $call['function'];
                break;
            }
        }
        
        return $caller;
    }
    
    /**
     * Detect plugin from trace
     */
    private function detect_query_plugin($trace) {
        foreach ($trace as $call) {
            if (isset($call['file'])) {
                $plugin_info = IPP_Plugin_Detector::detect_plugin_from_file($call['file']);
                if ($plugin_info && $plugin_info['name'] !== 'WordPress Core') {
                    return $plugin_info['name'];
                }
            }
        }
        
        return null;
    }
    
    /**
     * Get query type
     */
    private function get_query_type($query) {
        $query = trim($query);
        $first_word = strtoupper(substr($query, 0, strpos($query, ' ')));
        
        if (in_array($first_word, IPP_Audit_Constants::QUERY_TYPES)) {
            return $first_word;
        }
        
        return 'OTHER';
    }
    
    /**
     * Monitor WP_Query
     */
    public function monitor_wp_query($query) {
        if (!is_admin()) {
            $this->track_query_vars($query);
        }
    }
    
    /**
     * Monitor posts query
     */
    public function monitor_posts_query($request, $query) {
        // Track main query modifications
        if ($query->is_main_query()) {
            $this->queries[] = array(
                'type' => 'main_query',
                'sql' => $request,
                'query_vars' => $query->query_vars,
                'is_single' => $query->is_single(),
                'is_page' => $query->is_page(),
                'is_archive' => $query->is_archive(),
                'is_search' => $query->is_search()
            );
        }
        
        return $request;
    }
    
    /**
     * Monitor terms query
     */
    public function monitor_terms_query($terms, $query) {
        // Track taxonomy queries
        if (isset($query->query_vars['taxonomy'])) {
            $this->queries[] = array(
                'type' => 'taxonomy_query',
                'taxonomy' => $query->query_vars['taxonomy'],
                'count' => is_array($terms) ? count($terms) : 0
            );
        }
        
        return $terms;
    }
    
    /**
     * Monitor users query
     */
    public function monitor_users_query($query) {
        // Track user queries
        $this->queries[] = array(
            'type' => 'user_query',
            'query_vars' => $query->query_vars
        );
    }
    
    /**
     * Track query vars
     */
    private function track_query_vars($query) {
        $inefficient_vars = array();
        
        // Check for inefficient query variables
        if (isset($query->query_vars['meta_query']) && is_array($query->query_vars['meta_query'])) {
            $meta_count = count($query->query_vars['meta_query']);
            if ($meta_count > 3) {
                $inefficient_vars[] = sprintf('Multiple meta queries (%d)', $meta_count);
            }
        }
        
        if (isset($query->query_vars['posts_per_page']) && $query->query_vars['posts_per_page'] == -1) {
            $inefficient_vars[] = 'Unlimited posts per page';
        }
        
        if (!empty($query->query_vars['meta_key']) && empty($query->query_vars['meta_value'])) {
            $inefficient_vars[] = 'Meta key without meta value';
        }
        
        if (!empty($inefficient_vars)) {
            $this->queries[] = array(
                'type' => 'inefficient_query',
                'issues' => $inefficient_vars,
                'query_vars' => $query->query_vars
            );
        }
    }
    
    /**
     * Analyze queries
     */
    public function analyze_queries() {
        global $wpdb;
        
        // Get WordPress tracked queries if available
        if (defined('SAVEQUERIES') && SAVEQUERIES && !empty($wpdb->queries)) {
            $this->analyze_wpdb_queries($wpdb->queries);
        }
        
        // Analyze our tracked queries
        $analysis = array(
            'total_queries' => count($this->queries),
            'total_time' => array_sum(array_column($this->queries, 'time')),
            'slow_queries' => $this->slow_queries,
            'duplicate_queries' => $this->find_excessive_duplicates(),
            'queries_by_type' => $this->group_queries_by_type(),
            'queries_by_plugin' => $this->group_queries_by_plugin(),
            'inefficient_patterns' => $this->find_inefficient_patterns(),
            'recommendations' => $this->generate_query_recommendations()
        );
        
        // Store analysis
        set_transient('ipp_audit_query_analysis', $analysis, 300);
        
        // Save slow queries to database
        $this->save_slow_queries();
        
        // Save recommendations
        $this->save_query_recommendations($analysis);
    }
    
    /**
     * Analyze wpdb queries
     */
    private function analyze_wpdb_queries($wpdb_queries) {
        foreach ($wpdb_queries as $query_data) {
            list($query, $elapsed, $caller) = $query_data;
            
            // Detect plugin from caller
            $plugin = null;
            if (is_string($caller)) {
                // Try to detect plugin from function name
                $parts = explode('\\', $caller);
                if (count($parts) > 1) {
                    $plugin = $parts[0];
                }
            }
            
            IPP_Data_Store::save_query(array(
                'query_sql' => $query,
                'calling_function' => $caller,
                'plugin_name' => $plugin,
                'execution_time' => $elapsed
            ));
        }
    }
    
    /**
     * Find excessive duplicates
     */
    private function find_excessive_duplicates() {
        $excessive = array();
        
        foreach ($this->duplicate_queries as $hash => $data) {
            if ($data['count'] > 5) {
                $excessive[] = array(
                    'query' => $this->sanitize_query_for_display($data['query']),
                    'count' => $data['count'],
                    'total_time' => $data['total_time'],
                    'avg_time' => $data['total_time'] / $data['count'],
                    'callers' => array_unique($data['callers'])
                );
            }
        }
        
        // Sort by count
        usort($excessive, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        return array_slice($excessive, 0, 10);
    }
    
    /**
     * Group queries by type
     */
    private function group_queries_by_type() {
        $types = array();
        
        foreach ($this->queries as $query) {
            $type = $query['type'];
            if (!isset($types[$type])) {
                $types[$type] = array(
                    'count' => 0,
                    'total_time' => 0
                );
            }
            
            $types[$type]['count']++;
            $types[$type]['total_time'] += $query['time'];
        }
        
        return $types;
    }
    
    /**
     * Group queries by plugin
     */
    private function group_queries_by_plugin() {
        $plugins = array();
        
        foreach ($this->queries as $query) {
            if (!empty($query['plugin'])) {
                if (!isset($plugins[$query['plugin']])) {
                    $plugins[$query['plugin']] = array(
                        'count' => 0,
                        'total_time' => 0,
                        'slow_count' => 0
                    );
                }
                
                $plugins[$query['plugin']]['count']++;
                $plugins[$query['plugin']]['total_time'] += $query['time'];
                
                if ($query['time'] > 0.05) {
                    $plugins[$query['plugin']]['slow_count']++;
                }
            }
        }
        
        // Sort by total time
        uasort($plugins, function($a, $b) {
            return $b['total_time'] - $a['total_time'];
        });
        
        return $plugins;
    }
    
    /**
     * Find inefficient patterns
     */
    private function find_inefficient_patterns() {
        $patterns = array();
        
        foreach ($this->queries as $query) {
            $sql = $query['sql'];
            
            // Check for SELECT *
            if (preg_match('/SELECT\s+\*/i', $sql)) {
                $patterns['select_all'][] = $this->sanitize_query_for_display($sql);
            }
            
            // Check for missing indexes (LIKE without index)
            if (preg_match('/WHERE.*LIKE\s+[\'"]%/i', $sql)) {
                $patterns['leading_wildcard'][] = $this->sanitize_query_for_display($sql);
            }
            
            // Check for NOT IN with large lists
            if (preg_match('/NOT\s+IN\s*\([^)]{100,}\)/i', $sql)) {
                $patterns['large_not_in'][] = $this->sanitize_query_for_display($sql);
            }
            
            // Check for multiple JOINs
            if (substr_count(strtoupper($sql), 'JOIN') > 3) {
                $patterns['multiple_joins'][] = $this->sanitize_query_for_display($sql);
            }
            
            // Check for subqueries
            if (preg_match('/SELECT.*FROM.*SELECT/i', $sql)) {
                $patterns['subqueries'][] = $this->sanitize_query_for_display($sql);
            }
        }
        
        return $patterns;
    }
    
    /**
     * Sanitize query for display
     */
    private function sanitize_query_for_display($query) {
        // Limit length
        if (strlen($query) > 200) {
            $query = substr($query, 0, 200) . '...';
        }
        
        // Remove sensitive data (simplified - in production, be more thorough)
        $query = preg_replace('/\b\d{4,}\b/', 'XXX', $query);
        
        return $query;
    }
    
    /**
     * Generate query recommendations
     */
    private function generate_query_recommendations() {
        $recommendations = array();
        
        // Check total query count
        if (count($this->queries) > 100) {
            $recommendations[] = array(
                'type' => 'excessive_queries',
                'message' => sprintf('%d queries executed. Consider implementing caching.', count($this->queries)),
                'severity' => 'high'
            );
        }
        
        // Check for slow queries
        if (count($this->slow_queries) > 0) {
            $recommendations[] = array(
                'type' => 'slow_queries',
                'message' => sprintf('%d slow queries detected.', count($this->slow_queries)),
                'severity' => 'high'
            );
        }
        
        // Check for duplicates
        $duplicate_count = 0;
        foreach ($this->duplicate_queries as $data) {
            if ($data['count'] > 1) {
                $duplicate_count += ($data['count'] - 1);
            }
        }
        
        if ($duplicate_count > 20) {
            $recommendations[] = array(
                'type' => 'duplicate_queries',
                'message' => sprintf('%d duplicate queries could be cached.', $duplicate_count),
                'severity' => 'medium'
            );
        }
        
        return $recommendations;
    }
    
    /**
     * Save slow queries
     */
    private function save_slow_queries() {
        foreach ($this->slow_queries as $query) {
            IPP_Data_Store::save_query(array(
                'query_sql' => $query['sql'],
                'query_hash' => $query['hash'],
                'calling_function' => $query['caller'],
                'plugin_name' => $query['plugin'],
                'execution_time' => $query['time'],
                'is_slow' => true
            ));
        }
    }
    
    /**
     * Save query recommendations
     */
    private function save_query_recommendations($analysis) {
        // Excessive duplicates
        if (count($analysis['duplicate_queries']) > 0) {
            $worst_duplicate = $analysis['duplicate_queries'][0];
            
            IPP_Data_Store::save_recommendation(array(
                'type' => 'duplicate_queries',
                'severity' => 'high',
                'title' => 'Excessive Duplicate Queries',
                'description' => sprintf(
                    'The same query is being executed %d times. Total time: %.2fms. Consider implementing query caching.',
                    $worst_duplicate['count'],
                    $worst_duplicate['total_time'] * 1000
                ),
                'impact_score' => min(100, $worst_duplicate['count'] * 5),
                'fix_difficulty' => 'medium',
                'data' => $worst_duplicate
            ));
        }
        
        // Slow queries
        if (count($this->slow_queries) > 0) {
            $slowest = $this->slow_queries[0];
            
            IPP_Data_Store::save_recommendation(array(
                'type' => 'slow_query',
                'severity' => 'high',
                'plugin_name' => $slowest['plugin'],
                'title' => 'Slow Database Query',
                'description' => sprintf(
                    'Query taking %.2fms: %s',
                    $slowest['time'] * 1000,
                    $this->sanitize_query_for_display($slowest['sql'])
                ),
                'impact_score' => min(100, $slowest['time'] * 100),
                'fix_difficulty' => 'hard',
                'data' => $slowest
            ));
        }
        
        // Inefficient patterns
        if (!empty($analysis['inefficient_patterns'])) {
            foreach ($analysis['inefficient_patterns'] as $pattern => $queries) {
                if (count($queries) > 0) {
                    $title = '';
                    $description = '';
                    
                    switch ($pattern) {
                        case 'select_all':
                            $title = 'SELECT * Queries Detected';
                            $description = 'Queries using SELECT * fetch unnecessary data. Specify only needed columns.';
                            break;
                        case 'leading_wildcard':
                            $title = 'Leading Wildcard in LIKE Queries';
                            $description = 'LIKE queries with leading wildcards cannot use indexes efficiently.';
                            break;
                        case 'large_not_in':
                            $title = 'Large NOT IN Clauses';
                            $description = 'NOT IN with large lists is inefficient. Consider using LEFT JOIN instead.';
                            break;
                        case 'multiple_joins':
                            $title = 'Complex Queries with Multiple JOINs';
                            $description = 'Queries with many JOINs may indicate denormalization opportunities.';
                            break;
                        case 'subqueries':
                            $title = 'Subqueries Detected';
                            $description = 'Subqueries can often be rewritten as JOINs for better performance.';
                            break;
                    }
                    
                    if ($title) {
                        IPP_Data_Store::save_recommendation(array(
                            'type' => 'query_pattern',
                            'severity' => 'medium',
                            'title' => $title,
                            'description' => $description . sprintf(' Found %d instances.', count($queries)),
                            'impact_score' => min(100, count($queries) * 10),
                            'fix_difficulty' => 'medium',
                            'data' => array(
                                'pattern' => $pattern,
                                'examples' => array_slice($queries, 0, 3)
                            )
                        ));
                    }
                }
            }
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'total_queries' => count($this->queries),
            'total_time' => array_sum(array_column($this->queries, 'time')),
            'slow_queries' => count($this->slow_queries),
            'duplicate_queries' => count($this->duplicate_queries),
            'queries_by_type' => $this->group_queries_by_type(),
            'queries_by_plugin' => $this->group_queries_by_plugin()
        );
    }
}