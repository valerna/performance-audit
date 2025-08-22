<?php

/**
 * Performance Chart Partial View
 * 
 * Displays performance metrics over time with interactive charts
 * for load times, memory usage, query counts, and asset loading
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views/Partials
 */

// Exit if accessed directly
if (!defined('WPINC')) {
    die;
}

// Get performance data
$performance_data = isset($performance_data) ? $performance_data : [];
$time_range = isset($time_range) ? $time_range : '7days';
$metric_type = isset($metric_type) ? $metric_type : 'load_time';
?>

<div class="ipp-performance-chart-container">
    <div class="chart-header">
        <h3><?php esc_html_e('Performance Metrics', 'ipp-audit'); ?></h3>
        <div class="chart-controls">
            <select id="ipp-metric-selector" class="metric-selector">
                <option value="load_time" <?php selected($metric_type, 'load_time'); ?>>
                    <?php esc_html_e('Page Load Time', 'ipp-audit'); ?>
                </option>
                <option value="memory" <?php selected($metric_type, 'memory'); ?>>
                    <?php esc_html_e('Memory Usage', 'ipp-audit'); ?>
                </option>
                <option value="queries" <?php selected($metric_type, 'queries'); ?>>
                    <?php esc_html_e('Database Queries', 'ipp-audit'); ?>
                </option>
                <option value="assets" <?php selected($metric_type, 'assets'); ?>>
                    <?php esc_html_e('Asset Load Time', 'ipp-audit'); ?>
                </option>
                <option value="ajax" <?php selected($metric_type, 'ajax'); ?>>
                    <?php esc_html_e('AJAX Requests', 'ipp-audit'); ?>
                </option>
            </select>
            
            <select id="ipp-time-range" class="time-range-selector">
                <option value="24hours" <?php selected($time_range, '24hours'); ?>>
                    <?php esc_html_e('Last 24 Hours', 'ipp-audit'); ?>
                </option>
                <option value="7days" <?php selected($time_range, '7days'); ?>>
                    <?php esc_html_e('Last 7 Days', 'ipp-audit'); ?>
                </option>
                <option value="30days" <?php selected($time_range, '30days'); ?>>
                    <?php esc_html_e('Last 30 Days', 'ipp-audit'); ?>
                </option>
                <option value="90days" <?php selected($time_range, '90days'); ?>>
                    <?php esc_html_e('Last 90 Days', 'ipp-audit'); ?>
                </option>
            </select>
            
            <button type="button" class="button button-secondary" id="ipp-refresh-chart">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e('Refresh', 'ipp-audit'); ?>
            </button>
        </div>
    </div>
    
    <div class="chart-body">
        <canvas id="ipp-performance-chart" width="400" height="200"></canvas>
    </div>
    
    <div class="chart-legend">
        <div class="legend-item legend-desktop">
            <span class="legend-color" style="background: #4299e1;"></span>
            <span class="legend-label"><?php esc_html_e('Desktop', 'ipp-audit'); ?></span>
            <span class="legend-value" id="desktop-average">--</span>
        </div>
        <div class="legend-item legend-mobile">
            <span class="legend-color" style="background: #ed8936;"></span>
            <span class="legend-label"><?php esc_html_e('Mobile', 'ipp-audit'); ?></span>
            <span class="legend-value" id="mobile-average">--</span>
        </div>
        <div class="legend-item legend-threshold">
            <span class="legend-color" style="background: #e53e3e;"></span>
            <span class="legend-label"><?php esc_html_e('Threshold', 'ipp-audit'); ?></span>
            <span class="legend-value" id="threshold-value">--</span>
        </div>
    </div>
    
    <div class="chart-insights">
        <h4><?php esc_html_e('Key Insights', 'ipp-audit'); ?></h4>
        <ul class="insights-list">
            <?php if (!empty($performance_data['insights'])): ?>
                <?php foreach ($performance_data['insights'] as $insight): ?>
                    <li class="insight-item <?php echo esc_attr($insight['severity']); ?>">
                        <span class="dashicons dashicons-<?php echo esc_attr($insight['icon']); ?>"></span>
                        <?php echo esc_html($insight['message']); ?>
                    </li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="insight-item info">
                    <span class="dashicons dashicons-info"></span>
                    <?php esc_html_e('Gathering performance data. Check back soon for insights.', 'ipp-audit'); ?>
                </li>
            <?php endif; ?>
        </ul>
    </div>
    
    <div class="chart-comparison">
        <h4><?php esc_html_e('Performance Comparison', 'ipp-audit'); ?></h4>
        <div class="comparison-grid">
            <div class="comparison-item">
                <span class="comparison-label"><?php esc_html_e('vs. Last Period', 'ipp-audit'); ?></span>
                <span class="comparison-value <?php echo $performance_data['trend'] ?? 'neutral'; ?>" 
                      id="period-comparison">
                    <?php echo isset($performance_data['period_change']) ? 
                        sprintf('%+.1f%%', $performance_data['period_change']) : '--'; ?>
                </span>
            </div>
            <div class="comparison-item">
                <span class="comparison-label"><?php esc_html_e('vs. Industry Avg', 'ipp-audit'); ?></span>
                <span class="comparison-value <?php echo $performance_data['industry_comparison'] ?? 'neutral'; ?>"
                      id="industry-comparison">
                    <?php echo isset($performance_data['industry_diff']) ? 
                        sprintf('%+.1f%%', $performance_data['industry_diff']) : '--'; ?>
                </span>
            </div>
            <div class="comparison-item">
                <span class="comparison-label"><?php esc_html_e('Lighthouse Score', 'ipp-audit'); ?></span>
                <span class="comparison-value" id="lighthouse-score">
                    <span class="score-desktop">D: <?php echo $performance_data['lighthouse_desktop'] ?? '63'; ?></span>
                    <span class="score-mobile">M: <?php echo $performance_data['lighthouse_mobile'] ?? '61'; ?></span>
                </span>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    // Pass PHP data to JavaScript
    var ippChartData = <?php echo json_encode([
        'labels' => $performance_data['labels'] ?? [],
        'datasets' => $performance_data['datasets'] ?? [],
        'metric_type' => $metric_type,
        'time_range' => $time_range,
        'thresholds' => [
            'load_time' => 3000,
            'memory' => 128,
            'queries' => 100,
            'assets' => 2000,
            'ajax' => 500
        ]
    ]); ?>;
</script>