<?php
/**
 * Bootstrap for PHPUnit tests
 */

if (!defined('INTERSOCCER_PHPUNIT')) {
    define('INTERSOCCER_PHPUNIT', true);
}

// Define WordPress constants for testing
if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
define('WP_PLUGIN_DIR', dirname(__DIR__));
define('WP_CONTENT_DIR', dirname(WP_PLUGIN_DIR));

if (!defined('MINUTE_IN_SECONDS')) {
    define('MINUTE_IN_SECONDS', 60);
}

if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}

if (!defined('YEAR_IN_SECONDS')) {
    define('YEAR_IN_SECONDS', DAY_IN_SECONDS * 365);
}

if (!defined('WEEK_IN_SECONDS')) {
    define('WEEK_IN_SECONDS', DAY_IN_SECONDS * 7);
}

if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
        global $mock_wp_action_callbacks;
        if (array_key_exists('intersoccer_track_wp_actions', $GLOBALS) && $GLOBALS['intersoccer_track_wp_actions']) {
            if (!is_array($mock_wp_action_callbacks)) {
                $mock_wp_action_callbacks = [];
            }
            if (!isset($mock_wp_action_callbacks[$hook])) {
                $mock_wp_action_callbacks[$hook] = [];
            }
            $mock_wp_action_callbacks[$hook][] = [
                'callback' => $callback,
                'priority' => (int) $priority,
                'accepted_args' => (int) $accepted_args,
            ];
        }
        return true;
    }
}

if (!function_exists('has_action')) {
    function has_action($hook, $callback = false) {
        global $mock_wp_action_callbacks;
        if (!is_array($mock_wp_action_callbacks) || !isset($mock_wp_action_callbacks[$hook])) {
            return false;
        }
        if ($callback === false) {
            return count($mock_wp_action_callbacks[$hook]) > 0;
        }
        foreach ($mock_wp_action_callbacks[$hook] as $entry) {
            if ($entry['callback'] === $callback) {
                return $entry['priority'];
            }
        }
        return false;
    }
}

if (!function_exists('add_shortcode')) {
    function add_shortcode($tag, $callback) {
        global $mock_shortcodes;
        if (!is_array($mock_shortcodes)) {
            $mock_shortcodes = [];
        }
        $mock_shortcodes[$tag] = $callback;
        return true;
    }
}

if (!function_exists('current_user_can')) {
    function current_user_can($capability) {
        global $mock_user_capabilities;
        if (is_array($mock_user_capabilities) && array_key_exists($capability, $mock_user_capabilities)) {
            return (bool) $mock_user_capabilities[$capability];
        }
        return true;
    }
}

if (!function_exists('is_account_page')) {
    function is_account_page() {
        global $mock_is_account_page;
        return (bool) ($mock_is_account_page ?? false);
    }
}

if (!function_exists('get_avatar')) {
    function get_avatar($id_or_email, $size = 96, $default = '', $alt = '', $args = null) {
        return '<img src="https://example.com/avatar.jpg" width="' . (int) $size . '" alt="" />';
    }
}

if (!function_exists('human_time_diff')) {
    function human_time_diff($from, $to = null) {
        if ($to === null) {
            $to = time();
        }
        $diff = abs((int) $to - (int) $from);
        $days = (int) floor($diff / DAY_IN_SECONDS);
        return $days . ' days';
    }
}

if (!function_exists('get_query_var')) {
    function get_query_var($var, $default = false) {
        global $mock_query_vars;
        if (!is_array($mock_query_vars) || !array_key_exists($var, $mock_query_vars)) {
            return $default;
        }
        return $mock_query_vars[$var];
    }
}

if (!function_exists('wp_debug_backtrace_summary')) {
    function wp_debug_backtrace_summary() {
        global $mock_backtrace_summary;
        return $mock_backtrace_summary ?? '';
    }
}

if (!function_exists('maybe_unserialize')) {
    function maybe_unserialize($data) {
        if (is_serialized($data)) {
            return @unserialize(trim($data));
        }
        return $data;
    }
}

if (!function_exists('is_serialized')) {
    function is_serialized($data, $strict = true) {
        if (!is_string($data)) {
            return false;
        }
        $data = trim($data);
        if ('N;' === $data) {
            return true;
        }
        if (strlen($data) < 4) {
            return false;
        }
        if (':' !== $data[1]) {
            return false;
        }
        if ($strict) {
            $lastc = substr($data, -1);
            if (';' !== $lastc && '}' !== $lastc) {
                return false;
            }
        } else {
            $semicolon = strpos($data, ';');
            $brace = strpos($data, '}');
            if (false === $semicolon && false === $brace) {
                return false;
            }
            if (false !== $semicolon && $semicolon < 3) {
                return false;
            }
            if (false !== $brace && $brace < 4) {
                return false;
            }
        }
        $token = $data[0];
        switch ($token) {
            case 's':
                if ($strict) {
                    if ('"' !== substr($data, -2, 1)) {
                        return false;
                    }
                } elseif (false === strpos($data, '"')) {
                    return false;
                }
                // Fall through
            case 'a':
            case 'O':
            case 'E':
                return (bool) preg_match("/^{$token}:[0-9]+:/s", $data);
            case 'b':
            case 'i':
            case 'd':
                $end = $strict ? '$' : '';
                return (bool) preg_match("/^{$token}:[0-9.E+-]+;{$end}/", $data);
        }
        return false;
    }
}

if (!function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = []) {
        if (is_object($args)) {
            $parsed_args = get_object_vars($args);
        } elseif (is_array($args)) {
            $parsed_args = &$args;
        } else {
            parse_str($args, $parsed_args);
        }
        if (is_array($defaults) && $defaults) {
            return array_merge($defaults, $parsed_args);
        }
        return $parsed_args;
    }
}

if (!function_exists('delete_user_meta')) {
    function delete_user_meta($user_id, $meta_key, $meta_value = '') {
        global $mock_user_meta;
        if (!isset($mock_user_meta[$user_id]) || !array_key_exists($meta_key, $mock_user_meta[$user_id])) {
            return false;
        }
        unset($mock_user_meta[$user_id][$meta_key]);
        return true;
    }
}

if (!function_exists('intersoccer_referral_system')) {
    function intersoccer_referral_system() {
        static $instance = null;
        if ($instance === null) {
            $instance = new class {
                public function get_dashboard() {
                    if (!class_exists('InterSoccer_Dashboard')) {
                        require_once __DIR__ . '/../includes/class-dashboard.php';
                    }
                    return new InterSoccer_Dashboard();
                }
                
                public function register_customer_account_endpoint() {
                    // Mock implementation - registers endpoint
                    global $mock_rewrite_endpoints;
                    if (!isset($mock_rewrite_endpoints)) {
                        $mock_rewrite_endpoints = [];
                    }
                    $mock_rewrite_endpoints['referrals'] = EP_ROOT | EP_PAGES;
                    return true;
                }
                
                public function add_customer_dashboard_menu_item($items) {
                    // Mock implementation - adds menu item for customers (but not coaches)
                    global $mock_current_user_instance;
                    $roles = $mock_current_user_instance->roles ?? [];
                    if (in_array('coach', $roles)) {
                        return $items; // No menu for coaches
                    }
                    // Insert 'referrals' after 'dashboard' key
                    $new_items = [];
                    foreach ($items as $key => $value) {
                        $new_items[$key] = $value;
                        if ($key === 'dashboard') {
                            $new_items['referrals'] = __('Refer & Earn', 'intersoccer-referral');
                        }
                    }
                    return $new_items;
                }
                
                public function render_customer_account_endpoint() {
                    // Mock implementation - renders dashboard
                    echo '<div class="intersoccer-customer-dashboard"><h2>Your Referral Dashboard</h2><p>Dashboard Content</p></div>';
                }
            };
        }
        return $instance;
    }
}

if (!function_exists('esc_html')) {
    function esc_html($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default') {
        return esc_html(__($text, $domain));
    }
}

if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = 'default') {
        return esc_attr(__($text, $domain));
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url) {
        return filter_var($url, FILTER_SANITIZE_URL) ?: '';
    }
}

if (!function_exists('admin_url')) {
    function admin_url($path = '', $scheme = 'admin') {
        return 'https://example.test/wp-admin/' . ltrim((string) $path, '/');
    }
}

if (!function_exists('setcookie')) {
    function setcookie($name, $value = '', $expires = 0, $path = '', $domain = '', $secure = false, $httponly = false) {
        global $mock_cookies;
        if (!is_array($mock_cookies)) {
            $mock_cookies = [];
        }
        $mock_cookies[$name] = $value;
        return true;
    }
}

if (!function_exists('intersoccer_get_coach_tier')) {
    function intersoccer_get_coach_tier($coach_id = null) {
        if (class_exists('InterSoccer_Commission_Manager')) {
            return InterSoccer_Commission_Manager::get_coach_tier((int) ($coach_id ?: 0));
        }

        return 'Bronze';
    }
}

if (!function_exists('get_the_title')) {
    function get_the_title($post = 0) {
        return is_object($post) && isset($post->ID) ? 'Event ' . $post->ID : 'Test Event';
    }
}

if (!function_exists('get_avatar_url')) {
    function get_avatar_url($id, $args = []) {
        return 'https://example.com/avatar/' . (int) $id;
    }
}

if (!function_exists('intersoccer_referral_log')) {
    function intersoccer_referral_log($message) {
        global $mock_referral_log_messages;
        if (is_array($mock_referral_log_messages)) {
            $mock_referral_log_messages[] = $message;
        }
    }
}

if (!function_exists('intersoccer_referral_get_first_order_discount_amount')) {
    function intersoccer_referral_get_first_order_discount_amount($order) {
        if (is_object($order) && method_exists($order, 'get_meta')) {
            return (float) $order->get_meta('_intersoccer_first_order_discount_amount', true);
        }
        return 0.0;
    }
}

if (!function_exists('intersoccer_referral_get_coach_referral_bonus_points')) {
    function intersoccer_referral_get_coach_referral_bonus_points() {
        return max(0, (int) get_option('intersoccer_coach_referral_bonus_points', 50));
    }
}

