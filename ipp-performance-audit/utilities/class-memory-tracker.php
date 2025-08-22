<?php
// File: ipp-performance-audit/utilities/class-memory-tracker.php

/**
 * Memory tracking utility
 */
class IPP_Memory_Tracker {
    
    /**
     * Memory checkpoints
     */
    private static $checkpoints = array();
    
    /**
     * Object memory usage tracking
     */
    private static $object_sizes = array();
    
    /**
     * Variable tracking
     */
    private static $tracked_vars = array();
    
    /**
     * Add a memory checkpoint
     */
    public static function checkpoint($name, $include_objects = false) {
        $checkpoint = array(
            'name' => $name,
            'time' => microtime(true),
            'memory' => array(
                'current' => memory_get_usage(true),
                'current_real' => memory_get_usage(false),
                'peak' => memory_get_peak_usage(true),
                'peak_real' => memory_get_peak_usage(false)
            ),
            'system' => self::get_system_memory_info()
        );
        
        if ($include_objects) {
            $checkpoint['objects'] = self::analyze_object_memory();
        }
        
        self::$checkpoints[] = $checkpoint;
        
        return $checkpoint;
    }
    
    /**
     * Get system memory information
     */
    private static function get_system_memory_info() {
        $info = array(
            'memory_limit' => self::convert_to_bytes(ini_get('memory_limit')),
            'memory_limit_formatted' => ini_get('memory_limit')
        );
        
        // Calculate memory usage percentage
        if ($info['memory_limit'] > 0) {
            $current_usage = memory_get_usage(true);
            $info['usage_percentage'] = round(($current_usage / $info['memory_limit']) * 100, 2);
            $info['available'] = $info['memory_limit'] - $current_usage;
            $info['available_formatted'] = self::format_bytes($info['available']);
        }
        
        return $info;
    }
    
    /**
     * Analyze object memory usage
     */
    private static function analyze_object_memory() {
        $objects = array();
        $declared_classes = get_declared_classes();
        
        foreach ($declared_classes as $class) {
            // Skip internal PHP classes
            if (strpos($class, 'IPP_') !== 0 && strpos($class, 'WP_') !== 0) {
                continue;
            }
            
            $reflection = new ReflectionClass($class);
            $objects[$class] = array(
                'instances' => 0,
                'estimated_size' => 0,
                'properties' => $reflection->getProperties(),
                'methods' => count($reflection->getMethods())
            );
        }
        
        return $objects;
    }
    
    /**
     * Track a variable's memory usage
     */
    public static function track_variable($name, &$variable) {
        $size = self::get_variable_size($variable);
        
        self::$tracked_vars[$name] = array(
            'size' => $size,
            'size_formatted' => self::format_bytes($size),
            'type' => gettype($variable),
            'is_object' => is_object($variable),
            'is_array' => is_array($variable),
            'count' => is_array($variable) ? count($variable) : null
        );
        
        return self::$tracked_vars[$name];
    }
    
    /**
     * Estimate variable size in memory
     */
    private static function get_variable_size(&$variable) {
        $start_memory = memory_get_usage();
        $temp = unserialize(serialize($variable));
        return memory_get_usage() - $start_memory;
    }
    
    /**
     * Get memory usage between checkpoints
     */
    public static function diff_checkpoints($checkpoint1, $checkpoint2 = null) {
        if ($checkpoint2 === null) {
            // Compare with previous checkpoint
            $count = count(self::$checkpoints);
            if ($count < 2) {
                return false;
            }
            $checkpoint2 = $count - 1;
            $checkpoint1 = $count - 2;
        }
        
        if (!isset(self::$checkpoints[$checkpoint1]) || !isset(self::$checkpoints[$checkpoint2])) {
            return false;
        }
        
        $cp1 = self::$checkpoints[$checkpoint1];
        $cp2 = self::$checkpoints[$checkpoint2];
        
        return array(
            'from' => $cp1['name'],
            'to' => $cp2['name'],
            'time_diff' => $cp2['time'] - $cp1['time'],
            'memory_diff' => $cp2['memory']['current'] - $cp1['memory']['current'],
            'memory_diff_formatted' => self::format_bytes($cp2['memory']['current'] - $cp1['memory']['current']),
            'peak_diff' => $cp2['memory']['peak'] - $cp1['memory']['peak'],
            'peak_diff_formatted' => self::format_bytes($cp2['memory']['peak'] - $cp1['memory']['peak'])
        );
    }
    
