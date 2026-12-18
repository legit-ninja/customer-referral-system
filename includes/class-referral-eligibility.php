<?php
/**
 * One referral-eligibility window for every referral reward.
 *
 * A customer is eligible when they have no qualifying earlier order inside the
 * last N calendar months. N is the option intersoccer_referral_eligibility_months
 * (default 18). Zero disables the rule and leaves the customer eligible.
 *
 * Qualifying statuses match the historical evaluate_referral_eligibility() list:
 * completed, processing, and on-hold (with or without the wc- prefix). Pending,
 * cancelled, refunded, and failed orders do not count. On-hold counts because
 * that order is a real booking waiting for payment. Pending does not, because
 * checkout has not confirmed it.
 *
 * The cutoff is "now" in the WordPress timezone (wp_timezone()) minus N months
 * via DateInterval ('P' . N . 'M'), which is what the previous private method
 * used. An earlier order at exactly that instant is inside the window
 * (last >= cutoff) and is not eligible. One day older than the cutoff is outside
 * the window and is eligible.
 *
 * Month-end follows PHP DateInterval overflow, not "last day of the month".
 * 31 August minus 18 months lands on 3 March (February has no 31st; in a
 * non-leap year the 31st overflows by three days). The comparison uses that
 * overflow instant, not the last day of February.
 *
 * Earlier orders match the customer id and the billing email. The email is
 * trimmed and compared case-insensitively, so a guest order and a later
 * logged-in order for the same person are the same history. Empty emails do
 * not match each other. Queries go through wc_get_orders so HPOS and the
 * posts store use the same lookup. The current order id is excluded.
 *
 * @package InterSoccer_Referral
 */

if (!defined('ABSPATH')) {
    exit;
}

class InterSoccer_Referral_Eligibility {

    const DEFAULT_LOOKBACK_MONTHS = 18;

    const DEFAULT_MAX_CREDITS_PER_ORDER = 500;

    /**
     * Saved value that older releases treated as "no per-order cap".
     */
    const LEGACY_UNLIMITED_MAX_CREDITS = 9999;

    /**
     * Option set once the 9999 → 500 upgrade has been considered.
     */
    const MAX_CREDITS_UPGRADE_OPTION = 'intersoccer_max_credits_per_order_cap_upgrade';

    /**
     * Statuses that count as an earlier order. Filterable for compatibility.
     *
     * @return string[]
     */
    public static function qualifying_statuses() {
        $statuses = apply_filters(
            'intersoccer_referral_eligibility_statuses',
            ['wc-completed', 'completed', 'wc-processing', 'processing', 'wc-on-hold', 'on-hold']
        );

        $statuses = array_unique(array_filter((array) $statuses));
        if (empty($statuses)) {
            $statuses = ['wc-completed', 'completed'];
        }

        return array_values($statuses);
    }

    /**
     * Per-order points cap. A missing or non-positive option uses 500.
     * Any other saved value, including a later 9999, is honored.
     *
     * @return int
     */
    public static function max_credits_per_order() {
        $max = (int) get_option('intersoccer_max_credits_per_order', self::DEFAULT_MAX_CREDITS_PER_ORDER);
        if ($max < 1) {
            return self::DEFAULT_MAX_CREDITS_PER_ORDER;
        }

        return $max;
    }

    /**
     * Clamp a client-supplied points amount to the per-order cap.
     *
     * @param int $points
     * @return int
     */
    public static function clamp_points($points) {
        $points = max(0, (int) $points);

        return min($points, self::max_credits_per_order());
    }

    /**
     * Rewrite a saved cap of exactly 9999 to 500, once.
     *
     * Any other saved value is left alone. The flag is written on the first
     * run, so an admin who later saves 9999 keeps that value.
     *
     * @return void
     */
    public static function maybe_upgrade_max_credits_per_order() {
        if (get_option(self::MAX_CREDITS_UPGRADE_OPTION, '') === 'done') {
            return;
        }

        $saved = get_option('intersoccer_max_credits_per_order', false);
        if ($saved !== false && (int) $saved === self::LEGACY_UNLIMITED_MAX_CREDITS) {
            update_option('intersoccer_max_credits_per_order', self::DEFAULT_MAX_CREDITS_PER_ORDER);
        }

        update_option(self::MAX_CREDITS_UPGRADE_OPTION, 'done', true);
    }

    /**
     * Cutoff instant: $now minus $months calendar months in $now's timezone.
     *
     * @param DateTimeImmutable $now
     * @param int               $months
     * @return DateTimeImmutable
     */
    public static function cutoff(DateTimeImmutable $now, $months) {
        $months = max(0, (int) $months);

        return $now->sub(new DateInterval('P' . $months . 'M'));
    }