// Include WordPress test utilities if available, otherwise mock
if (file_exists(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
}

// Mock WordPress options storage
global $mock_options;
if (!isset($mock_options)) {
    $mock_options = [
        'intersoccer_commission_first' => 15,
        'intersoccer_commission_second' => 7.5,
        'intersoccer_commission_third' => 5,
        'intersoccer_loyalty_bonus_first' => 5,
        'intersoccer_loyalty_bonus_second' => 8,
        'intersoccer_loyalty_bonus_third' => 15,
        'intersoccer_retention_season_2' => 25,
        'intersoccer_retention_season_3' => 50,
        'intersoccer_network_effect_bonus' => 15,
        'intersoccer_tier_platinum' => 20,
        'intersoccer_tier_gold' => 10,
        'intersoccer_tier_silver' => 5,
    ];
}

// Mock WordPress functions if not available
if (!function_exists('get_option')) {
    function get_option($key, $default = false) {
        global $mock_options;
        return array_key_exists($key, $mock_options) ? $mock_options[$key] : $default;
    }
}

if (!function_exists('add_option')) {
    function add_option($key, $value, $deprecated = '', $autoload = 'yes') {
        global $mock_options, $mock_option_autoload;
        if (array_key_exists($key, $mock_options)) {
            return false;
        }
        $mock_options[$key] = $value;
        if ($autoload !== null) {
            if (!is_array($mock_option_autoload)) {
                $mock_option_autoload = [];
            }
            $mock_option_autoload[$key] = $autoload;
        }
        return true;
    }
}

if (!function_exists('update_option')) {
    function update_option($key, $value, $autoload = null) {
        global $mock_options, $mock_option_autoload;
        $mock_options[$key] = $value;
        if ($autoload !== null) {
            if (!is_array($mock_option_autoload)) {
                $mock_option_autoload = [];
            }
            $mock_option_autoload[$key] = $autoload;
        }
        return true;
    }
}

if (!function_exists('register_setting')) {
    function register_setting($option_group, $option_name, $args = []) {
        global $mock_registered_settings;
        if (!is_array($mock_registered_settings)) {
            $mock_registered_settings = [];
        }
        if (!isset($mock_registered_settings[$option_group])) {
            $mock_registered_settings[$option_group] = [];
        }
        $mock_registered_settings[$option_group][$option_name] = $args;
        return true;
    }
}

if (!function_exists('delete_option')) {
    function delete_option($key) {
        global $mock_options, $mock_delete_option_calls;
        if (!is_array($mock_delete_option_calls)) {
            $mock_delete_option_calls = [];
        }
        $mock_delete_option_calls[] = $key;
        if (!array_key_exists($key, $mock_options)) {
            return false;
        }
        unset($mock_options[$key]);
        return true;
    }
}

require_once dirname(__DIR__) . '/includes/intersoccer-refund-helpers.php';

global $mock_transients;
if (!isset($mock_transients)) {
    $mock_transients = [];
}

if (!function_exists('get_transient')) {
    function get_transient($transient) {
        global $mock_transients;
        return $mock_transients[$transient] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0) {
        global $mock_transients;
        $mock_transients[$transient] = $value;
        return true;
    }
}

if (!function_exists('delete_transient')) {
    function delete_transient($transient) {
        global $mock_transients;
        if (!array_key_exists($transient, $mock_transients)) {
            return false;
        }
        unset($mock_transients[$transient]);
        return true;
    }
}

global $mock_cron, $mock_scheduled_single_events;
if (!isset($mock_cron)) {
    $mock_cron = [];
}
if (!isset($mock_scheduled_single_events)) {
    $mock_scheduled_single_events = [];
}

if (!function_exists('wp_next_scheduled')) {
    function wp_next_scheduled($hook, $args = []) {
        global $mock_cron, $mock_scheduled_single_events;
        foreach ((array) $mock_scheduled_single_events as $event) {
            if (($event['hook'] ?? '') === $hook && ($args === [] || ($event['args'] ?? []) == $args)) {
                return $event['timestamp'] ?? false;
            }
        }
        return $mock_cron[$hook] ?? false;
    }
}

if (!function_exists('wp_schedule_single_event')) {
    function wp_schedule_single_event($timestamp, $hook, $args = []) {
        global $mock_scheduled_single_events;
        foreach ((array) $mock_scheduled_single_events as $event) {
            if (($event['hook'] ?? '') === $hook && ($event['args'] ?? []) == $args) {
                return false;
            }
        }
        $mock_scheduled_single_events[] = [
            'timestamp' => $timestamp,
            'hook' => $hook,
            'args' => $args,
        ];
        return true;
    }
}

if (!function_exists('wp_schedule_event')) {
    function wp_schedule_event($timestamp, $recurrence, $hook, $args = []) {
        global $mock_cron;
        $mock_cron[$hook] = $timestamp;
        return true;
    }
}

global $mock_object_cache;
if (!isset($mock_object_cache)) {
    $mock_object_cache = [];
}

if (!function_exists('wp_cache_get')) {
    function wp_cache_get($key, $group = '') {
        global $mock_object_cache;
        $group = (string) $group;
        if (!isset($mock_object_cache[$group]) || !array_key_exists($key, $mock_object_cache[$group])) {
            return false;
        }
        return $mock_object_cache[$group][$key];
    }
}

if (!function_exists('wp_cache_set')) {
    function wp_cache_set($key, $value, $group = '', $expire = 0) {
        global $mock_object_cache;
        $group = (string) $group;
        if (!isset($mock_object_cache[$group]) || !is_array($mock_object_cache[$group])) {
            $mock_object_cache[$group] = [];
        }
        $mock_object_cache[$group][$key] = $value;
        return true;
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') {
        global $mock_object_cache;
        $group = (string) $group;
        if (!isset($mock_object_cache[$group]) || !array_key_exists($key, $mock_object_cache[$group])) {
            return false;
        }
        unset($mock_object_cache[$group][$key]);
        return true;
    }
}

if (!function_exists('intersoccer_mock_sum_commission_clawback_for_order')) {
    function intersoccer_mock_sum_commission_clawback_for_order($order_id) {
        global $mock_wpdb_inserts;
        $sum = 0.0;
        foreach ((array) $mock_wpdb_inserts as $row) {
            $table = (string) ($row['table'] ?? '');
            if (strpos($table, 'intersoccer_referral_credits') === false) {
                continue;
            }
            $data = $row['data'] ?? [];
            if ((int) ($data['order_id'] ?? 0) !== (int) $order_id) {
                continue;
            }
            $type = (string) ($data['credit_type'] ?? '');
            $amount = (float) ($data['credit_amount'] ?? 0);
            if ($type === 'commission_reversal') {
                $sum += abs($amount);
            }
        }
        return $sum;
    }
}

if (!function_exists('intersoccer_mock_sum_commission_reinstatement_for_order')) {
    function intersoccer_mock_sum_commission_reinstatement_for_order($order_id) {
        global $mock_wpdb_inserts;
        $sum = 0.0;
        foreach ((array) $mock_wpdb_inserts as $row) {
            $table = (string) ($row['table'] ?? '');
            if (strpos($table, 'intersoccer_referral_credits') === false) {
                continue;
            }
            $data = $row['data'] ?? [];
            if ((int) ($data['order_id'] ?? 0) !== (int) $order_id) {
                continue;
            }
            if ((string) ($data['credit_type'] ?? '') !== 'commission_reinstatement') {
                continue;
            }
            $sum += (float) ($data['credit_amount'] ?? 0);
        }
        return $sum;
    }
}

if (!function_exists('intersoccer_mock_sum_commission_reversal_credits')) {
    function intersoccer_mock_sum_commission_reversal_credits($order_id, $referral_id) {
        global $mock_wpdb_inserts;
        $sum = 0.0;
        foreach ((array) $mock_wpdb_inserts as $row) {
            $table = (string) ($row['table'] ?? '');
            if (strpos($table, 'intersoccer_referral_credits') === false) {
                continue;
            }
            $data = $row['data'] ?? [];
            if ((int) ($data['order_id'] ?? 0) !== (int) $order_id) {
                continue;
            }
            if ((int) ($data['referral_id'] ?? 0) !== (int) $referral_id) {
                continue;
            }
            $type = (string) ($data['credit_type'] ?? '');
            $amount = (float) ($data['credit_amount'] ?? 0);
            if ($type === 'commission_reversal') {
                $sum += abs($amount);
            } elseif ($type === 'commission_write_off') {
                $sum += $amount;
            }
        }
        return $sum;
    }
}

if (!function_exists('do_action')) {
    function do_action($hook, ...$args) {
        global $mock_do_action_callbacks;
        if (!empty($mock_do_action_callbacks[$hook]) && is_array($mock_do_action_callbacks[$hook])) {
            foreach ($mock_do_action_callbacks[$hook] as $callback) {
                if (is_callable($callback)) {
                    call_user_func_array($callback, $args);
                }
            }
        }
        return null;
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value, ...$args) {
        global $mock_apply_filters;
        if (!empty($mock_apply_filters[$hook]) && is_callable($mock_apply_filters[$hook])) {
            return $mock_apply_filters[$hook]($value, ...$args);
        }
        return $value;
    }
}

if (!function_exists('is_locale_switched')) {
    function is_locale_switched() {
        if (!isset($GLOBALS['wp_locale_switcher']) || !is_object($GLOBALS['wp_locale_switcher'])) {
            return false;
        }

        global $mock_locale_switched;
        if (!empty($mock_locale_switched)) {
            return true;
        }

        if (method_exists($GLOBALS['wp_locale_switcher'], 'is_switched')) {
            return (bool) $GLOBALS['wp_locale_switcher']->is_switched();
        }

        return false;
    }
}

if (!function_exists('wp_get_raw_referer')) {
    function wp_get_raw_referer() {
        global $mock_http_referer;
        return isset($mock_http_referer) ? (string) $mock_http_referer : '';
    }
}

if (!function_exists('get_user_locale')) {
    function get_user_locale($user_id = 0) {
        global $mock_user_locale;
        if (isset($mock_user_locale)) {
            return (string) $mock_user_locale;
        }
        return 'en_US';
    }
}

if (!function_exists('switch_to_locale')) {
    function switch_to_locale($locale) {
        global $mock_active_locale;
        $mock_active_locale = (string) $locale;
        return true;
    }
}

if (!function_exists('restore_previous_locale')) {
    function restore_previous_locale() {
        global $mock_active_locale;
        unset($mock_active_locale);
    }
}

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
        return true;
    }
}

require_once dirname(__DIR__) . '/includes/admin-english-locale.php';
require_once dirname(__DIR__) . '/includes/recipient-email-locale.php';

if (!defined('INTERSOCCER_REFERRAL_PATH')) {
    define('INTERSOCCER_REFERRAL_PATH', dirname(__DIR__) . '/');
}

require_once dirname(__DIR__) . '/includes/crs-i18n-locale.php';

// Mock post meta storage
global $mock_post_meta;
$mock_post_meta = [];

if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key = '', $single = false) {
        global $mock_post_meta;
        $post_id = (int) $post_id;
        if (!isset($mock_post_meta[$post_id])) {
            return $single ? '' : [];
        }

        if ($key === '') {
            return $mock_post_meta[$post_id];
        }

        if (!array_key_exists($key, $mock_post_meta[$post_id])) {
            return $single ? '' : [];
        }

        $value = $mock_post_meta[$post_id][$key];
        return $single ? $value : [$value];
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value) {
        global $mock_post_meta;
        $post_id = (int) $post_id;
        if (!isset($mock_post_meta[$post_id])) {
            $mock_post_meta[$post_id] = [];
        }
        $mock_post_meta[$post_id][$key] = $value;
        return true;
    }
}

if (!function_exists('add_post_meta')) {
    function add_post_meta($post_id, $key, $value, $unique = false) {
        global $mock_post_meta;
        $post_id = (int) $post_id;
        if (!isset($mock_post_meta[$post_id]) || !is_array($mock_post_meta[$post_id])) {
            $mock_post_meta[$post_id] = [];
        }
        if ($unique && array_key_exists($key, $mock_post_meta[$post_id])) {
            return false;
        }
        $mock_post_meta[$post_id][$key] = $value;
        return 1;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta($post_id, $key, $value = '') {
        global $mock_post_meta;
        $post_id = (int) $post_id;
        if (!isset($mock_post_meta[$post_id]) || !array_key_exists($key, $mock_post_meta[$post_id])) {
            return false;
        }

        if ($value !== '' && $mock_post_meta[$post_id][$key] !== $value) {
            return false;
        }

        unset($mock_post_meta[$post_id][$key]);
        return true;
    }
}

if (!function_exists('is_ssl')) {
    function is_ssl() {
        return false;
    }
}

if (!function_exists('get_user_meta')) {
    function get_user_meta($user_id, $key, $single = true) {
        global $mock_user_meta, $mock_force_points_balance_read;
        $user_id = (int) $user_id;
        if ($key === 'intersoccer_points_balance'
            && isset($mock_force_points_balance_read)
            && is_array($mock_force_points_balance_read)
            && array_key_exists($user_id, $mock_force_points_balance_read)
        ) {
            return $mock_force_points_balance_read[$user_id];
        }

        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get($user_id, 'user_meta');
            if ($cached !== false) {
                if (is_array($cached)) {
                    if (array_key_exists($key, $cached)) {
                        return $cached[$key];
                    }
                } elseif ($single && $key === 'intersoccer_credits') {
                    return $cached;
                }
            }
        }

        if (!isset($mock_user_meta[$user_id])) {
            $mock_user_meta[$user_id] = [];
        }

        if (!array_key_exists($key, $mock_user_meta[$user_id])) {
            return $single ? '' : [];
        }

        $value = $mock_user_meta[$user_id][$key];
        if ($key === 'intersoccer_credits' && function_exists('wp_cache_set')) {
            $bucket = [];
            if (function_exists('wp_cache_get')) {
                $existing = wp_cache_get($user_id, 'user_meta');
                if (is_array($existing)) {
                    $bucket = $existing;
                }
            }
            $bucket['intersoccer_credits'] = $value;
            wp_cache_set($user_id, $bucket, 'user_meta');
        }

        return $value;
    }
}

