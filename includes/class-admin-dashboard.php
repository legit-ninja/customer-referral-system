<?php
// includes/class-admin-dashboard.php

require_once dirname(__FILE__) . '/class-referral-eligibility.php';

class InterSoccer_Referral_Admin_Dashboard {

    private $main_dashboard;
    private $coaches;
    private $referrals;
    private $financial;
    private $settings;
    private $points;
    private $coach_assignments;
    private $coach_events;
    private $email_templates;

    public function __construct() {
        // Initialize modular classes
        $this->main_dashboard = new InterSoccer_Admin_Dashboard_Main();
        $this->coaches = new InterSoccer_Admin_Coaches();
        $this->referrals = new InterSoccer_Admin_Referrals();
        $this->financial = new InterSoccer_Admin_Financial();
        $this->settings = new InterSoccer_Admin_Settings();
        $this->points = new InterSoccer_Admin_Points();

        // Initialize coach assignments if class exists
        if (class_exists('InterSoccer_Admin_Coach_Assignments')) {
            $this->coach_assignments = new InterSoccer_Admin_Coach_Assignments();
        } else {
            $this->coach_assignments = null;
        }

        if (class_exists('InterSoccer_Admin_Coach_Events')) {
            $this->coach_events = new InterSoccer_Admin_Coach_Events();
        } else {
            $this->coach_events = null;
        }

        // Initialize email templates admin
        if (class_exists('InterSoccer_Admin_Coach_Email_Templates')) {
            $this->email_templates = new InterSoccer_Admin_Coach_Email_Templates();
        }

        add_action('admin_menu', [$this, 'add_admin_menus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_init', [$this, 'handle_settings']);
        add_action('admin_post_import_coaches_from_csv', [$this->settings, 'import_coaches_from_csv']);
        add_action('admin_post_nopriv_import_coaches_from_csv', [$this->settings, 'import_coaches_from_csv']);
        add_action('admin_post_download_coach_csv_sample', [$this->settings, 'download_coach_csv_sample']);
        add_action('wp_ajax_start_points_migration', [$this, 'start_points_migration']);
        add_action('wp_ajax_get_migration_progress', [$this, 'get_migration_progress']);
        add_action('wp_ajax_cancel_points_migration', [$this, 'cancel_points_migration']);
        add_action('wp_ajax_reset_points_migration', [$this, 'reset_points_migration']);
        add_action('wp_ajax_preview_points_migration', [$this, 'preview_points_migration']);
        add_action('wp_ajax_export_roi_report', [$this, 'export_roi_report']);
        add_action('wp_ajax_send_coach_message', [$this, 'send_coach_message']);
        add_action('wp_ajax_deactivate_coach', [$this, 'deactivate_coach']);
        add_action('wp_ajax_send_referral_code', [$this, 'send_referral_code']);
        add_action('wp_ajax_update_customer_credits', [$this, 'update_customer_credits']);
        add_action('wp_ajax_import_customers_credits', [$this, 'import_customers_and_assign_credits']);
        add_action('wp_ajax_emergency_cleanup_import', [$this, 'emergency_cleanup_import_session']);
        add_action('wp_ajax_debug_join_issue', [$this, 'debug_join_issue']);
        add_action('wp_ajax_allocate_credits_to_customers', [$this->settings, 'allocate_credits_to_customers']);
        add_action('wp_ajax_get_credit_statistics', [$this->settings, 'get_credit_statistics']);
        add_action('wp_ajax_get_coach_statistics', [$this->settings, 'get_coach_statistics']);
        add_action('wp_ajax_get_audit_log', [$this->settings, 'get_audit_log']);
        add_action('wp_ajax_clear_audit_log', [$this->settings, 'clear_audit_log']);
        add_action('wp_ajax_export_audit_log', [$this->settings, 'export_audit_log']);
        add_action('wp_ajax_bulk_credit_adjustment', [$this->settings, 'bulk_credit_adjustment']);
        add_action('wp_ajax_get_points_statistics', [$this->settings, 'get_points_statistics_ajax']);
        add_action('wp_ajax_get_points_users', [$this->points, 'get_points_users_ajax']);
        add_action('wp_ajax_adjust_user_points', [$this->points, 'adjust_user_points_ajax']);
        add_action('wp_ajax_export_points_report', [$this->points, 'export_points_report_ajax']);
        add_action('wp_ajax_intersoccer_update_referral_eligibility', [$this->referrals, 'ajax_update_referral_eligibility']);
        add_action('wp_ajax_intersoccer_clear_referral_code', [$this, 'clear_referral_code_ajax']);
        add_action('wp_ajax_intersoccer_filter_coach_referrals', [$this->referrals, 'ajax_filter_coach_referrals']);
        add_action('wp_ajax_intersoccer_get_coach_monthly_report', [$this->referrals, 'ajax_get_coach_monthly_report']);
        add_action('admin_post_intersoccer_delete_referral', [$this->referrals, 'handle_delete_referral']);
        add_action('wp_ajax_intersoccer_add_new_coach', [$this, 'ajax_add_new_coach']);

        // Debug action to test AJAX is working
        add_action('wp_ajax_test_ajax_connection', [$this, 'test_ajax_connection']);

        // WooCommerce Points Integration
        if (class_exists('WooCommerce')) {
            add_action('woocommerce_review_order_before_payment', [$this, 'add_referral_code_field']);
            add_action('woocommerce_review_order_before_payment', [$this, 'add_points_redemption_field']);
            add_action('woocommerce_checkout_process', [$this, 'validate_points_redemption']);
            // Mark discount usage on the order (so we can consume it only once the order becomes successful).
            add_action('woocommerce_checkout_create_order', [$this, 'maybe_mark_first_order_discount_on_order'], 10, 2);
            // Mark points redemption fee for hardened detection in commission calculation (issue #36)
            add_action('woocommerce_checkout_create_order', [$this, 'mark_points_redemption_fee_on_order'], 10, 2);
            add_action('woocommerce_checkout_order_processed', [$this, 'debit_points_for_new_order'], 20, 3);
            add_action('woocommerce_store_api_checkout_order_processed', [$this, 'debit_points_for_store_api_order'], 20, 1);
            add_action('woocommerce_order_status_changed', [$this, 'deduct_points_on_order_completion'], 10, 4);
            // Consume the first-order discount only when the order reaches a successful state.
            add_action('woocommerce_order_status_changed', [$this, 'maybe_consume_first_order_discount'], 20, 4);
            add_action('woocommerce_cart_calculate_fees', [$this, 'apply_points_discount_as_fee'], 10, 1);
            add_action('wp_ajax_update_points_session', [$this, 'update_points_session']);
            add_action('wp_ajax_apply_referral_code', [$this, 'apply_referral_code_ajax']);
        }
    }

    public function add_admin_menus() {
        // Main menu
        add_menu_page(
            'InterSoccer Referrals',
            'Referrals',
            'manage_options',
            'intersoccer-referrals',
            [$this->main_dashboard, 'render_main_dashboard'],
            'dashicons-money-alt',
            30
        );

        // Submenus
        add_submenu_page(
            'intersoccer-referrals',
            'Dashboard',
            'Dashboard',
            'manage_options',
            'intersoccer-referrals',
            [$this->main_dashboard, 'render_main_dashboard']
        );

        add_submenu_page(
            'intersoccer-referrals',
            'Coaches',
            'Coaches',
            'manage_options',
            'intersoccer-coaches',
            [$this->coaches, 'render_coaches_page']
        );

        add_submenu_page(
            'intersoccer-referrals',
            'Coach Referrals',
            'Coach Referrals',
            'manage_options',
            'intersoccer-coach-referrals',
            [$this->referrals, 'render_coach_referrals_page']
        );

        add_submenu_page(
            'intersoccer-referrals',
            'Customer Referrals',
            'Customer Referrals',
            'manage_options',
            'intersoccer-customer-referrals',
            [$this->referrals, 'render_customer_referrals_page']
        );

        add_submenu_page(
            'intersoccer-referrals',
            'Financial Report',
            'Financial Report',
            'manage_options',
            'intersoccer-financial-report',
            [$this->financial, 'render_financial_report_page']
        );

        $points_parent = current_user_can('manage_options') ? 'intersoccer-referrals' : 'woocommerce';
        add_submenu_page(
            $points_parent,
            __('Customer Points', 'intersoccer-referral'),
            __('Customer Points', 'intersoccer-referral'),
            'manage_woocommerce',
            'intersoccer-customer-points',
            [$this->points, 'render_points_page']
        );

        if ($this->coach_assignments && $this->coach_events) {
            add_submenu_page(
                'intersoccer-referrals',
                __('Coach Event Assignments', 'intersoccer-referral'),
                __('Coach Event Assignments', 'intersoccer-referral'),
                'manage_options',
                'intersoccer-coach-event-assignments',
                [$this, 'render_coach_event_assignments_page']
            );
        }

        // Coach Email Templates submenu
        if ($this->email_templates) {
            add_submenu_page(
                'intersoccer-referrals',
                __('Email Templates', 'intersoccer-referral'),
                __('Email Templates', 'intersoccer-referral'),
                'manage_options',
                'intersoccer-email-templates',
                [$this->email_templates, 'render_page']
            );
        }

        add_submenu_page(
            'intersoccer-referrals',
            __('Settings', 'intersoccer-referral'),
            __('Settings', 'intersoccer-referral'),
            'manage_options',
            'intersoccer-settings',
            [$this->settings, 'render_settings_page']
        );

        add_submenu_page(
            'intersoccer-referrals',
            __('Tools', 'intersoccer-referral'),
            __('Tools', 'intersoccer-referral'),
            'manage_options',
            'intersoccer-tools',
            [$this->settings, 'render_tools_page']
        );
    }

    public function render_coach_event_assignments_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        ?>
        <div class="wrap coach-event-assignments-page">
            <h1><?php esc_html_e('Coach Event Assignments', 'intersoccer-referral'); ?></h1>
            <p class="description">
                <?php esc_html_e('Manage venue/camp/course assignments as well as specific event participation from a single workspace.', 'intersoccer-referral'); ?>
            </p>

            <h2 class="nav-tab-wrapper coach-event-tabs">
                <a href="#" class="nav-tab nav-tab-active" data-target="coach-assignments-panel">
                    <?php esc_html_e('Venue & Course Assignments', 'intersoccer-referral'); ?>
                </a>
                <a href="#" class="nav-tab" data-target="coach-events-panel">
                    <?php esc_html_e('Event Participation', 'intersoccer-referral'); ?>
                </a>
            </h2>

            <div class="coach-event-tab-panels">
                <section id="coach-assignments-panel" class="coach-event-panel active" aria-label="<?php esc_attr_e('Venue and course assignments', 'intersoccer-referral'); ?>">
                    <?php
                    if ($this->coach_assignments && method_exists($this->coach_assignments, 'render_section')) {
                        $this->coach_assignments->render_section();
                    }
                    ?>
                </section>

                <section id="coach-events-panel" class="coach-event-panel" aria-label="<?php esc_attr_e('Event participation assignments', 'intersoccer-referral'); ?>">
                    <?php
                    if ($this->coach_events && method_exists($this->coach_events, 'render_section')) {
                        $this->coach_events->render_section();
                    }
                    ?>
                </section>
            </div>
        </div>
        <?php
    }

