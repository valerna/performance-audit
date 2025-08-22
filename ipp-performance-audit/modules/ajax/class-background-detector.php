<?php

namespace IPP_Performance_Audit\Modules\Ajax;

use IPP_Performance_Audit\Utilities\Benchmark;
use IPP_Performance_Audit\Storage\Data_Store;

/**
 * Background Detector Class
 * 
 * Monitors and analyzes background processes, cron jobs, and async tasks
 * that may impact site performance.
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Ajax
 */
class Background_Detector {

    /**
     * Data store instance
     *
     * @var Data_Store
     */
    private $data_store;

    /**
     * Benchmark utility
     *
     * @var Benchmark
     */
    private $benchmark;

    /**
     * Active cron jobs
     *
     * @var array
     */
    private $cron_jobs = [];

    /**
     * Background process metrics
     *
     * @var array
     */
    private $process_metrics = [];

    /**
     * Constructor
     */
    public function __construct() {
        $this->data_store = new Data_Store();
        $this->benchmark = new Benchmark();
    }

    /**
     * Initialize background detection
     */
    public function init() {
        // Monitor cron execution
        add_action('pre_get_cron_event', [$this, 'track_cron_start']);
        add_action('cron_executed', [$this, 'track_cron_end']);
        
        // Monitor spawn cron
        add_filter('spawn_cron', [$this, 'monitor_spawn_cron']);
        
        // Track WP Background Processing
        add_action('wp_async_request_before_dispatch', [$this, 'track_async_request']);
        add_action('wp_background_process_before_dispatch', [$this, 'track_background_process']);
        
        // Monitor Action Scheduler (WooCommerce)
        if (class_exists('ActionScheduler')) {
            add_action('action_scheduler_before_execute', [$this, 'track_scheduled_action_start']);
            add_action('action_scheduler_after_execute', [$this, 'track_scheduled_action_end']);
        }
        
        // Monitor heartbeat
        add_filter('heartbeat_settings', [$this, 'monitor_heartbeat']);
        add_action('wp_ajax_heartbeat', [$this, 'track_heartbeat'], 1);
        add_action('wp_ajax_nopriv_heartbeat', [$this, 'track_heartbeat'], 1);
    }

    /**
     * Track cron job start
     *
     * @param object $event Cron event object
     */
    public function track_cron_start($event) {
        if (!$event) return;
        
        $job_id = $this->generate_job_id($event);
        
        $this->cron_jobs[$job_id] = [
            'hook' => $event->hook,
            'schedule' => $event->schedule ?? 'single',
            'args' => $event->args ?? [],
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(true),
            'timestamp' => $event->timestamp ?? time()
        ];
        
        // Log to database
        $this->data_store->insert('background_processes', [
            'type' => 'cron',
            'name' => $event->hook,
            'status' => 'started',
            'meta' => json_encode($this->cron_jobs[$job_id]),
            'created_at' => current_time('mysql')
        ]);
    }

    /**
     * Track cron job completion
     *
     * @param string $hook Cron hook name
     */
    public function track_cron_end($hook) {
        $job_id = $this->find_job_id_by_hook($hook);
        
        if (!$job_id || !isset($this->cron_jobs[$job_id])) {
            return;
        }
        
        $job = &$this->cron_jobs[$job_id];
        $job['end_time'] = microtime(true);
        $job['end_memory'] = memory_get_usage(true);
        $job['duration'] = $job['end_time'] - $job['start_time'];
        $job['memory_used'] = $job['end_memory'] - $job['start_memory'];
        
        // Update database record
        $this->data_store->update('background_processes', [
            'status' => 'completed',
            'duration' => $job['duration'],
            'memory_usage' => $job['memory_used'],
            'meta' => json_encode($job)
        ], [
            'type' => 'cron',
            'name' => $hook,
            'status' => 'started'
        ]);
        
        // Analyze for issues
        $this->analyze_cron_performance($job);
        
        unset($this->cron_jobs[$job_id]);
    }

    /**
     * Monitor spawn cron attempts
     *
     * @param bool $spawn Whether to spawn cron
     * @return bool
     */
    public function monitor_spawn_cron($spawn) {
        $this->process_metrics['spawn_cron_attempts'] = 
            ($this->process_metrics['spawn_cron_attempts'] ?? 0) + 1;
        
        if ($spawn) {
            $this->data_store->insert('background_events', [
                'event_type' => 'spawn_cron',
                'event_data' => json_encode([
                    'spawned' => true,
                    'time' => current_time('mysql'),
                    'memory' => memory_get_usage(true)
                ]),
                'created_at' => current_time('mysql')
            ]);
        }
        
        return $spawn;
    }

    /**
     * Track async request
     *
     * @param array $request Request data
     */
    public function track_async_request($request) {
        $this->data_store->insert('background_processes', [
            'type' => 'async_request',
            'name' => get_class($request) ?? 'unknown',
            'status' => 'dispatched',
            'meta' => json_encode([
                'url' => $request->get_query_url() ?? '',
                'args' => $request->get_post_args() ?? [],
                'time' => microtime(true)
            ]),
            'created_at' => current_time('mysql')
        ]);
    }

    /**
     * Track background process
     *
     * @param object $process Background process object
     */
    public function track_background_process($process) {
        $process_name = get_class($process) ?? 'unknown';
        
        $this->data_store->insert('background_processes', [
            'type' => 'background_process',
            'name' => $process_name,
            'status' => 'dispatched',
            'meta' => json_encode([
                'identifier' => $process->identifier ?? '',
                'batch_size' => $process->batch_size ?? 0,
                'time' => microtime(true)
            ]),
            'created_at' => current_time('mysql')
        ]);
    }