if (!function_exists('update_user_meta')) {
    function update_user_meta($user_id, $key, $value) {
        global $mock_user_meta;
        $user_id = (int) $user_id;
        if (!isset($mock_user_meta[$user_id])) {
            $mock_user_meta[$user_id] = [];
        }
        $mock_user_meta[$user_id][$key] = $value;
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($user_id, 'user_meta');
        }
        return true;
    }
}

if (!function_exists('add_user_meta')) {
    function add_user_meta($user_id, $key, $value, $unique = false) {
        global $mock_user_meta;
        $user_id = (int) $user_id;
        if (!isset($mock_user_meta[$user_id]) || !is_array($mock_user_meta[$user_id])) {
            $mock_user_meta[$user_id] = [];
        }
        if ($unique && array_key_exists($key, $mock_user_meta[$user_id])) {
            return false;
        }
        $mock_user_meta[$user_id][$key] = $value;
        return 1;
    }
}

if (!function_exists('current_time')) {
    function current_time($type = 'timestamp', $gmt = false) {
        return date($type === 'mysql' ? 'Y-m-d H:i:s' : 'U');
    }
}

if (!function_exists('wp_date')) {
    function wp_date($format, $timestamp = null, $timezone = null) {
        if ($timestamp === null) {
            $timestamp = time();
        }
        return date($format, $timestamp);
    }
}

if (!function_exists('get_gmt_from_date')) {
    function get_gmt_from_date($date_string, $format = 'Y-m-d H:i:s') {
        // Tests that need real site-timezone -> GMT conversion (e.g. across DST) set
        // $GLOBALS['mock_site_timezone'] to a zone name; otherwise input is treated as GMT.
        if (!empty($GLOBALS['mock_site_timezone'])) {
            $dt = new DateTime($date_string, new DateTimeZone($GLOBALS['mock_site_timezone']));
            $dt->setTimezone(new DateTimeZone('UTC'));
            return $dt->format($format);
        }
        // Simplified mock - assumes input is already in local time
        // In real WP, this converts from site timezone to GMT
        $timestamp = strtotime($date_string);
        return date($format, $timestamp);
    }
}

// Mock WC_Order_Item for line items
if (!class_exists('WC_Order_Item')) {
    class WC_Order_Item {
        protected $id = 0;
        protected $name = '';
        protected $total = 0;
        protected $subtotal = 0;
        protected $subtotal_tax = 0;
        protected $quantity = 1;
        protected $meta_data = [];
        protected $type = 'line_item';

        public function __construct($id = 0) {
            $this->id = (int) $id;
        }

        public function get_id() {
            return $this->id;
        }

        public function get_name() {
            return $this->name;
        }

        public function set_name($name) {
            $this->name = $name;
        }

        public function get_total() {
            return $this->total;
        }

        public function set_total($total) {
            $this->total = (float) $total;
        }

        public function get_subtotal() {
            return $this->subtotal;
        }

        public function set_subtotal($subtotal) {
            $this->subtotal = (float) $subtotal;
        }

        public function get_subtotal_tax() {
            return $this->subtotal_tax;
        }

        public function set_subtotal_tax($tax) {
            $this->subtotal_tax = (float) $tax;
        }

        public function get_quantity() {
            return $this->quantity;
        }

        public function set_quantity($qty) {
            $this->quantity = (int) $qty;
        }

        public function get_type() {
            return $this->type;
        }

        public function get_meta($key, $single = true) {
            return $this->meta_data[$key] ?? ($single ? '' : []);
        }

        public function add_meta_data($key, $value, $unique = false) {
            $this->meta_data[$key] = $value;
        }
    }
}

// Mock WC_Order_Item_Product for product line items
if (!class_exists('WC_Order_Item_Product')) {
    class WC_Order_Item_Product extends WC_Order_Item {
        protected $type = 'line_item';
        protected $product_id = 0;

        public function __construct($total = 0) {
            parent::__construct();
            if ($total !== 0) {
                $this->set_total((float) $total);
            }
        }

        public function get_product_id() {
            return $this->product_id;
        }

        public function set_product_id($id) {
            $this->product_id = (int) $id;
        }
    }
}

// Mock WC_Order_Item_Fee for fee handling
if (!class_exists('WC_Order_Item_Fee')) {
    class WC_Order_Item_Fee extends WC_Order_Item {
        protected $type = 'fee';

        public function __construct($name = '', $total = 0) {
            parent::__construct();
            $this->name = $name;
            $this->total = (float) $total;
        }

        public function save_meta_data() {
            // Mock - no-op in test environment
        }
    }
}

// Mock WooCommerce order class
if (!class_exists('WC_Order')) {
    class WC_Order {
        private $total = 100;
        private $tax = 10;
        private $subtotal = 90;
        private $shipping_total = 10;
        private $total_discount = 0;
        private $line_items = [];
        private $fees = [];
        private $created_at = '2025-01-01 12:00:00';
        private $status = 'pending';
        private $id = 0;
        private $customer_id = 1;
        private $persisted_meta = [];
        private $type = 'shop_order';
        private $meta_data = [];
        private $refunds = [];
        private $total_refunded = 0.0;
        private $date_paid = null;
        private $date_completed = null;
        private $billing_email = 'test@example.com';

        public function __construct($id = 0) {
            $this->id = (int) $id;
        }

        public function get_total() {
            return $this->total;
        }

        public function get_total_tax() {
            return $this->tax;
        }

        public function get_subtotal() {
            return $this->subtotal;
        }

        public function get_shipping_total() {
            return $this->shipping_total;
        }

        public function get_total_discount() {
            return $this->total_discount;
        }

        public function get_fees() {
            return $this->fees;
        }

        public function get_customer_id() {
            return $this->customer_id;
        }

        public function get_date_completed() {
            if (!$this->date_completed) {
                return null;
            }
            return new class($this->date_completed) {
                private $timestamp;
                private $date_string;
                public function __construct($date_string) {
                    $this->date_string = $date_string;
                    $this->timestamp = strtotime($date_string);
                }
                public function getTimestamp() {
                    return $this->timestamp;
                }
            };
        }

        public function set_date_completed($date_string) {
            $this->date_completed = $date_string;
        }

        public function get_date_created() {
            if (!$this->created_at) {
                return null;
            }
            return new class($this->created_at) {
                private $timestamp;
                private $date_string;
                public function __construct($date_string) {
                    $this->date_string = $date_string;
                    $this->timestamp = strtotime($date_string);
                }
                public function format($format) {
                    return date($format, $this->timestamp);
                }
                public function getTimestamp() {
                    return $this->timestamp;
                }
                public function __toString() {
                    return $this->date_string;
                }
            };
        }

        public function set_total($total) {
            $this->total = $total;
            $this->subtotal = $total - $this->tax;
        }

        public function set_tax_total($tax) {
            $this->tax = $tax;
            $this->subtotal = $this->total - $tax;
        }

        public function set_subtotal($subtotal) {
            $this->subtotal = $subtotal;
        }

        public function set_shipping_total($shipping) {
            $this->shipping_total = $shipping;
        }

        public function set_total_discount($discount) {
            $this->total_discount = $discount;
        }

        public function add_item($item) {
            if ($item instanceof WC_Order_Item_Fee) {
                $this->fees[] = $item;
            } elseif ($item instanceof WC_Order_Item) {
                $this->line_items[] = $item;
            }
        }

        public function add_fee($fee) {
            $this->fees[] = $fee;
        }

        public function set_customer_id($customer_id) {
            $this->customer_id = (int) $customer_id;
        }

        public function set_date_created($date_string) {
            $this->created_at = $date_string;
        }

        public function set_status($status) {
            $status = (string) $status;
            if (strpos($status, 'wc-') === 0) {
                $status = substr($status, 3);
            }
            $this->status = $status !== '' ? $status : 'pending';
        }

        public function get_status() {
            return $this->status ?: 'pending';
        }

        public function has_status($statuses) {
            $current = $this->get_status();
            if (strpos($current, 'wc-') === 0) {
                $current = substr($current, 3);
            }

            if (is_string($statuses)) {
                $statuses = [$statuses];
            }

            if (!is_array($statuses)) {
                return false;
            }

            foreach ($statuses as $status) {
                $normalized = (string) $status;
                if (strpos($normalized, 'wc-') === 0) {
                    $normalized = substr($normalized, 3);
                }
                if ($normalized === $current) {
                    return true;
                }
            }

            return false;
        }

        public function set_id($id) {
            $this->id = (int) $id;
        }

        public function get_id() {
            return $this->id ?: 123;
        }

        public function get_type() {
            return $this->type;
        }

        public function set_type($type) {
            $this->type = $type;
        }

        public function get_meta($key, $single = true) {
            return $this->meta_data[$key] ?? ($single ? '' : []);
        }

        public function update_meta_data($key, $value) {
            $this->meta_data[$key] = $value;
        }

        public function delete_meta_data($key) {
            unset($this->meta_data[$key]);
        }

        public $order_notes = [];

        public function add_order_note($note) {
            $this->order_notes[] = (string) $note;
        }

        public function get_total_refunded() {
            return $this->total_refunded;
        }

        public function set_total_refunded($amount) {
            $this->total_refunded = (float) $amount;
        }

        public function get_date_paid() {
            return $this->date_paid;
        }

        public function set_date_paid($value) {
            $this->date_paid = $value;
        }

        public function set_line_items(array $items) {
            $this->line_items = $items;
        }

        public function add_line_item($item) {
            $this->line_items[] = $item;
        }

        public function get_billing_email() {
            return $this->billing_email;
        }

        public function set_billing_email($email) {
            $this->billing_email = (string) $email;
        }

        public function get_currency() {
            return 'CHF';
        }

        /**
         * Get order items by type
         * @param string $type 'line_item', 'fee', or empty for line items
         */
        public function get_items($type = '') {
            if ($type === 'fee') {
                return $this->fees;
            }
            if ($type === '' || $type === 'line_item') {
                return $this->line_items;
            }
            return [];
        }

        public function get_refunds() {
            return $this->refunds;
        }

        public function set_refunds($refunds) {
            $this->refunds = $refunds;
        }

        public function add_refund($refund) {
            $this->refunds[] = $refund;
        }

        public function save() {
            $this->persisted_meta = $this->meta_data;
            return $this->get_id();
        }

        public function reload() {
            if (isset($this->persisted_meta) && is_array($this->persisted_meta)) {
                $this->meta_data = $this->persisted_meta;
            }
        }
    }
}