    public function enqueue_admin_assets($hook) {
        // Debug: log the current hook
        intersoccer_referral_log('Enqueue hook: ' . $hook);

        if (strpos($hook, 'intersoccer') !== false) {
            // Enqueue Chart.js first
            wp_enqueue_script('chart-js', 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js', [], '3.9.1');

            // Enqueue our admin assets
            wp_enqueue_style('intersoccer-admin-css', INTERSOCCER_REFERRAL_URL . 'assets/css/admin-dashboard.css', [], INTERSOCCER_REFERRAL_VERSION);
            // Dashboard main page has extra layout styles.
            if (strpos($hook, 'intersoccer-referrals') !== false) {
                wp_enqueue_style(
                    'intersoccer-admin-dashboard-main-css',
                    INTERSOCCER_REFERRAL_URL . 'assets/css/admin-dashboard-main.css',
                    ['intersoccer-admin-css'],
                    INTERSOCCER_REFERRAL_VERSION
                );
            }
            if (strpos($hook, 'intersoccer-financial-report') !== false) {
                wp_enqueue_style(
                    'intersoccer-admin-financial-css',
                    INTERSOCCER_REFERRAL_URL . 'assets/css/admin-financial.css',
                    ['intersoccer-admin-css'],
                    INTERSOCCER_REFERRAL_VERSION
                );
            }
            if (strpos($hook, 'intersoccer-customer-points') !== false) {
                wp_enqueue_style(
                    'intersoccer-admin-points-css',
                    INTERSOCCER_REFERRAL_URL . 'assets/css/admin-points.css',
                    ['intersoccer-admin-css'],
                    INTERSOCCER_REFERRAL_VERSION
                );
                wp_enqueue_script(
                    'intersoccer-admin-points-js',
                    INTERSOCCER_REFERRAL_URL . 'assets/js/admin-points.js',
                    ['jquery'],
                    INTERSOCCER_REFERRAL_VERSION,
                    true
                );
            }
            // Email templates page assets
            if (strpos($hook, 'intersoccer-email-templates') !== false) {
                wp_enqueue_style(
                    'intersoccer-admin-email-templates-css',
                    INTERSOCCER_REFERRAL_URL . 'assets/css/admin-email-templates.css',
                    ['intersoccer-admin-css'],
                    INTERSOCCER_REFERRAL_VERSION
                );
                wp_enqueue_script(
                    'intersoccer-admin-email-templates-js',
                    INTERSOCCER_REFERRAL_URL . 'assets/js/admin-email-templates.js',
                    ['jquery'],
                    INTERSOCCER_REFERRAL_VERSION,
                    true
                );
                wp_localize_script('intersoccer-admin-email-templates-js', 'intersoccer_email_templates', [
                    'i18n' => [
                        'saving' => __('Saving...', 'intersoccer-referral'),
                        'save_error' => __('Error saving template', 'intersoccer-referral'),
                        'save_first' => __('Please save the template first', 'intersoccer-referral'),
                        'confirm_archive' => __('Archive this template? You can restore it later.', 'intersoccer-referral'),
                        'confirm_delete' => __('Permanently delete this template? This cannot be undone.', 'intersoccer-referral'),
                        'duplicate_error' => __('Error duplicating template', 'intersoccer-referral'),
                        'archive_error' => __('Error archiving template', 'intersoccer-referral'),
                        'delete_error' => __('Error deleting template', 'intersoccer-referral'),
                        'preview_error' => __('Error generating preview', 'intersoccer-referral'),
                        'send_error' => __('Error sending test email', 'intersoccer-referral'),
                    ],
                ]);
            }
            wp_enqueue_script('intersoccer-admin-js', INTERSOCCER_REFERRAL_URL . 'assets/js/admin-dashboard.js', ['jquery', 'chart-js'], INTERSOCCER_REFERRAL_VERSION, true);

            $localize = [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('intersoccer_admin_nonce'),
                'simulator_nonce' => wp_create_nonce('intersoccer_simulator_nonce'),
                'i18n' => [
                    'coach_events_select_event' => __('Please select an event before saving.', 'intersoccer-referral'),
                    'coach_events_search_min_chars' => __('Enter at least two characters to search.', 'intersoccer-referral'),
                    'coach_events_searching' => __('Searching…', 'intersoccer-referral'),
                    'coach_events_no_events' => __('No events found.', 'intersoccer-referral'),
                    'coach_events_search_failed' => __('Search failed. Please try again.', 'intersoccer-referral'),
                    'coach_events_remove_confirm' => __('Remove this event assignment?', 'intersoccer-referral'),
                    'coach_events_link_copied' => __('Link copied to clipboard.', 'intersoccer-referral'),
                    'coach_events_press_ctrl_c' => __('Press Ctrl+C to copy the link', 'intersoccer-referral'),
                    'coach_events_save_error' => __('Error saving event', 'intersoccer-referral'),
                    'coach_events_save_network_error' => __('Network error while saving event', 'intersoccer-referral'),
                    'coach_events_remove_error' => __('Error removing event', 'intersoccer-referral'),
                    'coach_events_status_error' => __('Error updating status', 'intersoccer-referral'),
                    'coach_events_status_network_error' => __('Network error updating status', 'intersoccer-referral'),
                    'coach_referrals_loading' => __('Loading report…', 'intersoccer-referral'),
                    'coach_referrals_error' => __('Could not load monthly report. Please try again.', 'intersoccer-referral'),
                ],
            ];

            if (strpos($hook, 'intersoccer-coach-referrals') !== false) {
                $initial_month = gmdate('Y-m');
                $initial_coach = !empty($_GET['coach_id']) ? absint($_GET['coach_id']) : 0;
                if (!empty($_GET['month'])) {
                    $parsed = $this->referrals->sanitize_month(wp_unslash($_GET['month']));
                    if ($parsed) {
                        $initial_month = $parsed;
                    }
                }
                $localize['coach_referrals_report'] = $this->referrals->get_coach_monthly_report_data(
                    $initial_month,
                    $initial_coach ?: null
                );
            }

            if (strpos($hook, 'intersoccer-customer-points') !== false && $this->points) {
                $focus_payload = $this->points->get_script_focus_payload();
                $localize['focus_user'] = $focus_payload['focus_user'];
                $localize['focus_action'] = $focus_payload['focus_action'];
            }

            wp_localize_script('intersoccer-admin-js', 'intersoccer_admin', $localize);
            if (strpos($hook, 'intersoccer-customer-points') !== false) {
                wp_localize_script('intersoccer-admin-points-js', 'intersoccer_admin', $localize);
            }

            // Enqueue settings page and tools page specific assets
            if (strpos($hook, 'intersoccer-settings') !== false || strpos($hook, 'intersoccer-tools') !== false) {
                intersoccer_referral_log('Enqueueing settings/tools page assets for hook: ' . $hook);
                wp_enqueue_style('intersoccer-admin-settings-css', INTERSOCCER_REFERRAL_URL . 'assets/css/admin-settings.css', [], INTERSOCCER_REFERRAL_VERSION);
                wp_enqueue_script('intersoccer-admin-settings-js', INTERSOCCER_REFERRAL_URL . 'assets/js/admin-settings.js', ['jquery'], INTERSOCCER_REFERRAL_VERSION, true);
                wp_enqueue_script('intersoccer-admin-simulator-js', INTERSOCCER_REFERRAL_URL . 'assets/js/admin-simulator.js', ['jquery', 'chart-js'], INTERSOCCER_REFERRAL_VERSION, true);

                wp_localize_script('intersoccer-admin-settings-js', 'intersoccer_admin', [
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('intersoccer_admin_nonce')
                ]);
            }
        }
    }

    /**
     * Handle admin settings and form submissions
     */
    public function handle_settings() {
        // Handle any settings form submissions here
        // This method is called on admin_init

        // Check if we're on our settings page
        if (isset($_GET['page']) && $_GET['page'] === 'intersoccer-settings') {
            // Handle settings form submissions
            if (isset($_POST['submit']) && check_admin_referer('intersoccer_settings_nonce')) {
                // Process settings updates
                $this->process_settings_update();
            }
        }
    }

    /**
     * Start points migration process
     */
    public function start_points_migration() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        // Points migration logic would go here
        wp_send_json_success(['message' => 'Migration started']);
    }

