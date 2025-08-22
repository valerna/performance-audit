<?php
/**
 * Slow Query Logger
 * 
 * Identifies and logs slow database queries with plugin attribution
 * 
 * @package IPP_Performance_Audit
 * @subpackage Modules/Database
 */

namespace IPP_Performance_Audit\Modules\Database;

class Slow_Query_Logger {
    
    /**
     * Queries data
     */
    private $queries = [];
    
    /**
     * Slow query threshold (seconds)
     */
    private $slow_threshold = 0.05; // 50ms
    
    /**
     * Very slow query threshold
     */
    private $very_slow_threshold = 0.1; // 100ms
    
    /**
     * Query patterns to monitor
     */
    private $problem_patterns = [];
    
    /**
     * Plugin query attribution
     */
    private $plugin_queries = [];
    
    /**
     * Initialize query logging
     */
    public function __construct() {
        if (!defined('SAVEQUERIES')) {
            define('SAVEQUERIES', true);
        }
        
        $this->init_monitoring();
        $this->define_problem_patterns();
    }
    
    /**
     * Initialize monitoring
     */
    private function init_monitoring() {
        // Hook into query monitoring
        add_filter('query', [$this, 'log_query_start'], 9999);
        add_filter('query_results', [$this, 'log_query_end'], 9999, 2);
        
        // Monitor specific query types
        add_action('pre_get_posts', [$this, 'monitor_wp_query'], 9999);
        add_action('pre_get_terms', [$this, 'monitor_term_query'], 9999);
        add_action('pre_get_comments', [$this, 'monitor_comment_query'], 9999);
        
        // Shutdown analysis
        add_action('shutdown', [$this, 'analyze_queries'], 9998);
    }
    
    /**
     * Define problematic query patterns
     */
    private function define_problem_patterns() {
        $this->problem_patterns = [
            'missing_index' => [
                'pattern' => '/WHERE.*(?:meta_key|meta_value|post_content|post_excerpt).*LIKE\s+\'%[^%]+%\'/i',
                'issue' => 'Wildcard search without index',
                'severity' => 'high'
            ],
            'no_limit' => [
                'pattern' => '/SELECT\s+\*.*FROM.*WHERE.*(?!LIMIT)/i',
                'issue' => 'SELECT * query without LIMIT',
                'severity' => 'medium'
            ],
            'large_join' => [
                'pattern' => '/JOIN.*JOIN.*JOIN.*JOIN/i',
                'issue' => 'Multiple table joins (4+)',
                'severity' => 'high'
            ],
            'autoload_options' => [
                'pattern' => '/SELECT.*FROM.*options.*WHERE.*autoload\s*=\s*[\'"]yes[\'"]/i',
                'issue' => 'Loading all autoload options',
                'severity' => 'medium'
            ],
            'uncached_meta' => [
                'pattern' => '/SELECT.*meta_value.*FROM.*(?:post|user|comment|term)meta.*WHERE/i',
                'issue' => 'Direct meta query (possibly uncached)',
                'severity' => 'medium'
            ],
            'large_in_clause' => [
                'pattern' => '/IN\s*\([^)]{500,}\)/i',
                'issue' => 'Large IN clause',
                'severity' => 'high'
            ],
            'subquery' => [
                'pattern' => '/SELECT.*\(SELECT.*FROM.*\).*FROM/i',
                'issue' => 'Nested subquery',
                'severity' => 'medium'
            ],
            'no_index_orderby' => [
                'pattern' => '/ORDER BY\s+(?:post_content|post_excerpt|meta_value|comment_content)/i',
                'issue' => 'ORDER BY on unindexed column',
                'severity' => 'high'
            ],
            'count_all' => [
                'pattern' => '/SELECT\s+COUNT\(\*\).*FROM.*(?:posts|postmeta)(?!.*LIMIT)/i',
                'issue' => 'Counting all rows without conditions',
                'severity' => 'medium'
            ]
        ];
    }
    
    /**
     * Log query start
     */
    public function log_query_start($query) {
        $query_id = md5($query . microtime(true));
        
        $this->queries[$query_id] = [
            'query' => $query,
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(true),
            'backtrace' => $this->get_query_backtrace()
        ];
        
        return $query;
    }
    
    /**
     * Log query end
     */
    public function log_query_end($results, $query) {
        $query_id = $this->find_query_id($query);
        
        if ($query_id && isset($this->queries[$query_id])) {
            $start = $this->queries[$query_id];
            $duration = microtime(true) - $start['start_time'];
            $memory = memory_get_usage(true) - $start['start_memory'];
            
            $this->queries[$query_id]['duration'] = $duration;
            $this->queries[$query_id]['memory'] = $memory;
            $this->queries[$query_id]['result_count'] = is_array($results) ? count($results) : 0;
            $this->queries[$query_id]['is_slow'] = $duration > $this->slow_threshold;
            $this->queries[$query_id]['is_very_slow'] = $duration > $this->very_slow_threshold;
            
            // Analyze query
            $this->analyze_single_query($query_id);
        }
        
        return $results;
    }
    