    /**
     * Track scheduled action start (Action Scheduler)
     *
     * @param int $action_id Action ID
     */
    public function track_scheduled_action_start($action_id) {
        $action = ActionScheduler::store()->fetch_action($action_id);
        
        if (!$action) return;
        
        $this->process_metrics['scheduled_actions'][$action_id] = [
            'hook' => $action->get_hook(),
            'group' => $action->get_group(),
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(true)
        ];
    }

    /**
     * Track scheduled action end (Action Scheduler)
     *
     * @param int $action_id Action ID
     */
    public function track_scheduled_action_end($action_id) {
        if (!isset($this->process_metrics['scheduled_actions'][$action_id])) {
            return;
        }
        
        $metrics = &$this->process_metrics['scheduled_actions'][$action_id];
        $metrics['end_time'] = microtime(true);
        $metrics['end_memory'] = memory_get_usage(true);
        $metrics['duration'] = $metrics['end_time'] - $metrics['start_time'];
        $metrics['memory_used'] = $metrics['end_memory'] - $metrics['start_memory'];
        
        // Store in database
        $this->data_store->insert('background_processes', [
            'type' => 'scheduled_action',
            'name' => $metrics['hook'],
            'status' => 'completed',
            'duration' => $metrics['duration'],
            'memory_usage' => $metrics['memory_used'],
            'meta' => json_encode($metrics),
            'created_at' => current_time('mysql')
        ]);
        
        unset($this->process_metrics['scheduled_actions'][$action_id]);
    }

    /**
     * Monitor heartbeat settings
     *
     * @param array $settings Heartbeat settings
     * @return array
     */
    public function monitor_heartbeat($settings) {
        $this->process_metrics['heartbeat_settings'] = [
            'interval' => $settings['interval'] ?? 60,
            'autostart' => $settings['autostart'] ?? true,
            'suspension' => $settings['suspension'] ?? 'disable'
        ];
        
        return $settings;
    }

    /**
     * Track heartbeat execution
     */
    public function track_heartbeat() {
        $this->data_store->insert('background_events', [
            'event_type' => 'heartbeat',
            'event_data' => json_encode([
                'screen_id' => $_POST['screen_id'] ?? 'unknown',
                'interval' => $_POST['interval'] ?? 60,
                'has_focus' => $_POST['has_focus'] ?? false,
                'time' => microtime(true),
                'memory' => memory_get_usage(true)
            ]),
            'created_at' => current_time('mysql')
        ]);
    }

    /**
     * Analyze cron performance
     *
     * @param array $job Cron job data
     */
    private function analyze_cron_performance($job) {
        $issues = [];
        
        // Check for long-running crons
        if ($job['duration'] > 30) {
            $issues[] = [
                'type' => 'long_running_cron',
                'severity' => 'high',
                'hook' => $job['hook'],
                'duration' => $job['duration']
            ];
        }
        
        // Check for high memory usage
        if ($job['memory_used'] > 50 * 1024 * 1024) { // 50MB
            $issues[] = [
                'type' => 'high_memory_cron',
                'severity' => 'medium',
                'hook' => $job['hook'],
                'memory' => $job['memory_used']
            ];
        }
        
        // Store issues
        foreach ($issues as $issue) {
            $this->data_store->insert('performance_issues', [
                'issue_type' => $issue['type'],
                'severity' => $issue['severity'],
                'component' => 'cron',
                'details' => json_encode($issue),
                'created_at' => current_time('mysql')
            ]);
        }
    }

    /**
     * Get background process statistics
     *
     * @return array
     */
    public function get_statistics() {
        $stats = [];
        
        // Get cron statistics
        $stats['cron'] = $this->data_store->get_aggregated_data(
            'background_processes',
            ['type' => 'cron'],
            ['COUNT(*) as total', 'AVG(duration) as avg_duration', 'MAX(duration) as max_duration']
        );
        
        // Get async request statistics
        $stats['async'] = $this->data_store->get_aggregated_data(
            'background_processes',
            ['type' => 'async_request'],
            ['COUNT(*) as total']
        );
        
        // Get scheduled action statistics
        $stats['scheduled'] = $this->data_store->get_aggregated_data(
            'background_processes',
            ['type' => 'scheduled_action'],
            ['COUNT(*) as total', 'AVG(duration) as avg_duration']
        );
        
        // Get heartbeat statistics
        $stats['heartbeat'] = $this->data_store->get_aggregated_data(
            'background_events',
            ['event_type' => 'heartbeat'],
            ['COUNT(*) as total']
        );
        
        return $stats;
    }

    /**
     * Get problematic background processes
     *
     * @return array
     */
    public function get_problematic_processes() {
        return $this->data_store->get_results(
            "SELECT * FROM {$this->data_store->get_table_name('background_processes')}
             WHERE duration > 10 OR memory_usage > 52428800
             ORDER BY duration DESC
             LIMIT 20"
        );
    }

    /**
     * Generate unique job ID
     *
     * @param object $event Event object
     * @return string
     */
    private function generate_job_id($event) {
        return md5($event->hook . serialize($event->args) . $event->timestamp);
    }

    /**
     * Find job ID by hook name
     *
     * @param string $hook Hook name
     * @return string|null
     */
    private function find_job_id_by_hook($hook) {
        foreach ($this->cron_jobs as $id => $job) {
            if ($job['hook'] === $hook) {
                return $id;
            }
        }
        return null;
    }

    /**
     * Clean up old data
     *
     * @param int $days Days to keep
     */
    public function cleanup_old_data($days = 7) {
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $this->data_store->delete('background_processes', [
            'created_at <' => $cutoff
        ]);
        
        $this->data_store->delete('background_events', [
            'created_at <' => $cutoff
        ]);
    }
}