    /**
     * Find memory leaks by analyzing growth patterns
     */
    public static function detect_leaks($threshold = 1048576) { // 1MB default threshold
        $leaks = array();
        $checkpoint_count = count(self::$checkpoints);
        
        if ($checkpoint_count < 3) {
            return $leaks;
        }
        
        // Analyze memory growth patterns
        for ($i = 2; $i < $checkpoint_count; $i++) {
            $prev_diff = self::$checkpoints[$i-1]['memory']['current'] - self::$checkpoints[$i-2]['memory']['current'];
            $curr_diff = self::$checkpoints[$i]['memory']['current'] - self::$checkpoints[$i-1]['memory']['current'];
            
            // Consistent growth might indicate a leak
            if ($prev_diff > $threshold && $curr_diff > $threshold) {
                $leaks[] = array(
                    'checkpoint' => self::$checkpoints[$i]['name'],
                    'growth_rate' => $curr_diff,
                    'growth_rate_formatted' => self::format_bytes($curr_diff),
                    'total_growth' => self::$checkpoints[$i]['memory']['current'] - self::$checkpoints[0]['memory']['current'],
                    'severity' => $curr_diff > $threshold * 10 ? 'high' : 'medium'
                );
            }
        }
        
        return $leaks;
    }
    
    /**
     * Get memory statistics
     */
    public static function get_statistics() {
        if (empty(self::$checkpoints)) {
            return array();
        }
        
        $memories = array_column(array_column(self::$checkpoints, 'memory'), 'current');
        $peaks = array_column(array_column(self::$checkpoints, 'memory'), 'peak');
        
        return array(
            'checkpoints' => count(self::$checkpoints),
            'current' => array(
                'min' => min($memories),
                'max' => max($memories),
                'average' => array_sum($memories) / count($memories),
                'total_growth' => end($memories) - reset($memories)
            ),
            'peak' => array(
                'min' => min($peaks),
                'max' => max($peaks),
                'final' => end($peaks)
            ),
            'formatted' => array(
                'current_min' => self::format_bytes(min($memories)),
                'current_max' => self::format_bytes(max($memories)),
                'current_average' => self::format_bytes(array_sum($memories) / count($memories)),
                'total_growth' => self::format_bytes(end($memories) - reset($memories)),
                'peak_max' => self::format_bytes(max($peaks))
            )
        );
    }
    
    /**
     * Monitor WordPress globals memory usage
     */
    public static function analyze_wp_globals() {
        global $wp, $wp_query, $wp_rewrite, $wp_scripts, $wp_styles, $wpdb;
        
        $globals = array();
        
        if (isset($wp)) {
            $globals['wp'] = self::get_variable_size($wp);
        }
        
        if (isset($wp_query)) {
            $globals['wp_query'] = self::get_variable_size($wp_query);
        }
        
        if (isset($wp_rewrite)) {
            $globals['wp_rewrite'] = self::get_variable_size($wp_rewrite);
        }
        
        if (isset($wp_scripts)) {
            $globals['wp_scripts'] = self::get_variable_size($wp_scripts);
        }
        
        if (isset($wp_styles)) {
            $globals['wp_styles'] = self::get_variable_size($wp_styles);
        }
        
        if (isset($wpdb)) {
            $globals['wpdb'] = self::get_variable_size($wpdb);
            $globals['wpdb_queries'] = isset($wpdb->queries) ? count($wpdb->queries) : 0;
        }
        
        // Format sizes
        foreach ($globals as $key => $value) {
            if (is_numeric($value)) {
                $globals[$key . '_formatted'] = self::format_bytes($value);
            }
        }
        
        return $globals;
    }
    
    /**
     * Convert memory limit string to bytes
     */
    private static function convert_to_bytes($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value)-1]);
        $value = (int)$value;
        
        switch($last) {
            case 'g':
                $value *= 1024;
            case 'm':
                $value *= 1024;
            case 'k':
                $value *= 1024;
        }
        
        return $value;
    }
    
    /**
     * Format bytes to human readable format
     */
    public static function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    /**
     * Get all checkpoints
     */
    public static function get_checkpoints() {
        return self::$checkpoints;
    }
    
    /**
     * Get tracked variables
     */
    public static function get_tracked_variables() {
        return self::$tracked_vars;
    }
    
    /**
     * Reset tracking
     */
    public static function reset() {
        self::$checkpoints = array();
        self::$object_sizes = array();
        self::$tracked_vars = array();
    }
    
    /**
     * Export memory analysis
     */
    public static function export() {
        return array(
            'checkpoints' => self::$checkpoints,
            'statistics' => self::get_statistics(),
            'tracked_variables' => self::$tracked_vars,
            'wp_globals' => self::analyze_wp_globals(),
            'potential_leaks' => self::detect_leaks(),
            'system_info' => self::get_system_memory_info()
        );
    }
}