    /**
     * Find query ID
     */
    private function find_query_id($query) {
        foreach ($this->queries as $id => $data) {
            if ($data['query'] === $query && !isset($data['duration'])) {
                return $id;
            }
        }
        return null;
    }
    
    /**
     * Analyze single query
     */
    private function analyze_single_query($query_id) {
        $query_data = &$this->queries[$query_id];
        
        // Check for problematic patterns
        $query_data['problems'] = $this->check_query_problems($query_data['query']);
        
        // Attribute to plugin
        $query_data['plugin'] = $this->attribute_query_to_plugin($query_data['backtrace']);
        
        // Determine query type
        $query_data['type'] = $this->determine_query_type($query_data['query']);
        
        // Extract table info
        $query_data['tables'] = $this->extract_tables($query_data['query']);
        
        // Track by plugin
        if ($query_data['plugin']) {
            if (!isset($this->plugin_queries[$query_data['plugin']])) {
                $this->plugin_queries[$query_data['plugin']] = [
                    'count' => 0,
                    'total_time' => 0,
                    'slow_count' => 0,
                    'queries' => []
                ];
            }
            
            $this->plugin_queries[$query_data['plugin']]['count']++;
            $this->plugin_queries[$query_data['plugin']]['total_time'] += $query_data['duration'];
            
            if ($query_data['is_slow']) {
                $this->plugin_queries[$query_data['plugin']]['slow_count']++;
                $this->plugin_queries[$query_data['plugin']]['queries'][] = $query_id;
            }
        }
    }
    
    /**
     * Check query for problems
     */
    private function check_query_problems($query) {
        $problems = [];
        
        foreach ($this->problem_patterns as $key => $pattern_data) {
            if (preg_match($pattern_data['pattern'], $query)) {
                $problems[] = [
                    'type' => $key,
                    'issue' => $pattern_data['issue'],
                    'severity' => $pattern_data['severity']
                ];
            }
        }
        
        // Additional checks
        if (substr_count($query, 'JOIN') > 3) {
            $problems[] = [
                'type' => 'excessive_joins',
                'issue' => 'Too many JOINs in query',
                'severity' => 'high'
            ];
        }
        
        if (strlen($query) > 5000) {
            $problems[] = [
                'type' => 'query_too_long',
                'issue' => 'Query is extremely long',
                'severity' => 'medium'
            ];
        }
        
        return $problems;
    }
    
    /**
     * Get query backtrace
     */
    private function get_query_backtrace() {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15);
        $simplified = [];
        
        foreach ($backtrace as $trace) {
            if (isset($trace['file']) && strpos($trace['file'], 'wp-includes') === false) {
                $simplified[] = [
                    'file' => wp_normalize_path($trace['file']),
                    'line' => $trace['line'] ?? 0,
                    'function' => $trace['function'] ?? '',
                    'class' => $trace['class'] ?? ''
                ];
            }
        }
        
