<?php
// File: /admin/views/plugin-details.php

/**
 * Individual Plugin Analysis View
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Get plugin slug from URL parameter
$plugin_slug = isset($_GET['plugin']) ? sanitize_text_field($_GET['plugin']) : '';

if (!$plugin_slug) {
    wp_die(__('No plugin specified.', 'ipp-performance-audit'));
}

// Get plugin data
$plugin_profiler = new IPP_Plugin_Profiler();
$plugin_data = $plugin_profiler->get_plugin_metrics($plugin_slug);
$all_plugins = get_plugins();
$plugin_info = isset($all_plugins[$plugin_slug]) ? $all_plugins[$plugin_slug] : null;

if (!$plugin_info) {
    wp_die(__('Plugin not found.', 'ipp-performance-audit'));
}

// Get historical data
$trend_analyzer = new IPP_Trend_Analyzer();
$historical_data = $trend_analyzer->get_plugin_trends($plugin_slug, 30); // Last 30 days

// Get hook analysis
$hook_monitor = new IPP_Hook_Monitor();
$hooks_data = $hook_monitor->get_plugin_hooks($plugin_slug);

// Get asset analysis
$asset_scanner = new IPP_Asset_Scanner();
$assets_data = $asset_scanner->get_plugin_assets($plugin_slug);

// Get database impact
$query_monitor = new IPP_Query_Monitor();
$db_impact = $query_monitor->get_plugin_queries($plugin_slug);

// Get recommendations
$recommendations = new IPP_Recommendations();
$plugin_recommendations = $recommendations->get_plugin_recommendations($plugin_slug, $plugin_data);
?>

<div class="wrap ipp-audit-plugin-details">
    <h1>
        <?php echo esc_html($plugin_info['Name']); ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=ipp-performance-audit')); ?>" class="page-title-action">
            <?php _e('← Back to Dashboard', 'ipp-performance-audit'); ?>
        </a>
    </h1>

    <?php if ($plugin_info['Version']): ?>
    <div class="plugin-meta">
        <span class="version"><?php _e('Version:', 'ipp-performance-audit'); ?> <?php echo esc_html($plugin_info['Version']); ?></span>
        <?php if ($plugin_info['Author']): ?>
            <span class="author"><?php _e('By', 'ipp-performance-audit'); ?> <?php echo wp_kses_post($plugin_info['Author']); ?></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Performance Score Card -->
    <div class="ipp-performance-score-card">
        <div class="score-circle" data-score="<?php echo esc_attr($plugin_data['performance_score']); ?>">
            <svg viewBox="0 0 200 200">
                <circle cx="100" cy="100" r="90" fill="none" stroke="#e0e0e0" stroke-width="10"/>
                <circle cx="100" cy="100" r="90" fill="none" stroke="url(#scoreGradient)" stroke-width="10"
                        stroke-dasharray="<?php echo 565.48 * ($plugin_data['performance_score'] / 100); ?> 565.48"
                        stroke-dashoffset="0" transform="rotate(-90 100 100)"/>
                <defs>
                    <linearGradient id="scoreGradient">
                        <stop offset="0%" stop-color="#4CAF50"/>
                        <stop offset="50%" stop-color="#FFC107"/>
                        <stop offset="100%" stop-color="#F44336"/>
                    </linearGradient>
                </defs>
            </svg>
            <div class="score-text">
                <span class="score-number"><?php echo esc_html($plugin_data['performance_score']); ?></span>
                <span class="score-label"><?php _e('Performance Score', 'ipp-performance-audit'); ?></span>
            </div>
        </div>
        
        <div class="score-details">
            <div class="metric-row">
                <span class="metric-label"><?php _e('Load Time Impact:', 'ipp-performance-audit'); ?></span>
                <span class="metric-value <?php echo $plugin_data['load_time'] > 100 ? 'warning' : ''; ?>">
                    <?php echo number_format($plugin_data['load_time'], 2); ?>ms
                </span>
            </div>
            <div class="metric-row">
                <span class="metric-label"><?php _e('Memory Usage:', 'ipp-performance-audit'); ?></span>
                <span class="metric-value <?php echo $plugin_data['memory_usage'] > 10485760 ? 'warning' : ''; ?>">
                    <?php echo size_format($plugin_data['memory_usage']); ?>
                </span>
            </div>
            <div class="metric-row">
                <span class="metric-label"><?php _e('Database Queries:', 'ipp-performance-audit'); ?></span>
                <span class="metric-value <?php echo $plugin_data['query_count'] > 50 ? 'warning' : ''; ?>">
                    <?php echo esc_html($plugin_data['query_count']); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Recommendations Panel -->
    <?php if (!empty($plugin_recommendations)): ?>
    <div class="ipp-recommendations-panel">
        <h2><?php _e('Optimization Recommendations', 'ipp-performance-audit'); ?></h2>
        <div class="recommendations-list">
            <?php foreach ($plugin_recommendations as $rec): ?>
            <div class="recommendation-item priority-<?php echo esc_attr($rec['priority']); ?>">
                <div class="rec-icon">
                    <?php if ($rec['priority'] === 'high'): ?>
                        <span class="dashicons dashicons-warning"></span>
                    <?php elseif ($rec['priority'] === 'medium'): ?>
                        <span class="dashicons dashicons-info"></span>
                    <?php else: ?>
                        <span class="dashicons dashicons-lightbulb"></span>
                    <?php endif; ?>
                </div>
                <div class="rec-content">
                    <h4><?php echo esc_html($rec['title']); ?></h4>
                    <p><?php echo esc_html($rec['description']); ?></p>
                    <?php if (isset($rec['action'])): ?>
                    <a href="<?php echo esc_url($rec['action']['url']); ?>" class="button button-small">
                        <?php echo esc_html($rec['action']['label']); ?>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Performance Trends -->
    <div class="ipp-card">
        <h2><?php _e('Performance Trends (30 Days)', 'ipp-performance-audit'); ?></h2>
        <canvas id="plugin-trends-chart" width="400" height="150"></canvas>
    </div>

    <!-- Hook Analysis -->
    <div class="ipp-card">
        <h2><?php _e('Hook Analysis', 'ipp-performance-audit'); ?></h2>
        <div class="hooks-summary">
            <div class="hook-stat">
                <span class="stat-number"><?php echo count($hooks_data['actions']); ?></span>
                <span class="stat-label"><?php _e('Actions', 'ipp-performance-audit'); ?></span>
            </div>
            <div class="hook-stat">
                <span class="stat-number"><?php echo count($hooks_data['filters']); ?></span>
                <span class="stat-label"><?php _e('Filters', 'ipp-performance-audit'); ?></span>
            </div>
            <div class="hook-stat">
                <span class="stat-number"><?php echo number_format($hooks_data['total_execution_time'], 2); ?>ms</span>
                <span class="stat-label"><?php _e('Total Hook Time', 'ipp-performance-audit'); ?></span>
            </div>
        </div>
        
        <?php if (!empty($hooks_data['slow_hooks'])): ?>
        <h3><?php _e('Slowest Hooks', 'ipp-performance-audit'); ?></h3>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Hook Name', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Type', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Priority', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Execution Time', 'ipp-performance-audit'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($hooks_data['slow_hooks'], 0, 10) as $hook): ?>
                <tr>
                    <td><code><?php echo esc_html($hook['name']); ?></code></td>
                    <td><?php echo esc_html($hook['type']); ?></td>
                    <td><?php echo esc_html($hook['priority']); ?></td>
                    <td><?php echo number_format($hook['time'], 2); ?>ms</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Asset Analysis -->
    <div class="ipp-card">
        <h2><?php _e('Asset Analysis', 'ipp-performance-audit'); ?></h2>
        <div class="assets-grid">
            <div class="asset-box">
                <h3><?php _e('JavaScript Files', 'ipp-performance-audit'); ?></h3>
                <div class="asset-stats">
                    <div class="stat">
                        <span class="number"><?php echo count($assets_data['scripts']); ?></span>
                        <span class="label"><?php _e('Files', 'ipp-performance-audit'); ?></span>
                    </div>
                    <div class="stat">
                        <span class="number"><?php echo size_format($assets_data['scripts_size']); ?></span>
                        <span class="label"><?php _e('Total Size', 'ipp-performance-audit'); ?></span>
                    </div>
                </div>
                <?php if (!empty($assets_data['render_blocking_scripts'])): ?>
                <div class="warning-notice">
                    <span class="dashicons dashicons-warning"></span>
                    <?php printf(_n('%d render-blocking script', '%d render-blocking scripts', count($assets_data['render_blocking_scripts']), 'ipp-performance-audit'), count($assets_data['render_blocking_scripts'])); ?>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="asset-box">
                <h3><?php _e('CSS Files', 'ipp-performance-audit'); ?></h3>
                <div class="asset-stats">
                    <div class="stat">
                        <span class="number"><?php echo count($assets_data['styles']); ?></span>
                        <span class="label"><?php _e('Files', 'ipp-performance-audit'); ?></span>
                    </div>
                    <div class="stat">
                        <span class="number"><?php echo size_format($assets_data['styles_size']); ?></span>
                        <span class="label"><?php _e('Total Size', 'ipp-performance-audit'); ?></span>
                    </div>
                </div>
                <?php if (!empty($assets_data['render_blocking_styles'])): ?>
                <div class="warning-notice">
                    <span class="dashicons dashicons-warning"></span>
                    <?php printf(_n('%d render-blocking stylesheet', '%d render-blocking stylesheets', count($assets_data['render_blocking_styles']), 'ipp-performance-audit'), count($assets_data['render_blocking_styles'])); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($assets_data['duplicates'])): ?>
        <div class="duplicate-warning">
            <h3><?php _e('Duplicate Libraries Detected', 'ipp-performance-audit'); ?></h3>
            <ul>
                <?php foreach ($assets_data['duplicates'] as $duplicate): ?>
                <li><?php echo esc_html($duplicate['library']); ?> - <?php printf(_n('loaded %d time', 'loaded %d times', $duplicate['count'], 'ipp-performance-audit'), $duplicate['count']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <!-- Database Impact -->
    <div class="ipp-card">
        <h2><?php _e('Database Impact', 'ipp-performance-audit'); ?></h2>
        <div class="db-metrics">
            <div class="metric">
                <span class="metric-value"><?php echo esc_html($db_impact['total_queries']); ?></span>
                <span class="metric-label"><?php _e('Total Queries', 'ipp-performance-audit'); ?></span>
            </div>
            <div class="metric">
                <span class="metric-value"><?php echo number_format($db_impact['total_time'], 2); ?>ms</span>
                <span class="metric-label"><?php _e('Total Query Time', 'ipp-performance-audit'); ?></span>
            </div>
            <div class="metric">
                <span class="metric-value"><?php echo esc_html($db_impact['slow_queries']); ?></span>
                <span class="metric-label"><?php _e('Slow Queries (>100ms)', 'ipp-performance-audit'); ?></span>
            </div>
        </div>

        <?php if (!empty($db_impact['query_types'])): ?>
        <h3><?php _e('Query Breakdown', 'ipp-performance-audit'); ?></h3>
        <div class="query-breakdown">
            <canvas id="query-types-chart" width="200" height="200"></canvas>
        </div>
        <?php endif; ?>
    </div>

    <!-- Load Sequence Analysis -->
    <div class="ipp-card">
        <h2><?php _e('Load Sequence', 'ipp-performance-audit'); ?></h2>
        <div class="load-sequence-timeline">
            <?php
            $load_sequence = new IPP_Load_Sequence();
            $sequence_data = $load_sequence->get_plugin_load_sequence($plugin_slug);
            
            foreach ($sequence_data as $phase):
            ?>
            <div class="timeline-item">
                <div class="timeline-marker"></div>
                <div class="timeline-content">
                    <h4><?php echo esc_html($phase['phase']); ?></h4>
                    <p><?php echo esc_html($phase['description']); ?></p>
                    <span class="timing"><?php echo number_format($phase['time'], 2); ?>ms</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Initialize performance trends chart
    var trendsData = <?php echo json_encode($historical_data); ?>;
    if (trendsData && trendsData.length > 0) {
        IPPAudit.Charts.renderTrendsChart('plugin-trends-chart', trendsData);
    }
    
    // Initialize query types chart
    var queryTypes = <?php echo json_encode($db_impact['query_types']); ?>;
    if (queryTypes) {
        IPPAudit.Charts.renderPieChart('query-types-chart', queryTypes);
    }
});
</script>