<?php
// File: ipp-performance-audit/utilities/class-benchmark.php

/**
 * Benchmarking utility for performance measurements
 */
class IPP_Benchmark {
    
    /**
     * Stored timers
     */
    private static $timers = array();
    
    /**
     * Stored marks
     */
    private static $marks = array();
    
    /**
     * Memory snapshots
     */
    private static $memory_snapshots = array();
    
    /**
     * Start a timer
     */
    public static function start_timer($name) {
        self::$timers[$name] = array(
            'start' => microtime(true),
            'memory_start' => memory_get_usage(true),
            'peak_memory_start' => memory_get_peak_usage(true)
        );
    }
    
    /**
     * Stop a timer and return elapsed time
     */
    public static function stop_timer($name) {
        if (!isset(self::$timers[$name])) {
            return false;
        }
        
        $timer = self::$timers[$name];
        $elapsed_time = microtime(true) - $timer['start'];
        $memory_used = memory_get_usage(true) - $timer['memory_start'];
        $peak_memory = memory_get_peak_usage(true) - $timer['peak_memory_start'];
        
        $result = array(
            'name' => $name,
            'time' => $elapsed_time,
            'time_ms' => $elapsed_time * 1000,
            'memory' => $memory_used,
            'memory_mb' => $memory_used / 1048576,
            'peak_memory' => $peak_memory,
            'peak_memory_mb' => $peak_memory / 1048576
        );
        
        // Store result for later retrieval
        self::$timers[$name]['result'] = $result;
        
        return $result;
    }
    
    /**
     * Get timer result
     */
    public static function get_timer($name) {
        if (!isset(self::$timers[$name]['result'])) {
            return self::stop_timer($name);
        }
        
        return self::$timers[$name]['result'];
    }
    
    /**
     * Get all timer results
     */
    public static function get_all_timers() {
        $results = array();
        
        foreach (self::$timers as $name => $timer) {
            if (isset($timer['result'])) {
                $results[$name] = $timer['result'];
            } else {
                $results[$name] = self::stop_timer($name);
            }
        }
        
        return $results;
    }
    
    /**
     * Mark a point in execution
     */
    public static function mark($name, $data = null) {
        self::$marks[$name] = array(
            'time' => microtime(true),
            'memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'data' => $data,
            'backtrace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5)
        );
    }
    
    /**
     * Get time between two marks
     */
    public static function time_between_marks($start_mark, $end_mark) {
        if (!isset(self::$marks[$start_mark]) || !isset(self::$marks[$end_mark])) {
            return false;
        }
        
        return self::$marks[$end_mark]['time'] - self::$marks[$start_mark]['time'];
    }
    
    /**
     * Get all marks
     */
    public static function get_marks() {
        return self::$marks;
    }
    
    /**
     * Take a memory snapshot
     */
    public static function memory_snapshot($name) {
        self::$memory_snapshots[$name] = array(
            'usage' => memory_get_usage(true),
            'usage_real' => memory_get_usage(false),
            'peak' => memory_get_peak_usage(true),
            'peak_real' => memory_get_peak_usage(false),
            'limit' => ini_get('memory_limit')
        );
    }
    
    /**
     * Compare memory snapshots
     */
    public static function memory_diff($snapshot1, $snapshot2) {
        if (!isset(self::$memory_snapshots[$snapshot1]) || !isset(self::$memory_snapshots[$snapshot2])) {
            return false;
        }
        
        $snap1 = self::$memory_snapshots[$snapshot1];
        $snap2 = self::$memory_snapshots[$snapshot2];
        
        return array(
            'usage_diff' => $snap2['usage'] - $snap1['usage'],
            'usage_diff_mb' => ($snap2['usage'] - $snap1['usage']) / 1048576,
            'peak_diff' => $snap2['peak'] - $snap1['peak'],
            'peak_diff_mb' => ($snap2['peak'] - $snap1['peak']) / 1048576
        );
    }
    
    /**
     * Measure callback execution
     */
    public static function measure_callback($callback, $args = array()) {
        $start_time = microtime(true);
        $start_memory = memory_get_usage(true);
        
        $result = call_user_func_array($callback, $args);
        
        return array(
            'result' => $result,
            'time' => microtime(true) - $start_time,
            'memory' => memory_get_usage(true) - $start_memory
        );
    }
    
    /**
     * Profile a function with multiple iterations
     */
    public static function profile_function($callback, $iterations = 100, $args = array()) {
        $times = array();
        $memories = array();
        
        for ($i = 0; $i < $iterations; $i++) {
            $measurement = self::measure_callback($callback, $args);
            $times[] = $measurement['time'];
            $memories[] = $measurement['memory'];
        }
        
        return array(
            'iterations' => $iterations,
            'total_time' => array_sum($times),
            'average_time' => array_sum($times) / $iterations,
            'min_time' => min($times),
            'max_time' => max($times),
            'median_time' => self::calculate_median($times),
            'average_memory' => array_sum($memories) / $iterations,
            'min_memory' => min($memories),
            'max_memory' => max($memories)
        );
    }
    
    /**
     * Calculate median value
     */
    private static function calculate_median($values) {
        sort($values);
        $count = count($values);
        $middle = floor(($count - 1) / 2);
        
        if ($count % 2) {
            return $values[$middle];
        } else {
            return ($values[$middle] + $values[$middle + 1]) / 2;
        }
    }
    
    /**
     * Get execution context
     */
    public static function get_context() {
        return array(
            'php_version' => PHP_VERSION,
            'wp_version' => get_bloginfo('version'),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'current_memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'included_files' => count(get_included_files()),
            'declared_classes' => count(get_declared_classes()),
            'defined_functions' => count(get_defined_functions()['user']),
            'server_load' => self::get_server_load()
        );
    }
    
    /**
     * Get server load average
     */
    private static function get_server_load() {
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            return array(
                '1min' => $load[0],
                '5min' => $load[1],
                '15min' => $load[2]
            );
        }
        
        return null;
    }
    
    /**
     * Reset all measurements
     */
    public static function reset() {
        self::$timers = array();
        self::$marks = array();
        self::$memory_snapshots = array();
    }
    
    /**
     * Export all measurements
     */
    public static function export() {
        return array(
            'timers' => self::get_all_timers(),
            'marks' => self::$marks,
            'memory_snapshots' => self::$memory_snapshots,
            'context' => self::get_context()
        );
    }
}