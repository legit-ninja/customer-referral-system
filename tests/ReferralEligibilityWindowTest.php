<?php
/**
 * Shared 18-month referral window: boundary, statuses, guests, and reward paths.
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/class-referral-eligibility.php';
require_once dirname(__DIR__) . '/includes/class-referral-handler.php';
require_once dirname(__DIR__) . '/includes/class-commission-manager.php';
require_once dirname(__DIR__) . '/includes/class-admin-dashboard.php';

class ReferralEligibilityWindowTest extends TestCase {

    /** @var string */
    private $previous_timezone;

    protected function setUp(): void {
        $this->previous_timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $GLOBALS['mock_site_timezone'] = 'UTC';

        global $mock_wc_get_orders, $mock_orders, $mock_wc_orders_by_id, $mock_wc_order_override;
        global $mock_options, $mock_user_meta, $mock_current_user_id;
        global $mock_referral_reward_rows, $mock_referral_reward_inserts, $mock_post_meta, $mock_session;

        $mock_wc_get_orders = null;
        $mock_orders = [];
        $mock_wc_orders_by_id = [];
        $mock_wc_order_override = null;
        $mock_user_meta = [];
        $mock_current_user_id = 1;
        $mock_referral_reward_rows = [];
        $mock_referral_reward_inserts = [];
        $mock_post_meta = [];
        $mock_session = [];
        unset($mock_options['intersoccer_referral_eligibility_months']);
        unset($mock_options[InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION]);
    }

    protected function tearDown(): void {
        date_default_timezone_set($this->previous_timezone);
        unset($GLOBALS['mock_site_timezone']);

        global $mock_wc_get_orders, $mock_wc_order_override, $mock_do_action_callbacks;
        $mock_wc_get_orders = null;
        $mock_wc_order_override = null;
        unset($mock_do_action_callbacks['intersoccer_commission_skipped']);
    }

    public function test_cutoff_uses_calendar_months_and_august_overflows_to_march() {
        $now = new DateTimeImmutable('2026-08-31 15:45:00', new DateTimeZone('UTC'));
        $cutoff = InterSoccer_Referral_Eligibility::cutoff($now, 18);

        $this->assertSame('2025-03-03 15:45:00', $cutoff->format('Y-m-d H:i:s'));
    }

    public function test_order_exactly_18_months_ago_is_inside_the_window() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2024-12-15 12:00:00', 42, 'buyer@example.com');

        $this->assertFalse($result['eligible']);
        $this->assertSame('recent_purchase', $result['reason']);
        $this->assertSame(18, $result['months_since_last']);
    }

    public function test_order_one_day_outside_the_window_is_eligible() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2024-12-14 12:00:00', 42, 'buyer@example.com');

        $this->assertTrue($result['eligible']);
        $this->assertSame('dormant_customer', $result['reason']);
    }

    public function test_order_one_day_inside_the_window_is_not_eligible() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2024-12-16 12:00:00', 42, 'buyer@example.com');

        $this->assertFalse($result['eligible']);
        $this->assertSame('recent_purchase', $result['reason']);
    }

    public function test_month_end_order_on_the_overflow_instant_is_not_eligible() {
        $now = new DateTimeImmutable('2026-08-31 15:45:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2025-03-03 15:45:00', 42, 'buyer@example.com');

        $this->assertFalse($result['eligible']);
        $this->assertSame('recent_purchase', $result['reason']);
    }

    public function test_month_end_order_before_the_overflow_instant_is_eligible() {
        $now = new DateTimeImmutable('2026-08-31 15:45:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2025-03-02 15:45:00', 42, 'buyer@example.com');

        $this->assertTrue($result['eligible']);
        $this->assertSame('dormant_customer', $result['reason']);
    }

    /**
     * @dataProvider earlier_order_status_provider
     */
    public function test_only_qualifying_statuses_count($status, $eligible) {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $result = $this->evaluateAround($now, '2026-06-01 12:00:00', 42, 'buyer@example.com', $status);

        $this->assertSame($eligible, $result['eligible'], 'Status ' . $status);
    }

    public function earlier_order_status_provider() {
        return [
            'completed counts' => ['completed', false],
            'processing counts' => ['processing', false],
            'on-hold counts' => ['on-hold', false],
            'pending does not count' => ['pending', true],
            'cancelled does not count' => ['cancelled', true],
            'refunded does not count' => ['refunded', true],
            'failed does not count' => ['failed', true],
        ];
    }

    public function test_current_order_is_excluded() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $current = $this->makeOrder(20, 42, 'completed', '2026-06-15 12:00:00', 'buyer@example.com');
        $this->stubOrders([$current]);

        $result = InterSoccer_Referral_Eligibility::evaluate(42, 20, 'buyer@example.com', $now);

        $this->assertTrue($result['eligible']);
        $this->assertSame('no_history', $result['reason']);
        $this->assertNull($result['last_order_id']);
    }

    public function test_guest_order_matches_an_earlier_guest_order_by_email() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $prior = $this->makeOrder(10, 0, 'completed', '2026-05-01 09:00:00', 'guest@example.com');
        $this->stubOrders([$prior]);

        $result = InterSoccer_Referral_Eligibility::evaluate(0, 20, 'Guest@Example.com', $now);

        $this->assertFalse($result['eligible']);
        $this->assertSame('recent_purchase', $result['reason']);
        $this->assertSame(10, $result['last_order_id']);
    }

    public function test_logged_in_customer_matches_an_earlier_guest_order_by_email() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $prior = $this->makeOrder(10, 0, 'completed', '2026-05-01 09:00:00', 'GUEST@example.com');
        $this->stubOrders([$prior]);

        $result = InterSoccer_Referral_Eligibility::evaluate(42, 20, ' guest@example.com ', $now);

        $this->assertFalse($result['eligible']);
        $this->assertSame(10, $result['last_order_id']);
    }

    public function test_guest_with_no_recent_order_is_eligible() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $prior = $this->makeOrder(10, 0, 'completed', '2024-01-01 09:00:00', 'guest@example.com');
        $this->stubOrders([$prior]);

        $result = InterSoccer_Referral_Eligibility::evaluate(0, 20, 'guest@example.com', $now);

        $this->assertTrue($result['eligible']);
        $this->assertSame('dormant_customer', $result['reason']);
    }

    public function test_empty_emails_do_not_match_each_other() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $prior = $this->makeOrder(10, 0, 'completed', '2026-05-01 09:00:00', '');
        $this->stubOrders([$prior]);

        $result = InterSoccer_Referral_Eligibility::evaluate(0, 20, '  ', $now);

        $this->assertTrue($result['eligible']);
        $this->assertSame('no_history', $result['reason']);
    }

    public function test_same_customer_id_matches_even_when_the_email_differs() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $prior = $this->makeOrder(10, 42, 'completed', '2026-05-01 09:00:00', 'old@example.com');
        $this->stubOrders([$prior]);

        $result = InterSoccer_Referral_Eligibility::evaluate(42, 20, 'new@example.com', $now);

        $this->assertFalse($result['eligible']);
    }

    public function test_wc_get_orders_is_called_with_customer_and_billing_email() {
        $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $calls = [];
        $GLOBALS['mock_wc_get_orders'] = function ($args) use (&$calls) {
            $calls[] = $args;
            return [];
        };

        InterSoccer_Referral_Eligibility::evaluate(42, 20, 'Buyer@Example.com', $now);

        $customers = [];
        $emails = [];
        foreach ($calls as $args) {
            $this->assertSame('objects', $args['return']);
            $this->assertContains(20, $args['exclude']);
            if (isset($args['customer'])) {
                $customers[] = $args['customer'];
            }
            if (isset($args['billing_email'])) {
                $emails[] = $args['billing_email'];
            }
        }

        $this->assertContains(42, $customers);
        $this->assertNotEmpty($emails);
        $this->assertContains('buyer@example.com', array_map('strtolower', $emails));
    }

    public function test_coach_commission_is_skipped_for_a_recent_order() {
        $paid = $this->runCommission('2026-06-01 12:00:00');

        $this->assertFalse($paid['inserted']);
        $this->assertSame('outside_eligibility_window', $paid['skip_reason']);
    }

    public function test_coach_commission_is_paid_when_the_earlier_order_is_outside_the_window() {
        $paid = $this->runCommission('2024-01-01 12:00:00');

        $this->assertTrue($paid['inserted']);
        $this->assertNull($paid['skip_reason']);
    }

    public function test_coach_code_bonus_is_withheld_for_a_recent_order_and_paid_when_dormant() {
        $recent = $this->runCoachBonus('2026-06-01 12:00:00', 15, 'buyer@example.com');
        $this->assertFalse($recent);

        $dormant = $this->runCoachBonus('2024-01-01 12:00:00', 16, 'buyer@example.com');
        $this->assertTrue($dormant);
    }

    public function test_coach_code_bonus_matches_guest_email() {
        $blocked = $this->runCoachBonus('2026-06-01 12:00:00', 0, 'Guest@Example.com', 31);
        $this->assertFalse($blocked);

        global $mock_referral_reward_rows, $mock_referral_reward_inserts, $mock_post_meta;
        $mock_referral_reward_rows = [];
        $mock_referral_reward_inserts = [];
        $mock_post_meta = [];

        $allowed = $this->runCoachBonus('2024-01-01 12:00:00', 0, 'guest@example.com', 32);
        $this->assertTrue($allowed);
    }

    public function test_first_order_discount_follows_the_window_including_guest_email() {
        $dashboard = $this->dashboard();
        $method = new ReflectionMethod(InterSoccer_Referral_Admin_Dashboard::class, 'customer_is_eligible_for_first_order_discount');
        $method->setAccessible(true);

        global $mock_current_user_id;
        $mock_current_user_id = 77;
        update_user_meta(77, 'billing_email', 'guest@example.com');

        $nowish = date('Y-m-d H:i:s');
        $prior = $this->makeOrder(10, 0, 'completed', $nowish, 'Guest@Example.com');
        $this->stubOrders([$prior]);
        $this->assertFalse($method->invoke($dashboard, 77));

        $prior->set_date_completed('2020-01-01 00:00:00');
        $this->assertTrue($method->invoke($dashboard, 77));
    }

    public function test_checkout_message_does_not_promise_credit_for_a_friend_code() {
        $dashboard = $this->dashboard();
        global $mock_users, $mock_current_user_id, $mock_session;

        $mock_current_user_id = 501;
        $friend = (object) [
            'ID' => 88,
            'roles' => ['customer'],
            'first_name' => 'Sam',
            'last_name' => 'Lee',
            'display_name' => 'Sam Lee',
        ];
        $mock_users = [88 => $friend];
        update_user_meta(88, 'intersoccer_customer_referral_code', 'FRIEND88');

        $prior = $this->makeOrder(10, 501, 'completed', date('Y-m-d H:i:s'), 'buyer@example.com');
        $this->stubOrders([$prior]);

        WC()->cart = new class {
            public function calculate_totals() {
            }
            public function set_session() {
            }
            public function get_subtotal() {
                return 100;
            }
            public function add_fee($name, $amount, $taxable = true, $tax_class = '') {
            }
        };

        $apply = new ReflectionMethod(InterSoccer_Referral_Admin_Dashboard::class, 'apply_coach_referral_code_internal');
        $apply->setAccessible(true);
        $result = $apply->invoke($dashboard, 'FRIEND88', ['recalculate' => false]);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['discount_amount']);
        $this->assertStringContainsString('does not earn points', $result['message']);
        $this->assertStringNotContainsString('will still earn', $result['message']);
        $this->assertArrayHasKey('intersoccer_applied_referral_code', $mock_session);

        WC()->cart = null;
    }

    /**
     * @param string $prior_date
     * @return array{inserted:bool,skip_reason:?string}
     */
    private function runCommission($prior_date) {
        global $mock_wpdb_get_row_results, $mock_wpdb_last_insert, $mock_wc_order_override, $mock_do_action_callbacks;

        $mock_wpdb_last_insert = null;
        $skip_reason = null;
        $mock_do_action_callbacks['intersoccer_commission_skipped'] = [
            function ($order_id, $coach_id, $reason) use (&$skip_reason) {
                $skip_reason = $reason;
            },
        ];
        $mock_wpdb_get_row_results = [
            '__queue__' => [
                function () {
                    return (object) [
                        'id' => 42,
                        'coach_id' => 7,
                        'customer_id' => 5,
                        'order_id' => 555,
                        'purchase_count' => 1,
                        'status' => 'pending',
                        'referral_code' => 'COACH7',
                    ];
                },
            ],
        ];

        $order = new WC_Order(555);
        $order->set_id(555);
        $order->set_total(180);
        $order->set_tax_total(18);
        $order->set_customer_id(5);
        $order->set_status('completed');
        $order->set_billing_email('buyer@example.com');
        $mock_wc_order_override = $order;

        $prior = $this->makeOrder(10, 5, 'completed', $prior_date, 'buyer@example.com');
        $this->stubOrders([$prior, $order]);

        InterSoccer_Commission_Manager::get_instance()->process_referral_commissions(555);

        $inserted = is_array($mock_wpdb_last_insert)
            && isset($mock_wpdb_last_insert['data']['credit_type'])
            && $mock_wpdb_last_insert['data']['credit_type'] === 'commission';

        return [
            'inserted' => $inserted,
            'skip_reason' => $skip_reason,
        ];
    }

    /**
     * @param string $prior_date
     * @param int    $customer_id
     * @param string $email
     * @param int    $order_id
     * @return bool Whether a coach reward row was inserted.
     */
    private function runCoachBonus($prior_date, $customer_id, $email, $order_id = 30) {
        global $mock_wc_order_override, $mock_referral_reward_rows;

        $order = new WC_Order($order_id);
        $order->set_id($order_id);
        $order->set_customer_id($customer_id);
        $order->set_status('completed');
        $order->set_billing_email($email);
        $order->update_meta_data('_intersoccer_referral_code', 'COACHCODE');
        $order->update_meta_data('_intersoccer_referring_coach_id', 7);
        $mock_wc_order_override = $order;

        $prior = $this->makeOrder(10, 0, 'completed', $prior_date, $email);
        $this->stubOrders([$prior]);

        if (!class_exists('InterSoccer_Points_Manager')) {
            require_once dirname(__DIR__) . '/includes/class-points-manager.php';
        }

        InterSoccer_Commission_Manager::get_instance()->process_referral_code_rewards($order_id, 'test');

        foreach ((array) $mock_referral_reward_rows as $row) {
            if ((int) $row->order_id === $order_id && (int) $row->coach_id === 7) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return InterSoccer_Referral_Admin_Dashboard
     */
    private function dashboard() {
        $reflection = new ReflectionClass(InterSoccer_Referral_Admin_Dashboard::class);
        return $reflection->newInstanceWithoutConstructor();
    }

    private function evaluateAround(DateTimeImmutable $now, $prior_date, $customer_id, $email, $status = 'completed') {
        $prior = $this->makeOrder(10, $customer_id, $status, $prior_date, $email);
        $this->stubOrders([$prior]);

        return InterSoccer_Referral_Eligibility::evaluate($customer_id, 20, $email, $now);
    }

    private function stubOrders(array $orders) {
        $GLOBALS['mock_wc_get_orders'] = function () use ($orders) {
            return $orders;
        };
    }

    /**
     * @return WC_Order
     */
    private function makeOrder($id, $customer_id, $status, $date, $email) {
        $order = new WC_Order($id);
        $order->set_id($id);
        $order->set_customer_id($customer_id);
        $order->set_status($status);
        $order->set_date_completed($date);
        $order->set_billing_email($email);

        return $order;
    }
}
