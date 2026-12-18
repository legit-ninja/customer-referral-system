<?php
/**
 * Coach commission totals on the Coaches admin page and the dashboard coach performance chart.
 *
 * Runs the real SQL against fixture rows in in-memory SQLite.
 */

use PHPUnit\Framework\TestCase;

class CoachCommissionTotalsTest extends TestCase {
    private $saved_wpdb;
    /** @var InterSoccer_Test_Sqlite_WPDB */
    private $db;

    protected function setUp(): void {
        require_once __DIR__ . '/../includes/class-coach-commission-totals.php';
        require_once __DIR__ . '/../includes/class-admin-coaches.php';
        require_once __DIR__ . '/../includes/class-admin-dashboard-main.php';
        if (!class_exists('InterSoccer_Test_Sqlite_WPDB')) {
            require_once __DIR__ . '/ROIFirstOrderCandidateSqlTest.php';
        }

        global $wpdb;
        $this->saved_wpdb = $wpdb;
        $this->db = new InterSoccer_Test_Sqlite_WPDB();
        $this->db->users = "wp_users";
        $wpdb = $this->db;

        $this->db->exec("CREATE TABLE wp_users (ID INTEGER PRIMARY KEY, display_name TEXT)");
        $this->db->exec("CREATE TABLE wp_intersoccer_referrals (
            id INTEGER PRIMARY KEY, coach_id INTEGER, customer_id INTEGER, order_id INTEGER,
            commission_amount REAL DEFAULT 0, loyalty_bonus REAL DEFAULT 0, retention_bonus REAL DEFAULT 0,
            status TEXT DEFAULT 'pending', referral_code TEXT)");
        $this->db->exec("CREATE TABLE wp_intersoccer_referral_credits (
            id INTEGER PRIMARY KEY, referral_id INTEGER, customer_id INTEGER, coach_id INTEGER, order_id INTEGER,
            credit_amount REAL DEFAULT 0, credit_type TEXT DEFAULT 'referral', status TEXT DEFAULT 'active')");
        $this->db->exec("CREATE TABLE wp_intersoccer_coach_commissions (
            id INTEGER PRIMARY KEY, coach_id INTEGER, order_id INTEGER, commission_amount REAL DEFAULT 0,
            commission_rate REAL DEFAULT 0, order_total REAL DEFAULT 0, status TEXT DEFAULT 'approved')");
    }

    protected function tearDown(): void {
        global $wpdb;
        $wpdb = $this->saved_wpdb;
    }

    private function coach($id, $name) {
        $this->db->exec("INSERT INTO wp_users (ID, display_name) VALUES ({$id}, " . $this->db->pdo->quote($name) . ")");
    }

    private function referral($id, $coach, $order, $commission, $status = 'completed', $code = 'CODE') {
        $this->db->exec($this->db->prepare(
            "INSERT INTO wp_intersoccer_referrals (id, coach_id, customer_id, order_id, commission_amount, status, referral_code)
             VALUES (%d, %d, %d, %d, %f, %s, %s)",
            $id, $coach, 9000 + $id, $order, $commission, $status, $code
        ));
    }

    private function commission($id, $coach, $order, $amount, $status = 'approved') {
        $this->db->exec($this->db->prepare(
            "INSERT INTO wp_intersoccer_coach_commissions (id, coach_id, order_id, commission_amount, status)
             VALUES (%d, %d, %d, %f, %s)",
            $id, $coach, $order, $amount, $status
        ));
    }

    private function credit($id, $referral, $coach, $order, $amount, $type = 'commission', $status = 'earned') {
        $this->db->exec($this->db->prepare(
            "INSERT INTO wp_intersoccer_referral_credits (id, referral_id, customer_id, coach_id, order_id, credit_amount, credit_type, status)
             VALUES (%d, %d, %d, %d, %d, %f, %s, %s)",
            $id, $referral, 9000 + $referral, $coach, $order, $amount, $type, $status
        ));
    }

    private function coachesPageTotal($coach_id) {
        $page = (new ReflectionClass('InterSoccer_Admin_Coaches'))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod('InterSoccer_Admin_Coaches', 'get_coach_total_commission');
        $method->setAccessible(true);
        return (float) $method->invoke($page, $coach_id);
    }

    private function dashboardTotals() {
        $dashboard = (new ReflectionClass('InterSoccer_Admin_Dashboard_Main'))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod('InterSoccer_Admin_Dashboard_Main', 'get_top_coaches');
        $method->setAccessible(true);
        $totals = [];
        foreach ($method->invoke($dashboard, 10) as $row) {
            $totals[(int) $row->coach_id] = (float) $row->total_commission;
        }
        return $totals;
    }

    /** Older coach referral: commission record exists, credit row was never written. */
    public function testOlderReferralWithCommissionRecordAndNoCreditRowIsCounted() {
        $this->coach(101, 'Older Coach');
        $this->referral(10, 101, 5001, 22.50);
        $this->commission(1, 101, 5001, 22.50);

        $this->assertEqualsWithDelta(22.50, $this->coachesPageTotal(101), 0.001);
        $this->assertEqualsWithDelta(22.50, $this->dashboardTotals()[101], 0.001);
    }

    /** Newer coach referral with a credit row keeps its amount. */
    public function testReferralWithCreditRowIsCounted() {
        $this->coach(102, 'Newer Coach');
        $this->referral(16, 102, 5002, 25.11);
        $this->credit(5, 16, 102, 5002, 25.11);

        $this->assertEqualsWithDelta(25.11, $this->coachesPageTotal(102), 0.001);
    }

