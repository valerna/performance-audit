<?php
// File: ipp-performance-audit/modules/profiler/class-plugin-profiler.php

/**
 * Plugin profiling module
 */
class IPP_Plugin_Profiler {
    
    /**
     * Plugin load times
     */
    private $plugin_timings = array();
    
    /**
     * Plugin memory usage
     */
    private $plugin_memory = array();
    
    /**
     * Active plugins at start
     */
    private $active_plugins = array();
    
    /**
     * Plugin file being loaded
     */
    private $current_plugin = null;
    
    /**
     * Start metrics
     */
    private $start_metrics = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->active_plugins = get_option('active_plugins', array());
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        // Hook into plugin loading process
        $loader->add_action('plugin_loaded', $this, 'profile_plugin_load', 1);
        $loader->add_action('plugins_loaded', $this, 'finalize_profiling', 999);
        
        // Monitor individual plugin initialization
        foreach ($this->active_plugins as $plugin_file) {
            $loader->add_action('before_plugin_loaded_' . $plugin_file, $this, 'start_plugin_profile', 1);
            $loader->add_action('after_plugin_loaded_' . $plugin_file, $this, 'end_plugin_profile', 999);
        }
        
        // Hook into plugin activation/deactivation
        $loader->add_action('activated_plugin', $this, 'plugin_activated', 10, 2);
        $loader->add_action('deactivated_plugin', $this, 'plugin_deactivated', 10, 2);
        