    /**
     * Normalize a billing email for comparison.
     *
     * @param string $email
     * @return string
     */
    public static function normalize_email($email) {
        $email = trim((string) $email);
        if ($email === '') {
            return '';
        }

        if (function_exists('sanitize_email')) {
            $sanitized = sanitize_email($email);
            if (is_string($sanitized) && $sanitized !== '') {
                $email = $sanitized;
            }
        }

        return strtolower($email);
    }

    /**
     * Billing email for a logged-in customer at checkout, before an order exists.
     *
     * @param int $user_id
     * @return string
     */
    public static function email_for_customer($user_id) {
        $email = '';

        if (function_exists('WC')) {
            $wc = WC();
            if (is_object($wc) && isset($wc->customer) && is_object($wc->customer) && method_exists($wc->customer, 'get_billing_email')) {
                $email = (string) $wc->customer->get_billing_email();
            }
        }

        if (trim($email) === '' && isset($_POST['billing_email'])) {
            $posted = wp_unslash($_POST['billing_email']);
            $email = is_string($posted) ? $posted : '';
        }

        if (trim($email) === '') {
            $email = (string) get_user_meta((int) $user_id, 'billing_email', true);
        }

        if (trim($email) === '' && function_exists('get_userdata')) {
            $user = get_userdata((int) $user_id);
            if ($user && !empty($user->user_email)) {
                $email = (string) $user->user_email;
            }
        }

        return $email;
    }

    /**
     * Evaluate the shared eligibility window.
     *
     * @param int                    $customer_id      0 for a guest.
     * @param int                    $current_order_id Order to exclude. 0 at checkout.
     * @param string                 $billing_email    Current order or checkout email.
     * @param DateTimeImmutable|null $now              Site-local "now". Tests pass this.
     * @return array{eligible:bool,reason:string,lookback_months:int,last_order_id:?int,last_order_date:?string,months_since_last:?int,evaluated_at:string}
     */
    public static function evaluate($customer_id, $current_order_id = 0, $billing_email = '', $now = null) {
        $lookback_months = (int) get_option('intersoccer_referral_eligibility_months', self::DEFAULT_LOOKBACK_MONTHS);
        if ($lookback_months < 0) {
            $lookback_months = 0;
        }

        $timezone = self::site_timezone();
        if ($now instanceof DateTimeImmutable) {
            $now = $now->setTimezone($timezone);
        } elseif ($now instanceof DateTime) {
            $now = DateTimeImmutable::createFromMutable($now)->setTimezone($timezone);
        } else {
            $now = new DateTimeImmutable('now', $timezone);
        }

        $result = [
            'eligible' => true,
            'reason' => 'no_history',
            'lookback_months' => $lookback_months,
            'last_order_id' => null,
            'last_order_date' => null,
            'months_since_last' => null,
            'evaluated_at' => $now->format('Y-m-d H:i:s'),
        ];

        $customer_id = (int) $customer_id;
        $current_order_id = (int) $current_order_id;
        $email = self::normalize_email($billing_email);

        $orders = self::collect_orders($customer_id, $current_order_id, $billing_email);
        $last_order = null;
        $last_timestamp = null;

        foreach ($orders as $order) {
            if (!is_object($order)) {
                continue;
            }

            $order_id = method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
            if ($current_order_id > 0 && $order_id === $current_order_id) {
                continue;
            }

            if (!self::status_qualifies($order)) {
                continue;
            }

            if (!self::order_matches_customer($order, $customer_id, $email)) {
                continue;
            }

            $timestamp = self::order_timestamp($order);
            if ($timestamp === null) {
                if ($last_order === null) {
                    $last_order = $order;
                }
                continue;
            }

            if ($last_timestamp === null || $timestamp > $last_timestamp) {
                $last_timestamp = $timestamp;
                $last_order = $order;
            }
        }

        if ($last_order === null) {
            if ($lookback_months === 0) {
                $result['reason'] = 'rule_disabled';
            }
            return $result;
        }

        $result['last_order_id'] = method_exists($last_order, 'get_id') ? (int) $last_order->get_id() : null;

        if ($last_timestamp === null) {
            if ($lookback_months === 0) {
                $result['reason'] = 'rule_disabled';
            }
            return $result;
        }

        $last_datetime = (new DateTimeImmutable('@' . $last_timestamp))->setTimezone($timezone);
        $result['last_order_date'] = $last_datetime->format('Y-m-d H:i:s');

        $diff = $last_datetime->diff($now);
        $result['months_since_last'] = ($diff->y * 12) + $diff->m;

        if ($lookback_months === 0) {
            $result['reason'] = 'rule_disabled';
            return $result;
        }

        $cutoff = self::cutoff($now, $lookback_months);
        if ($last_datetime >= $cutoff) {
            $result['eligible'] = false;
            $result['reason'] = 'recent_purchase';
        } else {
            $result['reason'] = 'dormant_customer';
        }

        return $result;
    }

