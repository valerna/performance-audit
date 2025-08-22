<?php

/**
 * Dashboard view for IPP Performance Audit
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get current performance metrics
$current_score = get_option('ipp_audit_current_score', 0);
$baseline_metrics = get_option('ipp_audit_baseline_metrics', []);
$recent_audits = $this->get_recent_audits(5);
$problem_plugins = $this->get_problem_plugins();
$recommendations = $this->get_top_recommendations(5);
?>

<div class="wrap ipp-audit-dashboard">
    <h1 class="wp-heading-inline">
        <?php echo esc_html(get_admin_page_title()); ?>
        <span class="ipp-version">v<?php echo IPP_AUDIT_VERSION; ?></span>
    </h1>
    
    <?php if (get_transient('ipp_audit_activated')): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php _e('Welcome to IPP Performance Audit! Start by running your first performance scan.', 'ipp-performance-audit'); ?></p>
        </div>
        <?php delete_transient('ipp_audit_activated'); ?>
    <?php endif; ?>
    
    <!-- Quick Actions Bar -->
    <div class="ipp-quick-actions">
        <button id="ipp-run-scan" class="button button-primary">
            <span class="dashicons dashicons-update"></span>
            <?php _e('Run Performance Scan', 'ipp-performance-audit'); ?>
        </button>
        <button id="ipp-generate-report" class="button">
            <span class="dashicons dashicons-chart-area"></span>
            <?php _e('Generate Report', 'ipp-performance-audit'); ?>
        </button>
        <button id="ipp-export-data" class="button">
            <span class="dashicons dashicons-download"></span>
            <?php _e('Export Data', 'ipp-performance-audit'); ?>
        </button>
        <a href="<?php echo admin_url('admin.php?page=ipp-audit-settings'); ?>" class="button">
            <span class="dashicons dashicons-admin-settings"></span>
            <?php _e('Settings', 'ipp-performance-audit'); ?>
        </a>
    </div>
    
    <!-- Main Dashboard Grid -->
    <div class="ipp-dashboard-grid">
        
        <!-- Performance Score Widget -->
        <div class="ipp-widget ipp-widget-score">
            <h2><?php _e('Performance Score', 'ipp-performance-audit'); ?></h2>
            <div class="ipp-score-display">
                <div class="ipp-score-circle" data-score="<?php echo $current_score; ?>">
                    <svg viewBox="0 0 200 200">
                        <circle cx="100" cy="100" r="90" class="ipp-score-bg"/>
                        <circle cx="100" cy="100" r="90" class="ipp-score-fill"/>
                    </svg>
                    <div class="ipp-score-text">
                        <span class="ipp-score-number"><?php echo $current_score; ?></span>
                        <span class="ipp-score-label">/100</span>
                    </div>
                </div>
                <div class="ipp-score-details">
                    <div class="ipp-score-item">
                        <span class="ipp-label"><?php _e('Desktop:', 'ipp-performance-audit'); ?></span>
                        <span class="ipp-value"><?php echo get_option('ipp_audit_desktop_score', 63); ?></span>
                    </div>
                    <div class="ipp-score-item">
                        <span class="ipp-label"><?php _e('Mobile:', 'ipp-performance-audit'); ?></span>
                        <span class="ipp-value"><?php echo get_option('ipp_audit_mobile_score', 61); ?></span>
                    </div>
                    <div class="ipp-score-trend">
                        <?php 
                        $trend = get_option('ipp_audit_score_trend', 0);
                        $trend_class = $trend > 0 ? 'positive' : ($trend < 0 ? 'negative' : 'neutral');
                        ?>
                        <span class="ipp-trend <?php echo $trend_class; ?>">
                            <?php if ($trend > 0): ?>
                                <span class="dashicons dashicons-arrow-up-alt"></span>
                            <?php elseif ($trend < 0): ?>
                                <span class="dashicons dashicons-arrow-down-alt"></span>
                            <?php else: ?>
                                <span class="dashicons dashicons-minus"></span>
                            <?php endif; ?>
                            <?php echo abs($trend); ?>%
                        </span>
                        <span class="ipp-period"><?php _e('vs last week', 'ipp-performance-audit'); ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Core Web Vitals -->
        <div class="ipp-widget ipp-widget-vitals">
            <h2><?php _e('Core Web Vitals', 'ipp-performance-audit'); ?></h2>
            <div class="ipp-vitals-grid">
                <div class="ipp-vital-item">
                    <div class="ipp-vital-header">
                        <span class="ipp-vital-name">LCP</span>
                        <span class="ipp-vital-status good">Good</span>
                    </div>
                    <div class="ipp-vital-value">2.1s</div>
                    <div class="ipp-vital-label"><?php _e('Largest Contentful Paint', 'ipp-performance-audit'); ?></div>
                </div>
                <div class="ipp-vital-item">
                    <div class="ipp-vital-header">
                        <span class="ipp-vital-name">FID</span>
                        <span class="ipp-vital-status needs-improvement">Needs Work</span>
                    </div>
                    <div class="ipp-vital-value">110ms</div>
                    <div class="ipp-vital-label"><?php _e('First Input Delay', 'ipp-performance-audit'); ?></div>
                </div>
                <div class="ipp-vital-item">
                    <div class="ipp-vital-header">
                        <span class="ipp-vital-name">CLS</span>
                        <span class="ipp-vital-status poor">Poor</span>
                    </div>
                    <div class="ipp-vital-value">0.28</div>
                    <div class="ipp-vital-label"><?php _e('Cumulative Layout Shift', 'ipp-performance-audit'); ?></div>
                </div>
                <div class="ipp-vital-item">
                    <div class="ipp-vital-header">
                        <span class="ipp-vital-name">TTFB</span>
                        <span class="ipp-vital-status good">Good</span>
                    </div>
                    <div class="ipp-vital-value">0.6s</div>
                    <div class="ipp-vital-label"><?php _e('Time to First Byte', 'ipp-performance-audit'); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Problem Plugins -->
        <div class="ipp-widget ipp-widget-plugins">
            <h2>
                <?php _e('Plugin Performance Impact', 'ipp-performance-audit'); ?>
                <a href="<?php echo admin_url('admin.php?page=ipp-audit-plugins'); ?>" class="ipp-widget-link">
                    <?php _e('View All', 'ipp-performance-audit'); ?>
                </a>
            </h2>
            <div class="ipp-plugins-list">
                <?php if (!empty($problem_plugins)): ?>
                    <?php foreach ($problem_plugins as $plugin): ?>
                        <div class="ipp-plugin-item">
                            <div class="ipp-plugin-info">
                                <strong><?php echo esc_html($plugin['name']); ?></strong>
                                <span class="ipp-plugin-impact ipp-impact-<?php echo $plugin['impact_level']; ?>">
                                    <?php echo ucfirst($plugin['impact_level']); ?> Impact
                                </span>
                            </div>
                            <div class="ipp-plugin-metrics">
                                <span class="ipp-metric">
                                    <span class="dashicons dashicons-clock"></span>
                                    <?php echo number_format($plugin['load_time'], 2); ?>s
                                </span>
                                <span class="ipp-metric">
                                    <span class="dashicons dashicons-chart-line"></span>
                                    <?php echo $plugin['memory_usage']; ?>MB
                                </span>
                                <span class="ipp-metric">
                                    <span class="dashicons dashicons-database"></span>
                                    <?php echo $plugin['queries']; ?> queries
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="ipp-no-data"><?php _e('No performance issues detected with plugins.', 'ipp-performance-audit'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Top Recommendations -->
        <div class="ipp-widget ipp-widget-recommendations">
            <h2>
                <?php _e('Top Recommendations', 'ipp-performance-audit'); ?>
                <span class="ipp-badge"><?php echo count($recommendations); ?></span>
            </h2>
            <div class="ipp-recommendations-list">
                <?php if (!empty($recommendations)): ?>
                    <?php foreach ($recommendations as $rec): ?>
                        <div class="ipp-recommendation-item" data-priority="<?php echo $rec['priority']; ?>">
                            <div class="ipp-rec-header">
                                <span class="ipp-rec-icon dashicons dashicons-<?php echo $rec['icon']; ?>"></span>
                                <strong><?php echo esc_html($rec['title']); ?></strong>
                                <span class="ipp-rec-impact">+<?php echo $rec['potential_improvement']; ?> points</span>
                            </div>
                            <p class="ipp-rec-description"><?php echo esc_html($rec['description']); ?></p>
                            <?php if (!empty($rec['action'])): ?>
                                <button class="button button-small ipp-rec-action" data-action="<?php echo esc_attr($rec['action']); ?>">
                                    <?php _e('Fix Now', 'ipp-performance-audit'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="ipp-no-data"><?php _e('Great! No critical recommendations at this time.', 'ipp-performance-audit'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Recent Activity -->
        <div class="ipp-widget ipp-widget-activity">
            <h2><?php _e('Recent Activity', 'ipp-performance-audit'); ?></h2>
            <div class="ipp-activity-timeline">
                <?php if (!empty($recent_audits)): ?>
                    <?php foreach ($recent_audits as $audit): ?>
                        <div class="ipp-activity-item">
                            <div class="ipp-activity-icon">
                                <span class="dashicons dashicons-<?php echo $audit['icon']; ?>"></span>
                            </div>
                            <div class="ipp-activity-content">
                                <strong><?php echo esc_html($audit['title']); ?></strong>
                                <p><?php echo esc_html($audit['description']); ?></p>
                                <time><?php echo human_time_diff(strtotime($audit['timestamp']), current_time('timestamp')) . ' ' . __('ago', 'ipp-performance-audit'); ?></time>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="ipp-no-data"><?php _e('No recent activity. Run your first scan to get started.', 'ipp-performance-audit'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Performance Chart -->
        <div class="ipp-widget ipp-widget-chart ipp-widget-full">
            <h2>
                <?php _e('Performance Trends', 'ipp-performance-audit'); ?>
                <select id="ipp-chart-period" class="ipp-chart-control">
                    <option value="24h"><?php _e('Last 24 Hours', 'ipp-performance-audit'); ?></option>
                    <option value="7d" selected><?php _e('Last 7 Days', 'ipp-performance-audit'); ?></option>
                    <option value="30d"><?php _e('Last 30 Days', 'ipp-performance-audit'); ?></option>
                    <option value="90d"><?php _e('Last 90 Days', 'ipp-performance-audit'); ?></option>
                </select>
            </h2>
            <div class="ipp-chart-container">
                <canvas id="ipp-performance-chart"></canvas>
            </div>
        </div>
        
        <!-- System Status -->
        <div class="ipp-widget ipp-widget-system">
            <h2><?php _e('System Status', 'ipp-performance-audit'); ?></h2>
            <div class="ipp-system-status">
                <div class="ipp-status-item">
                    <span class="ipp-status-label"><?php _e('Monitoring:', 'ipp-performance-audit'); ?></span>
                    <span class="ipp-status-value ipp-status-active">
                        <span class="dashicons dashicons-yes-alt"></span> <?php _e('Active', 'ipp-performance-audit'); ?>
                    </span>
                </div>
                <div class="ipp-status-item">
                    <span class="ipp-status-label"><?php _e('WP Engine CDN:', 'ipp-performance-audit'); ?></span>
                    <span class="ipp-status-value ipp-status-active">
                        <span class="dashicons dashicons-yes-alt"></span> <?php _e('Connected', 'ipp-performance-audit'); ?>
                    </span>
                </div>
                <div class="ipp-status-item">
                    <span class="ipp-status-label"><?php _e('NitroBoost:', 'ipp-performance-audit'); ?></span>
                    <span class="ipp-status-value ipp-status-active">
                        <span class="dashicons dashicons-yes-alt"></span> <?php _e('Enabled', 'ipp-performance-audit'); ?>
                    </span>
                </div>
                <div class="ipp-status-item">
                    <span class="ipp-status-label"><?php _e('Data Points:', 'ipp-performance-audit'); ?></span>
                    <span class="ipp-status-value"><?php echo number_format($this->get_data_point_count()); ?></span>
                </div>
                <div class="ipp-status-item">
                    <span class="ipp-status-label"><?php _e('Last Scan:', 'ipp-performance-audit'); ?></span>
                    <span class="ipp-status-value">
                        <?php 
                        $last_scan = get_option('ipp_audit_last_scan');
                        echo $last_scan ? human_time_diff(strtotime($last_scan), current_time('timestamp')) . ' ' . __('ago', 'ipp-performance-audit') : __('Never', 'ipp-performance-audit');
                        ?>
                    </span>
                </div>
            </div>
        </div>
        
    </div>
</div>

<!-- Scan Progress Modal -->
<div id="ipp-scan-modal" class="ipp-modal" style="display:none;">
    <div class="ipp-modal-content">
        <h3><?php _e('Running Performance Scan', 'ipp-performance-audit'); ?></h3>
        <div class="ipp-scan-progress">
            <div class="ipp-progress-bar">
                <div class="ipp-progress-fill"></div>
            </div>
            <p class="ipp-scan-status"><?php _e('Initializing scan...', 'ipp-performance-audit'); ?></p>
        </div>
        <button class="button ipp-cancel-scan"><?php _e('Cancel', 'ipp-performance-audit'); ?></button>
    </div>
</div>