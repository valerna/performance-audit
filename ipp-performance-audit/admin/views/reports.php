<?php

/**
 * Report Generation View
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Get report generator instance
$report_generator = new IPP_Report_Generator();
$saved_reports = $report_generator->get_saved_reports();
$report_templates = $report_generator->get_report_templates();

// Handle report generation
$generating = false;
$report_id = null;
if (isset($_POST['generate_report']) && wp_verify_nonce($_POST['ipp_report_nonce'], 'generate_report')) {
    $report_type = sanitize_text_field($_POST['report_type']);
    $report_period = sanitize_text_field($_POST['report_period']);
    $include_sections = array_map('sanitize_text_field', $_POST['include_sections'] ?? []);
    
    $report_id = $report_generator->generate_report([
        'type' => $report_type,
        'period' => $report_period,
        'sections' => $include_sections
    ]);
    
    $generating = true;
}

// Handle report download
if (isset($_GET['download']) && isset($_GET['report_id'])) {
    $download_id = sanitize_text_field($_GET['report_id']);
    if (wp_verify_nonce($_GET['_wpnonce'], 'download_report_' . $download_id)) {
        $report_generator->download_report($download_id, $_GET['format'] ?? 'pdf');
        exit;
    }
}
?>

<div class="wrap ipp-audit-reports">
    <h1>
        <?php _e('Performance Reports', 'ipp-performance-audit'); ?>
        <button class="page-title-action" id="generate-new-report">
            <?php _e('Generate New Report', 'ipp-performance-audit'); ?>
        </button>
    </h1>

    <?php if ($generating && $report_id): ?>
    <div class="notice notice-success is-dismissible">
        <p><?php _e('Report generated successfully!', 'ipp-performance-audit'); ?> 
           <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ipp-reports&download=1&report_id=' . $report_id . '&format=pdf'), 'download_report_' . $report_id)); ?>">
               <?php _e('Download PDF', 'ipp-performance-audit'); ?>
           </a>
        </p>
    </div>
    <?php endif; ?>

    <!-- Report Generation Form -->
    <div id="report-generator-modal" class="ipp-modal" style="display: none;">
        <div class="ipp-modal-content">
            <span class="ipp-modal-close">&times;</span>
            <h2><?php _e('Generate Performance Report', 'ipp-performance-audit'); ?></h2>
            
            <form method="post" action="" id="report-generation-form">
                <?php wp_nonce_field('generate_report', 'ipp_report_nonce'); ?>
                
                <div class="form-section">
                    <label for="report_type"><?php _e('Report Type', 'ipp-performance-audit'); ?></label>
                    <select name="report_type" id="report_type" required>
                        <option value="comprehensive"><?php _e('Comprehensive Audit', 'ipp-performance-audit'); ?></option>
                        <option value="executive"><?php _e('Executive Summary', 'ipp-performance-audit'); ?></option>
                        <option value="plugins"><?php _e('Plugin Performance', 'ipp-performance-audit'); ?></option>
                        <option value="database"><?php _e('Database Analysis', 'ipp-performance-audit'); ?></option>
                        <option value="assets"><?php _e('Asset Optimization', 'ipp-performance-audit'); ?></option>
                        <option value="custom"><?php _e('Custom Report', 'ipp-performance-audit'); ?></option>
                    </select>
                </div>

                <div class="form-section">
                    <label for="report_period"><?php _e('Time Period', 'ipp-performance-audit'); ?></label>
                    <select name="report_period" id="report_period" required>
                        <option value="24h"><?php _e('Last 24 Hours', 'ipp-performance-audit'); ?></option>
                        <option value="7d" selected><?php _e('Last 7 Days', 'ipp-performance-audit'); ?></option>
                        <option value="30d"><?php _e('Last 30 Days', 'ipp-performance-audit'); ?></option>
                        <option value="90d"><?php _e('Last 90 Days', 'ipp-performance-audit'); ?></option>
                        <option value="custom"><?php _e('Custom Range', 'ipp-performance-audit'); ?></option>
                    </select>
                </div>

                <div class="form-section date-range-section" style="display: none;">
                    <label><?php _e('Custom Date Range', 'ipp-performance-audit'); ?></label>
                    <div class="date-inputs">
                        <input type="date" name="start_date" id="start_date" />
                        <span>to</span>
                        <input type="date" name="end_date" id="end_date" />
                    </div>
                </div>

                <div class="form-section" id="custom-sections" style="display: none;">
                    <label><?php _e('Include Sections', 'ipp-performance-audit'); ?></label>
                    <div class="checkbox-group">
                        <label><input type="checkbox" name="include_sections[]" value="overview" checked> <?php _e('Performance Overview', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="plugins" checked> <?php _e('Plugin Analysis', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="database" checked> <?php _e('Database Performance', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="assets" checked> <?php _e('Asset Loading', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="ajax" checked> <?php _e('AJAX & REST API', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="cache"> <?php _e('Cache Analysis', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="recommendations" checked> <?php _e('Recommendations', 'ipp-performance-audit'); ?></label>
                        <label><input type="checkbox" name="include_sections[]" value="trends"> <?php _e('Historical Trends', 'ipp-performance-audit'); ?></label>
                    </div>
                </div>

                <div class="form-section">
                    <label for="report_format"><?php _e('Output Format', 'ipp-performance-audit'); ?></label>
                    <select name="report_format" id="report_format">
                        <option value="pdf"><?php _e('PDF Document', 'ipp-performance-audit'); ?></option>
                        <option value="html"><?php _e('HTML Report', 'ipp-performance-audit'); ?></option>
                        <option value="csv"><?php _e('CSV Data Export', 'ipp-performance-audit'); ?></option>
                        <option value="json"><?php _e('JSON Export', 'ipp-performance-audit'); ?></option>
                    </select>
                </div>

                <div class="form-section">
                    <label for="email_report">
                        <input type="checkbox" name="email_report" id="email_report">
                        <?php _e('Email report when ready', 'ipp-performance-audit'); ?>
                    </label>
                    <input type="email" name="report_email" id="report_email" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" style="display: none;">
                </div>

                <div class="form-actions">
                    <button type="submit" name="generate_report" class="button button-primary">
                        <?php _e('Generate Report', 'ipp-performance-audit'); ?>
                    </button>
                    <button type="button" class="button cancel-modal">
                        <?php _e('Cancel', 'ipp-performance-audit'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="ipp-report-stats">
        <div class="stat-card">
            <span class="stat-number"><?php echo count($saved_reports); ?></span>
            <span class="stat-label"><?php _e('Total Reports', 'ipp-performance-audit'); ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $report_generator->get_scheduled_count(); ?></span>
            <span class="stat-label"><?php _e('Scheduled Reports', 'ipp-performance-audit'); ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo size_format($report_generator->get_total_storage_used()); ?></span>
            <span class="stat-label"><?php _e('Storage Used', 'ipp-performance-audit'); ?></span>
        </div>
    </div>

    <!-- Report Templates -->
    <div class="ipp-card">
        <h2><?php _e('Report Templates', 'ipp-performance-audit'); ?></h2>
        <p><?php _e('Quick-start your analysis with pre-configured report templates', 'ipp-performance-audit'); ?></p>
        
        <div class="template-grid">
            <?php foreach ($report_templates as $template): ?>
            <div class="template-card">
                <div class="template-icon">
                    <span class="dashicons dashicons-<?php echo esc_attr($template['icon']); ?>"></span>
                </div>
                <h3><?php echo esc_html($template['name']); ?></h3>
                <p><?php echo esc_html($template['description']); ?></p>
                <button class="button use-template" data-template="<?php echo esc_attr($template['id']); ?>">
                    <?php _e('Use Template', 'ipp-performance-audit'); ?>
                </button>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Saved Reports -->
    <div class="ipp-card">
        <h2><?php _e('Recent Reports', 'ipp-performance-audit'); ?></h2>
        
        <?php if (empty($saved_reports)): ?>
            <p><?php _e('No reports generated yet. Click "Generate New Report" to create your first performance report.', 'ipp-performance-audit'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Report Name', 'ipp-performance-audit'); ?></th>
                        <th><?php _e('Type', 'ipp-performance-audit'); ?></th>
                        <th><?php _e('Period', 'ipp-performance-audit'); ?></th>
                        <th><?php _e('Generated', 'ipp-performance-audit'); ?></th>
                        <th><?php _e('Size', 'ipp-performance-audit'); ?></th>
                        <th><?php _e('Actions', 'ipp-performance-audit'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($saved_reports as $report): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($report['name']); ?></strong>
                            <?php if ($report['status'] === 'processing'): ?>
                                <span class="report-status processing"><?php _e('Processing...', 'ipp-performance-audit'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($report['type_label']); ?></td>
                        <td><?php echo esc_html($report['period_label']); ?></td>
                        <td><?php echo esc_html(human_time_diff(strtotime($report['created']), current_time('timestamp')) . ' ago'); ?></td>
                        <td><?php echo size_format($report['size']); ?></td>
                        <td>
                            <div class="row-actions">
                                <span class="view">
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=ipp-reports&view=' . $report['id'])); ?>">
                                        <?php _e('View', 'ipp-performance-audit'); ?>
                                    </a> |
                                </span>
                                <span class="download">
                                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ipp-reports&download=1&report_id=' . $report['id'] . '&format=pdf'), 'download_report_' . $report['id'])); ?>">
                                        <?php _e('Download', 'ipp-performance-audit'); ?>
                                    </a> |
                                </span>
                                <span class="share">
                                    <a href="#" class="share-report" data-report-id="<?php echo esc_attr($report['id']); ?>">
                                        <?php _e('Share', 'ipp-performance-audit'); ?>
                                    </a> |
                                </span>
                                <span class="delete">
                                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ipp-reports&delete=' . $report['id']), 'delete_report_' . $report['id'])); ?>" 
                                       onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this report?', 'ipp-performance-audit'); ?>');" class="delete-link">
                                        <?php _e('Delete', 'ipp-performance-audit'); ?>
                                    </a>
                                </span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Scheduled Reports -->
    <div class="ipp-card">
        <h2><?php _e('Scheduled Reports', 'ipp-performance-audit'); ?></h2>
        <p><?php _e('Set up automated reports to track performance over time', 'ipp-performance-audit'); ?></p>
        
        <button class="button" id="add-scheduled-report">
            <?php _e('Add Scheduled Report', 'ipp-performance-audit'); ?>
        </button>
        
        <?php 
        $scheduled_reports = $report_generator->get_scheduled_reports();
        if (!empty($scheduled_reports)): 
        ?>
        <table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
            <thead>
                <tr>
                    <th><?php _e('Report', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Schedule', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Recipients', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Next Run', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Status', 'ipp-performance-audit'); ?></th>
                    <th><?php _e('Actions', 'ipp-performance-audit'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($scheduled_reports as $scheduled): ?>
                <tr>
                    <td><?php echo esc_html($scheduled['name']); ?></td>
                    <td><?php echo esc_html($scheduled['schedule_label']); ?></td>
                    <td><?php echo esc_html(implode(', ', $scheduled['recipients'])); ?></td>
                    <td><?php echo esc_html($scheduled['next_run']); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo esc_attr($scheduled['status']); ?>">
                            <?php echo esc_html($scheduled['status']); ?>
                        </span>
                    </td>
                    <td>
                        <a href="#" class="edit-schedule" data-id="<?php echo esc_attr($scheduled['id']); ?>"><?php _e('Edit', 'ipp-performance-audit'); ?></a> |
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ipp-reports&delete-schedule=' . $scheduled['id']), 'delete_schedule_' . $scheduled['id'])); ?>" class="delete-link"><?php _e('Delete', 'ipp-performance-audit'); ?></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>