<?php

/**
 * Summary Widget Partial View
 * 
 * Displays quick overview widgets with key performance metrics
 * Shows current status, trends, and actionable insights
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views/Partials
 */

// Exit if accessed directly
if (!defined('WPINC')) {
    die;
}

// Get summary data
$summary_data = isset($summary_data) ? $summary_data : [];
$current_score = [
    'desktop' => $summary_data['lighthouse_desktop'] ?? 63,
    'mobile' => $summary_data['lighthouse_mobile'] ?? 61
];
?>

<div class="ipp-summary-widgets">
    <!-- Performance Score Widget -->
    <div class="summary-widget widget-performance-score">
        <div class="widget-header">
            <h4><?php esc_html_e('Performance Score', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-performance"></span>
        </div>
        <div class="widget-body">
            <div class="score-display">
                <div class="score-item score-desktop">
                    <span class="score-label"><?php esc_html_e('Desktop', 'ipp-audit'); ?></span>
                    <div class="score-circle <?php echo $current_score['desktop'] < 50 ? 'poor' : ($current_score['desktop'] < 90 ? 'needs-improvement' : 'good'); ?>">
                        <span class="score-value"><?php echo esc_html($current_score['desktop']); ?></span>
                    </div>
                    <span class="score-trend <?php echo $summary_data['desktop_trend'] ?? 'stable'; ?>">
                        <?php 
                        $desktop_change = $summary_data['desktop_change'] ?? 0;
                        if ($desktop_change > 0) {
                            echo '<span class="dashicons dashicons-arrow-up-alt"></span> +' . $desktop_change;
                        } elseif ($desktop_change < 0) {
                            echo '<span class="dashicons dashicons-arrow-down-alt"></span> ' . $desktop_change;
                        } else {
                            echo '<span class="dashicons dashicons-minus"></span> 0';
                        }
                        ?>
                    </span>
                </div>
                <div class="score-item score-mobile">
                    <span class="score-label"><?php esc_html_e('Mobile', 'ipp-audit'); ?></span>
                    <div class="score-circle <?php echo $current_score['mobile'] < 50 ? 'poor' : ($current_score['mobile'] < 90 ? 'needs-improvement' : 'good'); ?>">
                        <span class="score-value"><?php echo esc_html($current_score['mobile']); ?></span>
                    </div>
                    <span class="score-trend <?php echo $summary_data['mobile_trend'] ?? 'stable'; ?>">
                        <?php 
                        $mobile_change = $summary_data['mobile_change'] ?? 0;
                        if ($mobile_change > 0) {
                            echo '<span class="dashicons dashicons-arrow-up-alt"></span> +' . $mobile_change;
                        } elseif ($mobile_change < 0) {
                            echo '<span class="dashicons dashicons-arrow-down-alt"></span> ' . $mobile_change;
                        } else {
                            echo '<span class="dashicons dashicons-minus"></span> 0';
                        }
                        ?>
                    </span>
                </div>
            </div>
            <div class="widget-footer">
                <a href="#" class="action-link run-lighthouse">
                    <?php esc_html_e('Run New Test', 'ipp-audit'); ?>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Critical Issues Widget -->
    <div class="summary-widget widget-critical-issues">
        <div class="widget-header">
            <h4><?php esc_html_e('Critical Issues', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-warning"></span>
        </div>
        <div class="widget-body">
            <div class="issues-summary">
                <div class="issue-count critical">
                    <span class="count"><?php echo intval($summary_data['critical_issues'] ?? 0); ?></span>
                    <span class="label"><?php esc_html_e('Critical', 'ipp-audit'); ?></span>
                </div>
                <div class="issue-count warning">
                    <span class="count"><?php echo intval($summary_data['warning_issues'] ?? 0); ?></span>
                    <span class="label"><?php esc_html_e('Warnings', 'ipp-audit'); ?></span>
                </div>
                <div class="issue-count info">
                    <span class="count"><?php echo intval($summary_data['info_issues'] ?? 0); ?></span>
                    <span class="label"><?php esc_html_e('Info', 'ipp-audit'); ?></span>
                </div>
            </div>
            <?php if (!empty($summary_data['top_issues'])): ?>
                <ul class="top-issues-list">
                    <?php foreach (array_slice($summary_data['top_issues'], 0, 3) as $issue): ?>
                        <li class="issue-item <?php echo esc_attr($issue['severity']); ?>">
                            <span class="dashicons dashicons-<?php echo $issue['severity'] === 'critical' ? 'no' : 'info'; ?>"></span>
                            <?php echo esc_html($issue['title']); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="widget-footer">
                <a href="<?php echo admin_url('admin.php?page=ipp-audit-reports'); ?>" class="action-link">
                    <?php esc_html_e('View All Issues', 'ipp-audit'); ?>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Resource Usage Widget -->
    <div class="summary-widget widget-resource-usage">
        <div class="widget-header">
            <h4><?php esc_html_e('Resource Usage', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-dashboard"></span>
        </div>
        <div class="widget-body">
            <div class="resource-metrics">
                <div class="metric-item">
                    <span class="metric-label"><?php esc_html_e('Avg Load Time', 'ipp-audit'); ?></span>
                    <span class="metric-value <?php echo ($summary_data['avg_load_time'] ?? 0) > 3000 ? 'warning' : ''; ?>">
                        <?php echo number_format(($summary_data['avg_load_time'] ?? 0) / 1000, 2); ?>s
                    </span>
                </div>
                <div class="metric-item">
                    <span class="metric-label"><?php esc_html_e('Memory Peak', 'ipp-audit'); ?></span>
                    <span class="metric-value <?php echo ($summary_data['peak_memory'] ?? 0) > 128 ? 'warning' : ''; ?>">
                        <?php echo intval($summary_data['peak_memory'] ?? 0); ?>MB
                    </span>
                </div>
                <div class="metric-item">
                    <span class="metric-label"><?php esc_html_e('DB Queries', 'ipp-audit'); ?></span>
                    <span class="metric-value <?php echo ($summary_data['avg_queries'] ?? 0) > 100 ? 'warning' : ''; ?>">
                        <?php echo intval($summary_data['avg_queries'] ?? 0); ?>
                    </span>
                </div>
                <div class="metric-item">
                    <span class="metric-label"><?php esc_html_e('HTTP Requests', 'ipp-audit'); ?></span>
                    <span class="metric-value <?php echo ($summary_data['http_requests'] ?? 0) > 50 ? 'warning' : ''; ?>">
                        <?php echo intval($summary_data['http_requests'] ?? 0); ?>
                    </span>
                </div>
            </div>
            <div class="resource-bar">
                <div class="resource-bar-fill" style="width: <?php echo min(100, ($summary_data['resource_usage'] ?? 50)); ?>%"></div>
            </div>
            <div class="widget-footer">
                <span class="resource-status">
                    <?php 
                    $usage = $summary_data['resource_usage'] ?? 50;
                    if ($usage > 80) {
                        esc_html_e('High Usage - Optimization Needed', 'ipp-audit');
                    } elseif ($usage > 60) {
                        esc_html_e('Moderate Usage - Room for Improvement', 'ipp-audit');
                    } else {
                        esc_html_e('Good Performance', 'ipp-audit');
                    }
                    ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- Top Offenders Widget -->
    <div class="summary-widget widget-top-offenders">
        <div class="widget-header">
            <h4><?php esc_html_e('Top Performance Offenders', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-chart-line"></span>
        </div>
        <div class="widget-body">
            <?php if (!empty($summary_data['top_offenders'])): ?>
                <div class="offenders-list">
                    <?php foreach (array_slice($summary_data['top_offenders'], 0, 5) as $offender): ?>
                        <div class="offender-item">
                            <div class="offender-name">
                                <?php echo esc_html($offender['name']); ?>
                                <?php if ($offender['type'] === 'plugin'): ?>
                                    <span class="badge badge-plugin"><?php esc_html_e('Plugin', 'ipp-audit'); ?></span>
                                <?php elseif ($offender['type'] === 'theme'): ?>
                                    <span class="badge badge-theme"><?php esc_html_e('Theme', 'ipp-audit'); ?></span>
                                <?php else: ?>
                                    <span class="badge badge-asset"><?php esc_html_e('Asset', 'ipp-audit'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="offender-impact">
                                <div class="impact-bar">
                                    <div class="impact-fill" style="width: <?php echo min(100, $offender['impact']); ?>%"></div>
                                </div>
                                <span class="impact-value"><?php echo esc_html($offender['metric']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="no-data"><?php esc_html_e('No performance data available yet.', 'ipp-audit'); ?></p>
            <?php endif; ?>
            <div class="widget-footer">
                <a href="<?php echo admin_url('admin.php?page=ipp-audit-plugins'); ?>" class="action-link">
                    <?php esc_html_e('View All Plugins', 'ipp-audit'); ?>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Quick Actions Widget -->
    <div class="summary-widget widget-quick-actions">
        <div class="widget-header">
            <h4><?php esc_html_e('Quick Actions', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-admin-tools"></span>
        </div>
        <div class="widget-body">
            <div class="quick-actions-grid">
                <button type="button" class="button button-primary action-button" id="ipp-run-full-audit">
                    <span class="dashicons dashicons-search"></span>
                    <?php esc_html_e('Run Full Audit', 'ipp-audit'); ?>
                </button>
                <button type="button" class="button action-button" id="ipp-clear-cache">
                    <span class="dashicons dashicons-trash"></span>
                    <?php esc_html_e('Clear Cache', 'ipp-audit'); ?>
                </button>
                <button type="button" class="button action-button" id="ipp-optimize-database">
                    <span class="dashicons dashicons-database"></span>
                    <?php esc_html_e('Optimize DB', 'ipp-audit'); ?>
                </button>
                <button type="button" class="button action-button" id="ipp-analyze-assets">
                    <span class="dashicons dashicons-media-code"></span>
                    <?php esc_html_e('Analyze Assets', 'ipp-audit'); ?>
                </button>
                <button type="button" class="button action-button" id="ipp-profile-plugins">
                    <span class="dashicons dashicons-plugins-checked"></span>
                    <?php esc_html_e('Profile Plugins', 'ipp-audit'); ?>
                </button>
                <button type="button" class="button action-button" id="ipp-generate-report">
                    <span class="dashicons dashicons-analytics"></span>
                    <?php esc_html_e('Generate Report', 'ipp-audit'); ?>
                </button>
            </div>
            <div class="last-audit-info">
                <p>
                    <?php 
                    if (!empty($summary_data['last_audit'])) {
                        printf(
                            esc_html__('Last audit: %s', 'ipp-audit'),
                            human_time_diff(strtotime($summary_data['last_audit']), current_time('timestamp')) . ' ' . __('ago', 'ipp-audit')
                        );
                    } else {
                        esc_html_e('No audit run yet', 'ipp-audit');
                    }
                    ?>
                </p>
            </div>
        </div>
    </div>
    
    <!-- Recommendations Widget -->
    <div class="summary-widget widget-recommendations">
        <div class="widget-header">
            <h4><?php esc_html_e('Recommendations', 'ipp-audit'); ?></h4>
            <span class="widget-icon dashicons dashicons-lightbulb"></span>
        </div>
        <div class="widget-body">
            <?php if (!empty($summary_data['recommendations'])): ?>
                <ul class="recommendations-list">
                    <?php foreach (array_slice($summary_data['recommendations'], 0, 4) as $rec): ?>
                        <li class="recommendation-item priority-<?php echo esc_attr($rec['priority']); ?>">
                            <span class="rec-icon dashicons dashicons-<?php echo esc_attr($rec['icon']); ?>"></span>
                            <div class="rec-content">
                                <strong><?php echo esc_html($rec['title']); ?></strong>
                                <p><?php echo esc_html($rec['description']); ?></p>
                                <?php if (!empty($rec['impact'])): ?>
                                    <span class="rec-impact">
                                        <?php printf(esc_html__('Potential improvement: %s', 'ipp-audit'), $rec['impact']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="no-recommendations">
                    <?php esc_html_e('Run a full audit to receive personalized recommendations.', 'ipp-audit'); ?>
                </p>
            <?php endif; ?>
            <div class="widget-footer">
                <a href="<?php echo admin_url('admin.php?page=ipp-audit-reports#recommendations'); ?>" class="action-link">
                    <?php esc_html_e('View All Recommendations', 'ipp-audit'); ?>
                </a>
            </div>
        </div>
    </div>
</div>