// Mock WC_Order_Refund for refund orders
if (!class_exists('WC_Order_Refund')) {
    class WC_Order_Refund extends WC_Order {
        private $parent_id = 0;
        private $amount = 0.0;
        private $refund_line_items = [];

        public function __construct($id = 0, $amount = null) {
            parent::__construct($id);
            $this->set_type('shop_order_refund');
            if ($amount !== null) {
                $this->amount = (float) $amount;
            }
        }

        public function get_parent_id() {
            return $this->parent_id;
        }

        public function set_parent_id($id) {
            $this->parent_id = (int) $id;
        }

        public function get_amount() {
            return $this->amount;
        }

        public function set_amount($amount) {
            $this->amount = (float) $amount;
        }

        public function set_line_items(array $items) {
            $this->refund_line_items = $items;
        }

        public function add_line_item($item) {
            $this->refund_line_items[] = $item;
        }

        public function add_item($item) {
            if ($item instanceof WC_Order_Item_Fee) {
                parent::add_item($item);
                return;
            }
            $this->refund_line_items[] = $item;
        }

        public function get_items($type = '') {
            if ($type === 'line_item' || $type === '') {
                if (!empty($this->refund_line_items)) {
                    return $this->refund_line_items;
                }
                return parent::get_items($type);
            }
            return parent::get_items($type);
        }
    }
}

if (!function_exists('wc_get_order')) {
    function wc_get_order($order_id) {
        global $mock_wc_order_override, $mock_wc_orders_by_id;

        if ($mock_wc_order_override instanceof WC_Order) {
            return $mock_wc_order_override;
        }

        $order_id = (int) $order_id;
        if ($order_id > 0 && isset($mock_wc_orders_by_id[$order_id])) {
            return $mock_wc_orders_by_id[$order_id];
        }

        $order = new WC_Order($order_id);
        if ($order_id > 0) {
            $mock_wc_orders_by_id[$order_id] = $order;
        }

        return $order;
    }
}


if (!function_exists('intersoccer_mock_excluded_transaction_types')) {
    function intersoccer_mock_excluded_transaction_types($query) {
        $excluded = [];
        if (is_string($query) && preg_match('/transaction_type\s+NOT\s+IN\s*\(([^)]*)\)/i', $query, $matches)) {
            if (preg_match_all("/'([^']+)'/", $matches[1], $types)) {
                $excluded = $types[1];
            }
        }
        return $excluded;
    }
}

if (!function_exists('intersoccer_mock_included_transaction_types')) {
    function intersoccer_mock_included_transaction_types($query) {
        $included = [];
        if (!is_string($query) || !preg_match('/transaction_type\s+IN\s*\(([^)]*)\)/i', $query, $matches)) {
            return $included;
        }
        $not_in_pos = strpos(strtoupper($query), 'NOT IN');
        if ($not_in_pos !== false && strpos($query, $matches[0]) >= $not_in_pos) {
            return $included;
        }
        if (preg_match_all("/'([^']+)'/", $matches[1], $types)) {
            return $types[1];
        }
        $parts = preg_split('/\s*,\s*/', trim($matches[1]));
        foreach ((array) $parts as $part) {
            $part = trim($part, "'\" ");
            if ($part !== '') {
                $included[] = $part;
            }
        }
        return $included;
    }
}

if (!function_exists('intersoccer_mock_points_abs_sum_for_order')) {
    function intersoccer_mock_points_abs_sum_for_order($query) {
        global $mock_points_log_rows;

        if (!is_string($query) || !preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)) {
            return 0;
        }
        $order_id = (int) $order_match[1];
        $included = intersoccer_mock_included_transaction_types($query);
        if (empty($included)) {
            return 0;
        }

        $sum = 0;
        foreach ((array) $mock_points_log_rows as $row) {
            if ((int) ($row['order_id'] ?? 0) !== $order_id) {
                continue;
            }
            $type = (string) ($row['transaction_type'] ?? '');
            if (!in_array($type, $included, true)) {
                continue;
            }
            $sum += abs((int) ($row['points_amount'] ?? 0));
        }

        return $sum;
    }
}

if (!function_exists('intersoccer_mock_purchase_log_id_for_order')) {
    function intersoccer_mock_purchase_log_id_for_order($order_id) {
        global $mock_points_log_rows;
        $order_id = (int) $order_id;
        foreach ((array) $mock_points_log_rows as $row) {
            if ((int) ($row['order_id'] ?? 0) === $order_id
                && ($row['transaction_type'] ?? '') === 'order_purchase'
            ) {
                return (int) ($row['id'] ?? 0);
            }
        }
        return 0;
    }
}

