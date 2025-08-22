<?php
// File: ipp-performance-audit/modules/profiler/class-load-sequence.php

/**
 * Load sequence analysis module
 */
class IPP_Load_Sequence {
    
    /**
     * Load sequence events
     */
    private $sequence_events = array();
    
    /**
     * WordPress load milestones
     */
    private $milestones = array();
    
    /**
     * Start time
     */
    private $start_time;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->start_time = defined('WP_START_TIMESTAMP') ? WP_START_TIMESTAMP : microtime(true);
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        // Track WordPress loading milestones
        $milestones = array(
            'muplugins_loaded' => 'Must-use plugins loaded',
            'plugins_loaded' => 'All plugins loaded',
            'setup_theme' => 'Theme setup started',
            'after_setup_theme' => 'Theme setup completed',
            'init' => 'WordPress init',
            'wp_loaded' => 'WordPress fully loaded',
            'parse_request' => 'Request parsed',
            'send_headers' => 'Headers sent',
            'parse_query' => 'Query parsed',
            'pre_get_posts' => 'Before posts query',
            'posts_selection' => 'Posts selected',
            'wp' => 'WP object setup',
            'template_redirect' => 'Template redirect',
            'get_header' => 'Header loaded',
            'wp_head' => 'Head rendered',
            'wp_footer' => 'Footer rendered',
            'shutdown' => 'Shutdown'
        );
        
        foreach ($milestones as $hook => $description) {
            $loader->add_action($hook, function() use ($hook, $description) {
                $this->record_milestone($hook, $description);
            }, -999999);
        }
        
        // Track plugin and theme loads
        $loader->add_action('activated_plugin', $this, 'track_plugin_activation', 1);
        $loader->add_action('after_switch_theme', $this, 'track_theme_switch', 1);
        
