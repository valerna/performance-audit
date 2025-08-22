<?php
/**
 * File: /modules/reporting/class-trend-analyzer.php
 * Historical Trend Analysis
 */

namespace IPPAudit\Modules\Reporting;

class Trend_Analyzer {
    
    private $timeframes = [
        'hourly' => [
            'interval' => HOUR_IN_SECONDS,
            'format' => 'Y-m-d H:00',
            'group_by' => 'HOUR(created_at)',
        ],
        'daily' => [
            'interval' => DAY_IN_SECONDS,
            'format' => 'Y-m-d',
            'group_by' => 'DATE(created_at)',
        ],
        'weekly' => [
            'interval' => WEEK_IN_SECONDS,
            'format' => 'Y-W',
            'group_by' => 'YEARWEEK(created_at)',
        ],
        'monthly' => [
            'interval' => MONTH_IN_SECONDS,
            'format' => 'Y-m',
            'group_by' => 'DATE_FORMAT(created_at, "%Y-%m")',
        ],
    ];
    
    public function analyze_performance_trends($metric_type, $timeframe = 'daily', $days = 30) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        $interval = $this->timeframes[$timeframe]['group_by'];
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                {$interval} as period,
                AVG(value) as avg_value,
                MAX(value) as max_value,
                MIN(value) as min_value,
                COUNT(*) as data_points,
                STDDEV(value) as std_deviation
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL %d DAY)
             GROUP BY period
             ORDER BY period ASC",
            $metric_type,
            $days
        ));
        
        return $this->process_trend_data($results, $timeframe);
    }
    
    public function analyze_plugin_trends($days = 30) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_plugin_metrics';
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                plugin_name,
                DATE(created_at) as date,
                AVG(load_time) as avg_load_time,
                MAX(load_time) as max_load_time,
                AVG(memory_usage) as avg_memory,
                COUNT(*) as executions
             FROM {$table}
             WHERE created_at > DATE_SUB(NOW(), INTERVAL %d DAY)
             GROUP BY plugin_name, date
             ORDER BY plugin_name, date",
            $days
        ));
        
        return $this->group_plugin_trends($results);
    }
    
    public function detect_anomalies($metric_type, $threshold_multiplier = 2) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Calculate baseline statistics
        $baseline = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(value) as mean,
                STDDEV(value) as std_dev
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $metric_type
        ));
        
        if (!$baseline || !$baseline->std_dev) {
            return [];
        }
        
        $upper_bound = $baseline->mean + ($threshold_multiplier * $baseline->std_dev);
        $lower_bound = $baseline->mean - ($threshold_multiplier * $baseline->std_dev);
        
        // Find anomalies
        $anomalies = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                *,
                ABS(value - %f) / %f as z_score
             FROM {$table}
             WHERE metric_type = %s
               AND (value > %f OR value < %f)
               AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             ORDER BY created_at DESC",
            $baseline->mean,
            $baseline->std_dev,
            $metric_type,
            $upper_bound,
            $lower_bound
        ));
        
        return [
            'baseline' => $baseline,
            'bounds' => [
                'upper' => $upper_bound,
                'lower' => $lower_bound,
            ],
            'anomalies' => $anomalies,
        ];
    }
    
    public function compare_periods($metric_type, $period1_start, $period1_end, $period2_start, $period2_end) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        $period1_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(value) as avg_value,
                MAX(value) as max_value,
                MIN(value) as min_value,
                COUNT(*) as sample_count,
                STDDEV(value) as std_dev
             FROM {$table}
             WHERE metric_type = %s
               AND created_at BETWEEN %s AND %s",
            $metric_type,
            $period1_start,
            $period1_end
        ));
        
        $period2_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(value) as avg_value,
                MAX(value) as max_value,
                MIN(value) as min_value,
                COUNT(*) as sample_count,
                STDDEV(value) as std_dev
             FROM {$table}
             WHERE metric_type = %s
               AND created_at BETWEEN %s AND %s",
            $metric_type,
            $period2_start,
            $period2_end
        ));
        
        if (!$period1_stats || !$period2_stats) {
            return null;
        }
        
        return [
            'period1' => $period1_stats,
            'period2' => $period2_stats,
            'change' => [
                'average' => $this->calculate_percentage_change($period1_stats->avg_value, $period2_stats->avg_value),
                'maximum' => $this->calculate_percentage_change($period1_stats->max_value, $period2_stats->max_value),
                'minimum' => $this->calculate_percentage_change($period1_stats->min_value, $period2_stats->min_value),
            ],
            'statistical_significance' => $this->calculate_significance($period1_stats, $period2_stats),
        ];
    }
    
    public function generate_forecast($metric_type, $forecast_days = 7) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Get historical data
        $historical = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(created_at) as date,
                AVG(value) as avg_value
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY date
             ORDER BY date",
            $metric_type
        ));
        
        if (count($historical) < 7) {
            return null; // Not enough data for forecasting
        }
        
        // Simple linear regression
        $regression = $this->calculate_linear_regression($historical);
        
        // Generate forecast
        $forecast = [];
        $last_date = end($historical)->date;
        
        for ($i = 1; $i <= $forecast_days; $i++) {
            $future_date = date('Y-m-d', strtotime($last_date . ' +' . $i . ' days'));
            $predicted_value = $regression['slope'] * (count($historical) + $i) + $regression['intercept'];
            
            $forecast[] = [
                'date' => $future_date,
                'predicted_value' => max(0, $predicted_value), // Ensure non-negative
                'confidence_interval' => [
                    'lower' => max(0, $predicted_value - $regression['std_error']),
                    'upper' => $predicted_value + $regression['std_error'],
                ],
            ];
        }
        
        return [
            'historical' => $historical,
            'forecast' => $forecast,
            'model' => $regression,
        ];
    }
    
    public function identify_patterns($metric_type) {
        global $wpdb;
        
        $patterns = [];
        
        // Peak usage times
        $patterns['peak_hours'] = $this->find_peak_usage_times($metric_type);
        
        // Day of week patterns
        $patterns['day_of_week'] = $this->analyze_day_of_week_patterns($metric_type);
        
        // Growth trend
        $patterns['growth_trend'] = $this->calculate_growth_trend($metric_type);
        
        // Seasonality
        $patterns['seasonality'] = $this->detect_seasonality($metric_type);
        
        // Correlation with other metrics
        $patterns['correlations'] = $this->find_metric_correlations($metric_type);
        
        return $patterns;
    }
    
    private function find_peak_usage_times($metric_type) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                HOUR(created_at) as hour,
                AVG(value) as avg_value,
                COUNT(*) as sample_count
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY hour
             ORDER BY avg_value DESC
             LIMIT 5",
            $metric_type
        ));
    }
    
    private function analyze_day_of_week_patterns($metric_type) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DAYNAME(created_at) as day_name,
                DAYOFWEEK(created_at) as day_number,
                AVG(value) as avg_value,
                MAX(value) as max_value,
                COUNT(*) as sample_count
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY day_number
             ORDER BY day_number",
            $metric_type
        ));
    }
    
    private function calculate_growth_trend($metric_type) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Compare this week to last week
        $this_week = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(value)
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $metric_type
        ));
        
        $last_week = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(value)
             FROM {$table}
             WHERE metric_type = %s
               AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) 
                                  AND DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $metric_type
        ));
        
        if (!$last_week || !$this_week) {
            return null;
        }
        
        return [
            'current_week_avg' => $this_week,
            'previous_week_avg' => $last_week,
            'growth_percentage' => $this->calculate_percentage_change($last_week, $this_week),
            'trend' => $this_week > $last_week ? 'increasing' : ($this_week < $last_week ? 'decreasing' : 'stable'),
        ];
    }
    
    private function detect_seasonality($metric_type) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Simple seasonality detection using autocorrelation
        $daily_averages = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(created_at) as date,
                AVG(value) as avg_value
             FROM {$table}
             WHERE metric_type = %s
               AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY date
             ORDER BY date",
            $metric_type
        ));
        
        if (count($daily_averages) < 14) {
            return null;
        }
        
        // Calculate autocorrelation for 7-day lag (weekly pattern)
        $values = array_column($daily_averages, 'avg_value');
        $autocorrelation = $this->calculate_autocorrelation($values, 7);
        
        return [
            'weekly_correlation' => $autocorrelation,
            'has_weekly_pattern' => abs($autocorrelation) > 0.5,
            'pattern_strength' => abs($autocorrelation),
        ];
    }
    
    private function find_metric_correlations($metric_type) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Find other metrics that correlate with this one
        $other_metrics = $wpdb->get_col(
            "SELECT DISTINCT metric_type 
             FROM {$table} 
             WHERE metric_type != '{$metric_type}'"
        );
        
        $correlations = [];
        
        foreach ($other_metrics as $other) {
            $correlation = $this->calculate_metric_correlation($metric_type, $other);
            if (abs($correlation) > 0.5) { // Only strong correlations
                $correlations[$other] = $correlation;
            }
        }
        
        arsort($correlations);
        
        return $correlations;
    }
    
    private function calculate_metric_correlation($metric1, $metric2) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_metrics';
        
        $data = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                m1.value as value1,
                m2.value as value2
             FROM {$table} m1
             INNER JOIN {$table} m2 
                ON DATE(m1.created_at) = DATE(m2.created_at)
             WHERE m1.metric_type = %s
               AND m2.metric_type = %s
               AND m1.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
             LIMIT 100",
            $metric1,
            $metric2
        ));
        
        if (count($data) < 10) {
            return 0;
        }
        
        $values1 = array_column($data, 'value1');
        $values2 = array_column($data, 'value2');
        
        return $this->calculate_correlation($values1, $values2);
    }
    
    private function calculate_linear_regression($data) {
        $n = count($data);
        $x = range(1, $n);
        $y = array_column($data, 'avg_value');
        
        $sum_x = array_sum($x);
        $sum_y = array_sum($y);
        $sum_xy = 0;
        $sum_x2 = 0;
        $sum_y2 = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $sum_xy += $x[$i] * $y[$i];
            $sum_x2 += $x[$i] * $x[$i];
            $sum_y2 += $y[$i] * $y[$i];
        }
        
        $slope = ($n * $sum_xy - $sum_x * $sum_y) / ($n * $sum_x2 - $sum_x * $sum_x);
        $intercept = ($sum_y - $slope * $sum_x) / $n;
        
        // Calculate standard error
        $residuals = [];
        for ($i = 0; $i < $n; $i++) {
            $predicted = $slope * $x[$i] + $intercept;
            $residuals[] = pow($y[$i] - $predicted, 2);
        }
        
        $std_error = sqrt(array_sum($residuals) / ($n - 2));
        
        return [
            'slope' => $slope,
            'intercept' => $intercept,
            'std_error' => $std_error,
            'r_squared' => $this->calculate_r_squared($x, $y, $slope, $intercept),
        ];
    }
    
    private function calculate_r_squared($x, $y, $slope, $intercept) {
        $n = count($x);
        $y_mean = array_sum($y) / $n;
        
        $ss_tot = 0;
        $ss_res = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $predicted = $slope * $x[$i] + $intercept;
            $ss_tot += pow($y[$i] - $y_mean, 2);
            $ss_res += pow($y[$i] - $predicted, 2);
        }
        
        return 1 - ($ss_res / $ss_tot);
    }
    
    private function calculate_correlation($x, $y) {
        $n = count($x);
        
        if ($n !== count($y) || $n < 2) {
            return 0;
        }
        
        $mean_x = array_sum($x) / $n;
        $mean_y = array_sum($y) / $n;
        
        $numerator = 0;
        $denominator_x = 0;
        $denominator_y = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $diff_x = $x[$i] - $mean_x;
            $diff_y = $y[$i] - $mean_y;
            
            $numerator += $diff_x * $diff_y;
            $denominator_x += pow($diff_x, 2);
            $denominator_y += pow($diff_y, 2);
        }
        
        $denominator = sqrt($denominator_x * $denominator_y);
        
        if ($denominator == 0) {
            return 0;
        }
        
        return $numerator / $denominator;
    }
    
    private function calculate_autocorrelation($values, $lag) {
        $n = count($values);
        
        if ($n <= $lag) {
            return 0;
        }
        
        $mean = array_sum($values) / $n;
        
        $numerator = 0;
        $denominator = 0;
        
        for ($i = 0; $i < $n - $lag; $i++) {
            $numerator += ($values[$i] - $mean) * ($values[$i + $lag] - $mean);
        }
        
        for ($i = 0; $i < $n; $i++) {
            $denominator += pow($values[$i] - $mean, 2);
        }
        
        if ($denominator == 0) {
            return 0;
        }
        
        return $numerator / $denominator;
    }
    
    private function calculate_percentage_change($old_value, $new_value) {
        if ($old_value == 0) {
            return $new_value > 0 ? 100 : 0;
        }
        
        return (($new_value - $old_value) / $old_value) * 100;
    }
    
    private function calculate_significance($stats1, $stats2) {
        // Simple t-test for significance
        if (!$stats1->std_dev || !$stats2->std_dev || 
            !$stats1->sample_count || !$stats2->sample_count) {
            return null;
        }
        
        $pooled_std = sqrt(
            (pow($stats1->std_dev, 2) / $stats1->sample_count) +
            (pow($stats2->std_dev, 2) / $stats2->sample_count)
        );
        
        if ($pooled_std == 0) {
            return null;
        }
        
        $t_statistic = ($stats2->avg_value - $stats1->avg_value) / $pooled_std;
        
        // Degrees of freedom (Welch's approximation)
        $df = $stats1->sample_count + $stats2->sample_count - 2;
        
        return [
            't_statistic' => $t_statistic,
            'degrees_of_freedom' => $df,
            'is_significant' => abs($t_statistic) > 1.96, // 95% confidence
        ];
    }
    
    private function process_trend_data($results, $timeframe) {
        if (empty($results)) {
            return [];
        }
        
        $processed = [];
        
        foreach ($results as $row) {
            $processed[] = [
                'period' => $row->period,
                'average' => round($row->avg_value, 4),
                'maximum' => round($row->max_value, 4),
                'minimum' => round($row->min_value, 4),
                'volatility' => round($row->std_deviation, 4),
                'samples' => $row->data_points,
            ];
        }
        
        return $processed;
    }
    
    private function group_plugin_trends($results) {
        $grouped = [];
        
        foreach ($results as $row) {
            if (!isset($grouped[$row->plugin_name])) {
                $grouped[$row->plugin_name] = [];
            }
            
            $grouped[$row->plugin_name][] = [
                'date' => $row->date,
                'avg_load_time' => round($row->avg_load_time, 4),
                'max_load_time' => round($row->max_load_time, 4),
                'avg_memory' => $row->avg_memory,
                'executions' => $row->executions,
            ];
        }
        
        return $grouped;
    }
}