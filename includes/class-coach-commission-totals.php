<?php
/**
 * Coach commission totals for admin views.
 *
 * The Coaches admin page and the dashboard coach performance chart used to add up
 * intersoccer_referral_credits only. Coach referrals recorded before the referral
 * credits order_id column was added (October 15, 2026) have a row in
 * intersoccer_coach_commissions but no credit row, so those coaches showed CHF 0.
 *
 * Each coach referral is counted once, using the same order of preference as the
 * referral payout report: the coach commission record, then the credit row, then
 * the amount stored on the referral. Refund reversals are then subtracted.
 */

if (!defined('ABSPATH')) {
    exit;
}

class InterSoccer_Coach_Commission_Totals {

    /**
     * SQL expression for the net commission of one coach referral row.
     *
     * @param string $r  Alias of the intersoccer_referrals row.
     * @param string $cc Alias of the joined intersoccer_coach_commissions row (may be NULL).
     * @return string
     */
    public static function referral_net_commission_sql($r = 'r', $cc = 'cc') {
        global $wpdb;
        $credits = $wpdb->prefix . 'intersoccer_referral_credits';

        $adjustment_types = "'commission_reversal', 'commission_write_off', 'commission_reinstatement'";

        // Credit rows recorded as earnings for this referral (adjustments excluded).
        $earned_credit = "(SELECT SUM(ec.credit_amount) FROM {$credits} ec
            WHERE ec.referral_id = {$r}.id
              AND (ec.credit_type IS NULL OR ec.credit_type NOT IN ({$adjustment_types})))";

        $gross = "COALESCE({$cc}.commission_amount, {$earned_credit}, {$r}.commission_amount, 0)";

        // Amount reversed by refunds: clawbacks and write-offs, less any reinstatement.
        $reversed = "COALESCE((SELECT SUM(
                CASE
                    WHEN ac.credit_type = 'commission_reversal' THEN ABS(ac.credit_amount)
                    WHEN ac.credit_type = 'commission_write_off' THEN ac.credit_amount
                    WHEN ac.credit_type = 'commission_reinstatement' THEN -ac.credit_amount
                    ELSE 0
                END)
            FROM {$credits} ac
            WHERE ac.referral_id = {$r}.id
              AND ac.credit_type IN ({$adjustment_types})), 0)";

        // A fully refunded commission is marked reversed. A later reinstatement sets it back to approved.
        $fully_reversed = "(LOWER(COALESCE({$cc}.status, '')) = 'reversed'
            OR ({$cc}.id IS NULL AND LOWER(COALESCE({$r}.status, '')) = 'reversed'))";

        return "CASE
            WHEN {$fully_reversed} THEN 0
            WHEN {$gross} - {$reversed} < 0 THEN 0
            ELSE {$gross} - {$reversed}
        END";
    }

    /**
     * SQL for the net commission total of one coach. Expects one %d placeholder for the coach ID.
     *
     * @return string
     */
    public static function coach_total_sql() {
        global $wpdb;
        $net = self::referral_net_commission_sql('r', 'cc');

        return "SELECT COALESCE(SUM({$net}), 0)
            FROM {$wpdb->prefix}intersoccer_referrals r
            LEFT JOIN {$wpdb->prefix}intersoccer_coach_commissions cc
                ON cc.order_id = r.order_id AND cc.coach_id = r.coach_id
            WHERE r.coach_id = %d";
    }

    /**
     * Net commission total for one coach.
     *
     * @param int $coach_id
     * @return float
     */
    public static function get_coach_total($coach_id) {
        global $wpdb;
        $coach_id = (int) $coach_id;
        if ($coach_id <= 0) {
            return 0.0;
        }

        return (float) $wpdb->get_var($wpdb->prepare(self::coach_total_sql(), $coach_id));
    }
}