    /**
     * @param int    $customer_id
     * @param int    $current_order_id
     * @param string $billing_email
     * @return array<int, object>
     */
    private static function collect_orders($customer_id, $current_order_id, $billing_email) {
        if (!function_exists('wc_get_orders')) {
            return [];
        }

        $statuses = self::qualifying_statuses();
        $exclude = [];
        if ($current_order_id > 0) {
            $exclude[] = $current_order_id;
        }

        $base = [
            'status' => $statuses,
            'exclude' => $exclude,
            'orderby' => 'date',
            'order' => 'DESC',
            'limit' => 20,
            'return' => 'objects',
        ];

        $found = [];
        if ($customer_id > 0) {
            $args = $base;
            $args['customer'] = $customer_id;
            $found = array_merge($found, self::query_orders($args));
        }

        foreach (self::email_query_values($billing_email) as $email) {
            $args = $base;
            $args['billing_email'] = $email;
            $found = array_merge($found, self::query_orders($args));
        }

        return $found;
    }

    /**
     * Trimmed original plus the normalized form, so a case-sensitive store
     * still finds the address wc_get_orders was given.
     *
     * @param string $billing_email
     * @return string[]
     */
    private static function email_query_values($billing_email) {
        $raw = trim((string) $billing_email);
        $normalized = self::normalize_email($raw);
        $values = [];

        if ($normalized !== '') {
            $values[] = $normalized;
        }
        if ($raw !== '' && !in_array($raw, $values, true)) {
            $values[] = $raw;
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<int, object>
     */
    private static function query_orders(array $args) {
        $orders = wc_get_orders($args);
        if (!is_array($orders)) {
            return [];
        }

        $objects = [];
        foreach ($orders as $order) {
            if (is_object($order)) {
                $objects[] = $order;
            }
        }

        return $objects;
    }

    /**
     * @param object $order
     * @return bool
     */
    private static function status_qualifies($order) {
        if (!method_exists($order, 'get_status')) {
            return false;
        }

        $status = self::strip_status_prefix((string) $order->get_status());
        if ($status === '') {
            return false;
        }

        foreach (self::qualifying_statuses() as $allowed) {
            if (self::strip_status_prefix((string) $allowed) === $status) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $status
     * @return string
     */
    private static function strip_status_prefix($status) {
        if (strpos($status, 'wc-') === 0) {
            return substr($status, 3);
        }

        return $status;
    }

    /**
     * @param object $order
     * @param int    $customer_id
     * @param string $normalized_email
     * @return bool
     */
    private static function order_matches_customer($order, $customer_id, $normalized_email) {
        $order_customer = method_exists($order, 'get_customer_id') ? (int) $order->get_customer_id() : 0;
        if ($customer_id > 0 && $order_customer === $customer_id) {
            return true;
        }

        if ($normalized_email === '' || !method_exists($order, 'get_billing_email')) {
            return false;
        }

        $order_email = self::normalize_email($order->get_billing_email());

        return $order_email !== '' && $order_email === $normalized_email;
    }

    /**
     * Completed date, then created date. Null when neither is readable.
     *
     * @param object $order
     * @return int|null
     */
    private static function order_timestamp($order) {
        $date = null;
        if (method_exists($order, 'get_date_completed')) {
            $date = $order->get_date_completed();
        }
        if (!$date && method_exists($order, 'get_date_created')) {
            $date = $order->get_date_created();
        }

        if ($date instanceof DateTimeInterface) {
            return $date->getTimestamp();
        }
        if (is_object($date) && method_exists($date, 'getTimestamp')) {
            return (int) $date->getTimestamp();
        }
        if (is_int($date) || (is_string($date) && ctype_digit($date))) {
            return (int) $date;
        }
        if (is_string($date) && $date !== '') {
            $parsed = strtotime($date);
            return $parsed === false ? null : $parsed;
        }

        return null;
    }

    /**
     * @return DateTimeZone
     */
    private static function site_timezone() {
        if (function_exists('wp_timezone')) {
            $timezone = wp_timezone();
            if ($timezone instanceof DateTimeZone) {
                return $timezone;
            }
        }

        $name = 'UTC';
        if (!empty($GLOBALS['mock_site_timezone']) && is_string($GLOBALS['mock_site_timezone'])) {
            $name = $GLOBALS['mock_site_timezone'];
        } elseif (function_exists('date_default_timezone_get')) {
            $name = date_default_timezone_get();
        }

        try {
            return new DateTimeZone($name);
        } catch (Exception $e) {
            return new DateTimeZone('UTC');
        }
    }
}