        return $simplified;
    }
    
    /**
     * Attribute query to plugin
     */
    private function attribute_query_to_plugin($backtrace) {
        foreach ($backtrace as $trace) {
            if (isset($trace['file'])) {
                // Check if it's from a plugin
                if (preg_match('/wp-content\/plugins\/([^\/]+)\//', $trace['file'], $matches)) {
                    return $matches[1];
                }
                
                // Check if it's from a theme
                if (preg_match('/wp-content\/themes\/([^\/]+)\//', $trace['file'], $matches)) {
                    return 'theme:' . $matches[1];
                }
                
                // Check for WooCommerce patterns
                if (strpos($trace['file'], 'woocommerce') !== false) {
                    return 'woocommerce';
                }
            }
            
            // Check class names
            if (isset($trace['class'])) {
                $known_plugins = [
                    'WC_' => 'woocommerce',
                    'Yoast' => 'yoast-seo',
                    'Perfmatters' => 'perfmatters',
                    'TM_Extra' => 'tm-extra-product-options',
                    'Zoomsounds' => 'zoomsounds'
                ];
                
                foreach ($known_plugins as $prefix => $plugin) {
                    if (strpos($trace['class'], $prefix) === 0) {
                        return $plugin;
                    }
                }
            }
        }
        
        return 'core';
    }
    
    /**
     * Determine query type
     */
    private function determine_query_type($query) {
        $query = strtoupper(trim($query));
        
        if (strpos($query, 'SELECT') === 0) {
            if (strpos($query, 'options') !== false) {
                return 'options';
            } elseif (strpos($query, 'posts') !== false) {
                return 'posts';
            } elseif (strpos($query, 'postmeta') !== false) {
                return 'postmeta';
            } elseif (strpos($query, 'users') !== false) {
                return 'users';
            } elseif (strpos($query, 'terms') !== false) {
                return 'terms';
            }
            return 'select';
        } elseif (strpos($query, 'INSERT') === 0) {
            return 'insert';
        } elseif (strpos($query, 'UPDATE') === 0) {
            return 'update';
        } elseif (strpos($query, 'DELETE') === 0) {
            return 'delete';
        }
        
        return 'other';
    }
    
    /**
     * Extract table names from query
     */
    private function extract_tables($query) {
        $tables = [];
        
        // Match table names after FROM, JOIN, UPDATE, INSERT INTO
        if (preg_match_all('/(?:FROM|JOIN|UPDATE|INSERT INTO)\s+`?(\w+)`?/i', $query, $matches)) {
            $tables = array_unique($matches[1]);
        }
        
        return $tables;
    }
    
    /**
     * Monitor WP_Query
     */
    public function monitor_wp_query($query) {
        if (!is_admin() || (defined('DOING_AJAX') && DOING_AJAX)) {
            $query_vars = $query->query_vars;
            
            // Check for problematic query vars
            if (isset($query_vars['posts_per_page']) && $query_vars['posts_per_page'] == -1) {
                $this->log_query_issue('wp_query', 'No pagination (posts_per_page = -1)', 'high');
            }
            
            if (isset($query_vars['meta_query']) && count($query_vars['meta_query']) > 3) {
                $this->log_query_issue('wp_query', 'Complex meta_query with multiple conditions', 'medium');
            }
            
            if (isset($query_vars['orderby']) && in_array($query_vars['orderby'], ['meta_value', 'meta_value_num'])) {
                $this->log_query_issue('wp_query', 'Ordering by meta value (slow)', 'medium');
            }
        }
    }
    
    /**
     * Monitor term queries
     */
    public function monitor_term_query($query) {
        $query_vars = $query->query_vars;
        
        if (empty($query_vars['number'])) {
            $this->log_query_issue('term_query', 'No limit on term query', 'medium');
        }
    }
    
    /**
     * Monitor comment queries
     */
    public function monitor_comment_query($query) {
        $query_vars = $query->query_vars;
        
        if (isset($query_vars['number']) && $query_vars['number'] > 100) {
            $this->log_query_issue('comment_query', 'Large number of comments requested', 'low');
        }
    }
    
    /**
     * Log query issue
     */
    private function log_query_issue($type, $issue, $severity) {
        $this->queries['issues'][] = [
            'type' => $type,
            'issue' => $issue,
            'severity' => $severity,
            'timestamp' => microtime(true),
            'backtrace' => $this->get_query_backtrace()
        ];
    }
    
    /**
     * Analyze all queries
     */
    public function analyze_queries() {
        global $wpdb;
        
        // Also capture WordPress tracked queries
        if (defined('SAVEQUERIES') && SAVEQUERIES && !empty($wpdb->queries)) {
            foreach ($wpdb->queries as $query_data) {
                $query = $query_data[0];
                $duration = $query_data[1];
                $caller = $query_data[2];
                
                $query_id = md5($query . $duration);
                
                if (!isset($this->queries[$query_id])) {
                    $this->queries[$query_id] = [
                        'query' => $query,
                        'duration' => $duration,
                        'caller' => $caller,
                        'is_slow' => $duration > $this->slow_threshold,
                        'is_very_slow' => $duration > $this->very_slow_threshold,
                        'problems' => $this->check_query_problems($query),
                        'type' => $this->determine_query_type($query),
                        'tables' => $this->extract_tables($query)
                    ];
                }
            }
        }
        
        $this->generate_report();
        $this->save_query_data();
    }
    
    /**
     * Generate query report
     */
    private function generate_report() {
        $total_queries = count($this->queries);
        $slow_queries = array_filter($this->queries, function($q) {
            return isset($q['is_slow']) && $q['is_slow'];
        });
        
        $this->report = [
            'total_queries' => $total_queries,
            'slow_queries' => count($slow_queries),
            'total_time' => array_sum(array_column($this->queries, 'duration')),
            'plugin_breakdown' => $this->plugin_queries,
            'query_types' => $this->get_query_type_breakdown(),
            'problematic_queries' => $this->get_problematic_queries(),
            'recommendations' => $this->generate_recommendations()
        ];
    }
    
    /**
     * Get query type breakdown
     */
    private function get_query_type_breakdown() {
        $breakdown = [];
        
        foreach ($this->queries as $query) {
            $type = $query['type'] ?? 'unknown';
            if (!isset($breakdown[$type])) {
                $breakdown[$type] = [
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0
                ];
            }
            
            $breakdown[$type]['count']++;
            $breakdown[$type]['total_time'] += $query['duration'] ?? 0;
        }
        
        foreach ($breakdown as $type => &$data) {
            $data['avg_time'] = $data['count'] > 0 ? $data['total_time'] / $data['count'] : 0;
        }
        
        return $breakdown;
    }
    
    /**
     * Get problematic queries
     */
    private function get_problematic_queries() {
        $problematic = [];
        
        foreach ($this->queries as $id => $query) {
            if (!empty($query['problems']) || 
                (isset($query['is_very_slow']) && $query['is_very_slow'])) {
                $problematic[] = [
                    'query' => substr($query['query'], 0, 200),
                    'duration' => $query['duration'] ?? 0,
                    'problems' => $query['problems'] ?? [],
                    'plugin' => $query['plugin'] ?? 'unknown',
                    'type' => $query['type'] ?? 'unknown'
                ];
            }
        }
        
        // Sort by duration
        usort($problematic, function($a, $b) {
            return $b['duration'] <=> $a['duration'];
        });
        
        return array_slice($problematic, 0, 20); // Top 20 problematic
    }
    
    /**
     * Generate recommendations
     */
    private function generate_recommendations() {
        $recommendations = [];
        
        // Check for common issues
        $issues = [
            'high_query_count' => [
                'condition' => count($this->queries) > 100,
                'message' => 'High number of database queries detected. Consider implementing query caching.'
            ],
            'slow_queries' => [
                'condition' => count(array_filter($this->queries, function($q) { 
                    return isset($q['is_slow']) && $q['is_slow']; 
                })) > 10,
                'message' => 'Multiple slow queries detected. Review and optimize database indexes.'
            ],
            'plugin_issues' => [
                'condition' => $this->has_plugin_issues(),
                'message' => 'Specific plugins are generating inefficient queries. Review plugin settings or consider alternatives.'
            ],
            'missing_indexes' => [
                'condition' => $this->has_missing_index_issues(),
                'message' => 'Queries performing full table scans. Add appropriate database indexes.'
            ]
        ];
        
        foreach ($issues as $key => $issue) {
            if ($issue['condition']) {
                $recommendations[] = [
                    'type' => $key,
                    'priority' => 'high',
                    'message' => $issue['message'],
                    'details' => $this->get_issue_details($key)
                ];
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Check for plugin issues
     */
    private function has_plugin_issues() {
        foreach ($this->plugin_queries as $plugin => $data) {
            if ($data['slow_count'] > 5 || ($data['count'] > 0 && $data['total_time'] / $data['count'] > 0.05)) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Check for missing index issues
     */
    private function has_missing_index_issues() {
        foreach ($this->queries as $query) {
            if (!empty($query['problems'])) {
                foreach ($query['problems'] as $problem) {
                    if ($problem['type'] === 'missing_index' || $problem['type'] === 'no_index_orderby') {
                        return true;
                    }
                }
            }
        }
        return false;
    }
    
    /**
     * Get issue details
     */
    private function get_issue_details($issue_type) {
        switch ($issue_type) {
            case 'plugin_issues':
                $plugins = [];
                foreach ($this->plugin_queries as $plugin => $data) {
                    if ($data['slow_count'] > 0) {
                        $plugins[] = $plugin . ' (' . $data['slow_count'] . ' slow queries)';
                    }
                }
                return ['plugins' => $plugins];
                
            case 'missing_indexes':
                $tables = [];
                foreach ($this->queries as $query) {
                    if (!empty($query['tables'])) {
                        foreach ($query['tables'] as $table) {
                            $tables[$table] = ($tables[$table] ?? 0) + 1;
                        }
                    }
                }
                return ['affected_tables' => array_keys($tables)];
                
            default:
                return [];
        }
    }
    
    /**
     * Save query data
     */
    private function save_query_data() {
        $data_store = new \IPP_Performance_Audit\Storage\Data_Store();
        
        $data_store->save('slow_queries', [
            'timestamp' => current_time('timestamp'),
            'page_url' => $_SERVER['REQUEST_URI'] ?? '',
            'report' => $this->report,
            'queries' => array_slice($this->queries, 0, 100) // Save top 100 for analysis
        ]);
    }
    
    /**
     * Get current report
     */
    public function get_report() {
        if (empty($this->report)) {
            $this->generate_report();
        }
        
        return $this->report;
    }
}