if (!function_exists('intersoccer_mock_customer_points_ledger_for_fifo')) {
    /**
     * Rows for SELECT id, transaction_type, points_amount … ORDER BY created_at, id ASC.
     *
     * @param int $customer_id
     * @return array<int, object>
     */
    function intersoccer_mock_customer_points_ledger_for_fifo($customer_id) {
        global $mock_points_log_rows;
        $customer_id = (int) $customer_id;
        $rows = [];
        foreach ((array) $mock_points_log_rows as $row) {
            if ((int) ($row['customer_id'] ?? 0) !== $customer_id) {
                continue;
            }
            $rows[] = $row;
        }
        usort($rows, static function ($a, $b) {
            $ta = strtotime((string) ($a['created_at'] ?? '1970-01-01 00:00:00'));
            $tb = strtotime((string) ($b['created_at'] ?? '1970-01-01 00:00:00'));
            if ($ta !== $tb) {
                return $ta <=> $tb;
            }
            return (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0);
        });
        $out = [];
        foreach ($rows as $row) {
            $out[] = (object) [
                'id' => (int) ($row['id'] ?? 0),
                'order_id' => (int) ($row['order_id'] ?? 0),
                'transaction_type' => (string) ($row['transaction_type'] ?? ''),
                'points_amount' => (int) ($row['points_amount'] ?? 0),
                'metadata' => (string) ($row['metadata'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('intersoccer_mock_points_log_rows_for_order_types')) {
    /**
     * @param int    $order_id
     * @param string $query
     * @return array<int, object>
     */
    function intersoccer_mock_points_log_rows_for_order_types($order_id, $query) {
        global $mock_points_log_rows;
        $order_id = (int) $order_id;
        $types = [];
        if (is_string($query) && preg_match_all("/'([a-z0-9_]+)'/i", $query, $matches)) {
            foreach ($matches[1] as $candidate) {
                if (strpos($candidate, 'intersoccer') === false && strpos($candidate, 'wp_') === false) {
                    $types[] = $candidate;
                }
            }
        }
        $types = array_values(array_unique($types));
        $out = [];
        foreach ((array) $mock_points_log_rows as $row) {
            if ((int) ($row['order_id'] ?? 0) !== $order_id) {
                continue;
            }
            $type = (string) ($row['transaction_type'] ?? '');
            if (!empty($types) && !in_array($type, $types, true)) {
                continue;
            }
            $out[] = (object) [
                'points_amount' => (int) ($row['points_amount'] ?? 0),
                'metadata' => (string) ($row['metadata'] ?? ''),
                'transaction_type' => $type,
            ];
        }
        usort($out, static function ($a, $b) {
            return 0;
        });
        return $out;
    }
}

if (!function_exists('intersoccer_mock_points_expired_after_id')) {
    function intersoccer_mock_points_expired_after_id($customer_id, $after_id) {
        global $mock_points_log_rows;
        $count = 0;
        foreach ((array) $mock_points_log_rows as $row) {
            if ((int) ($row['customer_id'] ?? 0) !== (int) $customer_id) {
                continue;
            }
            if ((int) ($row['id'] ?? 0) <= (int) $after_id) {
                continue;
            }
            if (($row['transaction_type'] ?? '') === 'points_expired') {
                $count++;
            }
        }
        return $count;
    }
}

if (!function_exists('intersoccer_mock_points_sums')) {
    function intersoccer_mock_points_sums($query) {
        global $mock_points_log_rows;
        $excluded = intersoccer_mock_excluded_transaction_types($query);
        $included = intersoccer_mock_included_transaction_types($query);
        $positive = 0;
        $negative = 0;
        foreach ((array) $mock_points_log_rows as $row) {
            $type = (string) ($row['transaction_type'] ?? '');
            if (in_array($type, $excluded, true)) {
                continue;
            }
            if (!empty($included) && !in_array($type, $included, true)) {
                continue;
            }
            $amount = (float) ($row['points_amount'] ?? 0);
            if ($amount > 0) {
                $positive += $amount;
            } elseif ($amount < 0) {
                $negative += abs($amount);
            }
        }
        return [$positive, $negative];
    }
}

// Mock global $wpdb (real methods — closures on stdClass are not callable as $wpdb->method()).
if (!class_exists('Mock_WPDB')) {
    class Mock_WPDB {
        public $prefix = 'wp_';
        public $posts = 'wp_posts';
        public $postmeta = 'wp_postmeta';
        public $usermeta = 'wp_usermeta';
        public $users = 'wp_users';
        public $insert_id = 0;
        public $last_error = '';
        public $num_rows = 0;

        public function prepare($query, ...$args) {
            if (empty($args)) {
                return $query;
            }
            // Flatten args if first element is an array (WordPress style call)
            if (count($args) === 1 && is_array($args[0])) {
                $args = $args[0];
            }
            return vsprintf(str_replace('%d', '%s', $query), $args);
        }

        public function query($query) {
            global $mock_wpdb_last_query, $mock_referral_reward_inserts, $mock_user_meta;
            $mock_wpdb_last_query = $query;

            if (is_string($query)
                && (stripos($query, 'START TRANSACTION') !== false
                    || stripos($query, 'COMMIT') !== false
                    || stripos($query, 'ROLLBACK') !== false)
            ) {
                global $mock_wpdb_transaction_depth, $mock_wpdb_transaction_user_meta_snapshot, $mock_wpdb_transaction_inserts_snapshot;
                if (stripos($query, 'START TRANSACTION') !== false) {
                    if ((int) ($mock_wpdb_transaction_depth ?? 0) === 0) {
                        $mock_wpdb_transaction_user_meta_snapshot = isset($mock_user_meta) && is_array($mock_user_meta)
                            ? unserialize(serialize($mock_user_meta))
                            : [];
                        global $mock_wpdb_inserts;
                        $mock_wpdb_transaction_inserts_snapshot = is_array($mock_wpdb_inserts) ? count($mock_wpdb_inserts) : 0;
                    }
                    $mock_wpdb_transaction_depth = (int) ($mock_wpdb_transaction_depth ?? 0) + 1;
                    return true;
                }
                if (stripos($query, 'ROLLBACK') !== false) {
                    if ((int) ($mock_wpdb_transaction_depth ?? 0) > 0) {
                        $mock_wpdb_transaction_depth--;
                        if ((int) $mock_wpdb_transaction_depth === 0) {
                            if (is_array($mock_wpdb_transaction_user_meta_snapshot ?? null)) {
                                $mock_user_meta = $mock_wpdb_transaction_user_meta_snapshot;
                            }
                            global $mock_wpdb_inserts;
                            if (is_array($mock_wpdb_inserts) && isset($mock_wpdb_transaction_inserts_snapshot)) {
                                $mock_wpdb_inserts = array_slice($mock_wpdb_inserts, 0, (int) $mock_wpdb_transaction_inserts_snapshot);
                            }
                            $mock_wpdb_transaction_user_meta_snapshot = null;
                            $mock_wpdb_transaction_inserts_snapshot = null;
                        }
                    }
                    return true;
                }
                if (stripos($query, 'COMMIT') !== false) {
                    global $mock_fail_wpdb_commit;
                    if (!empty($mock_fail_wpdb_commit)) {
                        return false;
                    }
                    if ((int) ($mock_wpdb_transaction_depth ?? 0) > 0) {
                        $mock_wpdb_transaction_depth--;
                        if ((int) $mock_wpdb_transaction_depth === 0) {
                            $mock_wpdb_transaction_user_meta_snapshot = null;
                            $mock_wpdb_transaction_inserts_snapshot = null;
                        }
                    }
                    return true;
                }
                return true;
            }

            if (is_string($query)
                && stripos($query, 'UPDATE') !== false
                && strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_points_balance') !== false
                && preg_match('/CAST\(meta_value\s+AS\s+SIGNED\)\s*-\s*(\d+)/i', $query, $amount_match)
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $user_match)
                && preg_match('/CAST\(meta_value\s+AS\s+SIGNED\)\s*>=\s*(\d+)/i', $query, $min_match)
            ) {
                $amount = (int) $amount_match[1];
                $minimum = (int) $min_match[1];
                $user_id = (int) $user_match[1];
                if (!isset($mock_user_meta[$user_id]) || !is_array($mock_user_meta[$user_id])) {
                    $mock_user_meta[$user_id] = [];
                }
                $current = (int) ($mock_user_meta[$user_id]['intersoccer_points_balance'] ?? 0);
                if ($amount > 0 && $amount === $minimum && $current >= $amount) {
                    $mock_user_meta[$user_id]['intersoccer_points_balance'] = $current - $amount;
                    return 1;
                }
                return 0;
            }

            $is_coach_credits_update = is_string($query)
                && stripos($query, 'UPDATE') !== false
                && strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_credits') !== false
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $user_match)
                && preg_match('/GREATEST\(0,\s*CAST\(meta_value\s+AS\s+DECIMAL\([^)]+\)\)\s*-\s*([0-9.]+)/i', $query, $credit_amount_match);
            if ($is_coach_credits_update) {
                global $mock_coach_credits_over_debit_drain_balance;
                $user_id = (int) $user_match[1];
                $amount = (float) $credit_amount_match[1];
                if (!isset($mock_user_meta[$user_id]) || !is_array($mock_user_meta[$user_id])) {
                    $mock_user_meta[$user_id] = [];
                }
                $current = (float) ($mock_user_meta[$user_id]['intersoccer_credits'] ?? 0);
                if (!empty($mock_coach_credits_over_debit_drain_balance)
                    && is_array($mock_coach_credits_over_debit_drain_balance)
                    && !empty($mock_coach_credits_over_debit_drain_balance[$user_id])
                ) {
                    $mock_user_meta[$user_id]['intersoccer_credits'] = 0.0;
                } else {
                    $mock_user_meta[$user_id]['intersoccer_credits'] = max(0.0, $current - $amount);
                }
                if (function_exists('wp_cache_delete')) {
                    wp_cache_delete($user_id, 'user_meta');
                }
                return 1;
            }

            $is_coach_credits_credit_update = is_string($query)
                && stripos($query, 'UPDATE') !== false
                && strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_credits') !== false
                && preg_match('/CAST\(meta_value\s+AS\s+DECIMAL\([^)]+\)\)\s*\+\s*([0-9.]+)/i', $query, $credit_add_match)
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $user_match);
            if ($is_coach_credits_credit_update) {
                $user_id = (int) $user_match[1];
                $amount = (float) $credit_add_match[1];
                if (!isset($mock_user_meta[$user_id]) || !is_array($mock_user_meta[$user_id])) {
                    $mock_user_meta[$user_id] = [];
                }
                $current = (float) ($mock_user_meta[$user_id]['intersoccer_credits'] ?? 0);
                $mock_user_meta[$user_id]['intersoccer_credits'] = $current + $amount;
                if (function_exists('wp_cache_delete')) {
                    wp_cache_delete($user_id, 'user_meta');
                }
                return 1;
            }

            $is_points_balance_update = is_string($query)
                && stripos($query, 'UPDATE') !== false
                && strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_points_balance') !== false
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $user_match);
            if ($is_points_balance_update) {
                global $mock_fail_points_balance_change_for;
                $user_id = (int) $user_match[1];
                if (!empty($mock_fail_points_balance_change_for) && (int) $mock_fail_points_balance_change_for === $user_id) {
                    return false;
                }
                if (!isset($mock_user_meta[$user_id]) || !is_array($mock_user_meta[$user_id])) {
                    $mock_user_meta[$user_id] = [];
                }
                $has_row = array_key_exists('intersoccer_points_balance', $mock_user_meta[$user_id]);
                if (!$has_row) {
                    return 0;
                }
                $current = (int) $mock_user_meta[$user_id]['intersoccer_points_balance'];
                if (preg_match('/CAST\(meta_value\s+AS\s+SIGNED\)\s*\+\s*(\d+)/i', $query, $plus_match)) {
                    $mock_user_meta[$user_id]['intersoccer_points_balance'] = $current + (int) $plus_match[1];
                    return 1;
                }
                if (preg_match('/CAST\(meta_value\s+AS\s+SIGNED\)\s*-\s*(\d+)/i', $query, $minus_match)
                    && !preg_match('/CAST\(meta_value\s+AS\s+SIGNED\)\s*>=/i', $query)
                ) {
                    $mock_user_meta[$user_id]['intersoccer_points_balance'] = $current - (int) $minus_match[1];
                    return 1;
                }
            }

            if (stripos($query, 'INSERT') !== false && strpos($query, 'intersoccer_referral_rewards') !== false) {
                global $mock_referral_reward_rows, $mock_referral_reward_unique_key_present;
                if (!is_array($mock_referral_reward_inserts)) {
                    $mock_referral_reward_inserts = [];
$mock_referral_reward_rows = [];
$mock_referral_reward_unique_key_present = true;
                }
                if (!is_array($mock_referral_reward_rows)) {
                    $mock_referral_reward_rows = [];
                }
                if (preg_match('/VALUES\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', $query, $matches)) {
                    $coach_id = (int) $matches[1];
                    $customer_id = (int) $matches[2];
                    $order_id = (int) $matches[3];
                    $key = $coach_id . ':' . $customer_id . ':' . $order_id;
                    $unique_key_present = !isset($mock_referral_reward_unique_key_present) || $mock_referral_reward_unique_key_present !== false;
                    if ($unique_key_present && isset($mock_referral_reward_inserts[$key])) {
                        $this->insert_id = 0;
                        return 0;
                    }
                    $store_key = $unique_key_present ? $key : $key . '#' . (count($mock_referral_reward_rows) + 1);
                    $mock_referral_reward_inserts[$store_key] = true;
                    $mock_referral_reward_rows[] = (object) [
                        'id' => count($mock_referral_reward_rows) + 1,
                        'coach_id' => $coach_id,
                        'customer_id' => $customer_id,
                        'order_id' => $order_id,
                    ];
                    $this->insert_id = count($mock_referral_reward_rows);
                    return 1;
                }
            }

            if (is_string($query)
                && stripos($query, 'DELETE FROM') !== false
                && strpos($query, 'usermeta') !== false
                && preg_match('/meta_key\s*=\s*\'?([A-Za-z0-9_]+)\'?/', $query, $meta_match)
            ) {
                $meta_key = $meta_match[1];
                $deleted = 0;
                if (is_array($mock_user_meta)) {
                    foreach ($mock_user_meta as $meta_user_id => $meta_row) {
                        if (is_array($meta_row) && array_key_exists($meta_key, $meta_row)) {
                            unset($mock_user_meta[$meta_user_id][$meta_key]);
                            $deleted++;
                        }
                    }
                }
                return $deleted;
            }

            return true;
        }

        public function get_var($query) {
            global $mock_customer_spent, $mock_wpdb_get_var_results, $mock_points_balances, $mock_order_points_allocated, $mock_points_log_rows, $mock_purchase_rewards_by_order;

            if (!empty($mock_wpdb_get_var_results)) {
                foreach ($mock_wpdb_get_var_results as $needle => $result) {
                    if ($needle !== '' && strpos($query, $needle) !== false) {
                        return is_callable($result) ? $result($query) : $result;
                    }
                }
            }

            if (is_string($query) && stripos($query, 'GET_LOCK(') !== false) {
                return 1;
            }

            if (is_string($query) && stripos($query, 'RELEASE_LOCK(') !== false) {
                return 1;
            }

            if (strpos($query, 'SUM(ABS(points_amount))') !== false && strpos($query, 'order_id') !== false) {
                return intersoccer_mock_points_abs_sum_for_order($query);
            }

            if (is_string($query)
                && strpos($query, "transaction_type = 'order_purchase'") !== false
                && stripos($query, 'SELECT id') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $purchase_match)
            ) {
                return intersoccer_mock_purchase_log_id_for_order((int) $purchase_match[1]);
            }

            if (is_string($query)
                && strpos($query, "transaction_type = 'points_expired'") !== false
                && preg_match('/customer_id\s*=\s*(\d+)/', $query, $cust_match)
                && preg_match('/id\s*>\s*(\d+)/', $query, $id_match)
            ) {
                return intersoccer_mock_points_expired_after_id((int) $cust_match[1], (int) $id_match[1]);
            }

            if (strpos($query, 'SUM(points_amount)') !== false || strpos($query, 'COALESCE(SUM(points_amount)') !== false) {
                list($positive, $negative) = intersoccer_mock_points_sums($query);

                if (strpos($query, 'points_amount > 0') !== false || strpos($query, 'points_amount)>0') !== false) {
                    return $positive;
                }

                if (strpos($query, 'points_amount < 0') !== false || strpos($query, 'points_amount)<0') !== false) {
                    return $negative;
                }
            }

            if (strpos($query, 'points_balance') !== false && preg_match('/customer_id\s*=\s*(\d+)/', $query, $matches)) {
                $customer_id = (int) $matches[1];
                if (array_key_exists($customer_id, $mock_points_balances)) {
                    $this->num_rows = 1;
                    return $mock_points_balances[$customer_id];
                }
                $this->num_rows = 0;
                return null;
            }

            if (strpos($query, 'COUNT(*)') !== false) {
                if (strpos($query, 'DISTINCT customer_id') !== false) {
                    $customers = [];
                    foreach ($mock_points_log_rows as $row) {
                        if (($row['points_balance'] ?? 0) > 0) {
                            $customers[(int) $row['customer_id']] = true;
                        }
                    }
                    return count($customers);
                }

                if (strpos($query, 'order_id') !== false && preg_match('/order_id\s*=\s*(\d+)/', $query, $matches)) {
                    $order_id = (int) $matches[1];
                    return !empty($mock_order_points_allocated[$order_id]) ? 1 : 0;
                }
                return 0;
            }

            if (strpos($query, 'SUM(pm.meta_value)') !== false) {
                if (preg_match('/user_id\s*=\s*(\d+)/', $query, $matches)) {
                    $user_id = (int) $matches[1];
                    return $mock_customer_spent[$user_id] ?? 0;
                }
                return $mock_customer_spent[1] ?? 0;
            }

            if (strpos($query, 'points_amount') !== false && preg_match('/order_id\s*=\s*(\d+)/', $query, $matches)) {
                $order_id = (int) $matches[1];
                return $mock_order_points_allocated[$order_id] ?? 0;
            }

            if (strpos($query, 'purchase_rewards') !== false && preg_match('/order_id\s*=\s*(\d+)/', $query, $matches)) {
                $order_id = (int) $matches[1];
                return $mock_purchase_rewards_by_order[$order_id] ?? null;
            }

            if (strpos($query, 'latest_balances') !== false) {
                return array_sum($mock_points_balances);
            }

            if (strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_points_balance') !== false
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $matches)
            ) {
                global $mock_user_meta;
                $user_id = (int) $matches[1];
                if (isset($mock_user_meta[$user_id]['intersoccer_points_balance'])) {
                    return $mock_user_meta[$user_id]['intersoccer_points_balance'];
                }
                return 0;
            }

            if (strpos($query, 'intersoccer_referral_credits') !== false
                && strpos($query, 'commission_reversal') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)
                && preg_match('/referral_id\s*=\s*(\d+)/', $query, $referral_match)
            ) {
                return intersoccer_mock_sum_commission_reversal_credits(
                    (int) $order_match[1],
                    (int) $referral_match[1]
                );
            }

            if (is_string($query)
                && strpos($query, 'intersoccer_referral_credits') !== false
                && strpos($query, 'commission_reversal') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)
                && stripos($query, 'referral_id') === false
            ) {
                return intersoccer_mock_sum_commission_clawback_for_order((int) $order_match[1]);
            }

            if (is_string($query)
                && strpos($query, 'intersoccer_referral_credits') !== false
                && strpos($query, 'commission_reinstatement') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)
            ) {
                return intersoccer_mock_sum_commission_reinstatement_for_order((int) $order_match[1]);
            }

            if (strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_credits') !== false
                && preg_match('/user_id\s*=\s*(\d+)/', $query, $matches)
            ) {
                global $mock_user_meta;
                $user_id = (int) $matches[1];
                if (isset($mock_user_meta[$user_id]['intersoccer_credits'])) {
                    return $mock_user_meta[$user_id]['intersoccer_credits'];
                }
                return 0;
            }

            if (is_string($query) && stripos($query, '@@in_transaction') !== false) {
                global $mock_wpdb_transaction_depth;
                return (int) ($mock_wpdb_transaction_depth ?? 0) > 0 ? 1 : 0;
            }

            if (is_string($query) && stripos($query, 'SHOW TABLE STATUS') !== false) {
                return (object) ['Engine' => 'InnoDB'];
            }

            return 0;
        }


        public function get_col($query) {
            global $mock_wpdb_get_col_results;

            if (!empty($mock_wpdb_get_col_results)) {
                foreach ($mock_wpdb_get_col_results as $needle => $result) {
                    if ($needle !== '' && strpos($query, $needle) !== false) {
                        return is_callable($result) ? $result($query) : $result;
                    }
                }
            }

            return [];
        }

        public function get_row($query) {
            global $mock_wpdb_get_row_results, $mock_referral_reward_rows;

            if (is_string($query) && stripos($query, 'SHOW TABLE STATUS') !== false) {
                return (object) ['Engine' => 'InnoDB'];
            }

            if (is_string($query)
                && strpos($query, 'intersoccer_referral_rewards') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)
                && preg_match('/coach_id\s*=\s*(\d+)/', $query, $coach_match)
            ) {
                $order_id = (int) $order_match[1];
                $coach_id = (int) $coach_match[1];
                foreach ((array) $mock_referral_reward_rows as $row) {
                    if ((int) $row->order_id === $order_id && (int) $row->coach_id === $coach_id) {
                        return $row;
                    }
                }
                return null;
            }

            if (is_string($query)
                && strpos($query, 'intersoccer_referrals') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_match)
            ) {
                global $mock_wpdb_get_results;
                if (array_key_exists('intersoccer_referrals', $mock_wpdb_get_results)) {
                    $order_id = (int) $order_match[1];
                    $coach_id = null;
                    if (preg_match('/coach_id\s*=\s*(\d+)/', $query, $coach_match)) {
                        $coach_id = (int) $coach_match[1];
                    }
                    $rows = $mock_wpdb_get_results['intersoccer_referrals'];
                    if (!is_array($rows)) {
                        $rows = $rows ? [$rows] : [];
                    }
                    foreach ($rows as $row) {
                        $r = is_array($row) ? (object) $row : $row;
                        if ((int) ($r->order_id ?? 0) !== $order_id) {
                            continue;
                        }
                        if ($coach_id !== null && (int) ($r->coach_id ?? 0) !== $coach_id) {
                            continue;
                        }
                        return $r;
                    }
                    return null;
                }
            }

            foreach ($mock_wpdb_get_row_results as $needle => $result) {
                if ($needle === '__queue__') {
                    $queued = array_shift($mock_wpdb_get_row_results[$needle]);
                    if ($queued !== null) {
                        return is_callable($queued) ? $queued($query) : $queued;
                    }
                    continue;
                }

                if ($needle !== '' && strpos($query, $needle) !== false) {
                    return is_callable($result) ? $result($query) : $result;
                }
            }

            // Return sensible defaults based on query type
            if (strpos($query, 'SUM(') !== false || strpos($query, 'COUNT(*)') !== false) {
                return (object) [
                    'total_referrals' => 0,
                    'total_earnings' => 0.0,
                    'avg_commission' => 0.0,
                ];
            }
            
            return (object) [
                'id' => 1,
                'coach_id' => 2,
                'customer_id' => 1,
                'order_id' => 123,
                'purchase_count' => 1,
                'status' => 'pending',
            ];
        }

        public function get_results($query) {
            global $mock_wpdb_get_results;

            foreach ($mock_wpdb_get_results as $needle => $result) {
                if ($needle === '__queue__') {
                    $queued = array_shift($mock_wpdb_get_results[$needle]);
                    if ($queued !== null) {
                        return is_callable($queued) ? $queued($query) : $queued;
                    }
                    continue;
                }

                if ($needle !== '' && strpos($query, $needle) !== false) {
                    return is_callable($result) ? $result($query) : $result;
                }
            }

            if (is_string($query)
                && strpos($query, 'points_log') !== false
                && stripos($query, 'transaction_type IN') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $order_log_match)
            ) {
                return intersoccer_mock_points_log_rows_for_order_types((int) $order_log_match[1], $query);
            }

            if (is_string($query)
                && stripos($query, 'SELECT id') !== false
                && strpos($query, 'transaction_type') !== false
                && strpos($query, 'points_amount') !== false
                && stripos($query, 'ORDER BY created_at') !== false
                && preg_match('/customer_id\s*=\s*(\d+)/', $query, $fifo_cust)
            ) {
                return intersoccer_mock_customer_points_ledger_for_fifo((int) $fifo_cust[1]);
            }

            if (is_string($query)
                && stripos($query, 'metadata') !== false
                && strpos($query, 'points_log') !== false
                && preg_match('/order_id\s*=\s*(\d+)/', $query, $writeoff_order_match)
            ) {
                global $mock_points_log_rows;
                $order_id = (int) $writeoff_order_match[1];
                $rows = [];
                foreach ((array) $mock_points_log_rows as $row) {
                    if ((int) ($row['order_id'] ?? 0) !== $order_id) {
                        continue;
                    }
                    if (($row['transaction_type'] ?? '') !== 'reversal_write_off') {
                        continue;
                    }
                    $rows[] = (object) ['metadata' => $row['metadata'] ?? ''];
                }
                return $rows;
            }

            if (is_string($query) && stripos($query, 'as total_earned') !== false && stripos($query, 'as total_spent') !== false) {
                global $mock_points_log_rows, $mock_users, $mock_user_meta;
                $excluded = intersoccer_mock_excluded_transaction_types($query);
                $by_customer = [];
                foreach ((array) $mock_points_log_rows as $row) {
                    $type = (string) ($row['transaction_type'] ?? '');
                    if (in_array($type, $excluded, true)) {
                        continue;
                    }
                    $cid = (int) ($row['customer_id'] ?? 0);
                    if (!isset($by_customer[$cid])) {
                        $by_customer[$cid] = ['earned' => 0.0, 'spent' => 0.0];
                    }
                    $amount = (float) ($row['points_amount'] ?? 0);
                    if ($amount > 0) {
                        $by_customer[$cid]['earned'] += $amount;
                    } elseif ($amount < 0) {
                        $by_customer[$cid]['spent'] += abs($amount);
                    }
                }
                $rows = [];
                foreach ($by_customer as $cid => $totals) {
                    $user = (isset($mock_users[$cid]) && is_object($mock_users[$cid])) ? $mock_users[$cid] : null;
                    $rows[] = (object) [
                        'ID' => $cid,
                        'display_name' => $user->display_name ?? '',
                        'user_email' => $user->user_email ?? '',
                        'current_points' => (int) ($mock_user_meta[$cid]['intersoccer_points_balance'] ?? 0),
                        'total_earned' => $totals['earned'],
                        'total_spent' => $totals['spent'],
                        'last_activity' => '0000-00-00',
                    ];
                }
                return $rows;
            }

            if (is_string($query)
                && stripos($query, 'SELECT') !== false
                && strpos($query, 'usermeta') !== false
                && strpos($query, 'intersoccer_points_balance') !== false
                && strpos($query, 'user_id') !== false
            ) {
                global $mock_user_meta;
                $balance_rows = [];
                foreach ((array) $mock_user_meta as $balance_user_id => $balance_meta) {
                    if (is_array($balance_meta) && array_key_exists('intersoccer_points_balance', $balance_meta)) {
                        $balance_rows[] = (object) [
                            'user_id' => (int) $balance_user_id,
                            'meta_value' => $balance_meta['intersoccer_points_balance'],
                        ];
                    }
                }
                return $balance_rows;
            }

            if (is_string($query)
                && strpos($query, 'as points_earned') !== false
                && strpos($query, 'as points_spent') !== false
                && strpos($query, 'intersoccer_points_log') !== false
            ) {
                list($positive, $negative) = intersoccer_mock_points_sums($query);
                return [
                    (object) [
                        'month' => date('Y-m'),
                        'revenue' => 0,
                        'costs' => 0,
                        'points_earned' => $positive,
                        'points_spent' => $negative,
                    ],
                ];
            }

            return [
                (object) ['transaction_type' => 'order_purchase', 'transaction_count' => 2, 'total_points' => 25, 'avg_points' => 12.5],
                (object) ['transaction_type' => 'points_redemption', 'transaction_count' => 1, 'total_points' => -5, 'avg_points' => -5],
            ];
        }

        public function update($table, $data, $where) {
            global $mock_wpdb_last_update, $mock_wpdb_updates;
            $mock_wpdb_last_update = compact('table', 'data', 'where');
            if (!is_array($mock_wpdb_updates)) {
                $mock_wpdb_updates = [];
            }
            $mock_wpdb_updates[] = $mock_wpdb_last_update;
            return 1;
        }

        public function insert($table, $data) {
            global $mock_wpdb_last_insert, $mock_wpdb_last_insert_by_table, $mock_points_balances, $mock_order_points_allocated, $mock_points_log_rows, $mock_purchase_rewards_by_order, $mock_fail_wpdb_insert_tables;

            if (is_string($table)
                && !empty($mock_fail_wpdb_insert_tables)
                && is_array($mock_fail_wpdb_insert_tables)
            ) {
                foreach ($mock_fail_wpdb_insert_tables as $needle => $fail) {
                    if ($fail && $needle !== '' && strpos($table, (string) $needle) !== false) {
                        return false;
                    }
                }
            }

            static $insert_id = 1;
            $mock_wpdb_last_insert = compact('table', 'data');
            global $mock_wpdb_inserts;
            if (!is_array($mock_wpdb_inserts)) {
                $mock_wpdb_inserts = [];
            }
            $mock_wpdb_inserts[] = $mock_wpdb_last_insert;
            if (!is_array($mock_wpdb_last_insert_by_table)) {
                $mock_wpdb_last_insert_by_table = [];
            }
            $mock_wpdb_last_insert_by_table[$table] = $data;

            if (strpos($table, 'points_log') !== false) {
                $data['id'] = $insert_id;
                $mock_points_log_rows[] = $data;
                if (isset($data['customer_id'], $data['points_balance'])) {
                    $mock_points_balances[(int) $data['customer_id']] = $data['points_balance'];
                }
                if (isset($data['order_id'], $data['transaction_type']) && $data['transaction_type'] === 'order_purchase') {
                    $mock_order_points_allocated[(int) $data['order_id']] = $data['points_amount'] ?? true;
                }
            }

            if (strpos($table, 'purchase_rewards') !== false && isset($data['order_id'])) {
                $mock_purchase_rewards_by_order[(int) $data['order_id']] = $insert_id;
            }

            $this->insert_id = $insert_id++;
            return true;
        }

        public function delete($table, $where) {
            global $mock_wpdb_last_delete, $mock_wpdb_deletes;
            $mock_wpdb_last_delete = compact('table', 'where');
            if (!is_array($mock_wpdb_deletes)) {
                $mock_wpdb_deletes = [];
            }
            $mock_wpdb_deletes[] = $mock_wpdb_last_delete;
            return 1;
        }
    }
}

