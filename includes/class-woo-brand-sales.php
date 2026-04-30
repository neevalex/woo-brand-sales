<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Brand_Sales_Analytics
{
    private static $instance = null;
    private $required_capability = 'manage_options';

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'register_admin_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_bsa_get_brand_sales_data', [$this, 'ajax_get_brand_sales_data']);
        add_action('wp_ajax_bsa_export_brand_sales_csv', [$this, 'ajax_export_brand_sales_csv']);
    }

    public function register_admin_page()
    {
        add_submenu_page(
            'woocommerce',
            __('Brand Sales', 'woo-brand-sales'),
            __('Brand Sales', 'woo-brand-sales'),
            $this->required_capability,
            'woo-brand-sales',
            [$this, 'render_admin_page']
        );
    }

    public function enqueue_assets($hook)
    {
        if ('woocommerce_page_woo-brand-sales' !== $hook) {
            return;
        }

        if (!current_user_can($this->required_capability)) {
            return;
        }

        wp_enqueue_style(
            'bsa-admin-style',
            BSA_PLUGIN_URL . 'assets/css/admin.css',
            [],
            '1.0.1'
        );

        wp_enqueue_script(
            'chart-js',
            'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js',
            [],
            '4.4.3',
            true
        );

        wp_enqueue_script(
            'bsa-admin-script',
            BSA_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery', 'chart-js'],
            '1.0.0',
            true
        );

        wp_localize_script('bsa-admin-script', 'bsaData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('bsa_nonce'),
            'currencySymbol' => get_woocommerce_currency_symbol(),
            'defaultStatuses' => ['processing', 'completed'],
            'messages' => [
                'loading' => __('Loading sales data...', 'woo-brand-sales'),
                'error' => __('Could not load sales data.', 'woo-brand-sales'),
                'noData' => __('No sales found for the selected period.', 'woo-brand-sales'),
                'exporting' => __('Preparing CSV export...', 'woo-brand-sales'),
                'exportError' => __('Could not export CSV.', 'woo-brand-sales'),
            ],
        ]);
    }

    private function get_available_order_statuses()
    {
        $status_options = [];
        foreach (wc_get_order_statuses() as $status_key => $status_label) {
            $slug = str_replace('wc-', '', (string) $status_key);
            $status_options[$slug] = $status_label;
        }

        return $status_options;
    }

    public function render_admin_page()
    {
        if (!current_user_can($this->required_capability)) {
            wp_die(esc_html__('You do not have permission to access this page.', 'woo-brand-sales'));
        }
        ?>
        <div class="wrap bsa-wrap">
            <h1><?php echo esc_html__('Brand Sales Analytics', 'woo-brand-sales'); ?></h1>

            <form id="bsa-filter-form" class="bsa-filter-form">
                <div class="bsa-filter-row">
                    <label for="bsa-filter-type"><?php echo esc_html__('Filter Type', 'woo-brand-sales'); ?></label>
                    <select id="bsa-filter-type" name="filter_type">
                        <option value="range"><?php echo esc_html__('Date Range', 'woo-brand-sales'); ?></option>
                        <option value="day"><?php echo esc_html__('Specific Date', 'woo-brand-sales'); ?></option>
                        <option value="month"><?php echo esc_html__('Month', 'woo-brand-sales'); ?></option>
                        <option value="year"><?php echo esc_html__('Year', 'woo-brand-sales'); ?></option>
                    </select>
                </div>

                <div class="bsa-filter-row bsa-filter-inputs" data-type="range">
                    <label for="bsa-start-date"><?php echo esc_html__('Start Date', 'woo-brand-sales'); ?></label>
                    <input type="date" id="bsa-start-date" name="start_date" />

                    <label for="bsa-end-date"><?php echo esc_html__('End Date', 'woo-brand-sales'); ?></label>
                    <input type="date" id="bsa-end-date" name="end_date" />
                </div>

                <div class="bsa-filter-row bsa-filter-inputs" data-type="day" style="display:none;">
                    <label for="bsa-specific-date"><?php echo esc_html__('Date', 'woo-brand-sales'); ?></label>
                    <input type="date" id="bsa-specific-date" name="specific_date" />
                </div>

                <div class="bsa-filter-row bsa-filter-inputs" data-type="month" style="display:none;">
                    <label for="bsa-month"><?php echo esc_html__('Month', 'woo-brand-sales'); ?></label>
                    <input type="month" id="bsa-month" name="month" />
                </div>

                <div class="bsa-filter-row bsa-filter-inputs" data-type="year" style="display:none;">
                    <label for="bsa-year"><?php echo esc_html__('Year', 'woo-brand-sales'); ?></label>
                    <input type="number" id="bsa-year" name="year" min="2000" max="2100" step="1" />
                </div>

                <div class="bsa-filter-row">
                    <label for="bsa-statuses"><?php echo esc_html__('Order Statuses', 'woo-brand-sales'); ?></label>
                    <select id="bsa-statuses" name="statuses[]" multiple size="5">
                        <?php foreach ($this->get_available_order_statuses() as $status_slug => $status_label) : ?>
                            <?php $is_default = in_array($status_slug, ['processing', 'completed'], true); ?>
                            <option value="<?php echo esc_attr($status_slug); ?>" <?php selected($is_default, true); ?>>
                                <?php echo esc_html($status_label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="bsa-filter-row">
                    <label for="bsa-compare-previous"><?php echo esc_html__('Compare With Previous Period', 'woo-brand-sales'); ?></label>
                    <input type="checkbox" id="bsa-compare-previous" name="compare_previous" value="1" />
                </div>

                <div class="bsa-filter-row">
                    <button type="submit" class="button button-primary"><?php echo esc_html__('Apply Filter', 'woo-brand-sales'); ?></button>
                    <button type="button" class="button" id="bsa-export-csv"><?php echo esc_html__('Export CSV', 'woo-brand-sales'); ?></button>
                </div>
            </form>

            <p id="bsa-status" class="bsa-status"></p>

            <div class="bsa-charts-grid">
                <div class="bsa-card">
                    <h2><?php echo esc_html__('Revenue by Brand', 'woo-brand-sales'); ?></h2>
                    <canvas id="bsa-revenue-chart" height="130"></canvas>
                </div>

                <div class="bsa-card">
                    <h2><?php echo esc_html__('Units Sold by Brand', 'woo-brand-sales'); ?></h2>
                    <canvas id="bsa-quantity-chart" height="130"></canvas>
                </div>
            </div>

            <div class="bsa-card">
                <h2><?php echo esc_html__('Best-Selling Product by Brand', 'woo-brand-sales'); ?></h2>
                <table class="widefat fixed striped" id="bsa-best-sellers-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Brand', 'woo-brand-sales'); ?></th>
                            <th><?php echo esc_html__('Best-Selling Product', 'woo-brand-sales'); ?></th>
                            <th><?php echo esc_html__('Units Sold', 'woo-brand-sales'); ?></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function ajax_get_brand_sales_data()
    {
        $this->assert_ajax_request_preconditions();

        $taxonomy = 'product_brand';
        $statuses = $this->normalize_statuses(isset($_POST['statuses']) ? wp_unslash($_POST['statuses']) : []);
        $filter_type = isset($_POST['filter_type']) ? sanitize_text_field(wp_unslash($_POST['filter_type'])) : 'range';
        $compare_previous = !empty($_POST['compare_previous']);

        [$start, $end] = $this->resolve_date_window($filter_type, $_POST);

        if (is_wp_error($start)) {
            wp_send_json_error(['message' => $start->get_error_message()], 400);
        }

        $current = $this->build_brand_metrics($start, $end, $statuses, $taxonomy);
        $previous_period = null;
        $previous = ['by_brand' => [], 'best_sellers' => []];

        if ($compare_previous) {
            [$prev_start, $prev_end] = $this->calculate_previous_period($start, $end);
            $previous_period = [
                'start' => $prev_start,
                'end' => $prev_end,
            ];
            $previous = $this->build_brand_metrics($prev_start, $prev_end, $statuses, $taxonomy);
        }

        $graph = $this->build_graph_payload($current['by_brand'], $previous['by_brand']);

        wp_send_json_success([
            'labels' => $graph['labels'],
            'currentRevenues' => $graph['current_revenues'],
            'currentQuantities' => $graph['current_quantities'],
            'previousRevenues' => $graph['previous_revenues'],
            'previousQuantities' => $graph['previous_quantities'],
            'bestSellers' => $current['best_sellers'],
            'period' => [
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
            ],
            'previousPeriod' => $previous_period ? [
                'start' => $previous_period['start']->format('Y-m-d'),
                'end' => $previous_period['end']->format('Y-m-d'),
            ] : null,
            'comparisonEnabled' => $compare_previous,
            'statuses' => $statuses,
        ]);
    }

    public function ajax_export_brand_sales_csv()
    {
        $this->assert_ajax_request_preconditions();

        $taxonomy = 'product_brand';
        $statuses = $this->normalize_statuses(isset($_POST['statuses']) ? wp_unslash($_POST['statuses']) : []);
        $filter_type = isset($_POST['filter_type']) ? sanitize_text_field(wp_unslash($_POST['filter_type'])) : 'range';
        $compare_previous = !empty($_POST['compare_previous']);
        [$start, $end] = $this->resolve_date_window($filter_type, $_POST);

        if (is_wp_error($start)) {
            wp_send_json_error(['message' => $start->get_error_message()], 400);
        }

        $current = $this->build_brand_metrics($start, $end, $statuses, $taxonomy);
        $previous = ['by_brand' => []];
        $previous_period = null;

        if ($compare_previous) {
            [$prev_start, $prev_end] = $this->calculate_previous_period($start, $end);
            $previous_period = [
                'start' => $prev_start,
                'end' => $prev_end,
            ];
            $previous = $this->build_brand_metrics($prev_start, $prev_end, $statuses, $taxonomy);
        }

        $csv = $this->build_csv_payload($current, $previous, $start, $end, $previous_period, $statuses, $compare_previous);

        wp_send_json_success([
            'filename' => sprintf('brand-sales-%s-to-%s.csv', $start->format('Ymd'), $end->format('Ymd')),
            'csv' => $csv,
        ]);
    }

    private function assert_ajax_request_preconditions()
    {
        if (!current_user_can($this->required_capability)) {
            wp_send_json_error(['message' => __('Unauthorized', 'woo-brand-sales')], 403);
        }

        check_ajax_referer('bsa_nonce', 'nonce');

        if (!class_exists('WooCommerce')) {
            wp_send_json_error(['message' => __('WooCommerce is required.', 'woo-brand-sales')], 400);
        }

        if (!taxonomy_exists('product_brand')) {
            wp_send_json_error([
                'message' => __('Taxonomy "product_brand" was not found.', 'woo-brand-sales'),
            ], 400);
        }
    }

    private function normalize_statuses($raw_statuses)
    {
        $raw_statuses = is_array($raw_statuses) ? $raw_statuses : [];
        $available_statuses = array_keys($this->get_available_order_statuses());

        $statuses = [];
        foreach ($raw_statuses as $status) {
            $slug = sanitize_key((string) $status);
            if (in_array($slug, $available_statuses, true)) {
                $statuses[] = $slug;
            }
        }

        $statuses = array_values(array_unique($statuses));
        if (empty($statuses)) {
            $statuses = ['processing', 'completed'];
        }

        return $statuses;
    }

    private function calculate_previous_period($start, $end)
    {
        $window_seconds = max(1, $end->getTimestamp() - $start->getTimestamp() + 1);
        $prev_end = $start->modify('-1 second');
        $prev_start = $prev_end->modify(sprintf('-%d seconds', $window_seconds - 1));

        return [$prev_start, $prev_end];
    }

    private function build_brand_metrics($start, $end, $statuses, $taxonomy)
    {
        $orders = wc_get_orders([
            'status' => $statuses,
            'limit' => -1,
            'type' => 'shop_order',
            'return' => 'objects',
            'date_created' => $start->format('Y-m-d H:i:s') . '...' . $end->format('Y-m-d H:i:s'),
        ]);

        $by_brand = [];

        foreach ($orders as $order) {
            foreach ($order->get_items('line_item') as $item) {
                $product_id = $this->resolve_line_item_product_id($item);
                if (!$product_id) {
                    continue;
                }

                $terms = get_the_terms($product_id, $taxonomy);
                if (empty($terms) || is_wp_error($terms)) {
                    continue;
                }

                $quantity = (int) $item->get_quantity();
                $revenue = (float) $item->get_total();

                foreach ($terms as $term) {
                    $brand_name = $term->name;

                    if (!isset($by_brand[$brand_name])) {
                        $by_brand[$brand_name] = [
                            'brand_name' => $brand_name,
                            'revenue' => 0.0,
                            'quantity' => 0,
                            'product_quantities' => [],
                        ];
                    }

                    $by_brand[$brand_name]['revenue'] += $revenue;
                    $by_brand[$brand_name]['quantity'] += $quantity;

                    if (!isset($by_brand[$brand_name]['product_quantities'][$product_id])) {
                        $by_brand[$brand_name]['product_quantities'][$product_id] = 0;
                    }

                    $by_brand[$brand_name]['product_quantities'][$product_id] += $quantity;
                }
            }
        }

        uasort($by_brand, static function ($a, $b) {
            return $b['revenue'] <=> $a['revenue'];
        });

        $best_sellers = [];
        foreach ($by_brand as $brand_name => $brand_data) {
            $best_product_id = 0;
            $best_qty = 0;
            foreach ($brand_data['product_quantities'] as $product_id => $sold_qty) {
                if ($sold_qty > $best_qty) {
                    $best_qty = (int) $sold_qty;
                    $best_product_id = (int) $product_id;
                }
            }

            $best_name = $best_product_id ? get_the_title($best_product_id) : __('N/A', 'woo-brand-sales');
            if (!$best_name) {
                $best_name = __('N/A', 'woo-brand-sales');
            }

            $best_sellers[] = [
                'brand' => $brand_name,
                'product' => $best_name,
                'quantity' => $best_qty,
                'revenue' => (float) $brand_data['revenue'],
            ];
        }

        return [
            'by_brand' => $by_brand,
            'best_sellers' => $best_sellers,
        ];
    }

    private function build_graph_payload($current_by_brand, $previous_by_brand)
    {
        $labels = array_values(array_unique(array_merge(
            array_keys($current_by_brand),
            array_keys($previous_by_brand)
        )));

        usort($labels, static function ($a, $b) use ($current_by_brand, $previous_by_brand) {
            $a_total = ($current_by_brand[$a]['revenue'] ?? 0) + ($previous_by_brand[$a]['revenue'] ?? 0);
            $b_total = ($current_by_brand[$b]['revenue'] ?? 0) + ($previous_by_brand[$b]['revenue'] ?? 0);
            return $b_total <=> $a_total;
        });

        $current_revenues = [];
        $current_quantities = [];
        $previous_revenues = [];
        $previous_quantities = [];

        foreach ($labels as $brand_name) {
            $current_revenues[] = wc_format_decimal((float) ($current_by_brand[$brand_name]['revenue'] ?? 0), 2);
            $current_quantities[] = (int) ($current_by_brand[$brand_name]['quantity'] ?? 0);
            $previous_revenues[] = wc_format_decimal((float) ($previous_by_brand[$brand_name]['revenue'] ?? 0), 2);
            $previous_quantities[] = (int) ($previous_by_brand[$brand_name]['quantity'] ?? 0);
        }

        return [
            'labels' => $labels,
            'current_revenues' => $current_revenues,
            'current_quantities' => $current_quantities,
            'previous_revenues' => $previous_revenues,
            'previous_quantities' => $previous_quantities,
        ];
    }

    private function build_csv_payload($current, $previous, $start, $end, $previous_period, $statuses, $compare_previous)
    {
        $stream = fopen('php://temp', 'r+');
        if (!$stream) {
            return '';
        }

        fputcsv($stream, [
            'Brand Sales Analytics Export',
            sprintf('Current Period: %s to %s', $start->format('Y-m-d'), $end->format('Y-m-d')),
        ]);

        if ($compare_previous && $previous_period) {
            fputcsv($stream, [
                'Comparison Period',
                sprintf('%s to %s', $previous_period['start']->format('Y-m-d'), $previous_period['end']->format('Y-m-d')),
            ]);
        }

        fputcsv($stream, ['Order Statuses', implode(', ', $statuses)]);
        fputcsv($stream, []);
        fputcsv($stream, [
            'Brand',
            'Current Revenue',
            'Current Units',
            'Best Product (Current)',
            'Best Product Units (Current)',
            'Previous Revenue',
            'Previous Units',
            'Revenue Delta',
            'Units Delta',
        ]);

        $current_map = [];
        foreach ($current['best_sellers'] as $row) {
            $current_map[$row['brand']] = $row;
        }

        $previous_by_brand = isset($previous['by_brand']) && is_array($previous['by_brand']) ? $previous['by_brand'] : [];

        $brands = array_values(array_unique(array_merge(
            array_keys($current['by_brand']),
            array_keys($previous_by_brand)
        )));
        sort($brands);

        foreach ($brands as $brand) {
            $current_revenue = (float) ($current['by_brand'][$brand]['revenue'] ?? 0);
            $current_qty = (int) ($current['by_brand'][$brand]['quantity'] ?? 0);
            $previous_revenue = (float) ($previous_by_brand[$brand]['revenue'] ?? 0);
            $previous_qty = (int) ($previous_by_brand[$brand]['quantity'] ?? 0);
            $best_product = $current_map[$brand]['product'] ?? __('N/A', 'woo-brand-sales');
            $best_product_qty = (int) ($current_map[$brand]['quantity'] ?? 0);

            fputcsv($stream, [
                $brand,
                wc_format_decimal($current_revenue, 2),
                $current_qty,
                $best_product,
                $best_product_qty,
                wc_format_decimal($previous_revenue, 2),
                $previous_qty,
                wc_format_decimal($current_revenue - $previous_revenue, 2),
                $current_qty - $previous_qty,
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return (string) $csv;
    }

    private function resolve_line_item_product_id($item)
    {
        $variation_id = (int) $item->get_variation_id();
        if ($variation_id > 0) {
            $variation = wc_get_product($variation_id);
            if ($variation && $variation->get_parent_id()) {
                return (int) $variation->get_parent_id();
            }
        }

        $product_id = (int) $item->get_product_id();
        return $product_id > 0 ? $product_id : 0;
    }

    private function resolve_date_window($filter_type, $request)
    {
        $tz = wp_timezone();
        $now = new DateTimeImmutable('now', $tz);

        switch ($filter_type) {
            case 'day':
                $specific_date = isset($request['specific_date']) ? sanitize_text_field(wp_unslash($request['specific_date'])) : '';
                $date = DateTimeImmutable::createFromFormat('Y-m-d', $specific_date, $tz);
                if (!$date) {
                    return [new WP_Error('invalid_date', __('Invalid specific date.', 'woo-brand-sales')), null];
                }

                return [
                    $date->setTime(0, 0, 0),
                    $date->setTime(23, 59, 59),
                ];

            case 'month':
                $month = isset($request['month']) ? sanitize_text_field(wp_unslash($request['month'])) : '';
                $month_date = DateTimeImmutable::createFromFormat('Y-m', $month, $tz);
                if (!$month_date) {
                    return [new WP_Error('invalid_month', __('Invalid month.', 'woo-brand-sales')), null];
                }

                $start = $month_date->setDate(
                    (int) $month_date->format('Y'),
                    (int) $month_date->format('m'),
                    1
                )->setTime(0, 0, 0);

                $end = $start->modify('last day of this month')->setTime(23, 59, 59);

                return [$start, $end];

            case 'year':
                $year = isset($request['year']) ? (int) sanitize_text_field(wp_unslash($request['year'])) : 0;
                if ($year < 2000 || $year > 2100) {
                    return [new WP_Error('invalid_year', __('Invalid year.', 'woo-brand-sales')), null];
                }

                $start = (new DateTimeImmutable(sprintf('%d-01-01', $year), $tz))->setTime(0, 0, 0);
                $end = (new DateTimeImmutable(sprintf('%d-12-31', $year), $tz))->setTime(23, 59, 59);

                return [$start, $end];

            case 'range':
            default:
                $start_date = isset($request['start_date']) ? sanitize_text_field(wp_unslash($request['start_date'])) : '';
                $end_date = isset($request['end_date']) ? sanitize_text_field(wp_unslash($request['end_date'])) : '';

                if (!$start_date || !$end_date) {
                    $default_start = $now->modify('-30 days')->setTime(0, 0, 0);
                    $default_end = $now->setTime(23, 59, 59);
                    return [$default_start, $default_end];
                }

                $start = DateTimeImmutable::createFromFormat('Y-m-d', $start_date, $tz);
                $end = DateTimeImmutable::createFromFormat('Y-m-d', $end_date, $tz);

                if (!$start || !$end) {
                    return [new WP_Error('invalid_range', __('Invalid date range.', 'woo-brand-sales')), null];
                }

                $start = $start->setTime(0, 0, 0);
                $end = $end->setTime(23, 59, 59);

                if ($end < $start) {
                    return [new WP_Error('range_order', __('End date must be after start date.', 'woo-brand-sales')), null];
                }

                return [$start, $end];
        }
    }
}