    /**
     * Get migration progress
     */
    public function get_migration_progress() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        // Return migration progress
        wp_send_json_success(['progress' => 0, 'message' => 'Migration in progress']);
    }

    /**
     * Cancel points migration
     */
    public function cancel_points_migration() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Migration cancelled']);
    }

    /**
     * Reset points migration
     */
    public function reset_points_migration() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Migration reset']);
    }

    /**
     * Preview points migration
     */
    public function preview_points_migration() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['preview' => [], 'message' => 'Migration preview']);
    }

    /**
     * Export ROI report
     */
    public function export_roi_report() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        // Export logic would go here
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="roi-report.csv"');
        echo "Date,Revenue,Costs,ROI\n";
        exit;
    }

    /**
     * Send coach message
     */
    public function send_coach_message() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Message sent']);
    }

    /**
     * Deactivate coach
     */
    public function deactivate_coach() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Coach deactivated']);
    }

    /**
     * AJAX handler: Add a new coach via the modal form.
     */
    public function ajax_add_new_coach() {
        if (!check_ajax_referer('add_new_coach', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security check failed. Please refresh and try again.', 'intersoccer-referral')]);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You do not have permission to add coaches.', 'intersoccer-referral')]);
        }

        $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '';
        $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $referral_code = isset($_POST['referral_code']) ? sanitize_text_field(wp_unslash($_POST['referral_code'])) : '';
        $send_notification = isset($_POST['send_notification']) && $_POST['send_notification'] === '1';

        if (empty($first_name) || empty($last_name) || empty($email)) {
            wp_send_json_error(['message' => __('First name, last name, and email are required.', 'intersoccer-referral')]);
        }

        if (!is_email($email)) {
            wp_send_json_error(['message' => __('Please enter a valid email address.', 'intersoccer-referral')]);
        }

        if (email_exists($email)) {
            wp_send_json_error(['message' => __('A user with this email already exists.', 'intersoccer-referral')]);
        }

        $normalized_code = '';
        if (!empty($referral_code)) {
            $normalized_code = InterSoccer_Referral_Handler::normalize_coach_referral_code($referral_code);
            if (!empty($normalized_code)) {
                $conflict_user = InterSoccer_Referral_Handler::find_user_id_by_coach_referral_code($normalized_code);
                if ($conflict_user) {
                    wp_send_json_error(['message' => __('This referral code is already in use by another coach.', 'intersoccer-referral')]);
                }
            }
        }

        $username = sanitize_user(strtolower($first_name . '.' . $last_name), true);
        $base_username = $username;
        $counter = 1;
        while (username_exists($username)) {
            $username = $base_username . $counter;
            $counter++;
        }

        $password = wp_generate_password(12, true, true);

        $user_id = wp_insert_user([
            'user_login' => $username,
            'user_email' => $email,
            'user_pass' => $password,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'display_name' => $first_name . ' ' . $last_name,
            'role' => 'coach',
        ]);

        if (is_wp_error($user_id)) {
            wp_send_json_error(['message' => $user_id->get_error_message()]);
        }

        if (!empty($normalized_code)) {
            update_user_meta($user_id, InterSoccer_Referral_Handler::COACH_REFERRAL_CODE_META, $normalized_code);
        } else {
            InterSoccer_Referral_Handler::ensure_coach_referral_code($user_id);
        }

        if ($send_notification) {
            wp_new_user_notification($user_id, null, 'user');
        }

        $final_code = InterSoccer_Referral_Handler::get_coach_referral_code($user_id);

        wp_send_json_success([
            'message' => sprintf(
                __('Coach "%s" created successfully with referral code: %s', 'intersoccer-referral'),
                $first_name . ' ' . $last_name,
                $final_code
            ),
            'user_id' => $user_id,
            'referral_code' => $final_code,
        ]);
    }

    /**
     * Send referral code email to one or more coaches.
     * Expects: coach_ids (array of ints) or coach_id (single int), or send_all (bool).
     */
    public function send_referral_code() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'intersoccer-referral')]);
        }

        $coach_ids = [];
        if (!empty($_POST['send_all']) && $_POST['send_all'] === '1') {
            $users = get_users(['role' => 'coach', 'fields' => 'ID']);
            $coach_ids = array_map('intval', $users);
        } elseif (!empty($_POST['coach_ids']) && is_array($_POST['coach_ids'])) {
            $coach_ids = array_map('intval', $_POST['coach_ids']);
        } elseif (!empty($_POST['coach_id'])) {
            $coach_ids = [intval($_POST['coach_id'])];
        }

        if (empty($coach_ids)) {
            wp_send_json_error(['message' => __('No coaches selected.', 'intersoccer-referral')]);
        }

        $results = [];
        $success_count = 0;
        $fail_count = 0;
        $skipped_count = 0;

        foreach ($coach_ids as $id) {
            $result = InterSoccer_Referral_Handler::send_referral_code_email($id);
            $sent = isset($result['sent']) ? (bool) $result['sent'] : (bool) $result['success'];
            $results[] = ['coach_id' => $id, 'success' => $result['success'], 'sent' => $sent, 'message' => $result['message']];
            if ($result['success'] && $sent) {
                $success_count++;
            } elseif ($result['success'] && !$sent) {
                $skipped_count++;
            } else {
                $fail_count++;
            }
        }

        $total = count($coach_ids);
        if ($fail_count === 0 && $skipped_count === 0) {
            $summary = sprintf(
                /* translators: %d: number of coaches */
                _n('Referral code sent to %d coach.', 'Referral codes sent to %d coaches.', $total, 'intersoccer-referral'),
                $total
            );
        } elseif ($success_count === 0 && $fail_count === 0 && $skipped_count > 0) {
            $summary = __('Email notifications are disabled in settings. No referral emails were sent.', 'intersoccer-referral');
        } else {
            $summary = sprintf(
                __('%1$d sent, %2$d skipped, %3$d failed.', 'intersoccer-referral'),
                $success_count,
                $skipped_count,
                $fail_count
            );
        }

        wp_send_json_success([
            'message' => $summary,
            'results' => $results,
            'success_count' => $success_count,
            'skipped_count' => $skipped_count,
            'fail_count' => $fail_count,
        ]);
    }

    /**
     * Update customer credits
     */
    public function update_customer_credits() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized', 'intersoccer-referral')]);
        }

        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        if (!$user_id || !get_userdata($user_id)) {
            wp_send_json_error(['message' => __('Invalid user.', 'intersoccer-referral')]);
        }

        if (!isset($_POST['credits'])) {
            wp_send_json_error(['message' => __('Credits value is required.', 'intersoccer-referral')]);
        }

        $credits = (int) $_POST['credits'];
        if ($credits < 0) {
            wp_send_json_error(['message' => __('Credits cannot be negative.', 'intersoccer-referral')]);
        }

        // Write only to intersoccer_points_balance (issue #36: stop dual-write)
        update_user_meta($user_id, 'intersoccer_points_balance', $credits);

        wp_send_json_success([
            'message' => __('Credits updated.', 'intersoccer-referral'),
            'credits'  => $credits,
        ]);
    }

    /**
     * Import customers and assign credits
     */
    public function import_customers_and_assign_credits() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Import completed']);
    }

    /**
     * Emergency cleanup import session
     */
    public function emergency_cleanup_import_session() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['message' => 'Cleanup completed']);
    }

    /**
     * Debug join issue
     */
    public function debug_join_issue() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        wp_send_json_success(['debug' => 'Debug info']);
    }

    /**
     * Test AJAX connection
     */
    public function test_ajax_connection() {
        check_ajax_referer('intersoccer_admin_nonce', 'nonce');
        wp_send_json_success(['message' => 'AJAX connection working', 'timestamp' => current_time('mysql')]);
    }

    /**
     * Add points redemption field to checkout
     */
    public function add_referral_code_field() {
        // Add referral code input field before order review
        if (!is_user_logged_in()) return;

        // Hide checkout fields in passive mode
        if (get_option('intersoccer_passive_mode', false)) {
            return;
        }

        $referral_context = $this->get_checkout_referral_context();
        $prefill_code = $referral_context['prefill_code'];
        $is_code_applied = !empty($referral_context['applied_code']);
        $auto_apply = $referral_context['auto_apply'] ? 'yes' : 'no';

        $input_attributes = sprintf(
            ' value="%s" data-code-applied="%s"',
            esc_attr($prefill_code),
            $is_code_applied ? 'yes' : 'no'
        );

        $input_disabled = $is_code_applied ? ' disabled="disabled"' : '';
        $button_disabled = $is_code_applied ? ' disabled="disabled"' : '';
        $button_label = $is_code_applied ? __('Applied', 'intersoccer-referral') : __('Apply Code', 'intersoccer-referral');

        $message_text = '';
        $message_classes = 'intersoccer-referral-message';
        $message_display = 'none';
        $message_status_attr = '';

        if (!empty($referral_context['status_message'])) {
            $message_status_attr = ' data-status-message="' . esc_attr($referral_context['status_message']) . '"';
            $message_text = $referral_context['status_message'];
            $message_classes .= ' success';
            $message_display = 'block';
        }

        if ($is_code_applied) {
            $message_text = sprintf(
                /* translators: %s: referral code */
                __('Referral code %s is applied. Your discount appears in the order summary. Points are earned on what you pay, after discounts and credits.', 'intersoccer-referral'),
                esc_html($prefill_code)
            );
            $message_classes .= ' success';
            $message_display = 'block';
        }

        if (function_exists('WC') && WC()->session) {
            WC()->session->set('intersoccer_referral_status_message', null);
        }

        echo '<div class="intersoccer-referral-code-wrapper">';
        echo '<div class="intersoccer-referral-code">';
        echo '<div class="intersoccer-referral-code-inner">';
        echo '<label for="intersoccer_referral_code">' . __('Referral Code (Optional)', 'intersoccer-referral') . '</label>';
        echo '<input type="text" name="intersoccer_referral_code" id="intersoccer_referral_code" placeholder="Enter referral code"' . $input_attributes . $input_disabled . ' />';
        echo '<button type="button" id="apply_referral_code" class="button button-secondary" data-auto-apply="' . esc_attr($auto_apply) . '"' . $button_disabled . '>' . esc_html($button_label) . '</button>';
        if ($is_code_applied) {
            echo '<button type="button" id="change_referral_code" class="button button-link" style="margin-left:8px;">' . esc_html__('Change Code', 'intersoccer-referral') . '</button>';
        }
        echo '</div>';
        echo '<div id="referral_code_message" class="' . esc_attr($message_classes) . '" data-applied="' . ($is_code_applied ? 'yes' : 'no') . '"' . $message_status_attr . ' style="display: ' . $message_display . ';">' . esc_html($message_text) . '</div>';
        echo '</div>';
        echo '</div>';
    }

    public function add_points_redemption_field() {
        // WooCommerce checkout integration - CHECKOUT-ONLY per §2 AC
        // Renders via woocommerce_review_order_before_payment hook
        if (!is_user_logged_in()) return;

        // Hide checkout fields in passive mode
        if (get_option('intersoccer_passive_mode', false)) {
            return;
        }

        $user_id = get_current_user_id();
        $available_credits = (int) (get_user_meta($user_id, 'intersoccer_points_balance', true) ?: 0);
        intersoccer_referral_log("Checkout points field - User: $user_id, Available credits: $available_credits");

        // Tess selector note: when balance is 0, .intersoccer-points-redemption-wrapper is ABSENT
        // (not rendered with empty state). Tests should check for wrapper presence to detect available points.
        if ($available_credits <= 0) {
            return;
        }

        // Cap uses payable + the points fee already on the cart (1 point = 1 CHF),
        // and the per-order points cap. The input max is the server cap.
        $order_cap = InterSoccer_Referral_Eligibility::max_credits_per_order();
        $session_points = min($this->get_session_points_to_redeem(), $order_cap);
        $cart_total = $this->get_points_cart_cap();
        $max_redeemable = min($available_credits, (int) floor($cart_total), $order_cap);
        
        // CHF per point (from admin settings, default 1.00)
        $credit_value = (float) get_option('intersoccer_credit_value', 1.00);

        // Tess TC-REDEEM-01: Stable selectors - keep existing from main
        // Root: .intersoccer-points-redemption-wrapper
        // Inner: .intersoccer-points-redemption
        echo '<div class="intersoccer-points-redemption-wrapper">';
        echo '<div class="intersoccer-points-redemption">';
        
        // Toggle: #intersoccer_use_points (existing ID - DO NOT RENAME)
        echo '<p class="form-row form-row-wide intersoccer-points-redemption-toggle">';
        echo '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">';
        echo '<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" type="checkbox" ';
        echo 'name="intersoccer_use_points" id="intersoccer_use_points" value="on"' . ($session_points > 0 ? ' checked' : '') . '> ';
        echo '<span>' . esc_html__('Use Loyalty Points', 'intersoccer-referral') . '</span>';
        echo '</label>';
        echo '</p>';

        // Details panel: .intersoccer-points-redemption .points-details
        // Hidden by default via class, shown when checkbox is checked
        $details_class = $session_points > 0 ? 'points-details points-details--visible' : 'points-details points-details--hidden';
        echo '<div class="' . esc_attr($details_class) . '">';
        
        // Available balance: .points-available + data-field="points_balance"
        // Value from intersoccer_points_balance user meta
        echo '<p class="points-available" data-field="points_balance">';
        echo sprintf(
            esc_html__('You have %s points available', 'intersoccer-referral'),
            '<strong>' . number_format($available_credits, 0) . '</strong>'
        );
        echo '</p>';

        // Custom amount + Apply: #intersoccer_points_to_redeem, .apply-all-points (IDs/classes locked)
        echo '<div class="custom-amount">';
        echo '<label for="intersoccer_points_to_redeem">' . esc_html__('Points to redeem:', 'intersoccer-referral') . '</label>';
        echo '<div class="custom-amount-input-group">';
        echo '<input type="number" name="intersoccer_points_to_redeem" id="intersoccer_points_to_redeem" ';
        echo 'data-field="points_to_redeem" data-credit-value="' . esc_attr($credit_value) . '" ';
        echo 'min="0" max="' . esc_attr($max_redeemable) . '" step="1" placeholder="0"';
        echo $session_points > 0 ? ' value="' . esc_attr($session_points) . '"' : '';
        echo '>';
        echo '<span class="points-unit">' . esc_html__('points', 'intersoccer-referral') . '</span>';
        echo '<button type="button" class="button apply-all-points" data-max-points="' . esc_attr($max_redeemable) . '">';
        echo esc_html__('Apply', 'intersoccer-referral');
        echo '</button>';
        echo '</div>';
        echo '</div>';

        // Conversion info — muted helper text (Lane: #94a3b8)
        echo '<p class="points-conversion-info">';
        echo '<span class="conversion-rate">' . esc_html(sprintf(__('1 pt = CHF %s', 'intersoccer-referral'), number_format($credit_value, 2))) . '</span>';
        echo ' · ';
        echo '<span class="max-redeemable">' . esc_html(sprintf(__('Max: %d pts', 'intersoccer-referral'), $max_redeemable)) . '</span>';
        echo '</p>';

        // Applied confirmation: .applied-amount + .applied-text (existing classes - DO NOT RENAME)
        // TC-REDEEM-02: Add id="intersoccer-points-applied" + data-field="points_applied_confirm"
        // Lane pattern: muted label ("Applied:") + strong/green amount only
        $applied_class = $session_points > 0 ? 'applied-amount applied-amount--visible' : 'applied-amount applied-amount--hidden';
        $applied_text = $session_points > 0
            ? sprintf('%d pts = CHF %s', $session_points, number_format($session_points * $credit_value, 2))
            : '';
        echo '<div class="' . esc_attr($applied_class) . '" id="intersoccer-points-applied" data-field="points_applied_confirm">';
        echo '<span class="applied-icon">✓</span>';
        echo '<span class="applied-label">' . esc_html__('Applied:', 'intersoccer-referral') . '</span>';
        echo '<span class="applied-text">' . esc_html($applied_text) . '</span>';
        echo '</div>';

        echo '</div>'; // .points-details
        echo '</div>'; // .intersoccer-points-redemption
        echo '</div>'; // .intersoccer-points-redemption-wrapper
    }

    /**
     * Validate points redemption on checkout
     */
    public function validate_points_redemption() {
        // Only validate if points usage is enabled
        if (!isset($_POST['intersoccer_use_points']) || $_POST['intersoccer_use_points'] !== 'on') {
            return;
        }

        $points_to_redeem = isset($_POST['intersoccer_points_to_redeem']) ? intval($_POST['intersoccer_points_to_redeem']) : 0;

        if ($points_to_redeem < 0) {
            wc_add_notice(__('Invalid points amount.', 'intersoccer-referral'), 'error');
            return;
        }

        $user_id = get_current_user_id();
        $available_credits = get_user_meta($user_id, 'intersoccer_points_balance', true) ?: 0;

        if ($points_to_redeem > $available_credits) {
            wc_add_notice(__('You don\'t have enough points available.', 'intersoccer-referral'), 'error');
            return;
        }

        $order_cap = InterSoccer_Referral_Eligibility::max_credits_per_order();
        if ($points_to_redeem > $order_cap) {
            wc_add_notice(
                sprintf(
                    /* translators: %d: maximum points on one order */
                    __('You can redeem at most %d points on one order.', 'intersoccer-referral'),
                    $order_cap
                ),
                'error'
            );
            return;
        }

        // Compare to payable + the points fee already on the cart (1 point = 1 CHF).
        // Do not use get_total('edit') alone — it is already reduced by the fee.
        $cart_cap = $this->get_points_cart_cap();

        if ($points_to_redeem > $cart_cap) {
            wc_add_notice(__('Points redemption cannot exceed your cart total.', 'intersoccer-referral'), 'error');
            return;
        }

        // Ensure at least 1 point is being redeemed if checkbox is checked
        if ($points_to_redeem === 0) {
            wc_add_notice(__('Please enter the number of credits to redeem.', 'intersoccer-referral'), 'error');
            return;
        }
    }

    /**
     * Apply points discount to order
     */
    public function apply_points_discount_to_order($order) {
        // Only process if points usage is enabled
        if (!isset($_POST['intersoccer_use_points']) || $_POST['intersoccer_use_points'] !== 'on') {
            return;
        }

        $points_to_redeem = InterSoccer_Referral_Eligibility::clamp_points(
            isset($_POST['intersoccer_points_to_redeem']) ? intval($_POST['intersoccer_points_to_redeem']) : 0
        );

        if ($points_to_redeem > 0) {
            if (is_object($order) && method_exists($order, 'update_meta_data')) {
                $order->update_meta_data('_intersoccer_points_redeemed', $points_to_redeem);
            }

            $session = $this->get_wc_session();
            if ($session) {
                $session->set('intersoccer_points_to_redeem', $points_to_redeem);
            }

            // Add order note
            $order->add_order_note(sprintf(__('Customer redeemed %d referral credits.', 'intersoccer-referral'), $points_to_redeem));

            // Add a fee line item for the discount
            $fee = new WC_Order_Item_Fee();
            $fee->set_name(__('Referral Credits Discount', 'intersoccer-referral'));
            $fee->set_amount(-$points_to_redeem); // Negative amount for discount
            $fee->set_tax_status('none');
            $fee->set_total(-$points_to_redeem);
            $fee->set_total_tax(0);

            // Add the fee to the order
            $order->add_item($fee);

            // Mark the fee as a points redemption fee for hardened detection (issue #36)
            // This must be done after add_item() so the fee has an ID
            $fee->add_meta_data('_intersoccer_points_fee', '1', true);
            $fee->save_meta_data();

            // Recalculate totals
            $order->calculate_totals();
        }
    }

    /**
     * WooCommerce session handle when available (null in wp-admin and other non-checkout contexts).
     *
     * @return object|null
     */
    private function get_wc_session() {
        if (!function_exists('WC')) {
            return null;
        }

        $wc = WC();
        return (is_object($wc) && isset($wc->session) && $wc->session) ? $wc->session : null;
    }

    /**
     * Session points to redeem, always an integer (1 point = 1 CHF).
     *
     * @return int
     */
    private function get_session_points_to_redeem() {
        $session = $this->get_wc_session();
        if (!$session) {
            return 0;
        }

        return InterSoccer_Referral_Eligibility::clamp_points($session->get('intersoccer_points_to_redeem', 0));
    }

    /**
     * Points fee already included in the cart total (absolute CHF).
     *
     * @return float
     */
    private function get_applied_points_fee_amount($cart = null) {
        if ($cart === null && function_exists('WC')) {
            $cart = WC()->cart;
        }
        if (!is_object($cart) || !method_exists($cart, 'get_fees')) {
            return 0.0;
        }

        $fee_label = __('Referral Credits Discount', 'intersoccer-referral');
        foreach ((array) $cart->get_fees() as $fee) {
            if (!is_object($fee) || !isset($fee->name) || $fee->name !== $fee_label) {
                continue;
            }
            $amount = (isset($fee->total) && (float) $fee->total !== 0.0)
                ? (float) $fee->total
                : (isset($fee->amount) ? (float) $fee->amount : 0.0);
            return abs($amount);
        }

        return 0.0;
    }

    /**
     * Max CHF/points redeemable: payable total plus the points fee already
     * included in that total. Do not add session points when the fee is absent
     * (that inflated the cap to 525+403).
     *
     * @return float
     */
    private function get_points_cart_cap($cart = null) {
        if ($cart === null && function_exists('WC')) {
            $cart = WC()->cart;
        }
        $payable = 0.0;
        $subtotal = 0.0;
        if (is_object($cart)) {
            if (method_exists($cart, 'get_total')) {
                $payable = (float) $cart->get_total('edit');
            }
            if (method_exists($cart, 'get_subtotal')) {
                $subtotal = (float) $cart->get_subtotal();
            }
        }
        if ($payable <= 0 && $subtotal > 0) {
            $payable = $subtotal;
        }

        return max(0, $payable + $this->get_applied_points_fee_amount($cart));
    }

    /**
     * Points redeemed via the "Referral Credits Discount" order fee line.
     *
     * @param WC_Order $order
     * @return int
     */
    private function get_referral_credits_discount_points_from_order($order) {
        if (!is_object($order) || !method_exists($order, 'get_items')) {
            return 0;
        }

        $fee_label = __('Referral Credits Discount', 'intersoccer-referral');

        foreach ($order->get_items('fee') as $item) {
            if (!is_object($item) || !method_exists($item, 'get_name')) {
                continue;
            }
            if ($item->get_name() !== $fee_label) {
                continue;
            }
            if (!method_exists($item, 'get_total')) {
                return 0;
            }

            return (int) round(abs((float) $item->get_total()));
        }

        return 0;
    }

    /**
     * Resolve loyalty credits to deduct when an order is marked completed.
     *
     * @param WC_Order $order
     * @return int
     */
    private function resolve_points_to_redeem_on_completion($order) {
        if (!is_object($order) || !method_exists($order, 'get_meta')) {
            return 0;
        }

        if ((int) $order->get_meta('_intersoccer_credits_deducted_on_completion', true) === 1) {
            return 0;
        }

        $from_fee = $this->get_referral_credits_discount_points_from_order($order);
        if ($from_fee > 0) {
            return InterSoccer_Referral_Eligibility::clamp_points($from_fee);
        }

        $from_meta = (int) $order->get_meta('_intersoccer_points_redeemed', true);
        if ($from_meta > 0) {
            return InterSoccer_Referral_Eligibility::clamp_points($from_meta);
        }

        $session = $this->get_wc_session();
        if ($session) {
            return InterSoccer_Referral_Eligibility::clamp_points($session->get('intersoccer_points_to_redeem', 0));
        }

        return 0;
    }

    /**
     * Referral code and coach ID for completion handlers (session + order meta).
     *
     * @param int      $order_id
     * @param WC_Order $order
     * @return array{0: string, 1: int}
     */
    private function resolve_referral_context_for_order($order_id, $order) {
        $referral_code = '';
        $referral_coach_id = 0;

        $session = $this->get_wc_session();
        if ($session) {
            $referral_code = (string) $session->get('intersoccer_applied_referral_code', '');
            $referral_coach_id = (int) $session->get('intersoccer_referral_coach_id', 0);
        }

        if ($referral_code === '' && is_object($order) && method_exists($order, 'get_meta')) {
            $referral_code = (string) $order->get_meta('_intersoccer_referral_code', true);
        }

        if ($referral_coach_id <= 0 && is_object($order) && method_exists($order, 'get_meta')) {
            $referral_coach_id = (int) $order->get_meta('_intersoccer_referring_coach_id', true);
        }

        return [trim($referral_code), $referral_coach_id];
    }

    /**
     * Whether a referral bonus was already stored for this order.
     *
     * @param int $order_id
     * @return bool
     */
    private function referral_reward_already_recorded($order_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'intersoccer_referral_rewards';
        $existing = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE order_id = %d LIMIT 1", (int) $order_id)
        );

        return !empty($existing);
    }

    /**
     * Check whether purchase reward points were already recorded for an order.
     *
     * @param int $order_id
     * @return bool
     */
    private function purchase_reward_already_recorded($order_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'intersoccer_purchase_rewards';
        $existing = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE order_id = %d LIMIT 1", (int) $order_id)
        );

        return !empty($existing);
    }

    /**
     * Deduct points when order is completed
     *
     * @param int           $order_id
     * @param string        $old_status
     * @param string        $new_status
     * @param WC_Order|null $order
     */
    public function deduct_points_on_order_completion($order_id, $old_status, $new_status, $order = null) {
        if ($new_status !== 'completed') {
            return;
        }

        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }
        if (!$order) {
            return;
        }

        $points_to_redeem = $this->resolve_points_to_redeem_on_completion($order);

        if ($points_to_redeem > 0) {
            $user_id = (int) $order->get_customer_id();
            if ($user_id > 0) {
                $points_manager = InterSoccer_Points_Manager::get_instance();
                $current_credits = $points_manager->get_points_balance($user_id);
                $debit = min((int) $points_to_redeem, max(0, $current_credits));
                if ($debit > 0) {
                    // add_points_transaction changes the stored balance by this
                    // amount. It must not write back a balance read earlier.
                    $points_manager->add_points_transaction(
                        $user_id,
                        'points_redemption',
                        -$debit,
                        (int) $order_id,
                        sprintf(
                            __('Redeemed %d points on order #%d', 'intersoccer-referral'),
                            $debit,
                            $order_id
                        )
                    );
                }
                $new_credits = $points_manager->get_points_balance($user_id);

                // Find the fee item for the discount
                $fee_item_id = null;
                if (method_exists($order, 'get_items')) {
                    $fee_label = __('Referral Credits Discount', 'intersoccer-referral');
                    foreach ($order->get_items('fee') as $item_id => $item) {
                        if (is_object($item) && method_exists($item, 'get_name') && $item->get_name() === $fee_label) {
                            $fee_item_id = $item_id;
                            break;
                        }
                    }
                }

                // Record the redemption
                global $wpdb;
                $wpdb->insert(
                    $wpdb->prefix . 'intersoccer_credit_redemptions',
                    [
                        'customer_id' => $user_id,
                        'order_item_id' => $fee_item_id,
                        'credit_amount' => $points_to_redeem,
                        'order_total' => $order->get_total(),
                        'discount_applied' => $points_to_redeem, // 1 point = 1 CHF discount
                        'created_at' => current_time('mysql'),
                    ]
                );

                if (method_exists($order, 'update_meta_data') && method_exists($order, 'save')) {
                    $order->update_meta_data('_intersoccer_credits_deducted_on_completion', 1);
                    $order->update_meta_data('_intersoccer_points_redeemed', $points_to_redeem);
                    $order->save();
                }

                $session = $this->get_wc_session();
                if ($session) {
                    $session->set('intersoccer_points_to_redeem', 0);
                }

                // Add order note
                $order->add_order_note(sprintf(
                    __('Deducted %d credits from customer balance. New balance: %d', 'intersoccer-referral'),
                    $points_to_redeem,
                    $new_credits
                ));
            }
        }

        // Award points to coach for every purchase (uses configured purchase rate)
        $this->award_purchase_points_to_coach($order);

        // Award points to coach for referral code usage (one-time bonus)
        list($referral_code, $referral_coach_id) = $this->resolve_referral_context_for_order($order_id, $order);
        intersoccer_referral_log("Checking referral bonus: code=$referral_code, coach_id=$referral_coach_id");

        if ($referral_code && $referral_coach_id && !$this->referral_reward_already_recorded($order_id)) {
            // Same eligibility window as the commission manager.
            $is_first_completed_order = class_exists('InterSoccer_Commission_Manager')
                && InterSoccer_Commission_Manager::is_customer_first_completed_order(
                    (int) $order->get_customer_id(),
                    (int) $order_id
                );

            if ($is_first_completed_order) {
                intersoccer_referral_log("Awarding referral bonus to coach $referral_coach_id");
                $points_to_award = intersoccer_referral_get_coach_referral_bonus_points();

                if ($points_to_award > 0) {
                // Add the bonus on the stored balance and write the ledger row.
                // A balance read earlier must not be written back.
                $points_manager = InterSoccer_Points_Manager::get_instance();
                $coach_tx = $points_manager->add_points_transaction(
                    (int) $referral_coach_id,
                    'coach_referral_bonus',
                    (int) $points_to_award,
                    (int) $order_id,
                    'Coach first-order referral bonus'
                );
                if ($coach_tx === false) {
                    $new_coach_points = (int) (get_user_meta($referral_coach_id, 'intersoccer_points_balance', true) ?: 0);
                } else {
                    $new_coach_points = (int) $points_manager->get_balance_after_last_transaction();
                }

                // Record the referral reward
                global $wpdb;
                $wpdb->insert(
                    $wpdb->prefix . 'intersoccer_referral_rewards',
                    [
                        'coach_id' => $referral_coach_id,
                        'customer_id' => $order->get_customer_id(),
                        'order_id' => $order_id,
                        'referral_code' => $referral_code,
                        'points_awarded' => $points_to_award,
                        'created_at' => current_time('mysql'),
                    ]
                );

                // Add order note
                $coach_info = get_userdata($referral_coach_id);
                if ($coach_info) {
                    $order->add_order_note(sprintf(
                        __('Awarded %d bonus points to coach %s for referral code usage. New balance: %d', 'intersoccer-referral'),
                        $points_to_award,
                        $coach_info->display_name,
                        $new_coach_points
                    ));
                }

                $session = $this->get_wc_session();
                if ($session) {
                    $session->set('intersoccer_applied_referral_code', null);
                    $session->set('intersoccer_referral_coach_id', null);
                }
                }
            }
        }
    }

    /**
     * Award points to coach for customer purchases (CHF 10 spent = 1 point)
     */
    private function award_purchase_points_to_coach($order) {
        $order_id = (int) $order->get_id();
        if ($this->purchase_reward_already_recorded($order_id)) {
            intersoccer_referral_log("Purchase points already recorded for order {$order_id}");
            return;
        }

        $customer_id = $order->get_customer_id();
        intersoccer_referral_log("Awarding purchase points: customer_id=$customer_id, order_id=" . $order->get_id());

        // Get the customer's preferred coach
        $coach_id = get_user_meta($customer_id, 'intersoccer_preferred_coach', true);
        intersoccer_referral_log("Coach ID for customer $customer_id: $coach_id");

        if (!$coach_id) {
            intersoccer_referral_log("No coach linked to customer $customer_id");
            return; // No linked coach
        }

        // Calculate points to award using configured purchase allocation rules.
        $order_total = max(0, (float) $order->get_total());
        $points_to_award = 0;
        if (class_exists('InterSoccer_Points_Manager')) {
            $points_manager = new InterSoccer_Points_Manager();
            $points_to_award = (int) $points_manager->calculate_points_from_order_total(
                $order_total,
                (int) $coach_id,
                'purchase',
                false
            );
        } else {
            $rate = max(1, (int) get_option('intersoccer_points_rate_customer_purchase', 10));
            $points_to_award = (int) floor($order_total / $rate);
        }
        intersoccer_referral_log("Order total: $order_total, points to award: $points_to_award");

        if ($points_to_award <= 0) {
            intersoccer_referral_log("No points to award for order total $order_total");
            return; // No points to award
        }

        // Add the purchase points on the stored balance so a gift debit is not written back.
        $new_coach_points = InterSoccer_Points_Manager::get_instance()->change_points_balance(
            (int) $coach_id,
            (int) $points_to_award,
            false
        );
        if ($new_coach_points === false) {
            $new_coach_points = (int) (get_user_meta($coach_id, 'intersoccer_points_balance', true) ?: 0);
        }
        intersoccer_referral_log("Updated coach $coach_id points. New balance: $new_coach_points");

        // Record the purchase reward
        global $wpdb;
        $result = $wpdb->insert(
            $wpdb->prefix . 'intersoccer_purchase_rewards',
            [
                'coach_id' => $coach_id,
                'customer_id' => $customer_id,
                'order_id' => $order->get_id(),
                'order_total' => $order_total,
                'points_awarded' => $points_to_award,
                'created_at' => current_time('mysql')
            ]
        );

        if ($result === false) {
            intersoccer_referral_log("Failed to insert purchase reward: " . $wpdb->last_error);
        } else {
            intersoccer_referral_log("Successfully recorded purchase reward for coach $coach_id");
        }

        // Add order note
        $coach_info = get_userdata($coach_id);
        $order->add_order_note(sprintf(__('Awarded %d points to coach %s for customer purchase (CHF %.2f). New balance: %d', 'intersoccer-referral'),
            $points_to_award, $coach_info->display_name, $order_total, $new_coach_points));

        intersoccer_referral_log("Awarded $points_to_award points to coach $coach_id for customer $customer_id purchase of CHF $order_total");
    }

    /**
     * AJAX handler to update points session
     */
    public function update_points_session() {
        check_ajax_referer('intersoccer_checkout_nonce', 'nonce');

        $points_to_redeem = isset($_POST['points_to_redeem']) ? intval($_POST['points_to_redeem']) : 0;

        // Validate points
        if ($points_to_redeem < 0) {
            $points_to_redeem = 0;
        }

        $user_id = get_current_user_id();
        $available_points = get_user_meta($user_id, 'intersoccer_points_balance', true) ?: 0;
        
        // Get cart total to limit redemption
        $cart_total = WC()->cart ? WC()->cart->get_total('edit') : 0;

        intersoccer_referral_log("Points session update - User: $user_id, Requested: $points_to_redeem, Available: $available_points, Cart Total: $cart_total");

        $cart_cap = $this->get_points_cart_cap();

        // Limit to available points, the cart, and the per-order cap. Ignore a higher posted amount.
        $points_to_redeem = (int) min(
            $points_to_redeem,
            (int) $available_points,
            (int) floor($cart_cap),
            InterSoccer_Referral_Eligibility::max_credits_per_order()
        );

        // Update session
        WC()->session->set('intersoccer_points_to_redeem', $points_to_redeem);

        wp_send_json_success([
            'points_to_redeem' => $points_to_redeem,
            'discount_amount' => $points_to_redeem
        ]);
    }

    public function apply_referral_code_ajax() {
        check_ajax_referer('intersoccer_checkout_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Must be logged in to apply referral code', 'intersoccer-referral')]);
        }

        $referral_code = sanitize_text_field($_POST['referral_code'] ?? '');
        $result = $this->apply_coach_referral_code_internal($referral_code, [
            'recalculate' => true,
            'context' => 'ajax'
        ]);

        if (!$result['success']) {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success([
            'message' => $result['message'],
            'coach_name' => $result['coach_name'],
            'discount_amount' => $result['discount_amount']
        ]);
    }

    /**
     * AJAX: clear any referral code currently applied to the checkout session.
     * This allows the customer to replace a previously auto-applied referral code
     * (e.g., a customer/friend code) with a different one (e.g., a coach code).
     */
    public function clear_referral_code_ajax() {
        check_ajax_referer('intersoccer_checkout_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Must be logged in.', 'intersoccer-referral')]);
        }

        if (!function_exists('WC') || !WC()->session) {
            wp_send_json_error(['message' => __('Session not available. Please refresh the page.', 'intersoccer-referral')]);
        }

        $session = WC()->session;

        // Clear all referral-related session keys
        foreach ([
            'intersoccer_applied_referral_code',
            'intersoccer_referral',
            'intersoccer_referral_coach_id',
            'coach_referral_code',
            'customer_referral_code',
            'intersoccer_first_order_discount_available',
            'intersoccer_referral_status_message',
        ] as $key) {
            $session->set($key, null);
        }

        // Expire the referral cookie so it cannot auto-apply on the next page load
        $cookie_path   = defined('COOKIEPATH')    ? COOKIEPATH    : '/';
        $cookie_domain = defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '';
        setcookie('intersoccer_referral', '', time() - 3600, $cookie_path, $cookie_domain, is_ssl(), true);

        if (WC()->cart) {
            WC()->cart->calculate_totals();
            WC()->cart->set_session();
        }

        wp_send_json_success(['message' => __('Referral code removed.', 'intersoccer-referral')]);
    }

    /**
     * Debit redeemed points when the classic checkout creates the order.
     *
     * @param int           $order_id
     * @param array         $posted_data
     * @param WC_Order|null $order
     */
    public function debit_points_for_new_order($order_id, $posted_data = null, $order = null) {
        if (!$order && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
        }
        $this->debit_redeemed_points_now($order_id, $order);
    }

    /**
     * Debit redeemed points when the Store API checkout creates the order.
     *
     * @param WC_Order $order
     */
    public function debit_points_for_store_api_order($order) {
        $order_id = (is_object($order) && method_exists($order, 'get_id')) ? (int) $order->get_id() : 0;
        $this->debit_redeemed_points_now($order_id, $order);
    }

    /**
     * Take the points off the balance in the customer's request and clear the session key.
     *
     * @param int           $order_id
     * @param WC_Order|null $order
     */
    private function debit_redeemed_points_now($order_id, $order) {
        if (!is_object($order) || !method_exists($order, 'get_meta')) {
            return;
        }

        if ((int) $order->get_meta('_intersoccer_credits_deducted_on_completion', true) === 1) {
            $this->clear_points_redemption_session();
            return;
        }

        $points = (int) $this->resolve_points_to_redeem_on_completion($order);
        if ($points <= 0) {
            $points = $this->get_session_points_to_redeem();
        }
        if ($points <= 0) {
            $this->clear_points_redemption_session();
            return;
        }

        $user_id = method_exists($order, 'get_customer_id') ? (int) $order->get_customer_id() : 0;
        $debit = 0;
        if ($user_id > 0 && class_exists('InterSoccer_Points_Manager')) {
            $points_manager = InterSoccer_Points_Manager::get_instance();
            $balance = max(0, (int) $points_manager->get_points_balance($user_id));
            $debit = min((int) $points, $balance);
            if ($debit > 0) {
                $points_manager->add_points_transaction(
                    $user_id,
                    'points_redemption',
                    -$debit,
                    (int) $order_id,
                    sprintf(
                        __('Redeemed %d points on order #%d', 'intersoccer-referral'),
                        $debit,
                        (int) $order_id
                    )
                );
            }
        }

        if (method_exists($order, 'update_meta_data')) {
            $order->update_meta_data('_intersoccer_credits_deducted_on_completion', 1);
            $order->update_meta_data('_intersoccer_points_redeemed', $debit);
            if (method_exists($order, 'save')) {
                $order->save();
            }
        }

        $this->clear_points_redemption_session();
    }

    /**
     * Clear the points amount stored on the customer's checkout session.
     */
    private function clear_points_redemption_session() {
        $session = $this->get_wc_session();
        if ($session) {
            $session->set('intersoccer_points_to_redeem', 0);
        }
    }

    /**
     * Check if the current request is a WooCommerce Store API request.
     *
     * Store API is used by the WooCommerce Blocks checkout and by Stripe's
     * express checkout (Apple Pay / Google Pay) payment-request element.
     *
     * @return bool
     */
    public function is_store_api_request() {
        if (function_exists('WC') && method_exists(WC(), 'is_store_api_request')) {
            return WC()->is_store_api_request();
        }

        if (empty($_SERVER['REQUEST_URI'])) {
            return false;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $rest_prefix = function_exists('rest_get_url_prefix') ? trailingslashit(rest_get_url_prefix()) : 'wp-json/';
        return false !== strpos($request_uri, $rest_prefix . 'wc/store/');
    }

    /**
     * Determine if the current request is a valid checkout context for applying
     * loyalty-points discounts.
     *
     * Recognized contexts:
     *  1. Classic checkout page (is_checkout()).
     *  2. Classic AJAX update_order_review.
     *  3. Store API cart / checkout requests (used by Blocks checkout and Stripe
     *     express checkout: Apple Pay, Google Pay).
     *
     * Excludes: Admin, unrelated REST API calls, cron, CLI.
     *
     * @return bool
     */
    public function is_points_discount_context() {
        if (function_exists('is_checkout') && is_checkout()) {
            return true;
        }

        if (wp_doing_ajax() && isset($_REQUEST['wc-ajax'])) {
            $ajax_action = sanitize_text_field(wp_unslash($_REQUEST['wc-ajax']));
            if ($ajax_action === 'update_order_review') {
                return true;
            }
        }

        if ($this->is_store_api_request()) {
            return true;
        }

        return false;
    }

    /**
     * Apply points discount to cart total
     */
    public function apply_points_discount_as_fee($cart) {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }

        if (!function_exists('WC') || !WC()->session) {
            return;
        }

        $session = WC()->session;

        // Apply referral code discount only for first purchase
        $referral_code = $session->get('intersoccer_applied_referral_code');
        $current_user_id = get_current_user_id();
        $eligible_for_discount = false;
        if ($referral_code) {
            $discount_eligibility = $this->first_order_discount_eligibility($current_user_id);
            $eligible_for_discount = !empty($discount_eligibility['eligible']);
        }

        if ($referral_code && $eligible_for_discount) {
            $cart_subtotal = method_exists($cart, 'get_subtotal') ? (float) $cart->get_subtotal() : 0;
            $discount_value = $this->calculate_first_order_referral_discount($cart_subtotal);
            $discount_amount = $discount_value > 0 ? -$discount_value : 0;
            if ($discount_amount < 0) {
                $cart->add_fee(__('Referral Discount', 'intersoccer-referral'), $discount_amount, true, '');

                // Mark that we applied the first-order discount during this checkout attempt.
                // This is later copied to the order meta in maybe_mark_first_order_discount_on_order().
                $session->set('intersoccer_first_order_discount_pending', 'yes');
                $session->set('intersoccer_first_order_discount_code', strtoupper((string) $referral_code));
                $session->set('intersoccer_first_order_discount_amount', $discount_value);

                if (defined('WP_DEBUG') && WP_DEBUG) {
                    intersoccer_referral_log("InterSoccer Referral: Applying first-order referral discount - user=$current_user_id, code=$referral_code, discount=$discount_amount");
                }
            }
        } elseif ($referral_code && defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_referral_log("InterSoccer Referral: Skipping referral discount - user=$current_user_id, code=$referral_code, eligible=" . ($eligible_for_discount ? 'yes' : 'no'));
        }

        // Apply points discount. The posted session value is clamped here; the cart
        // does not trust it. This also covers Blocks and express checkout, which
        // reach this fee through is_points_discount_context().
        $raw_points = max(0, (int) $session->get('intersoccer_points_to_redeem', 0));
        $points_to_redeem = InterSoccer_Referral_Eligibility::clamp_points($raw_points);
        $is_checkout_context = $this->is_points_discount_context();

        $user_id = (int) get_current_user_id();
        if ($points_to_redeem > 0) {
            $balance = 0;
            if ($user_id > 0 && class_exists('InterSoccer_Points_Manager')) {
                $balance = max(0, (int) InterSoccer_Points_Manager::get_instance()->get_points_balance($user_id));
            }
            $cart_cap = (int) floor($this->get_points_cart_cap($cart));
            $points_to_redeem = (int) min($points_to_redeem, $balance, $cart_cap);
        }
        if ($points_to_redeem !== $raw_points) {
            $session->set('intersoccer_points_to_redeem', $points_to_redeem);
        }

        if ($is_checkout_context && $points_to_redeem > 0) {
            $discount_amount = -$points_to_redeem; // Negative fee for discount
            $cart->add_fee(__('Referral Credits Discount', 'intersoccer-referral'), $discount_amount, true, '');
            
            // Debug logging (only in debug mode to prevent excessive disk I/O)
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_referral_log("InterSoccer Referral: Applying points discount as fee - points=$points_to_redeem, discount=$discount_amount");
            }
        }
    }

    /**
     * First-order discount uses the shared eligibility window, not "never ordered".
     *
     * The consumed user-meta flag is still written when an order succeeds. It is
     * not a permanent lock: a later order outside the window is eligible again.
     *
     * @param int $user_id
     * @return bool
     */
    private function customer_is_eligible_for_first_order_discount($user_id) {
        $eligibility = $this->first_order_discount_eligibility($user_id);

        return !empty($eligibility['eligible']);
    }

    /**
     * @param int $user_id
     * @return array{eligible:bool,reason:string,lookback_months:int}
     */
    private function first_order_discount_eligibility($user_id) {
        $lookback_months = (int) get_option('intersoccer_referral_eligibility_months', InterSoccer_Referral_Eligibility::DEFAULT_LOOKBACK_MONTHS);
        if (empty($user_id) || !is_user_logged_in()) {
            return [
                'eligible' => false,
                'reason' => 'not_logged_in',
                'lookback_months' => $lookback_months,
            ];
        }

        $email = InterSoccer_Referral_Eligibility::email_for_customer((int) $user_id);

        return InterSoccer_Referral_Eligibility::evaluate((int) $user_id, 0, $email);
    }

    /**
     * Checkout copy when the window blocks the first-time discount.
     *
     * The same window blocks referral credit, so this must not promise it.
     *
     * @param string $name
     * @param int    $lookback_months
     * @param bool   $for_coach
     * @param string $reason
     * @return string
     */
    private function referral_code_saved_without_discount_message($name, $lookback_months, $for_coach, $reason) {
        $lookback_months = max(0, (int) $lookback_months);
        if ($reason === 'recent_purchase') {
            if ($for_coach) {
                return sprintf(
                    /* translators: 1: number of months, 2: coach name */
                    __('Referral code saved. You have ordered within the last %1$d months, so the first-time discount does not apply and coach %2$s does not receive credit on this order.', 'intersoccer-referral'),
                    $lookback_months,
                    $name
                );
            }

            return sprintf(
                /* translators: 1: number of months, 2: friend's name */
                __('Referral code saved. You have ordered within the last %1$d months, so the first-time discount does not apply and %2$s does not earn points on this order.', 'intersoccer-referral'),
                $lookback_months,
                $name
            );
        }

        return __('Referral code saved. The first-time discount is not available on this order.', 'intersoccer-referral');
    }

    /**
     * Percentage off first order when a referral code is applied (default 10%).
     */
    private function get_first_order_referral_discount_percent() {
        $percent = (float) get_option('intersoccer_new_customer_discount', 10);
        return max(0, min(100, $percent));
    }

    /**
     * Calculate first-order referral discount from cart subtotal.
     */
    private function calculate_first_order_referral_discount($cart_subtotal) {
        $subtotal = max(0, (float) $cart_subtotal);
        $percent = $this->get_first_order_referral_discount_percent();
        return round($subtotal * ($percent / 100), 2);
    }

    /**
     * If the first-order discount was applied in cart fees, copy a marker to the order.
     * This lets us \"consume\" the one-time benefit only when the order reaches a successful status.
     *
     * @param WC_Order $order
     * @param array    $data
     * @return void
     */
    public function maybe_mark_first_order_discount_on_order($order, $data) {
        if (!function_exists('WC') || !WC()->session) {
            return;
        }

        $session = WC()->session;
        $pending = $session->get('intersoccer_first_order_discount_pending');
        if ($pending !== 'yes') {
            return;
        }

        if (!is_object($order) || !method_exists($order, 'update_meta_data')) {
            return;
        }

        $code = strtoupper((string) $session->get('intersoccer_first_order_discount_code'));
        $amount = (float) $session->get('intersoccer_first_order_discount_amount', 0);

        $order->update_meta_data('_intersoccer_first_order_discount_applied', 1);
        $order->update_meta_data('_intersoccer_first_order_discount_code', $code);
        $order->update_meta_data('_intersoccer_first_order_discount_amount', $amount);
        $order->update_meta_data('_intersoccer_first_order_discount_applied_at', current_time('mysql'));

        // Mark the fee item itself with meta for reliable identification (WPML-safe)
        $this->mark_first_order_discount_fee_item($order, $amount);

        // Clear pending markers; if payment fails/cancels, a later attempt can still apply again
        // because we only \"consume\" on a successful order status.
        $session->set('intersoccer_first_order_discount_pending', 'no');
    }

    /**
     * Mark the first-order referral discount fee item with meta for reliable identification.
     *
     * This allows the ROI calculator to identify the fee without depending on translated
     * display strings (WPML-safe).
     *
     * Identification priority (match name first, amount only as fallback):
     * 1. Exact name match: 'Referral Discount' (translated via text domain)
     * 2. WPML fallback names: FR/DE translations for older orders or WPML sites
     * 3. Amount match: Only as last resort when no name matches
     *
     * Meta is added via add_meta_data() without calling save_meta_data() separately -
     * WooCommerce saves order item meta when the order is saved during checkout.
     *
     * @param WC_Order $order  The order being created
     * @param float    $amount The discount amount (positive)
     * @return void
     */
    private function mark_first_order_discount_fee_item($order, $amount) {
        if (!is_object($order) || !method_exists($order, 'get_items') || $amount <= 0) {
            return;
        }

        $fee_labels = [
            __('Referral Discount', 'intersoccer-referral'),
            'Referral Discount',
            'Réduction de parrainage',
            'Empfehlungsrabatt',
        ];
        $expected_total = -$amount;

        $fee_by_name = null;
        $fee_by_amount = null;

        foreach ($order->get_items('fee') as $fee) {
            if (!is_object($fee) || !method_exists($fee, 'get_name') || !method_exists($fee, 'get_total')) {
                continue;
            }

            $fee_name = $fee->get_name();
            $fee_total = (float) $fee->get_total();

            foreach ($fee_labels as $label) {
                if ($fee_name === $label) {
                    $fee_by_name = $fee;
                    break 2;
                }
            }

            if ($fee_by_amount === null && abs($fee_total - $expected_total) < 0.01) {
                $fee_by_amount = $fee;
            }
        }

        $target_fee = $fee_by_name ?? $fee_by_amount;

        if ($target_fee && method_exists($target_fee, 'add_meta_data')) {
            $target_fee->add_meta_data('_intersoccer_referral_discount_fee', '1', true);
        }
    }

    /**
     * Mark points redemption fee items with meta for hardened commission exclusion detection.
     *
     * When cart fees are converted to order item fees, this callback adds `_intersoccer_points_fee`
     * meta to the fee item so that `InterSoccer_Commission_Manager::is_points_redemption_fee()`
     * can reliably identify it without depending on translated display strings (issue #36).
     *
     * @param WC_Order $order The order being created
     * @param array    $data  Checkout form data
     * @return void
     */
    public function mark_points_redemption_fee_on_order($order, $data) {
        $session = $this->get_wc_session();
        if (!$session) {
            return;
        }

        $points_to_redeem = $this->get_session_points_to_redeem();
        if ($points_to_redeem <= 0) {
            return;
        }

        if (!is_object($order) || !method_exists($order, 'get_items')) {
            return;
        }

        // Store points redeemed in order meta for commission calculation (§9.7 oracle)
        if (method_exists($order, 'update_meta_data')) {
            $order->update_meta_data('_intersoccer_points_redeemed', $points_to_redeem);
        }

        // Find the points fee item by matching the expected discount amount
        $fee_label = __('Referral Credits Discount', 'intersoccer-referral');
        foreach ($order->get_items('fee') as $fee) {
            if (!is_object($fee) || !method_exists($fee, 'get_name') || !method_exists($fee, 'get_total')) {
                continue;
            }

            $fee_name = $fee->get_name();
            $fee_total = (float) $fee->get_total();

            // Match by name or by amount correlation
            $name_matches = ($fee_name === $fee_label);
            $amount_matches = (abs($fee_total + $points_to_redeem) < 0.01);

            if ($name_matches || $amount_matches) {
                if (method_exists($fee, 'add_meta_data') && method_exists($fee, 'save_meta_data')) {
                    $fee->add_meta_data('_intersoccer_points_fee', '1', true);
                    $fee->save_meta_data();
                }
                break; // Only one points fee per order
            }
        }
    }

    /**
     * Consume the first-order discount only once the order becomes successful.
     *
     * Policy: first successful order is when status reaches processing, on-hold, or completed.
     * If an order fails/cancels before success, the customer can receive the discount again later.
     *
     * @param int         $order_id
     * @param string      $old_status
     * @param string      $new_status
     * @param WC_Order|null $order
     * @return void
     */
    public function maybe_consume_first_order_discount($order_id, $old_status, $new_status, $order = null) {
        $normalized = ltrim((string) $new_status, 'wc-');
        if (!in_array($normalized, ['processing', 'on-hold', 'completed'], true)) {
            return;
        }

        if (!$order || !is_object($order)) {
            $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        }

        if (!$order || !method_exists($order, 'get_customer_id') || !method_exists($order, 'get_meta')) {
            return;
        }

        $applied = $order->get_meta('_intersoccer_first_order_discount_applied', true);
        if (empty($applied)) {
            return;
        }

        $customer_id = (int) $order->get_customer_id();
        if ($customer_id <= 0) {
            return;
        }

        update_user_meta($customer_id, 'intersoccer_first_order_discount_consumed', 1);
        update_user_meta($customer_id, 'intersoccer_first_order_discount_consumed_order_id', (int) $order_id);
        update_user_meta($customer_id, 'intersoccer_first_order_discount_consumed_at', current_time('mysql'));
    }

    private function get_checkout_referral_context() {
        $context = [
            'prefill_code' => '',
            'applied_code' => '',
            'auto_apply' => false,
            'source' => 'none'
        ];

        if (function_exists('WC') && WC()->session) {
            $session = WC()->session;
            $session_payload = $session->get('intersoccer_referral');
            $context['prefill_code'] = $this->normalize_referral_code_source($session_payload);
            $context['applied_code'] = $this->normalize_referral_code_source(
                $session->get('intersoccer_applied_referral_code')
            );
            if (!empty($context['prefill_code'])) {
                $context['source'] = 'session';
            }
            $context['status_message'] = $session->get('intersoccer_referral_status_message');
        }

        if (empty($context['prefill_code']) && isset($_COOKIE['intersoccer_referral'])) {
            $context['prefill_code'] = $this->normalize_referral_code_source($_COOKIE['intersoccer_referral']);
            if (!empty($context['prefill_code'])) {
                $context['source'] = 'cookie';
            }
        }

        if (!empty($context['applied_code'])) {
            $context['prefill_code'] = $context['applied_code'];
        } elseif (!empty($context['prefill_code'])) {
            $context['auto_apply'] = true;
        }

        if ($context['auto_apply'] && !empty($context['prefill_code'])) {
            $autoAppliedKey = 'intersoccer_referral_auto_applied_' . md5($context['prefill_code']);
            $session_applied = (function_exists('WC') && WC()->session) ? WC()->session->get($autoAppliedKey) : null;

            if (!$session_applied) {
                $result = $this->apply_coach_referral_code_internal($context['prefill_code'], [
                    'recalculate' => true,
                    'context' => 'auto-apply',
                    'silent' => true
                ]);

                if ($result['success']) {
                    $context['applied_code'] = strtoupper($context['prefill_code']);
                    $context['prefill_code'] = $context['applied_code'];
                    $context['auto_apply'] = false;
                    $context['status_message'] = $result['message'];

                    if (function_exists('WC') && WC()->session) {
                        WC()->session->set('intersoccer_referral_status_message', $result['message']);
                        WC()->session->set($autoAppliedKey, time());
                    }
                }
            }
        }

        return $context;
    }

    private function normalize_referral_code_source($source) {
        if (empty($source)) {
            return '';
        }

        if (is_array($source)) {
            return strtoupper(sanitize_text_field($source['code'] ?? ''));
        }

        if (is_string($source)) {
            $decoded = json_decode(stripslashes($source), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->normalize_referral_code_source($decoded);
            }

            return strtoupper(sanitize_text_field($source));
        }

        return '';
    }

    private function apply_coach_referral_code_internal($referral_code, array $args = []) {
        $defaults = [
            'recalculate' => false,
            'context' => 'manual',
            'silent' => false,
        ];

        $args = array_merge($defaults, $args);
        $referral_code = strtoupper(trim($referral_code));

        if ($referral_code === '') {
            return [
                'success' => false,
                'message' => __('Please enter a referral code.', 'intersoccer-referral')
            ];
        }

        if (!is_user_logged_in()) {
            return [
                'success' => false,
                'message' => __('Please log in before applying a referral code.', 'intersoccer-referral')
            ];
        }

        if (!function_exists('WC') || !WC()->session) {
            return [
                'success' => false,
                'message' => __('Unable to access your checkout session. Please refresh and try again.', 'intersoccer-referral')
            ];
        }

        $session = WC()->session;

        $existing_applied_code = strtoupper((string) $session->get('intersoccer_applied_referral_code'));
        if ($existing_applied_code && $existing_applied_code !== $referral_code) {
            do_action('intersoccer_referral_code_invalid', $referral_code, 'code_already_applied');
            return [
                'success' => false,
                'message' => __('A different referral code is already applied to this order.', 'intersoccer-referral')
            ];
        }

        $customer_referral_code = strtoupper((string) $session->get('customer_referral_code'));
        $partner_referral_code = strtoupper((string) $session->get('partner_referral_code'));
        $influencer_referral_code = strtoupper((string) $session->get('influencer_referral_code'));
        $affiliate_referral_code = strtoupper((string) $session->get('affiliate_referral_code'));
        $existing_coach_session_code = strtoupper((string) $session->get('coach_referral_code'));

        $conflicts = [];
        if ($customer_referral_code && $customer_referral_code !== $referral_code) {
            $conflicts[] = __('friend referral code', 'intersoccer-referral');
        }
        if ($partner_referral_code) {
            $conflicts[] = __('partner referral code', 'intersoccer-referral');
        }
        if ($influencer_referral_code) {
            $conflicts[] = __('influencer referral code', 'intersoccer-referral');
        }
        if ($affiliate_referral_code) {
            $conflicts[] = __('affiliate referral code', 'intersoccer-referral');
        }
        if ($existing_coach_session_code && $existing_coach_session_code !== $referral_code) {
            $conflicts[] = __('a different coach referral code', 'intersoccer-referral');
        }

        if (!empty($conflicts)) {
            return [
                'success' => false,
                'message' => sprintf(
                    __('Another referral code is already applied (%s). Please remove it before using a coach code.', 'intersoccer-referral'),
                    implode(', ', $conflicts)
                )
            ];
        }

        $coaches = get_users([
            'role' => 'coach',
            'meta_key' => 'referral_code',
            'meta_value' => $referral_code,
            'number' => 1
        ]);

        if (!empty($coaches)) {
            $coach = $coaches[0];
            $coach_name = trim(($coach->first_name ?? '') . ' ' . ($coach->last_name ?? ''));
            if ($coach_name === '') {
                $coach_name = $coach->display_name;
            }

            $current_user_id = get_current_user_id();
            if ((int) $coach->ID === (int) $current_user_id) {
                do_action('intersoccer_referral_code_invalid', $referral_code, 'self_referral');
                return [
                    'success' => false,
                    'message' => __('You cannot use your own referral code.', 'intersoccer-referral')
                ];
            }

            $session->set('intersoccer_applied_referral_code', $referral_code);
            $session->set('intersoccer_referral_coach_id', $coach->ID);
            $session->set('coach_referral_code', $referral_code);
            $session->set('intersoccer_referral', ['code' => $referral_code, 'event_id' => null, 'coach_event_id' => null, 'set_at' => time()]);

            $discount_eligibility = $this->first_order_discount_eligibility($current_user_id);
            $eligible_for_discount = !empty($discount_eligibility['eligible']);

            if ($eligible_for_discount) {
                $status_message = sprintf(
                    __('Referral code applied! You will receive a discount from coach %s.', 'intersoccer-referral'),
                    $coach_name
                );
            } else {
                $status_message = $this->referral_code_saved_without_discount_message(
                    $coach_name,
                    (int) ($discount_eligibility['lookback_months'] ?? 18),
                    true,
                    (string) ($discount_eligibility['reason'] ?? '')
                );
            }

            $session->set('intersoccer_referral_status_message', $status_message);
            $session->set('intersoccer_first_order_discount_available', $eligible_for_discount ? 'yes' : 'no');

            update_user_meta(get_current_user_id(), 'intersoccer_preferred_coach', $coach->ID);

            if (!empty($args['recalculate']) && WC()->cart) {
                WC()->cart->calculate_totals();
                WC()->cart->set_session();
            }

            do_action('intersoccer_referral_code_used', $referral_code, get_current_user_id(), $coach->ID);

            $ajax_cart_subtotal = (WC()->cart && method_exists(WC()->cart, 'get_subtotal')) ? (float) WC()->cart->get_subtotal() : 0;
            $ajax_discount_amount = $eligible_for_discount
                ? $this->calculate_first_order_referral_discount($ajax_cart_subtotal)
                : 0;
            return [
                'success' => true,
                'message' => $status_message,
                'coach_name' => $coach_name,
                'discount_amount' => $ajax_discount_amount
            ];
        }

        // Customer referral code (friend referral): lookup by intersoccer_customer_referral_code
        $customers_by_code = get_users([
            'meta_key' => 'intersoccer_customer_referral_code',
            'meta_value' => $referral_code,
            'number' => 1
        ]);
        if (empty($customers_by_code)) {
            $customers_by_code = get_users([
                'meta_key' => 'intersoccer_customer_referral_code',
                'meta_value' => strtolower($referral_code),
                'number' => 1
            ]);
        }

        if (!empty($customers_by_code)) {
            $referrer_customer = $customers_by_code[0];
            $referrer_name = trim(($referrer_customer->first_name ?? '') . ' ' . ($referrer_customer->last_name ?? ''));
            if ($referrer_name === '') {
                $referrer_name = $referrer_customer->display_name;
            }

            $current_user_id = get_current_user_id();
            if ((int) $referrer_customer->ID === (int) $current_user_id) {
                do_action('intersoccer_referral_code_invalid', $referral_code, 'self_referral');
                return [
                    'success' => false,
                    'message' => __('You cannot use your own referral code.', 'intersoccer-referral')
                ];
            }

            $session->set('intersoccer_applied_referral_code', $referral_code);
            $session->set('intersoccer_referral', ['code' => $referral_code, 'event_id' => null, 'coach_event_id' => null, 'set_at' => time()]);
            $discount_eligibility = $this->first_order_discount_eligibility($current_user_id);
            $eligible_for_discount = !empty($discount_eligibility['eligible']);

            if ($eligible_for_discount) {
                $status_message = sprintf(
                    /* translators: %s: referring friend's name */
                    __('Referral code applied! You will receive a discount. Your friend %s will earn points on what you pay, after discounts and credits.', 'intersoccer-referral'),
                    $referrer_name
                );
            } else {
                $status_message = $this->referral_code_saved_without_discount_message(
                    $referrer_name,
                    (int) ($discount_eligibility['lookback_months'] ?? 18),
                    false,
                    (string) ($discount_eligibility['reason'] ?? '')
                );
            }

            $session->set('intersoccer_referral_status_message', $status_message);
            $session->set('intersoccer_first_order_discount_available', $eligible_for_discount ? 'yes' : 'no');

            if (!empty($args['recalculate']) && WC()->cart) {
                WC()->cart->calculate_totals();
                WC()->cart->set_session();
            }

            do_action('intersoccer_referral_code_used', $referral_code, get_current_user_id(), $referrer_customer->ID);

            $ajax_cart_subtotal = (WC()->cart && method_exists(WC()->cart, 'get_subtotal')) ? (float) WC()->cart->get_subtotal() : 0;
            $ajax_discount_amount = $eligible_for_discount
                ? $this->calculate_first_order_referral_discount($ajax_cart_subtotal)
                : 0;
            return [
                'success' => true,
                'message' => $status_message,
                'coach_name' => $referrer_name,
                'discount_amount' => $ajax_discount_amount
            ];
        }

        do_action('intersoccer_referral_code_invalid', $referral_code, 'code_not_found');
        return [
            'success' => false,
            'message' => __('Invalid referral code.', 'intersoccer-referral')
        ];
    }
}