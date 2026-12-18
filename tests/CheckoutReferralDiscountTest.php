<?php

use PHPUnit\Framework\TestCase;

if (!function_exists('is_admin')) {
    function is_admin() {
        return false;
    }
}

if (!function_exists('wp_doing_ajax')) {
    function wp_doing_ajax() {
        return false;
    }
}

if (!function_exists('is_checkout')) {
    function is_checkout() {
        return true;
    }
}

class CheckoutReferralDiscountTest extends TestCase {
    /** @var InterSoccer_Referral_Admin_Dashboard */
    private $dashboard;

    private function invokeApplyInternal($code, array $args = []) {
        $reflection = new ReflectionClass(InterSoccer_Referral_Admin_Dashboard::class);
        $method = $reflection->getMethod('apply_coach_referral_code_internal');
        $method->setAccessible(true);
        return $method->invoke($this->dashboard, $code, $args);
    }

    protected function setUp(): void {
        require_once __DIR__ . '/../includes/class-admin-dashboard.php';

        $reflection = new ReflectionClass(InterSoccer_Referral_Admin_Dashboard::class);
        $this->dashboard = $reflection->newInstanceWithoutConstructor();

        global $mock_session, $mock_user_meta, $mock_users, $mock_current_user_id, $mock_orders, $mock_wc_get_orders;
        $mock_session = [];
        $mock_user_meta = [];
        $mock_users = [];
        $mock_current_user_id = 501;
        $mock_orders = [];
        $mock_wc_get_orders = function () {
            global $mock_orders;
            return is_array($mock_orders) ? $mock_orders : [];
        };

        $coach = (object) [
            'ID' => 902,
            'roles' => ['coach'],
            'first_name' => 'Taylor',
            'last_name' => 'Swift',
            'display_name' => 'Coach Taylor'
        ];
        $mock_users[$coach->ID] = $coach;
        update_user_meta($coach->ID, 'referral_code', 'COACHSWIFT');

        WC()->cart = new class {
            public $fees = [];
            public $calculate_called = false;
            public $set_session_called = false;
            public function calculate_totals() {
                $this->calculate_called = true;
            }
            public function set_session() {
                $this->set_session_called = true;
            }
            public function get_subtotal() {
                return 100;
            }
            public function add_fee($name, $amount, $taxable = true, $tax_class = '') {
                $this->fees[] = compact('name', 'amount', 'taxable', 'tax_class');
            }
        };
    }

    protected function tearDown(): void {
        global $mock_session, $mock_user_meta, $mock_users, $mock_orders, $mock_wc_get_orders;
        $mock_session = [];
        $mock_user_meta = [];
        $mock_users = [];
        $mock_orders = [];
        $mock_wc_get_orders = null;
        WC()->cart = null;
    }