        // Start profiling early
        $this->start_profiling();
    }
    
    /**
     * Start profiling
     */
    private function start_profiling() {
        // Hook into WordPress plugin loading
        add_filter('option_active_plugins', array($this, 'monitor_active_plugins'), 1);
        add_filter('site_option_active_sitewide_plugins', array($this, 'monitor_network_plugins'), 1);
        
        // Monitor plugin file includes
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $this->monitor_includes();
        }
    }
    
    /**
     * Monitor active plugins loading
     */
    public function monitor_active_plugins($plugins) {
        if (!is_array($plugins)) {
            return $plugins;
        }
        
        foreach ($plugins as $index => $plugin_file) {
            // Create a wrapper to monitor each plugin load
            add_action('pre_plugin_loaded', function() use ($plugin_file) {
                $this->before_plugin_load($plugin_file);
            }, $index);
            
            add_action('plugin_loaded', function() use ($plugin_file) {
                $this->after_plugin_load($plugin_file);
            }, 1000 - $index);
        }
        
        return $plugins;
    }
    
    /**
     * Monitor network plugins
     */
    public function monitor_network_plugins($plugins) {
        if (!is_array($plugins)) {
            return $plugins;
        }
        
        foreach ($plugins as $plugin_file => $timestamp) {
            $this->before_plugin_load($plugin_file);
            // Network plugins load differently, so we track them separately
            $this->plugin_timings[$plugin_file]['network'] = true;
        }
        
        return $plugins;
    }
    
    /**
     * Before plugin load
     */
    private function before_plugin_load($plugin_file) {
        $this->current_plugin = $plugin_file;
        
        $this->start_metrics[$plugin_file] = array(
            'time' => microtime(true),
            'memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'included_files' => count(get_included_files()),
            'defined_functions' => count(get_defined_functions()['user']),
            'declared_classes' => count(get_declared_classes()),
            'queries' => get_num_queries()
        );
        
        // Track hooks before plugin loads
        global $wp_filter;
        $this->start_metrics[$plugin_file]['hooks'] = $this->count_hooks();
    }
    
    /**
     * After plugin load
     */
    private function after_plugin_load($plugin_file) {
        if (!isset($this->start_metrics[$plugin_file])) {
            return;
        }
        
        $start = $this->start_metrics[$plugin_file];
        $end_metrics = array(
            'time' => microtime(true),
            'memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'included_files' => count(get_included_files()),
            'defined_functions' => count(get_defined_functions()['user']),
            'declared_classes' => count(get_declared_classes()),
            'queries' => get_num_queries(),
            'hooks' => $this->count_hooks()
        );
        
        // Calculate differences
        $this->plugin_timings[$plugin_file] = array(
            'load_time' => $end_metrics['time'] - $start['time'],
            'memory_used' => $end_metrics['memory'] - $start['memory'],
            'peak_memory_increase' => $end_metrics['peak_memory'] - $start['peak_memory'],
            'files_included' => $end_metrics['included_files'] - $start['included_files'],
            'functions_defined' => $end_metrics['defined_functions'] - $start['defined_functions'],
            'classes_declared' => $end_metrics['declared_classes'] - $start['declared_classes'],
            'queries_run' => $end_metrics['queries'] - $start['queries'],
            'hooks_added' => $end_metrics['hooks'] - $start['hooks']
        );
        
        // Get plugin info
        $plugin_data = $this->get_plugin_info($plugin_file);
        
        // Store in database
        $this->save_plugin_profile($plugin_file, $plugin_data);
        
        $this->current_plugin = null;
    }
    
    /**
     * Count hooks
     */
    private function count_hooks() {
        global $wp_filter;
        
        $count = 0;
        if (is_array($wp_filter)) {
            foreach ($wp_filter as $hook => $priorities) {
                if (is_object($priorities)) {
                    $count += count($priorities->callbacks);
                } elseif (is_array($priorities)) {
                    foreach ($priorities as $priority => $functions) {
                        $count += count($functions);
                    }
                }
            }
        }
        
        return $count;
    }
    
    /**
     * Get plugin information
     */
    private function get_plugin_info($plugin_file) {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        $plugin_path = WP_PLUGIN_DIR . '/' . $plugin_file;
        
        if (file_exists($plugin_path)) {
            $plugin_data = get_plugin_data($plugin_path);
            return array(
                'name' => $plugin_data['Name'],
                'version' => $plugin_data['Version'],
                'author' => $plugin_data['Author']
            );
        }
        
        return array(
            'name' => $plugin_file,
            'version' => 'Unknown',
            'author' => 'Unknown'
        );
    }
    
    /**
     * Save plugin profile to database
     */
    private function save_plugin_profile($plugin_file, $plugin_data) {
        if (!isset($this->plugin_timings[$plugin_file])) {
            return;
        }
        
        $timing = $this->plugin_timings[$plugin_file];
        
        // Get enqueued assets
        $assets = $this->get_plugin_assets($plugin_file);
        
        IPP_Data_Store::save_plugin_load(array(
            'plugin_name' => $plugin_data['name'],
            'plugin_file' => $plugin_file,
            'load_time' => $timing['load_time'],
            'memory_before' => $this->start_metrics[$plugin_file]['memory'],
            'memory_after' => $this->start_metrics[$plugin_file]['memory'] + $timing['memory_used'],
            'hooks_added' => $timing['hooks_added'],
            'queries_run' => $timing['queries_run'],
            'query_time' => 0, // Will be calculated by query monitor
            'assets_enqueued' => json_encode($assets),
            'load_order' => array_search($plugin_file, $this->active_plugins),
            'is_active' => true
        ));
    }
    
    /**
     * Get assets enqueued by plugin
     */
    private function get_plugin_assets($plugin_file) {
        global $wp_scripts, $wp_styles;
        
        $assets = array(
            'scripts' => array(),
            'styles' => array()
        );
        
        $plugin_url = plugins_url('', $plugin_file);
        
        // Check scripts
        if (isset($wp_scripts->registered)) {
            foreach ($wp_scripts->registered as $handle => $script) {
                if (strpos($script->src, $plugin_url) !== false) {
                    $assets['scripts'][] = $handle;
                }
            }
        }
        
        // Check styles
        if (isset($wp_styles->registered)) {
            foreach ($wp_styles->registered as $handle => $style) {
                if (strpos($style->src, $plugin_url) !== false) {
                    $assets['styles'][] = $handle;
                }
            }
        }
        
        return $assets;
    }
    
    /**
     * Monitor file includes
     */
    private function monitor_includes() {
        // Get current included files
        $included_files = get_included_files();
        
        foreach ($included_files as $file) {
            // Check if file belongs to a plugin
            if (strpos($file, WP_PLUGIN_DIR) === 0) {
                $relative_path = str_replace(WP_PLUGIN_DIR . '/', '', $file);
                $plugin_slug = explode('/', $relative_path)[0];
                
                if (!isset($this->plugin_memory[$plugin_slug])) {
                    $this->plugin_memory[$plugin_slug] = array(
                        'files' => array(),
                        'total_size' => 0
                    );
                }
                
                if (!in_array($file, $this->plugin_memory[$plugin_slug]['files'])) {
                    $this->plugin_memory[$plugin_slug]['files'][] = $file;
                    $this->plugin_memory[$plugin_slug]['total_size'] += filesize($file);
                }
            }
        }
    }
    
    /**
     * Plugin activated
     */
    public function plugin_activated($plugin, $network_wide) {
        // Log activation
        $plugin_data = $this->get_plugin_info($plugin);
        
        IPP_Data_Store::save_recommendation(array(
            'type' => 'plugin_change',
            'severity' => 'low',
            'plugin_name' => $plugin_data['name'],
            'title' => 'Plugin Activated',
            'description' => sprintf('Plugin "%s" was activated. Monitor performance impact.', $plugin_data['name']),
            'impact_score' => 0,
            'fix_difficulty' => 'easy',
            'data' => array(
                'plugin_file' => $plugin,
                'network_wide' => $network_wide,
                'timestamp' => current_time('mysql')
            )
        ));
    }
    
    /**
     * Plugin deactivated
     */
    public function plugin_deactivated($plugin, $network_wide) {
        // Log deactivation
        $plugin_data = $this->get_plugin_info($plugin);
        
        IPP_Data_Store::save_recommendation(array(
            'type' => 'plugin_change',
            'severity' => 'low',
            'plugin_name' => $plugin_data['name'],
            'title' => 'Plugin Deactivated',
            'description' => sprintf('Plugin "%s" was deactivated.', $plugin_data['name']),
            'impact_score' => 0,
            'fix_difficulty' => 'easy',
            'data' => array(
                'plugin_file' => $plugin,
                'network_wide' => $network_wide,
                'timestamp' => current_time('mysql')
            )
        ));
    }
    
    /**
     * Finalize profiling
     */
    public function finalize_profiling() {
        // Calculate total impact
        $total_time = 0;
        $total_memory = 0;
        $total_queries = 0;
        
        foreach ($this->plugin_timings as $plugin => $timing) {
            $total_time += $timing['load_time'];
            $total_memory += $timing['memory_used'];
            $total_queries += $timing['queries_run'];
        }
        
        // Store summary
        set_transient('ipp_audit_plugin_summary', array(
            'total_plugins' => count($this->plugin_timings),
            'total_load_time' => $total_time,
            'total_memory' => $total_memory,
            'total_queries' => $total_queries,
            'plugin_timings' => $this->plugin_timings
        ), 300);
    }
    
    /**
     * Get profiling results
     */
    public function get_results() {
        return array(
            'plugin_timings' => $this->plugin_timings,
            'plugin_memory' => $this->plugin_memory,
            'summary' => array(
                'total_plugins' => count($this->plugin_timings),
                'slowest_plugin' => $this->get_slowest_plugin(),
                'memory_hog' => $this->get_memory_hog(),
                'most_queries' => $this->get_query_heavy_plugin()
            )
        );
    }
    
    /**
     * Get slowest plugin
     */
    private function get_slowest_plugin() {
        if (empty($this->plugin_timings)) {
            return null;
        }
        
        $slowest = null;
        $max_time = 0;
        
        foreach ($this->plugin_timings as $plugin => $timing) {
            if ($timing['load_time'] > $max_time) {
                $max_time = $timing['load_time'];
                $slowest = $plugin;
            }
        }
        
        return array(
            'plugin' => $slowest,
            'load_time' => $max_time
        );
    }
    
    /**
     * Get memory hog plugin
     */
    private function get_memory_hog() {
        if (empty($this->plugin_timings)) {
            return null;
        }
        
        $hog = null;
        $max_memory = 0;
        
        foreach ($this->plugin_timings as $plugin => $timing) {
            if ($timing['memory_used'] > $max_memory) {
                $max_memory = $timing['memory_used'];
                $hog = $plugin;
            }
        }
        
        return array(
            'plugin' => $hog,
            'memory_used' => $max_memory
        );
    }
    
    /**
     * Get query heavy plugin
     */
    private function get_query_heavy_plugin() {
        if (empty($this->plugin_timings)) {
            return null;
        }
        
        $heavy = null;
        $max_queries = 0;
        
        foreach ($this->plugin_timings as $plugin => $timing) {
            if ($timing['queries_run'] > $max_queries) {
                $max_queries = $timing['queries_run'];
                $heavy = $plugin;
            }
        }
        
        return array(
            'plugin' => $heavy,
            'queries_run' => $max_queries
        );
    }
}