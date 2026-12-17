<?php
/**
 * Per-order points cap: checkout entry points and the one-time 9999 upgrade.
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/class-referral-eligibility.php';
require_once dirname(__DIR__) . '/includes/class-points-manager.php';
require_once dirname(__DIR__) . '/includes/class-admin-dashboard.php';

class PointsPerOrderCapTest extends TestCase {

    /** @var InterSoccer_Referral_Admin_Dashboard */
    private $dashboard;

    protected function setUp(): void {
        $reflection = new ReflectionClass(InterSoccer_Referral_Admin_Dashboard::class);
        $this->dashboard = $reflection->newInstanceWithoutConstructor();

        global $mock_current_user_id, $mock_user_meta, $mock_session, $mock_wc_notices, $mock_options;
        $mock_current_user_id = 15;
        $mock_user_meta = [];
        $mock_session = [];
        $mock_wc_notices = [];
        unset($mock_options['intersoccer_max_credits_per_order']);
        unset($mock_options['intersoccer_passive_mode']);
        unset($mock_options[InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION]);
        update_user_meta(15, 'intersoccer_points_balance', 2000);
        $this->setCart(2000);
        unset($GLOBALS['mock_is_checkout']);
        $_SERVER['REQUEST_URI'] = '/checkout/';
    }

    protected function tearDown(): void {
        WC()->cart = null;
        unset($GLOBALS['mock_is_checkout']);
        $_SERVER['REQUEST_URI'] = '/';
    }

    public function test_cart_field_max_uses_the_order_cap() {
        ob_start();
        $this->dashboard->add_points_redemption_field();
        $html = ob_get_clean();

        $this->assertStringContainsString('max="500"', $html);
        $this->assertStringContainsString('data-max-points="500"', $html);
    }

    public function test_cart_field_max_is_the_lowest_of_balance_cart_and_saved_cap() {
        update_option('intersoccer_max_credits_per_order', 250);

        update_user_meta(15, 'intersoccer_points_balance', 2000);
        $this->setCart(2000);
        $this->assertPointsFieldMax('250');

        update_user_meta(15, 'intersoccer_points_balance', 80);
        $this->setCart(400);
        $this->assertPointsFieldMax('80');

        update_user_meta(15, 'intersoccer_points_balance', 800);
        $this->setCart(120.9);
        $this->assertPointsFieldMax('120');
    }

    public function test_update_points_session_clamps_the_posted_amount() {
        $_POST['points_to_redeem'] = '800';
        $_POST['nonce'] = 'test';

        $this->dashboard->update_points_session();

        global $mock_session, $mock_wp_json_response;
        $this->assertSame(500, (int) $mock_session['intersoccer_points_to_redeem']);
        $this->assertSame(500, (int) $mock_wp_json_response['data']['points_to_redeem']);
    }

    public function test_update_points_session_keeps_an_amount_under_the_cap() {
        $_POST['points_to_redeem'] = '400';
        $_POST['nonce'] = 'test';

        $this->dashboard->update_points_session();

        global $mock_session;
        $this->assertSame(400, (int) $mock_session['intersoccer_points_to_redeem']);
    }

    public function test_validate_points_redemption_rejects_an_amount_over_the_cap() {
        $_POST['intersoccer_use_points'] = 'on';
        $_POST['intersoccer_points_to_redeem'] = '800';

        $this->dashboard->validate_points_redemption();

        $messages = array_column($GLOBALS['mock_wc_notices'], 'message');
        $this->assertNotEmpty($messages);
        $this->assertStringContainsString('at most 500', $messages[0]);
    }

    public function test_apply_points_discount_as_fee_clamps_the_session() {
        global $mock_session;
        $mock_session['intersoccer_points_to_redeem'] = 800;

        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        $this->assertSame(500, (int) $mock_session['intersoccer_points_to_redeem']);
        $this->assertNotEmpty(WC()->cart->fees);
        $this->assertSame(-500, (int) WC()->cart->fees[0]['amount']);
    }

    public function test_blocks_and_express_checkout_context_clamps_the_fee() {
        global $mock_session;
        $GLOBALS['mock_is_checkout'] = false;
        $_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/checkout';
        $mock_session['intersoccer_points_to_redeem'] = 900;

        $this->assertTrue($this->dashboard->is_store_api_request());
        $this->assertTrue($this->dashboard->is_points_discount_context());

        $this->dashboard->apply_points_discount_as_fee(WC()->cart);

        $this->assertSame(500, (int) $mock_session['intersoccer_points_to_redeem']);
        $this->assertSame(-500, (int) WC()->cart->fees[0]['amount']);
    }

    public function test_points_manager_apply_and_validate_clamp_the_session() {
        global $mock_session;
        $mock_session['intersoccer_points_to_redeem'] = 800;
        $manager = new InterSoccer_Points_Manager();

        $manager->apply_points_discount();

        $this->assertSame(500, (int) $mock_session['intersoccer_points_to_redeem']);
        $this->assertNotEmpty(WC()->cart->fees);
        $this->assertSame('Points Discount', WC()->cart->fees[0]['name']);
        $this->assertSame(-500, (int) WC()->cart->fees[0]['amount']);

        $this->setCart(2000);
        $mock_session['intersoccer_points_to_redeem'] = 800;
        $manager->validate_points_redemption();

        $this->assertSame(500, (int) $mock_session['intersoccer_points_to_redeem']);
        $this->assertSame([], $GLOBALS['mock_wc_notices']);
    }

    public function test_points_manager_can_redeem_and_max_honor_the_cap() {
        $manager = new InterSoccer_Points_Manager();

        $this->assertSame(500, $manager->get_max_redeemable_points(15));
        $this->assertSame(500, $manager->get_max_redeemable_points(15, 2000));
        $this->assertSame(120, $manager->get_max_redeemable_points(15, 120));
        $this->assertTrue($manager->can_redeem_points(15, 500, 2000));
        $this->assertFalse($manager->can_redeem_points(15, 501, 2000));
    }

    public function test_process_points_redemption_clamps_before_debit() {
        global $mock_session;
        $mock_session['intersoccer_points_to_redeem'] = 800;
        $order = new WC_Order(77);
        $order->set_id(77);
        $order->set_customer_id(15);

        (new InterSoccer_Points_Manager())->process_points_redemption($order, []);

        $this->assertSame(500, (int) $order->get_meta('_intersoccer_points_redeemed'));
        $this->assertSame(1500, (int) get_user_meta(15, 'intersoccer_points_balance', true));
    }

    public function test_a_saved_cap_other_than_the_default_is_enforced() {
        update_option('intersoccer_max_credits_per_order', 250);
        $manager = new InterSoccer_Points_Manager();

        $this->assertSame(250, $manager->get_max_redeemable_points(15, 2000));
        $this->assertFalse($manager->can_redeem_points(15, 251, 2000));
    }

    public function test_upgrade_rewrites_only_9999_and_runs_once() {
        update_option('intersoccer_max_credits_per_order', 9999);
        InterSoccer_Referral_Eligibility::maybe_upgrade_max_credits_per_order();
        $this->assertSame(500, (int) get_option('intersoccer_max_credits_per_order'));
        $this->assertSame('done', get_option(InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION));

        update_option('intersoccer_max_credits_per_order', 9999);
        InterSoccer_Referral_Eligibility::maybe_upgrade_max_credits_per_order();
        $this->assertSame(9999, (int) get_option('intersoccer_max_credits_per_order'));
    }

    public function test_upgrade_keeps_other_saved_values() {
        update_option('intersoccer_max_credits_per_order', 100);
        InterSoccer_Referral_Eligibility::maybe_upgrade_max_credits_per_order();
        $this->assertSame(100, (int) get_option('intersoccer_max_credits_per_order'));

        delete_option(InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION);
        update_option('intersoccer_max_credits_per_order', 750);
        InterSoccer_Referral_Eligibility::maybe_upgrade_max_credits_per_order();
        $this->assertSame(750, (int) get_option('intersoccer_max_credits_per_order'));
        $this->assertSame('done', get_option(InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION));
    }

    public function test_upgrade_does_not_invent_a_value_when_the_option_is_missing() {
        delete_option('intersoccer_max_credits_per_order');
        InterSoccer_Referral_Eligibility::maybe_upgrade_max_credits_per_order();

        $this->assertFalse(get_option('intersoccer_max_credits_per_order', false));
        $this->assertSame('done', get_option(InterSoccer_Referral_Eligibility::MAX_CREDITS_UPGRADE_OPTION));
        $this->assertSame(500, InterSoccer_Referral_Eligibility::max_credits_per_order());
    }

    private function assertPointsFieldMax($expected) {
        ob_start();
        $this->dashboard->add_points_redemption_field();
        $html = ob_get_clean();

        $this->assertStringContainsString('max="' . $expected . '"', $html);
        $this->assertStringContainsString('data-max-points="' . $expected . '"', $html);
    }

    private function setCart($total) {
        WC()->cart = new class($total) {
            public $fees = [];
            private $total;

            public function __construct($total) {
                $this->total = $total;
            }

            public function get_total($context = 'view') {
                return $this->total;
            }

            public function get_subtotal() {
                return $this->total;
            }

            public function get_fees() {
                return [];
            }

            public function add_fee($name, $amount, $taxable = true, $tax_class = '') {
                $this->fees[] = compact('name', 'amount', 'taxable', 'tax_class');
            }
        };
    }
}
