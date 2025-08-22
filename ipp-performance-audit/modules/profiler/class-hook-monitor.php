<?php
/**
 * Hook Monitor Class
 *
 * Monitors WordPress actions and filters for performance impact
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Profiler
 */

namespace IPP_Performance_Audit\Modules\Profiler;

class Hook_Monitor {
    
    /**
     * Active hooks being monitored
     *
     * @var array
     */
    private $monitored_hooks = array();
    
    /**
     * Hook execution data
     *
     * @var array
     */
    private $hook_data = array();
    
    /**
     * Start time for current hook
     *
     * @var array
     */
    private $hook_start_times = array();
    
    /**
     * Memory usage at hook start
     *
     * @var array
     */
    private $hook_start_memory = array();
    
    /**
     * Database queries at hook start
     *
     * @var array
     */
    private $hook_start_queries = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        // Core hooks to always monitor
        $this->monitored_hooks = array(
            'init',
            'plugins_loaded',
            'after_setup_theme',
            'wp_loaded',
            'wp',
            'template_redirect',
            'wp_head',
            'wp_footer',
            'admin_init',
            'admin_menu',
            'wp_enqueue_scripts',
            'admin_enqueue_scripts',
            'pre_get_posts',
            'the_content',
            'save_post',
            'wp_ajax_*',
            'wp_ajax_nopriv_*'
        );
    }
    
    /**
     * Initialize hook monitoring
     */
    public function init() {
        // Monitor all hooks if detailed monitoring is enabled
        if ( get_option( 'ipp_audit_detailed_hooks', false ) ) {
            add_action( 'all', array( $this, 'monitor_all_hooks' ), 1 );
        } else {
            // Monitor only critical hooks
            foreach ( $this->monitored_hooks as $hook ) {
                if ( strpos( $hook, '*' ) !== false ) {
                    // Handle wildcard hooks
                    $this->setup_wildcard_monitoring( $hook );
                } else {
                    add_action( $hook, array( $this, 'hook_start' ), -9999, 1 );
                    add_action( $hook, array( $this, 'hook_end' ), 9999, 1 );
                }
            }
        }
        
        // Add shutdown hook to save data
        add_action( 'shutdown', array( $this, 'save_hook_data' ), 9999 );
    }
    
    /**
     * Monitor all hooks (detailed mode)
     *
     * @param string $hook_name Current hook name
     */
    public function monitor_all_hooks( $hook_name ) {
        // Skip our own hooks
        if ( strpos( $hook_name, 'ipp_audit' ) !== false ) {
            return;
        }
        
        // Track hook execution
        if ( ! isset( $this->hook_data[ $hook_name ] ) ) {
            $this->hook_data[ $hook_name ] = array(
                'count' => 0,
                'total_time' => 0,
                'total_memory' => 0,
                'callbacks' => array(),
                'slowest_execution' => 0,
                'average_time' => 0
            );
        }
        
        // Get callbacks attached to this hook
        global $wp_filter;
        if ( isset( $wp_filter[ $hook_name ] ) ) {
            $this->analyze_hook_callbacks( $hook_name, $wp_filter[ $hook_name ] );
        }
    }
    
    /**
     * Mark the start of a hook execution
     *
     * @param mixed $arg First argument passed to hook
     * @return mixed
     */
    public function hook_start( $arg = null ) {
        $hook_name = current_filter();
        
        $this->hook_start_times[ $hook_name ] = microtime( true );
        $this->hook_start_memory[ $hook_name ] = memory_get_usage();
        
        global $wpdb;
        $this->hook_start_queries[ $hook_name ] = $wpdb->num_queries;
        
        return $arg;
    }
    
    /**
     * Mark the end of a hook execution
     *
     * @param mixed $arg First argument passed to hook
     * @return mixed
     */
    public function hook_end( $arg = null ) {
        $hook_name = current_filter();
        
        if ( ! isset( $this->hook_start_times[ $hook_name ] ) ) {
            return $arg;
        }
        
        $execution_time = microtime( true ) - $this->hook_start_times[ $hook_name ];
        $memory_used = memory_get_usage() - $this->hook_start_memory[ $hook_name ];
        
        global $wpdb;
        $queries_run = $wpdb->num_queries - $this->hook_start_queries[ $hook_name ];
        
        // Store hook data
        if ( ! isset( $this->hook_data[ $hook_name ] ) ) {
            $this->hook_data[ $hook_name ] = array(
                'count' => 0,
                'total_time' => 0,
                'total_memory' => 0,
                'total_queries' => 0,
                'callbacks' => array(),
                'slowest_execution' => 0,
                'average_time' => 0
            );
        }
        
        $this->hook_data[ $hook_name ]['count']++;
        $this->hook_data[ $hook_name ]['total_time'] += $execution_time;
        $this->hook_data[ $hook_name ]['total_memory'] += $memory_used;
        $this->hook_data[ $hook_name ]['total_queries'] += $queries_run;
        
        if ( $execution_time > $this->hook_data[ $hook_name ]['slowest_execution'] ) {
            $this->hook_data[ $hook_name ]['slowest_execution'] = $execution_time;
        }
        
        $this->hook_data[ $hook_name ]['average_time'] = 
            $this->hook_data[ $hook_name ]['total_time'] / $this->hook_data[ $hook_name ]['count'];
        
        // Clean up
        unset( $this->hook_start_times[ $hook_name ] );
        unset( $this->hook_start_memory[ $hook_name ] );
        unset( $this->hook_start_queries[ $hook_name ] );
        
        return $arg;
    }
    
    /**
     * Analyze callbacks attached to a hook
     *
     * @param string $hook_name Hook name
     * @param array $hook_callbacks Hook callbacks from $wp_filter
     */
    private function analyze_hook_callbacks( $hook_name, $hook_callbacks ) {
        foreach ( $hook_callbacks as $priority => $callbacks ) {
            foreach ( $callbacks as $callback_id => $callback_data ) {
                $callback_info = $this->get_callback_info( $callback_data['function'] );
                
                if ( ! isset( $this->hook_data[ $hook_name ]['callbacks'][ $callback_id ] ) ) {
                    $this->hook_data[ $hook_name ]['callbacks'][ $callback_id ] = array(
                        'priority' => $priority,
                        'source' => $callback_info['source'],
                        'function' => $callback_info['function'],
                        'file' => $callback_info['file'],
                        'plugin' => $callback_info['plugin'],
                        'execution_count' => 0
                    );
                }
                
                $this->hook_data[ $hook_name ]['callbacks'][ $callback_id ]['execution_count']++;
            }
        }
    }
    
    /**
     * Get information about a callback
     *
     * @param mixed $callback Callback function
     * @return array
     */
    private function get_callback_info( $callback ) {
        $info = array(
            'source' => 'unknown',
            'function' => 'unknown',
            'file' => '',
            'plugin' => ''
        );
        
        if ( is_string( $callback ) ) {
            $info['function'] = $callback;
            $info['source'] = 'function';
            
            if ( function_exists( $callback ) ) {
                $reflection = new \ReflectionFunction( $callback );
                $info['file'] = $reflection->getFileName();
            }
        } elseif ( is_array( $callback ) ) {
            if ( is_object( $callback[0] ) ) {
                $info['source'] = 'class';
                $info['function'] = get_class( $callback[0] ) . '::' . $callback[1];
                
                $reflection = new \ReflectionMethod( $callback[0], $callback[1] );
                $info['file'] = $reflection->getFileName();
            } elseif ( is_string( $callback[0] ) ) {
                $info['source'] = 'static';
                $info['function'] = $callback[0] . '::' . $callback[1];
                
                if ( method_exists( $callback[0], $callback[1] ) ) {
                    $reflection = new \ReflectionMethod( $callback[0], $callback[1] );
                    $info['file'] = $reflection->getFileName();
                }
            }
        } elseif ( is_object( $callback ) && $callback instanceof \Closure ) {
            $info['source'] = 'closure';
            $info['function'] = 'Closure';
            
            $reflection = new \ReflectionFunction( $callback );
            $info['file'] = $reflection->getFileName();
        }
        
        // Determine plugin from file path
        if ( ! empty( $info['file'] ) ) {
            $info['plugin'] = $this->get_plugin_from_file( $info['file'] );
        }
        
        return $info;
    }
    
    /**
     * Determine which plugin a file belongs to
     *
     * @param string $file File path
     * @return string
     */
    private function get_plugin_from_file( $file ) {
        $plugin_dir = WP_PLUGIN_DIR;
        $theme_dir = get_theme_root();
        
        if ( strpos( $file, $plugin_dir ) !== false ) {
            $relative_path = str_replace( $plugin_dir . '/', '', $file );
            $parts = explode( '/', $relative_path );
            return $parts[0];
        } elseif ( strpos( $file, $theme_dir ) !== false ) {
            return 'theme';
        } elseif ( strpos( $file, ABSPATH . 'wp-includes' ) !== false ) {
            return 'wordpress-core';
        } elseif ( strpos( $file, ABSPATH . 'wp-admin' ) !== false ) {
            return 'wordpress-admin';
        }
        
        return 'unknown';
    }
    
    /**
     * Setup monitoring for wildcard hooks
     *
     * @param string $pattern Hook pattern with wildcard
     */
    private function setup_wildcard_monitoring( $pattern ) {
        // Handle AJAX hooks
        if ( $pattern === 'wp_ajax_*' || $pattern === 'wp_ajax_nopriv_*' ) {
            add_action( 'wp_ajax_ipp_monitor_ajax', array( $this, 'monitor_ajax_hooks' ) );
            add_action( 'wp_ajax_nopriv_ipp_monitor_ajax', array( $this, 'monitor_ajax_hooks' ) );
            
            // Hook into all AJAX actions
            if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
                add_action( 'init', array( $this, 'setup_ajax_monitoring' ) );
            }
        }
    }
    
    /**
     * Setup AJAX action monitoring
     */
    public function setup_ajax_monitoring() {
        if ( ! empty( $_REQUEST['action'] ) ) {
            $action = sanitize_text_field( $_REQUEST['action'] );
            
            add_action( 'wp_ajax_' . $action, array( $this, 'hook_start' ), -9999 );
            add_action( 'wp_ajax_' . $action, array( $this, 'hook_end' ), 9999 );
            
            add_action( 'wp_ajax_nopriv_' . $action, array( $this, 'hook_start' ), -9999 );
            add_action( 'wp_ajax_nopriv_' . $action, array( $this, 'hook_end' ), 9999 );
        }
    }
    
    /**
     * Save hook data to database
     */
    public function save_hook_data() {
        if ( empty( $this->hook_data ) ) {
            return;
        }
        
        // Store in transient for immediate viewing
        set_transient( 'ipp_audit_hook_data_' . get_current_user_id(), $this->hook_data, HOUR_IN_SECONDS );
        
        // Store in database for historical analysis
        global $wpdb;
        $table_name = $wpdb->prefix . 'ipp_audit_hooks';
        
        foreach ( $this->hook_data as $hook_name => $data ) {
            $wpdb->insert(
                $table_name,
                array(
                    'hook_name' => $hook_name,
                    'execution_count' => $data['count'],
                    'total_time' => $data['total_time'],
                    'average_time' => $data['average_time'],
                    'slowest_time' => $data['slowest_execution'],
                    'total_memory' => $data['total_memory'],
                    'total_queries' => isset( $data['total_queries'] ) ? $data['total_queries'] : 0,
                    'callback_count' => count( $data['callbacks'] ),
                    'callback_data' => wp_json_encode( $data['callbacks'] ),
                    'page_type' => $this->get_current_page_type(),
                    'url' => $this->get_current_url(),
                    'timestamp' => current_time( 'mysql' )
                ),
                array( '%s', '%d', '%f', '%f', '%f', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
            );
        }
    }
    
    /**
     * Get current page type
     *
     * @return string
     */
    private function get_current_page_type() {
        if ( is_admin() ) {
            return 'admin';
        } elseif ( is_home() || is_front_page() ) {
            return 'home';
        } elseif ( is_single() ) {
            return 'single';
        } elseif ( is_page() ) {
            return 'page';
        } elseif ( is_archive() ) {
            return 'archive';
        } elseif ( is_search() ) {
            return 'search';
        } elseif ( is_404() ) {
            return '404';
        } elseif ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return 'ajax';
        } elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return 'rest';
        }
        
        return 'unknown';
    }
    
    /**
     * Get current URL
     *
     * @return string
     */
    private function get_current_url() {
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return 'ajax:' . ( isset( $_REQUEST['action'] ) ? sanitize_text_field( $_REQUEST['action'] ) : 'unknown' );
        }
        
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return 'rest:' . $_SERVER['REQUEST_URI'];
        }
        
        $protocol = isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        return $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    }
    
    /**
     * Get hook statistics
     *
     * @return array
     */
    public function get_hook_stats() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ipp_audit_hooks';
        
        // Get slowest hooks
        $slowest_hooks = $wpdb->get_results(
            "SELECT hook_name, AVG(average_time) as avg_time, MAX(slowest_time) as max_time, 
                    SUM(execution_count) as total_executions
             FROM {$table_name}
             WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY hook_name
             ORDER BY avg_time DESC
             LIMIT 20"
        );
        
        // Get most frequent hooks
        $frequent_hooks = $wpdb->get_results(
            "SELECT hook_name, SUM(execution_count) as total_count,
                    COUNT(DISTINCT url) as unique_pages
             FROM {$table_name}
             WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY hook_name
             ORDER BY total_count DESC
             LIMIT 20"
        );
        
        // Get hooks by plugin
        $hooks_by_plugin = $this->analyze_hooks_by_plugin();
        
        return array(
            'slowest' => $slowest_hooks,
            'frequent' => $frequent_hooks,
            'by_plugin' => $hooks_by_plugin,
            'current_session' => get_transient( 'ipp_audit_hook_data_' . get_current_user_id() )
        );
    }
    
    /**
     * Analyze hooks by plugin
     *
     * @return array
     */
    private function analyze_hooks_by_plugin() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ipp_audit_hooks';
        
        $recent_hooks = $wpdb->get_results(
            "SELECT hook_name, callback_data, total_time, execution_count
             FROM {$table_name}
             WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             AND callback_data IS NOT NULL"
        );
        
        $plugin_stats = array();
        
        foreach ( $recent_hooks as $hook_record ) {
            $callbacks = json_decode( $hook_record->callback_data, true );
            
            if ( ! is_array( $callbacks ) ) {
                continue;
            }
            
            foreach ( $callbacks as $callback ) {
                if ( empty( $callback['plugin'] ) ) {
                    continue;
                }
                
                $plugin = $callback['plugin'];
                
                if ( ! isset( $plugin_stats[ $plugin ] ) ) {
                    $plugin_stats[ $plugin ] = array(
                        'total_time' => 0,
                        'hook_count' => 0,
                        'execution_count' => 0,
                        'hooks' => array()
                    );
                }
                
                $plugin_stats[ $plugin ]['total_time'] += $hook_record->total_time;
                $plugin_stats[ $plugin ]['execution_count'] += $hook_record->execution_count;
                
                if ( ! in_array( $hook_record->hook_name, $plugin_stats[ $plugin ]['hooks'] ) ) {
                    $plugin_stats[ $plugin ]['hooks'][] = $hook_record->hook_name;
                    $plugin_stats[ $plugin ]['hook_count']++;
                }
            }
        }
        
        // Sort by total time
        uasort( $plugin_stats, function( $a, $b ) {
            return $b['total_time'] <=> $a['total_time'];
        } );
        
        return $plugin_stats;
    }
    
    /**
     * Get problematic hooks
     *
     * @return array
     */
    public function get_problematic_hooks() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ipp_audit_hooks';
        
        $problems = array();
        
        // Hooks taking too long (> 0.1 seconds average)
        $slow_hooks = $wpdb->get_results(
            "SELECT hook_name, AVG(average_time) as avg_time, callback_data
             FROM {$table_name}
             WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY hook_name
             HAVING avg_time > 0.1"
        );
        
        foreach ( $slow_hooks as $hook ) {
            $problems[] = array(
                'type' => 'slow_hook',
                'severity' => $hook->avg_time > 0.5 ? 'critical' : 'warning',
                'hook' => $hook->hook_name,
                'message' => sprintf( 'Hook %s averages %.3f seconds', $hook->hook_name, $hook->avg_time ),
                'impact' => $hook->avg_time
            );
        }
        
        // Hooks using too much memory (> 5MB)
        $memory_hooks = $wpdb->get_results(
            "SELECT hook_name, AVG(total_memory) as avg_memory
             FROM {$table_name}
             WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY hook_name
             HAVING avg_memory > 5242880"
        );
        
        foreach ( $memory_hooks as $hook ) {
            $problems[] = array(
                'type' => 'memory_hook',
                'severity' => $hook->avg_memory > 10485760 ? 'critical' : 'warning',
                'hook' => $hook->hook_name,
                'message' => sprintf( 'Hook %s uses %.1fMB memory on average', 
                    $hook->hook_name, $hook->avg_memory / 1048576 ),
                'impact' => $hook->avg_memory
            );
        }
        
        return $problems;
    }
}