global $wpdb;
$wpdb = new Mock_WPDB();

// Mock additional WordPress functions
if (!function_exists('wp_create_user')) {
    function wp_create_user($username, $password, $email = '') {
        static $user_id = 1000;
        return $user_id++;
    }
}

if (!function_exists('wp_delete_user')) {
    function wp_delete_user($user_id) {
        return true;
    }
}

if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action) {
        return 'test_nonce_' . $action;
    }
}

if (!function_exists('check_ajax_referer')) {
    function check_ajax_referer($action, $query_arg = false, $die = true) {
        global $mock_ajax_referer_valid;
        if (isset($mock_ajax_referer_valid) && $mock_ajax_referer_valid === false) {
            if ($die) {
                throw new Exception('Nonce verification failed');
            }
            return false;
        }
        return true;
    }
}

if (!function_exists('wp_doing_ajax')) {
    function wp_doing_ajax() {
        global $mock_wp_doing_ajax;
        return !empty($mock_wp_doing_ajax);
    }
}

if (!function_exists('wp_die')) {
    function wp_die($message = '', $title = '', $args = array()) {
        $text = is_string($message) ? $message : 'wp_die';
        throw new Exception($text);
    }
}

if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce($nonce, $action = -1) {
        global $mock_wp_verify_nonce_result;
        if (isset($mock_wp_verify_nonce_result)) {
            return (bool) $mock_wp_verify_nonce_result;
        }
        return true;
    }
}

