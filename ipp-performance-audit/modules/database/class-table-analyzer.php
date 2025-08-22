<?php

namespace IPP_Performance_Audit\Modules\Database;

use IPP_Performance_Audit\Storage\Data_Store;

/**
 * Table Analyzer Class
 * 
 * Analyzes database table structure, size, and optimization opportunities
 * to identify performance bottlenecks related to database storage.
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Database
 */
class Table_Analyzer {

    /**
     * Data store instance
     *
     * @var Data_Store
     */
    private $data_store;

    /**
     * WordPress database object
     *
     * @var \wpdb
     */
    private $wpdb;

    /**
     * Analysis results cache
     *
     * @var array
     */
    private $analysis_cache = [];

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->data_store = new Data_Store();
    }

    /**
     * Initialize table analyzer
     */
    public function init() {
        // Schedule regular table analysis
        if (!wp_next_scheduled('ipp_analyze_tables')) {
            wp_schedule_event(time(), 'daily', 'ipp_analyze_tables');
        }
        
        add_action('ipp_analyze_tables', [$this, 'run_full_analysis']);
    }

    /**
     * Run full table analysis
     *
     * @return array Analysis results
     */
    public function run_full_analysis() {
        $results = [
            'tables' => $this->analyze_all_tables(),
            'indices' => $this->analyze_indices(),
            'fragmentation' => $this->check_fragmentation(),
            'autoload' => $this->analyze_autoload_options(),
            'transients' => $this->analyze_transients(),
            'revisions' => $this->analyze_post_revisions(),
            'orphaned' => $this->find_orphaned_data(),
            'recommendations' => []
        ];
        
        // Generate recommendations based on findings
        $results['recommendations'] = $this->generate_recommendations($results);
        
        // Store analysis results
        $this->store_analysis_results($results);
        
        return $results;
    }

    /**
     * Analyze all database tables
     *
     * @return array Table analysis
     */
    public function analyze_all_tables() {
        $tables = [];
        $table_status = $this->wpdb->get_results("SHOW TABLE STATUS");
        
        foreach ($table_status as $table) {
            $table_name = $table->Name;
            
            // Get detailed table info
            $table_info = [
                'name' => $table_name,
                'engine' => $table->Engine,
                'rows' => $table->Rows,
                'data_length' => $table->Data_length,
                'index_length' => $table->Index_length,
                'data_free' => $table->Data_free,
                'auto_increment' => $table->Auto_increment,
                'collation' => $table->Collation,
                'create_time' => $table->Create_time,
                'update_time' => $table->Update_time,
                'size_mb' => ($table->Data_length + $table->Index_length) / 1048576,
                'fragmentation_mb' => $table->Data_free / 1048576
            ];
            
            // Identify table type
            $table_info['type'] = $this->identify_table_type($table_name);
            
            // Check for issues
            $table_info['issues'] = $this->check_table_issues($table_info);
            
            // Get column information
            $table_info['columns'] = $this->analyze_table_columns($table_name);
            
            $tables[$table_name] = $table_info;
        }
        
        return $tables;
    }

    /**
     * Analyze table columns
     *
     * @param string $table_name Table name
     * @return array Column analysis
     */
    private function analyze_table_columns($table_name) {
        $columns = [];
        $column_info = $this->wpdb->get_results("SHOW COLUMNS FROM `$table_name`");
        
        foreach ($column_info as $column) {
            $columns[$column->Field] = [
                'type' => $column->Type,
                'null' => $column->Null,
                'key' => $column->Key,
                'default' => $column->Default,
                'extra' => $column->Extra
            ];
        }
        
        return $columns;
    }

    /**
     * Analyze database indices
     *
     * @return array Index analysis
     */
    public function analyze_indices() {
        $indices = [];
        $tables = $this->wpdb->get_results("SHOW TABLES");
        $table_column = 'Tables_in_' . DB_NAME;
        
        foreach ($tables as $table) {
            $table_name = $table->$table_column;
            $index_info = $this->wpdb->get_results("SHOW INDEX FROM `$table_name`");
            
            $table_indices = [];
            foreach ($index_info as $index) {
                $key_name = $index->Key_name;
                
                if (!isset($table_indices[$key_name])) {
                    $table_indices[$key_name] = [
                        'name' => $key_name,
                        'unique' => !$index->Non_unique,
                        'columns' => [],
                        'type' => $index->Index_type,
                        'cardinality' => []
                    ];
                }
                
                $table_indices[$key_name]['columns'][] = $index->Column_name;
                $table_indices[$key_name]['cardinality'][] = $index->Cardinality;
            }
            
            // Check for missing indices
            $missing = $this->check_missing_indices($table_name, $table_indices);
            
            $indices[$table_name] = [
                'existing' => $table_indices,
                'missing' => $missing
            ];
        }
        
        return $indices;
    }

    /**
     * Check for missing indices
     *
     * @param string $table_name Table name
     * @param array $existing_indices Existing indices
     * @return array Missing indices
     */
    private function check_missing_indices($table_name, $existing_indices) {
        $missing = [];
        
        // Check posts table
        if (strpos($table_name, 'posts') !== false) {
            if (!$this->has_index_on_column($existing_indices, 'post_status')) {
                $missing[] = ['column' => 'post_status', 'reason' => 'Frequently queried'];
            }
            if (!$this->has_index_on_column($existing_indices, 'post_type')) {
                $missing[] = ['column' => 'post_type', 'reason' => 'Frequently queried'];
            }
        }
        
        // Check postmeta table
        if (strpos($table_name, 'postmeta') !== false) {
            if (!$this->has_index_on_column($existing_indices, 'meta_key')) {
                $missing[] = ['column' => 'meta_key', 'reason' => 'Frequently queried'];
            }
        }
        
        // Check options table
        if (strpos($table_name, 'options') !== false) {
            if (!$this->has_index_on_column($existing_indices, 'autoload')) {
                $missing[] = ['column' => 'autoload', 'reason' => 'Critical for performance'];
            }
        }
        
        return $missing;
    }

    /**
     * Check if index exists on column
     *
     * @param array $indices Existing indices
     * @param string $column Column name
     * @return bool
     */
    private function has_index_on_column($indices, $column) {
        foreach ($indices as $index) {
            if (in_array($column, $index['columns'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check table fragmentation
     *
     * @return array Fragmentation analysis
     */
    public function check_fragmentation() {
        $fragmented = [];
        
        $tables = $this->wpdb->get_results(
            "SELECT table_name, data_free, data_length + index_length as total_size
             FROM information_schema.TABLES
             WHERE table_schema = '" . DB_NAME . "'
             AND data_free > 0"
        );
        
        foreach ($tables as $table) {
            $fragmentation_percent = ($table->data_free / $table->total_size) * 100;
            
            if ($fragmentation_percent > 10) {
                $fragmented[] = [
                    'table' => $table->table_name,
                    'fragmentation_mb' => $table->data_free / 1048576,
                    'fragmentation_percent' => $fragmentation_percent,
                    'total_size_mb' => $table->total_size / 1048576
                ];
            }
        }
        
        return $fragmented;
    }

    /**
     * Analyze autoload options
     *
     * @return array Autoload analysis
     */
    public function analyze_autoload_options() {
        $autoload_size = $this->wpdb->get_var(
            "SELECT SUM(LENGTH(option_value)) 
             FROM {$this->wpdb->options} 
             WHERE autoload = 'yes'"
        );
        
        $autoload_count = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->options} 
             WHERE autoload = 'yes'"
        );
        
        $large_autoload = $this->wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) as size 
             FROM {$this->wpdb->options} 
             WHERE autoload = 'yes' 
             AND LENGTH(option_value) > 5000
             ORDER BY size DESC
             LIMIT 20"
        );
        
        return [
            'total_size' => $autoload_size,
            'total_size_mb' => $autoload_size / 1048576,
            'count' => $autoload_count,
            'large_options' => $large_autoload,
            'recommended_max_mb' => 1,
            'over_limit' => ($autoload_size / 1048576) > 1
        ];
    }

    /**
     * Analyze transients
     *
     * @return array Transient analysis
     */
    public function analyze_transients() {
        // Count all transients
        $total_transients = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->options} 
             WHERE option_name LIKE '_transient_%'"
        );
        
        // Count expired transients
        $expired_transients = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->options} 
             WHERE option_name LIKE '_transient_timeout_%' 
             AND option_value < " . time()
        );
        
        // Get size of transients
        $transient_size = $this->wpdb->get_var(
            "SELECT SUM(LENGTH(option_value)) 
             FROM {$this->wpdb->options} 
             WHERE option_name LIKE '_transient_%'"
        );
        
        // Find large transients
        $large_transients = $this->wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) as size 
             FROM {$this->wpdb->options} 
             WHERE option_name LIKE '_transient_%' 
             AND LENGTH(option_value) > 10000
             ORDER BY size DESC
             LIMIT 10"
        );
        
        return [
            'total' => $total_transients,
            'expired' => $expired_transients,
            'total_size' => $transient_size,
            'total_size_mb' => $transient_size / 1048576,
            'large_transients' => $large_transients
        ];
    }

    /**
     * Analyze post revisions
     *
     * @return array Revision analysis
     */
    public function analyze_post_revisions() {
        $total_revisions = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->posts} 
             WHERE post_type = 'revision'"
        );
        
        $revision_size = $this->wpdb->get_var(
            "SELECT SUM(LENGTH(post_content) + LENGTH(post_title) + LENGTH(post_excerpt)) 
             FROM {$this->wpdb->posts} 
             WHERE post_type = 'revision'"
        );
        
        // Posts with most revisions
        $posts_with_most_revisions = $this->wpdb->get_results(
            "SELECT post_parent, COUNT(*) as revision_count 
             FROM {$this->wpdb->posts} 
             WHERE post_type = 'revision' 
             GROUP BY post_parent 
             ORDER BY revision_count DESC 
             LIMIT 10"
        );
        
        return [
            'total' => $total_revisions,
            'total_size' => $revision_size,
            'total_size_mb' => $revision_size / 1048576,
            'posts_with_most' => $posts_with_most_revisions
        ];
    }

    /**
     * Find orphaned data
     *
     * @return array Orphaned data analysis
     */
    public function find_orphaned_data() {
        $orphaned = [];
        
        // Orphaned postmeta
        $orphaned['postmeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->postmeta} pm 
             LEFT JOIN {$this->wpdb->posts} p ON p.ID = pm.post_id 
             WHERE p.ID IS NULL"
        );
        
        // Orphaned commentmeta
        $orphaned['commentmeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->commentmeta} cm 
             LEFT JOIN {$this->wpdb->comments} c ON c.comment_ID = cm.comment_id 
             WHERE c.comment_ID IS NULL"
        );
        
        // Orphaned term relationships
        $orphaned['term_relationships'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->term_relationships} tr 
             LEFT JOIN {$this->wpdb->posts} p ON p.ID = tr.object_id 
             WHERE p.ID IS NULL"
        );
        
        // Orphaned usermeta
        $orphaned['usermeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
             FROM {$this->wpdb->usermeta} um 
             LEFT JOIN {$this->wpdb->users} u ON u.ID = um.user_id 
             WHERE u.ID IS NULL"
        );
        
        return $orphaned;
    }

    /**
     * Identify table type
     *
     * @param string $table_name Table name
     * @return string Table type
     */
    private function identify_table_type($table_name) {
        global $wpdb;
        
        // Core WordPress tables
        $core_tables = [
            $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta,
            $wpdb->terms, $wpdb->term_taxonomy, $wpdb->term_relationships,
            $wpdb->users, $wpdb->usermeta, $wpdb->options, $wpdb->links
        ];
        
        if (in_array($table_name, $core_tables)) {
            return 'core';
        }
        
        // WooCommerce tables
        if (strpos($table_name, 'woocommerce_') === 0 || strpos($table_name, 'wc_') === 0) {
            return 'woocommerce';
        }
        
        // Action Scheduler tables
        if (strpos($table_name, 'actionscheduler_') !== false) {
            return 'action_scheduler';
        }
        
        // Plugin tables (generic)
        if (strpos($table_name, $wpdb->prefix) === 0) {
            return 'plugin';
        }
        
        return 'unknown';
    }

    /**
     * Check table issues
     *
     * @param array $table_info Table information
     * @return array Issues found
     */
    private function check_table_issues($table_info) {
        $issues = [];
        
        // Check table size
        if ($table_info['size_mb'] > 100) {
            $issues[] = [
                'type' => 'large_table',
                'severity' => $table_info['size_mb'] > 500 ? 'high' : 'medium',
                'message' => sprintf('Table size is %.2f MB', $table_info['size_mb'])
            ];
        }
        
        // Check fragmentation
        if ($table_info['fragmentation_mb'] > 10) {
            $issues[] = [
                'type' => 'fragmented',
                'severity' => 'medium',
                'message' => sprintf('Table has %.2f MB fragmentation', $table_info['fragmentation_mb'])
            ];
        }
        
        // Check engine
        if ($table_info['engine'] !== 'InnoDB') {
            $issues[] = [
                'type' => 'suboptimal_engine',
                'severity' => 'low',
                'message' => sprintf('Table uses %s instead of InnoDB', $table_info['engine'])
            ];
        }
        
        return $issues;
    }

    /**
     * Generate recommendations
     *
     * @param array $analysis Analysis results
     * @return array Recommendations
     */
    private function generate_recommendations($analysis) {
        $recommendations = [];
        
        // Check autoload size
        if ($analysis['autoload']['over_limit']) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'autoload',
                'issue' => 'Autoload data exceeds recommended limit',
                'solution' => 'Review and disable autoload for large options',
                'impact' => 'Can reduce initial page load time by 100-500ms'
            ];
        }
        
        // Check expired transients
        if ($analysis['transients']['expired'] > 100) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'transients',
                'issue' => sprintf('%d expired transients found', $analysis['transients']['expired']),
                'solution' => 'Clean up expired transients',
                'impact' => 'Can reduce database size and improve query performance'
            ];
        }
        
        // Check revisions
        if ($analysis['revisions']['total'] > 1000) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'revisions',
                'issue' => sprintf('%d post revisions consuming %.2f MB', 
                    $analysis['revisions']['total'], 
                    $analysis['revisions']['total_size_mb']),
                'solution' => 'Limit or clean up old post revisions',
                'impact' => 'Can reduce database size'
            ];
        }
        
        // Check fragmentation
        foreach ($analysis['fragmentation'] as $fragmented_table) {
            if ($fragmented_table['fragmentation_percent'] > 20) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'fragmentation',
                    'issue' => sprintf('Table %s is %.1f%% fragmented', 
                        $fragmented_table['table'], 
                        $fragmented_table['fragmentation_percent']),
                    'solution' => 'Optimize table to reclaim space',
                    'impact' => 'Can improve query performance and reduce storage'
                ];
            }
        }
        
        // Check orphaned data
        $total_orphaned = array_sum($analysis['orphaned']);
        if ($total_orphaned > 1000) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'orphaned_data',
                'issue' => sprintf('%d orphaned records found', $total_orphaned),
                'solution' => 'Clean up orphaned data',
                'impact' => 'Can reduce database size and improve relationship queries'
            ];
        }
        
        return $recommendations;
    }

    /**
     * Store analysis results
     *
     * @param array $results Analysis results
     */
    private function store_analysis_results($results) {
        $this->data_store->insert('database_analysis', [
            'analysis_type' => 'full',
            'results' => json_encode($results),
            'created_at' => current_time('mysql')
        ]);
        
        // Store individual issues for tracking
        foreach ($results['recommendations'] as $recommendation) {
            $this->data_store->insert('performance_issues', [
                'issue_type' => 'database_' . $recommendation['category'],
                'severity' => $recommendation['priority'],
                'component' => 'database',
                'details' => json_encode($recommendation),
                'created_at' => current_time('mysql')
            ]);
        }
    }

    /**
     * Get latest analysis results
     *
     * @return array|null
     */
    public function get_latest_analysis() {
        $result = $this->data_store->get_row(
            "SELECT * FROM {$this->data_store->get_table_name('database_analysis')}
             WHERE analysis_type = 'full'
             ORDER BY created_at DESC
             LIMIT 1"
        );
        
        if ($result) {
            $result->results = json_decode($result->results, true);
        }
        
        return $result;
    }
}