        // Analyze sequence at shutdown
        $loader->add_action('shutdown', $this, 'analyze_sequence', 1000);
    }
    
    /**
     * Record a milestone
     */
    private function record_milestone($hook, $description) {
        $current_time = microtime(true);
        $elapsed = $current_time - $this->start_time;
        
        $this->milestones[$hook] = array(
            'description' => $description,
            'timestamp' => $current_time,
            'elapsed' => $elapsed,
            'memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'included_files' => count(get_included_files()),
            'queries' => get_num_queries()
        );
        
        // Record as sequence event
        $this->add_sequence_event('milestone', $hook, array(
            'description' => $description,
            'elapsed' => $elapsed
        ));
    }
    
    /**
     * Add sequence event
     */
    private function add_sequence_event($type, $name, $data = array()) {
        $this->sequence_events[] = array(
            'type' => $type,
            'name' => $name,
            'timestamp' => microtime(true),
            'elapsed' => microtime(true) - $this->start_time,
            'memory' => memory_get_usage(true),
            'data' => $data
        );
    }
    
    /**
     * Track plugin activation
     */
    public function track_plugin_activation($plugin) {
        $this->add_sequence_event('plugin_activation', $plugin, array(
            'plugin_file' => $plugin
        ));
    }
    
    /**
     * Track theme switch
     */
    public function track_theme_switch() {
        $theme = wp_get_theme();
        $this->add_sequence_event('theme_switch', $theme->get('Name'), array(
            'theme_name' => $theme->get('Name'),
            'theme_version' => $theme->get('Version')
        ));
    }
    
    /**
     * Analyze load sequence
     */
    public function analyze_sequence() {
        $analysis = array(
            'total_time' => microtime(true) - $this->start_time,
            'milestones' => $this->milestones,
            'events' => $this->sequence_events,
            'bottlenecks' => $this->identify_bottlenecks(),
            'recommendations' => $this->generate_sequence_recommendations()
        );
        
        // Calculate time between milestones
        $analysis['milestone_deltas'] = $this->calculate_milestone_deltas();
        
        // Store analysis
        set_transient('ipp_audit_load_sequence', $analysis, 300);
        
        // Save critical findings
        $this->save_sequence_findings($analysis);
    }
    
    /**
     * Calculate time between milestones
     */
    private function calculate_milestone_deltas() {
        $deltas = array();
        $previous = null;
        
        foreach ($this->milestones as $hook => $data) {
            if ($previous !== null) {
                $delta = $data['elapsed'] - $this->milestones[$previous]['elapsed'];
                $deltas[$previous . '_to_' . $hook] = array(
                    'from' => $previous,
                    'to' => $hook,
                    'time' => $delta,
                    'time_ms' => $delta * 1000,
                    'memory_change' => $data['memory'] - $this->milestones[$previous]['memory'],
                    'files_added' => $data['included_files'] - $this->milestones[$previous]['included_files'],
                    'queries_added' => $data['queries'] - $this->milestones[$previous]['queries']
                );
            }
            $previous = $hook;
        }
        
        return $deltas;
    }
    
    /**
     * Identify bottlenecks
     */
    private function identify_bottlenecks() {
        $bottlenecks = array();
        $deltas = $this->calculate_milestone_deltas();
        
        foreach ($deltas as $key => $delta) {
            // Flag slow transitions (> 100ms)
            if ($delta['time'] > 0.1) {
                $bottlenecks[] = array(
                    'type' => 'slow_transition',
                    'from' => $delta['from'],
                    'to' => $delta['to'],
                    'time' => $delta['time'],
                    'severity' => $delta['time'] > 0.5 ? 'high' : 'medium',
                    'memory_change' => $delta['memory_change'],
                    'queries_added' => $delta['queries_added']
                );
            }
            
            // Flag high memory jumps (> 10MB)
            if ($delta['memory_change'] > 10485760) {
                $bottlenecks[] = array(
                    'type' => 'memory_spike',
                    'from' => $delta['from'],
                    'to' => $delta['to'],
                    'memory_change' => $delta['memory_change'],
                    'severity' => $delta['memory_change'] > 50485760 ? 'high' : 'medium'
                );
            }
            
            // Flag excessive queries (> 50 queries in one phase)
            if ($delta['queries_added'] > 50) {
                $bottlenecks[] = array(
                    'type' => 'excessive_queries',
                    'from' => $delta['from'],
                    'to' => $delta['to'],
                    'queries_added' => $delta['queries_added'],
                    'severity' => $delta['queries_added'] > 100 ? 'high' : 'medium'
                );
            }
        }
        
        return $bottlenecks;
    }
    
    /**
     * Generate sequence recommendations
     */
    private function generate_sequence_recommendations() {
        $recommendations = array();
        $bottlenecks = $this->identify_bottlenecks();
        
        foreach ($bottlenecks as $bottleneck) {
            switch ($bottleneck['type']) {
                case 'slow_transition':
                    $recommendations[] = array(
                        'type' => 'optimization',
                        'phase' => $bottleneck['from'] . ' to ' . $bottleneck['to'],
                        'issue' => sprintf('Slow load between %s and %s (%.2fms)', 
                            $bottleneck['from'], 
                            $bottleneck['to'], 
                            $bottleneck['time'] * 1000
                        ),
                        'suggestion' => 'Review plugins and theme code that hooks into these actions.',
                        'impact' => $bottleneck['severity']
                    );
                    break;
                    
                case 'memory_spike':
                    $recommendations[] = array(
                        'type' => 'memory',
                        'phase' => $bottleneck['from'] . ' to ' . $bottleneck['to'],
                        'issue' => sprintf('High memory usage increase: %s', 
                            size_format($bottleneck['memory_change'])
                        ),
                        'suggestion' => 'Identify plugins loading large datasets or assets during this phase.',
                        'impact' => $bottleneck['severity']
                    );
                    break;
                    
                case 'excessive_queries':
                    $recommendations[] = array(
                        'type' => 'database',
                        'phase' => $bottleneck['from'] . ' to ' . $bottleneck['to'],
                        'issue' => sprintf('%d queries executed', $bottleneck['queries_added']),
                        'suggestion' => 'Consider implementing query caching or optimizing database calls.',
                        'impact' => $bottleneck['severity']
                    );
                    break;
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Save sequence findings
     */
    private function save_sequence_findings($analysis) {
        foreach ($analysis['bottlenecks'] as $bottleneck) {
            $title = '';
            $description = '';
            
            switch ($bottleneck['type']) {
                case 'slow_transition':
                    $title = sprintf('Slow Load: %s to %s', $bottleneck['from'], $bottleneck['to']);
                    $description = sprintf(
                        'The transition from %s to %s is taking %.2fms. This indicates slow code execution during this phase.',
                        $bottleneck['from'],
                        $bottleneck['to'],
                        $bottleneck['time'] * 1000
                    );
                    break;
                    
                case 'memory_spike':
                    $title = sprintf('Memory Spike: %s to %s', $bottleneck['from'], $bottleneck['to']);
                    $description = sprintf(
                        'Memory usage increased by %s during the transition from %s to %s.',
                        size_format($bottleneck['memory_change']),
                        $bottleneck['from'],
                        $bottleneck['to']
                    );
                    break;
                    
                case 'excessive_queries':
                    $title = sprintf('Excessive Queries: %s to %s', $bottleneck['from'], $bottleneck['to']);
                    $description = sprintf(
                        '%d database queries were executed between %s and %s. This may indicate inefficient database usage.',
                        $bottleneck['queries_added'],
                        $bottleneck['from'],
                        $bottleneck['to']
                    );
                    break;
            }
            
            if ($title && $description) {
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'load_sequence',
                    'severity' => $bottleneck['severity'],
                    'plugin_name' => null,
                    'title' => $title,
                    'description' => $description,
                    'impact_score' => $this->calculate_impact_score($bottleneck),
                    'fix_difficulty' => 'medium',
                    'data' => $bottleneck
                ));
            }
        }
    }
    
    /**
     * Calculate impact score
     */
    private function calculate_impact_score($bottleneck) {
        $score = 0;
        
        switch ($bottleneck['type']) {
            case 'slow_transition':
                // Score based on time (max 100)
                $score = min(100, $bottleneck['time'] * 100);
                break;
                
            case 'memory_spike':
                // Score based on memory (1MB = 1 point, max 100)
                $score = min(100, $bottleneck['memory_change'] / 1048576);
                break;
                
            case 'excessive_queries':
                // Score based on queries (1 query = 0.5 points, max 100)
                $score = min(100, $bottleneck['queries_added'] * 0.5);
                break;
        }
        
        return $score;
    }
    
    /**
     * Get results
     */
    public function get_results() {
        $deltas = $this->calculate_milestone_deltas();
        
        // Find slowest phase
        $slowest_phase = null;
        $max_time = 0;
        foreach ($deltas as $key => $delta) {
            if ($delta['time'] > $max_time) {
                $max_time = $delta['time'];
                $slowest_phase = $delta;
            }
        }
        
        return array(
            'total_load_time' => microtime(true) - $this->start_time,
            'milestone_count' => count($this->milestones),
            'event_count' => count($this->sequence_events),
            'slowest_phase' => $slowest_phase,
            'total_memory' => memory_get_peak_usage(true),
            'total_queries' => get_num_queries(),
            'total_files' => count(get_included_files()),
            'milestones' => $this->milestones,
            'bottlenecks' => $this->identify_bottlenecks()
        );
    }
    
    /**
     * Get timeline data for visualization
     */
    public function get_timeline_data() {
        $timeline = array();
        
        foreach ($this->milestones as $hook => $data) {
            $timeline[] = array(
                'name' => $hook,
                'description' => $data['description'],
                'time' => $data['elapsed'],
                'memory' => $data['memory'],
                'type' => 'milestone'
            );
        }
        
        foreach ($this->sequence_events as $event) {
            $timeline[] = array(
                'name' => $event['name'],
                'time' => $event['elapsed'],
                'memory' => $event['memory'],
                'type' => $event['type']
            );
        }
        
        // Sort by time
        usort($timeline, function($a, $b) {
            return $a['time'] - $b['time'];
        });
        
        return $timeline;
    }
}