    public function testCoachReferralApplicationStoresSessionAndAddsDiscount() {
        global $mock_session;

        $result = $this->invokeApplyInternal('COACHSWIFT', [
            'recalculate' => true,
            'context' => 'test'
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('COACHSWIFT', $mock_session['intersoccer_applied_referral_code']);
        $this->assertSame(902, $mock_session['intersoccer_referral_coach_id']);
        $this->assertTrue(WC()->cart->calculate_called);
        $this->assertTrue(WC()->cart->set_session_called);
        $this->assertEquals(10, $result['discount_amount']);

        // Applying fees should add the 10% discount (100 CHF subtotal => 10 CHF).
        $this->dashboard->apply_points_discount_as_fee(WC()->cart);
        $this->assertNotEmpty(WC()->cart->fees);

        $coachFee = null;
        foreach (WC()->cart->fees as $fee) {
            if ($fee['name'] === 'Referral Discount') {
                $coachFee = $fee;
                break;
            }
        }

        $this->assertNotNull($coachFee, 'Coach referral fee should exist');
        $this->assertEquals(-10, $coachFee['amount']);
    }

    public function testCoachReferralApplicationBlocksCustomerCodeConflict() {
        global $mock_session;
        $mock_session['customer_referral_code'] = 'FRIEND123';

        $result = $this->invokeApplyInternal('COACHSWIFT');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('friend referral code', $result['message']);
        $this->assertArrayNotHasKey('intersoccer_applied_referral_code', $mock_session);
    }

    public function testCoachReferralApplicationRejectsInvalidCode() {
        global $mock_users;
        $mock_users = []; // No coach available for lookup

        $result = $this->invokeApplyInternal('UNKNOWN');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Invalid referral code', $result['message']);
    }

    public function testCoachReferralDiscountNotAppliedAfterFirstOrder() {
        global $mock_orders, $mock_wc_orders_by_id;
        $prior = new WC_Order(1234);
        $prior->set_id(1234);
        $prior->set_customer_id(501);
        $prior->set_status('completed');
        $prior->set_date_created(date('Y-m-d H:i:s'));
        $mock_orders = [$prior];
        $mock_wc_orders_by_id = [];

        $result = $this->invokeApplyInternal('COACHSWIFT', [
            'recalculate' => true,
            'context' => 'test'
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['discount_amount']);
        $this->assertStringContainsString('does not receive credit', $result['message']);
        $this->assertStringNotContainsString('will still receive credit', $result['message']);

        // Ensure no coach discount fee is added when calculating totals
        WC()->cart->fees = [];
        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        $coachFee = array_filter(WC()->cart->fees, function($fee) {
            return $fee['name'] === 'Referral Discount';
        });

        $this->assertEmpty($coachFee, 'Coach referral fee should not be added for returning customers');
    }

    public function testDiscountIsMarkedOnOrderAndConsumedOnSuccessfulStatus() {
        global $mock_session, $mock_user_meta, $mock_orders;
        $mock_orders = []; // no successful orders yet

        // Apply referral code and calculate fees (should apply discount + set pending flag)
        $result = $this->invokeApplyInternal('COACHSWIFT', [
            'recalculate' => true,
            'context' => 'test'
        ]);
        $this->assertTrue($result['success']);
        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        $this->assertSame('yes', $mock_session['intersoccer_first_order_discount_pending']);

        // Simulate order creation: discount marker should be written onto the order meta
        $order = new WC_Order(2001);
        $order->set_id(2001);
        $order->set_customer_id(501);

        $this->dashboard->maybe_mark_first_order_discount_on_order($order, []);
        $this->assertSame(1, $order->get_meta('_intersoccer_first_order_discount_applied', true));

        // Now simulate order reaching a successful status; should consume the discount for the customer
        $this->dashboard->maybe_consume_first_order_discount(2001, 'pending', 'processing', $order);
        $this->assertSame(1, (int) get_user_meta(501, 'intersoccer_first_order_discount_consumed', true));

        // The successful order is a qualifying earlier order, so the window blocks
        // another first-time discount. The consumed flag is recorded, not the lock.
        $order->set_status('processing');
        $order->set_date_created(date('Y-m-d H:i:s'));
        $mock_orders = [$order];

        $result2 = $this->invokeApplyInternal('COACHSWIFT', [
            'recalculate' => false,
            'context' => 'test'
        ]);
        $this->assertTrue($result2['success']);
        $this->assertSame(0, $result2['discount_amount']);
        $this->assertStringContainsString('does not receive credit', $result2['message']);
        $this->assertStringNotContainsString('will still receive credit', $result2['message']);
    }

    public function testDiscountCanRetryIfPriorDiscountedOrderNeverBecomesSuccessful() {
        global $mock_orders;
        $mock_orders = []; // still no successful orders in our eligibility check

        // Apply and calculate fees once
        $result = $this->invokeApplyInternal('COACHSWIFT', [
            'recalculate' => true,
            'context' => 'test'
        ]);
        $this->assertTrue($result['success']);
        WC()->cart->fees = [];
        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        // Mark the discount on an order, but do NOT consume (status not successful)
        $order = new WC_Order(2002);
        $order->set_id(2002);
        $order->set_customer_id(501);
        $this->dashboard->maybe_mark_first_order_discount_on_order($order, []);
        $this->dashboard->maybe_consume_first_order_discount(2002, 'pending', 'failed', $order);

        // Second attempt should still apply the discount because it was never consumed on success
        WC()->cart->fees = [];
        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        $coachFee = array_filter(WC()->cart->fees, function($fee) {
            return $fee['name'] === 'Referral Discount';
        });

        $this->assertNotEmpty($coachFee, 'Coach referral fee should be added again when prior order never became successful');
    }
}