if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null) {
        global $mock_wp_json_response;
        $mock_wp_json_response = ['success' => true, 'data' => $data];
        if (defined('INTERSOCCER_PHPUNIT') && INTERSOCCER_PHPUNIT) {
            return;
        }
        echo json_encode($mock_wp_json_response);
        exit;
    }
}

if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null) {
        global $mock_wp_json_response;
        $mock_wp_json_response = ['success' => false, 'data' => $data];
        if (defined('INTERSOCCER_PHPUNIT') && INTERSOCCER_PHPUNIT) {
            return;
        }
        echo json_encode($mock_wp_json_response);
        exit;
    }
}

if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $message, $headers = '', $attachments = array()) {
        return true; // Mock successful email sending
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512) {
        return json_encode($data, $options, $depth);
    }
}

if (!function_exists('wp_generate_password')) {
    function wp_generate_password($length = 12, $special_chars = true, $extra_special_chars = false) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[rand(0, strlen($chars) - 1)];
        }
        return $password;
    }
}

if (!function_exists('absint')) {
    function absint($maybeint) {
        return abs(intval($maybeint));
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        $key = strtolower($key);
        return preg_replace('/[^a-z0-9_]/', '', $key);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str) {
        $filtered = strip_tags($str);
        $filtered = preg_replace('/[\r\n\t\0\x0B]/', '', $filtered);
        return trim($filtered);
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str) {
        $filtered = preg_replace('/[\x00-\x1F\x7F]/', '', $str);
        return trim($filtered);
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post($data) {
        // Passthrough for tests - in production WP filters allowed HTML
        return $data;
    }
}

if (!function_exists('date_i18n')) {
    function date_i18n($format, $timestamp = false, $gmt = false) {
        if ($timestamp === false) {
            $timestamp = time();
        }
        return date($format, $timestamp);
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default') {
        return $text;
    }
}

if (!function_exists('_n')) {
    function _n($single, $plural, $number, $domain = 'default') {
        return $number == 1 ? $single : $plural;
    }
}

if (!function_exists('home_url')) {
    function home_url($path = '') {
        $base = 'https://example.com';
        if ($path) {
            return rtrim($base, '/') . '/' . ltrim($path, '/');
        }
        return $base;
    }
}

if (!function_exists('add_query_arg')) {
    function add_query_arg($args, $value_or_url = '', $url = '') {
        // Handle both calling conventions:
        // add_query_arg($key, $value, $url) - single key/value
        // add_query_arg($args_array, $url) - array of args
        if (is_string($args)) {
            // Single key/value mode: add_query_arg($key, $value, $url)
            $key = $args;
            $val = $value_or_url;
            $url = $url ?: home_url('/');
            $args = [$key => $val];
        } else {
            // Array mode: add_query_arg($args_array, $url)
            $url = $value_or_url ?: home_url('/');
        }

        $parsed = parse_url($url);
        $query = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }
        foreach ($args as $key => $value) {
            if ($value === null) {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        $parsed['query'] = http_build_query($query);
        $result = $parsed['scheme'] . '://' . $parsed['host'];
        if (!empty($parsed['path'])) {
            $result .= $parsed['path'];
        }
        if (!empty($parsed['query'])) {
            $result .= '?' . $parsed['query'];
        }
        return $result;
    }
}

if (!function_exists('get_post')) {
    function get_post($post_id) {
        return (object) [
            'ID' => $post_id,
            'post_title' => 'Test Event ' . $post_id,
            'post_type' => 'product',
            'post_status' => 'publish',
        ];
    }
}

if (!function_exists('get_permalink')) {
    function get_permalink($post) {
        $id = is_object($post) ? $post->ID : intval($post);
        return home_url('/?p=' . $id);
    }
}

if (!function_exists('get_posts')) {
    function get_posts($args = []) {
        global $mock_get_posts_results;
        return $mock_get_posts_results ?? [];
    }
}

if (!function_exists('get_avatar_url')) {
    function get_avatar_url($user_id, $args = []) {
        return 'https://example.com/avatar/' . $user_id . '.jpg';
    }
}

if (!function_exists('is_admin')) {
    function is_admin() {
        global $mock_is_admin;
        if (isset($mock_is_admin)) {
            return (bool) $mock_is_admin;
        }
        return false;
    }
}

if (!function_exists('is_checkout')) {
    function is_checkout() {
        if (array_key_exists('mock_is_checkout', $GLOBALS)) {
            return (bool) $GLOBALS['mock_is_checkout'];
        }
        return true;
    }
}

if (!function_exists('is_user_logged_in')) {
    function is_user_logged_in() {
        global $mock_current_user_id;
        return !empty($mock_current_user_id);
    }
}

if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        global $mock_current_user_id;
        return $mock_current_user_id ?? 1;
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error {
        private $message;

        public function __construct($code = '', $message = '', $data = '') {
            $this->message = (string) $message;
        }

        public function get_error_message() {
            return $this->message;
        }
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('is_email')) {
    function is_email($email) {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}

if (!function_exists('sanitize_user')) {
    function sanitize_user($username, $strict = false) {
        $username = strtolower(trim((string) $username));
        return preg_replace('/[^a-z0-9._@-]/', '', $username);
    }
}

if (!function_exists('wp_insert_user')) {
    function wp_insert_user($userdata) {
        global $mock_users;

        static $next_id = 2000;
        $id = $next_id++;

        $user = new WP_User($id);
        $user->user_login = $userdata['user_login'] ?? ('user' . $id);
        $user->user_email = $userdata['user_email'] ?? ('user' . $id . '@example.com');
        $user->display_name = $userdata['display_name'] ?? $user->user_login;

        if (!empty($userdata['role'])) {
            $user->set_role($userdata['role']);
        }

        $mock_users[$id] = $user;

        return $id;
    }
}

if (!function_exists('wp_update_user')) {
    function wp_update_user($userdata) {
        global $mock_users;

        $id = (int) ($userdata['ID'] ?? 0);
        if (!$id || !isset($mock_users[$id])) {
            return new WP_Error('invalid_user', 'Invalid user ID');
        }

        $user = $mock_users[$id];
        if (isset($userdata['first_name'])) {
            $user->first_name = $userdata['first_name'];
        }
        if (isset($userdata['last_name'])) {
            $user->last_name = $userdata['last_name'];
        }
        if (isset($userdata['display_name'])) {
            $user->display_name = $userdata['display_name'];
        }

        return $id;
    }
}

if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user() {
        global $mock_current_user_id, $mock_users;

        $user_id = $mock_current_user_id ?? 1;
        if (isset($mock_users[$user_id])) {
            return $mock_users[$user_id];
        }

        $user = new WP_User($user_id);
        $user->user_login = 'admin';
        return $user;
    }
}

if (!function_exists('get_user_by')) {
    function get_user_by($field, $value) {
        global $mock_users, $mock_user_roles;

        if ($field === 'ID' && isset($mock_users[$value])) {
            return $mock_users[$value];
        }

        if ($field === 'email') {
            foreach ($mock_users as $user) {
                if (isset($user->user_email) && strcasecmp($user->user_email, (string) $value) === 0) {
                    return $user;
                }
            }
        }

        if ($field === 'ID' && is_numeric($value)) {
            $user_id = (int) $value;
            $user = new WP_User($user_id);
            if (!empty($mock_user_roles[$user_id])) {
                $user->set_role($mock_user_roles[$user_id][0]);
            }
            return $user;
        }

        return null;
    }
}

if (!function_exists('get_userdata')) {
    function get_userdata($user_id) {
        return get_user_by('ID', $user_id);
    }
}

if (!function_exists('get_users')) {
    function get_users($args = []) {
        global $mock_users;
        $results = $mock_users;

        if (isset($args['role'])) {
            $role = $args['role'];
            $results = array_filter($results, function($user) use ($role) {
                return in_array($role, $user->roles ?? []);
            });
        }

        if (isset($args['meta_key'])) {
            $meta_key = $args['meta_key'];
            $meta_value = isset($args['meta_value']) ? $args['meta_value'] : null;
            $results = array_filter($results, function($user) use ($meta_key, $meta_value) {
                $value = get_user_meta($user->ID, $meta_key, true);
                if ($meta_value === null) {
                    return $value !== '' && $value !== null;
                }
                return strtoupper((string)$value) === strtoupper((string)$meta_value);
            });
        }

        if (isset($args['number']) && is_numeric($args['number'])) {
            $results = array_slice($results, 0, (int)$args['number'], true);
        }

        return array_values($results);
    }
}

if (!function_exists('wc_get_orders')) {
    function wc_get_orders($args = []) {
        global $mock_orders, $mock_wc_get_orders, $mock_wc_orders_by_id, $mock_wc_get_orders_last_args;
        $mock_wc_get_orders_last_args = $args;

        if (isset($mock_wc_get_orders) && is_callable($mock_wc_get_orders)) {
            return $mock_wc_get_orders($args);
        }

        // Backward compatibility: if only $mock_orders is set (not $mock_wc_orders_by_id),
        // return it directly without filtering (original behavior for legacy tests)
        if (!isset($mock_wc_orders_by_id) || !is_array($mock_wc_orders_by_id) || empty($mock_wc_orders_by_id)) {
            return $mock_orders ?? [];
        }

        // Advanced implementation: filter orders by status, date, customer_id
        // Used by ROI calculator tests that set $mock_wc_orders_by_id
        $orders = $mock_wc_orders_by_id;
        if (empty($orders)) {
            return isset($args['return']) && $args['return'] === 'ids' ? [] : [];
        }
        
        $statuses = isset($args['status']) ? (array) $args['status'] : ['completed', 'processing'];
        
        // Parse date_created filter (supports >=date, <date, date...date formats)
        $date_filter = $args['date_created'] ?? null;
        $start_date = null;
        $end_date = null;
        if ($date_filter) {
            if (strpos($date_filter, '...') !== false) {
                list($start_date, $end_date) = explode('...', $date_filter);
            } elseif (strpos($date_filter, '>=') === 0) {
                $start_date = substr($date_filter, 2);
            } elseif (strpos($date_filter, '<') === 0) {
                $end_date = substr($date_filter, 1);
            }
        }
        
        $filtered = [];
        foreach ($orders as $oid => $order) {
            if (!$order instanceof WC_Order) continue;
            
            // Filter by status
            $status = $order->get_status();
            $status_match = false;
            foreach ($statuses as $allowed) {
                $allowed_clean = str_replace('wc-', '', $allowed);
                $status_clean = str_replace('wc-', '', $status);
                if ($allowed_clean === $status_clean) {
                    $status_match = true;
                    break;
                }
            }
            if (!$status_match) continue;
            
            // Filter by customer_id if specified
            if (isset($args['customer_id'])) {
                if ($order->get_customer_id() !== (int) $args['customer_id']) continue;
            }
            
            // Filter by date range
            $order_date = $order->get_date_created();
            if ($order_date) {
                $order_ts = $order_date->getTimestamp();
                if ($start_date && $order_ts < strtotime($start_date)) continue;
                if ($end_date && $order_ts > strtotime($end_date . ' 23:59:59')) continue;
            }
            
            $filtered[$oid] = $order;
        }
        
        // Apply pagination (limit and page)
        $limit = isset($args['limit']) ? (int) $args['limit'] : -1;
        $page = isset($args['page']) ? max(1, (int) $args['page']) : 1;
        
        if ($limit > 0) {
            $offset = ($page - 1) * $limit;
            $filtered = array_slice($filtered, $offset, $limit, true);
        }
        
        if (isset($args['return']) && $args['return'] === 'ids') {
            return array_keys($filtered);
        }
        return array_values($filtered);
    }
}

if (!function_exists('wc_add_notice')) {
    function wc_add_notice($message, $type = 'success') {
        if (!isset($GLOBALS['mock_wc_notices']) || !is_array($GLOBALS['mock_wc_notices'])) {
            $GLOBALS['mock_wc_notices'] = [];
        }
        $GLOBALS['mock_wc_notices'][] = [
            'message' => (string) $message,
            'type' => (string) $type,
        ];
    }
}

// Initialize global mock variables
global $mock_current_user_id, $mock_user_meta, $mock_users, $mock_orders, $mock_session, $mock_customer_spent, $mock_get_posts_results, $mock_wpdb_get_row_results, $mock_wpdb_get_results, $mock_wpdb_get_var_results, $mock_wpdb_last_insert, $mock_wpdb_last_update, $mock_wpdb_last_delete, $mock_wc_products, $mock_wc_product_lookup, $mock_points_balances, $mock_order_points_allocated, $mock_points_log_rows, $mock_purchase_rewards_by_order, $mock_wc_orders_by_id, $mock_wc_get_orders, $mock_user_roles, $mock_shortcodes, $mock_user_capabilities, $mock_is_account_page, $mock_query_vars, $mock_backtrace_summary, $mock_ajax_referer_valid, $mock_wp_verify_nonce_result, $mock_referral_log_messages, $mock_coach_credits_stale_before, $mock_skip_coach_credit_lock;
$mock_current_user_id = 1;
$mock_user_meta = [];
$mock_shortcodes = [];
$mock_user_capabilities = [];
$mock_ajax_referer_valid = null;
$mock_wp_verify_nonce_result = null;
$mock_is_account_page = false;
$mock_query_vars = [];
$mock_backtrace_summary = '';
$mock_users = [];
$mock_orders = [];
$mock_session = [];
$mock_customer_spent = [];
$mock_get_posts_results = [];
$mock_wpdb_get_row_results = [];
$mock_wpdb_get_results = [];
$mock_wpdb_get_var_results = [];
$mock_wpdb_last_insert = null;
$mock_referral_reward_inserts = [];
$mock_wpdb_last_update = null;
$mock_wpdb_last_delete = null;
$mock_points_balances = [];
$mock_order_points_allocated = [];
$mock_points_log_rows = [];
$mock_purchase_rewards_by_order = [];
$mock_wc_orders_by_id = [];
$mock_wc_get_orders = null;
$mock_referral_log_messages = null;
$mock_object_cache = [];
$mock_wpdb_transaction_depth = 0;
$mock_wpdb_transaction_user_meta_snapshot = null;
$mock_wpdb_transaction_inserts_snapshot = null;
$mock_coach_credits_over_debit_drain_balance = [];
$mock_fail_wpdb_insert_tables = [];
$mock_fail_wpdb_commit = false;
$mock_user_roles = [];
$mock_wc_products = [];
$mock_wc_product_lookup = [];

// WooCommerce product stubs
if (!class_exists('WC_Product')) {
    class WC_Product {
        protected $id;
        protected $name;
        protected $type;
        protected $status;
        protected $data;

        public function __construct($id, $name = '', $type = 'simple', $status = 'publish', $data = []) {
            $this->id = $id;
            $this->name = $name ?: 'Product ' . $id;
            $this->type = $type;
            $this->status = $status;
            $this->data = $data;
        }

        public function get_id() {
            return $this->id;
        }

        public function get_name() {
            return $this->name;
        }

        public function is_type($type) {
            return $this->type === $type;
        }

        public function get_permalink() {
            return home_url('/?p=' . $this->id);
        }

        public function get_status() {
            return $this->status;
        }

        public function get_visible_children() {
            return $this->data['children'] ?? [];
        }

        public function get_attributes() {
            return $this->data['attributes'] ?? [];
        }

        public function get_parent_id() {
            return $this->data['parent'] ?? 0;
        }
    }
}

if (!class_exists('WC_Product_Variable')) {
    class WC_Product_Variable extends WC_Product {
        public function __construct($id, $name = '', $status = 'publish', $data = []) {
            parent::__construct($id, $name, 'variable', $status, $data);
        }
    }
}

if (!class_exists('WC_Product_Variation')) {
    class WC_Product_Variation extends WC_Product {
        public function __construct($id, $name = '', $status = 'publish', $data = []) {
            parent::__construct($id, $name, 'variation', $status, $data);
        }
    }
}

if (!function_exists('wc_get_products')) {
    function wc_get_products($args = []) {
        global $mock_wc_products;
        return $mock_wc_products;
    }
}

if (!function_exists('wc_get_product')) {
    function wc_get_product($product_id) {
        global $mock_wc_product_lookup;
        return $mock_wc_product_lookup[$product_id] ?? null;
    }
}

if (!function_exists('wc_get_formatted_variation')) {
    function wc_get_formatted_variation($product, $include_names = true, $skip_attributes = false, $use_accessors = false) {
        if (!method_exists($product, 'get_attributes')) {
            return '';
        }

        $attributes = $product->get_attributes();
        if (empty($attributes)) {
            return '';
        }

        $parts = [];
        foreach ($attributes as $key => $value) {
            $label = $include_names ? ucwords(str_replace(['pa_', '_', '-'], ['', ' ', ' '], $key)) . ': ' : '';
            $parts[] = $label . $value;
        }

        return implode(', ', $parts);
    }
}

// Mock WC class
if (!class_exists('WC')) {
    class WC {
        public static function session() {
            return new class {
                public function get($key, $default = null) {
                    global $mock_session;
                    return $mock_session[$key] ?? $default;
                }
                public function set($key, $value) {
                    global $mock_session;
                    $mock_session[$key] = $value;
                }
                public function __unset($key) {
                    global $mock_session;
                    unset($mock_session[$key]);
                }
            };
        }
    }
}

if (!function_exists('WC')) {
    function WC() {
        static $wc_facade = null;

        if ($wc_facade === null) {
            $wc_facade = new class {
                public $session;

                public function __construct() {
                    $this->session = WC::session();
                }
            };
        }

        return $wc_facade;
    }
}

// Mock WP_User class
if (!class_exists('WP_User')) {
    class WP_User {
        public $ID;
        public $roles = [];
        public $user_login = '';
        public $display_name = '';
        public $user_email = '';

        public function __construct($user_id = 0) {
            $this->ID = $user_id;
            $this->user_login = 'test_user';
            $this->display_name = 'Test User';
            $this->user_email = 'test@example.com';
        }

        public function set_role($role) {
            $this->roles = [$role];
        }

        public function has_cap($cap) {
            $role_obj = get_role($this->roles[0] ?? '');
            return $role_obj ? $role_obj->has_cap($cap) : false;
        }
    }
}

// Mock WP_Role class
if (!class_exists('WP_Role')) {
    class WP_Role {
        private $capabilities = [];

        public function __construct($role, $capabilities = []) {
            $this->capabilities = $capabilities;
        }

        public function has_cap($cap) {
            return isset($this->capabilities[$cap]) && $this->capabilities[$cap];
        }

        public function add_cap($cap, $grant = true) {
            $this->capabilities[$cap] = $grant;
        }
    }
}

// Mock role storage
global $mock_roles;
$mock_roles = [];

if (!function_exists('add_role')) {
    function add_role($role, $display_name, $capabilities = []) {
        global $mock_roles;
        $mock_roles[$role] = new WP_Role($role, $capabilities);
        return $mock_roles[$role];
    }
}

if (!function_exists('get_role')) {
    function get_role($role) {
        global $mock_roles;
        return $mock_roles[$role] ?? null;
    }
}

if (!function_exists('remove_role')) {
    function remove_role($role) {
        global $mock_roles, $mock_remove_role_calls;
        if (!is_array($mock_remove_role_calls)) {
            $mock_remove_role_calls = [];
        }
        $mock_remove_role_calls[] = $role;
        unset($mock_roles[$role]);
        return true;
    }
}

// REST API helpers for Store API context detection
if (!function_exists('trailingslashit')) {
    function trailingslashit($string) {
        return rtrim((string) $string, '/\\') . '/';
    }
}

if (!function_exists('rest_get_url_prefix')) {
    function rest_get_url_prefix() {
        return 'wp-json';
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value) {
        return stripslashes_deep($value);
    }
}

if (!function_exists('stripslashes_deep')) {
    function stripslashes_deep($value) {
        return map_deep($value, 'stripslashes_from_strings_only');
    }
}

if (!function_exists('stripslashes_from_strings_only')) {
    function stripslashes_from_strings_only($value) {
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('map_deep')) {
    function map_deep($value, $callback) {
        if (is_array($value)) {
            foreach ($value as $index => $item) {
                $value[$index] = map_deep($item, $callback);
            }
        } elseif (is_object($value)) {
            $object_vars = get_object_vars($value);
            foreach ($object_vars as $property_name => $property_value) {
                $value->$property_name = map_deep($property_value, $callback);
            }
        } else {
            $value = call_user_func($callback, $value);
        }
        return $value;
    }
}

// Initialize default roles
add_role('administrator', 'Administrator', ['manage_options' => true]);
add_role('subscriber', 'Subscriber', ['read' => true]);
add_role('coach', 'Coach', ['read' => true]);