    /** A referral with both a commission record and a credit row is counted once, using the commission record. */
    public function testReferralWithCommissionRecordAndCreditRowIsNotDoubleCounted() {
        $this->coach(103, 'Both Records Coach');
        $this->referral(15, 103, 5003, 19.00, 'completed', 'PARTNERSHIP_103');
        $this->commission(5, 103, 5003, 19.00);
        $this->credit(1, 15, 103, 5003, 19.00, 'partnership');

        $this->assertEqualsWithDelta(19.00, $this->coachesPageTotal(103), 0.001);
        $this->assertEqualsWithDelta(19.00, $this->dashboardTotals()[103], 0.001);
    }

    /** Mixed coach: one older referral without a credit row and one newer referral with one. */
    public function testCoachWithOlderAndNewerReferralsCountsBoth() {
        $this->coach(104, 'Mixed Coach');
        $this->referral(12, 104, 5004, 27.90);
        $this->commission(3, 104, 5004, 27.90);
        $this->referral(15, 104, 5005, 19.00, 'completed', 'PARTNERSHIP_104');
        $this->commission(5, 104, 5005, 19.00);
        $this->credit(1, 15, 104, 5005, 19.00, 'partnership');

        $this->assertEqualsWithDelta(46.90, $this->coachesPageTotal(104), 0.001);
        $this->assertEqualsWithDelta(46.90, $this->dashboardTotals()[104], 0.001);
    }

    /** Full refund marks the commission record reversed. */
    public function testFullyRefundedCommissionIsNotCounted() {
        $this->coach(105, 'Refunded Coach');
        $this->referral(20, 105, 5006, 30.00, 'reversed');
        $this->commission(7, 105, 5006, 30.00, 'reversed');
        $this->credit(8, 20, 105, 5006, 30.00);
        $this->credit(9, 20, 105, 5006, -30.00, 'commission_reversal', 'reversed');

        $this->assertEqualsWithDelta(0.00, $this->coachesPageTotal(105), 0.001);
        $this->assertEqualsWithDelta(0.00, $this->dashboardTotals()[105], 0.001);
    }

    /** Older referral refunded in full, with the clawback written off because the balance was spent. */
    public function testFullyRefundedOlderReferralWithWriteOffIsNotCounted() {
        $this->coach(106, 'Write Off Coach');
        $this->referral(21, 106, 5007, 18.00, 'reversed');
        $this->commission(8, 106, 5007, 18.00, 'reversed');
        $this->credit(10, 21, 106, 5007, 18.00, 'commission_write_off', 'written_off');

        $this->assertEqualsWithDelta(0.00, $this->coachesPageTotal(106), 0.001);
    }

    /** Partial refund leaves the commission approved and records a reversal row. */
    public function testPartiallyRefundedCommissionIsReducedByTheReversal() {
        $this->coach(107, 'Partial Refund Coach');
        $this->referral(22, 107, 5008, 40.00);
        $this->commission(9, 107, 5008, 40.00);
        $this->credit(11, 22, 107, 5008, 40.00);
        $this->credit(12, 22, 107, 5008, -10.00, 'commission_reversal', 'reversed');

        $this->assertEqualsWithDelta(30.00, $this->coachesPageTotal(107), 0.001);
    }

    /** Partial refund on an older referral that has no earned credit row. */
    public function testPartiallyRefundedOlderReferralIsReducedByTheReversal() {
        $this->coach(108, 'Partial Older Coach');
        $this->referral(23, 108, 5009, 40.00);
        $this->commission(10, 108, 5009, 40.00);
        $this->credit(13, 23, 108, 5009, -10.00, 'commission_reversal', 'reversed');

        $this->assertEqualsWithDelta(30.00, $this->coachesPageTotal(108), 0.001);
    }

    /** A reinstated commission is counted again. */
    public function testReinstatedCommissionIsCountedAgain() {
        $this->coach(109, 'Reinstated Coach');
        $this->referral(24, 109, 5010, 30.00, 'reversed');
        $this->commission(11, 109, 5010, 30.00, 'approved');
        $this->credit(14, 24, 109, 5010, 30.00);
        $this->credit(15, 24, 109, 5010, -30.00, 'commission_reversal', 'reversed');
        $this->credit(16, 24, 109, 5010, 30.00, 'commission_reinstatement', 'active');

        $this->assertEqualsWithDelta(30.00, $this->coachesPageTotal(109), 0.001);
    }

    /** No commission record and no credit row: fall back to the amount stored on a completed referral. */
    public function testReferralAmountIsUsedWhenNoCommissionRecordOrCreditRowExists() {
        $this->coach(110, 'Fallback Coach');
        $this->referral(25, 110, 5011, 12.00);

        $this->assertEqualsWithDelta(12.00, $this->coachesPageTotal(110), 0.001);
    }

    /** A pending referral with no commission earned adds nothing. */
    public function testPendingReferralAddsNothing() {
        $this->coach(111, 'Pending Coach');
        $this->referral(26, 111, 5012, 0.00, 'pending');

        $this->assertEqualsWithDelta(0.00, $this->coachesPageTotal(111), 0.001);
    }

    /** Customer referrals (no coach) never count toward a coach. */
    public function testCustomerReferralsAreNotCounted() {
        $this->coach(112, 'Coach');
        $this->referral(27, 112, 5013, 15.00);
        $this->commission(12, 112, 5013, 15.00);
        $this->db->exec("INSERT INTO wp_intersoccer_referrals (id, coach_id, customer_id, order_id, commission_amount, status)
                         VALUES (28, NULL, 112, 5014, 99.00, 'completed')");

        $this->assertEqualsWithDelta(15.00, $this->coachesPageTotal(112), 0.001);
    }
}
