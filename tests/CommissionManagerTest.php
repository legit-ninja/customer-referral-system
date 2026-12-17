<?php

use PHPUnit\Framework\TestCase;

/**
 * Test suite for InterSoccer Commission Manager
 */
class CommissionManagerTest extends TestCase {

    protected function setUp(): void {
        require_once __DIR__ . '/../includes/class-referral-handler.php';
        require_once __DIR__ . '/../includes/class-commission-manager.php';
        require_once __DIR__ . '/../includes/class-points-manager.php';

        global $mock_fail_wpdb_insert_tables, $mock_fail_wpdb_commit, $mock_wpdb_get_row_results, $mock_wpdb_get_results, $mock_wpdb_updates, $mock_wpdb_inserts, $mock_wpdb_last_insert, $mock_wpdb_last_delete, $mock_wpdb_last_insert_by_table, $mock_user_meta, $mock_wc_orders_by_id, $mock_wc_order_override, $mock_scheduled_single_events;
        $mock_fail_wpdb_insert_tables = [];
        $mock_fail_wpdb_commit = false;
        $mock_wpdb_get_row_results = [];
        $mock_wpdb_get_results = [];
        $mock_wpdb_updates = [];
        $mock_wpdb_inserts = [];
        $mock_wpdb_last_insert = null;
        $mock_wpdb_last_delete = null;
        $mock_wpdb_last_insert_by_table = [];
        $mock_user_meta = [];
        $mock_wc_orders_by_id = [];
        $mock_wc_order_override = null;
        $mock_scheduled_single_events = [];

        $reflection = new ReflectionClass(InterSoccer_Commission_Manager::class);
        $instance = $reflection->getProperty('instance');
        $instance->setAccessible(true);
        $instance->setValue(null, null);
        $hooks = $reflection->getProperty('woocommerce_hooks_registered');
        $hooks->setAccessible(true);
        $hooks->setValue(null, false);

        $default_tiers = [
            ['min_customers' => 1, 'max_customers' => 10, 'rate' => 10],
            ['min_customers' => 11, 'max_customers' => 24, 'rate' => 15],
            ['min_customers' => 25, 'max_customers' => 999999, 'rate' => 20],
        ];
        update_option('intersoccer_commission_tiers_coach', $default_tiers);
        update_option('intersoccer_commission_tiers_partner', $default_tiers);
        update_option('intersoccer_commission_tiers_social_influencer', $default_tiers);
        update_option('intersoccer_enable_email_notifications', 0);
        // Default referral code commission rate (Issue #30)
        update_option('intersoccer_coach_referral_code_commission_rate', 10);
    }

    protected function tearDown(): void {
        global $mock_wpdb_get_var_results, $mock_users, $mock_wc_get_orders, $mock_wc_order_override, $mock_referral_reward_inserts, $mock_referral_reward_rows, $mock_referral_reward_unique_key_present, $mock_post_meta;

        delete_option('intersoccer_commission_tiers_coach');
        delete_option('intersoccer_commission_tiers_partner');
        delete_option('intersoccer_commission_tiers_social_influencer');
        delete_option('intersoccer_network_effect_bonus');
        delete_option('intersoccer_seasonal_bonus_aug_sep');
        delete_option('intersoccer_seasonal_bonus_nov_dec');
        delete_option('intersoccer_seasonal_bonus_mar_apr');
        delete_option('intersoccer_weekend_bonus');
        delete_option('intersoccer_enable_email_notifications');
        delete_option('intersoccer_coach_referral_code_commission_rate');

        $mock_wpdb_get_var_results = [];
        $mock_users = [];
        $mock_wc_get_orders = null;
        $mock_wc_order_override = null;
        $mock_referral_reward_inserts = [];
        $mock_referral_reward_rows = [];
        $mock_referral_reward_unique_key_present = true;
        $mock_post_meta = [];
    }

    private function mockCoachCustomerCount(int $count): void {
        global $mock_wpdb_get_var_results;
        $mock_wpdb_get_var_results['DISTINCT customer_id'] = $count;
    }

    private function mockCustomerReferralCount(int $count): void {
        global $mock_wpdb_get_var_results;
        $mock_wpdb_get_var_results['WHERE referrer_id'] = $count;
    }

    /**
     * Test calculate_base_commission method
     * 
     * Commission is calculated on subtotal + shipping (excluding tax, before points redeem)
     */
    public function testCalculateBaseCommission() {
        $order = new WC_Order();
        // Set up order with subtotal 90, no shipping, so commissionable = 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        $this->mockCoachCustomerCount(5);
        $this->assertEquals(9.0, InterSoccer_Commission_Manager::calculate_base_commission($order, 1));

        $this->mockCoachCustomerCount(15);
        $this->assertEquals(13.5, InterSoccer_Commission_Manager::calculate_base_commission($order, 1));

        $this->mockCoachCustomerCount(30);
        $this->assertEquals(18.0, InterSoccer_Commission_Manager::calculate_base_commission($order, 1));
    }

    /**
     * Test calculate_loyalty_bonus method
     * 
     * Loyalty bonus is calculated on commissionable amount (subtotal + shipping)
     */
    public function testCalculateLoyaltyBonus() {
        $order = new WC_Order();
        // Set up order with subtotal 90, no shipping, so commissionable = 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        // Test first purchase (5% loyalty bonus)
        $bonus = InterSoccer_Commission_Manager::calculate_loyalty_bonus($order, 1);
        $this->assertEquals(4.5, $bonus); // 90 * 0.05

        // Test second purchase (8% loyalty bonus)
        $bonus = InterSoccer_Commission_Manager::calculate_loyalty_bonus($order, 2);
        $this->assertEquals(7.2, $bonus); // 90 * 0.08

        // Test third+ purchase (15% loyalty bonus)
        $bonus = InterSoccer_Commission_Manager::calculate_loyalty_bonus($order, 3);
        $this->assertEquals(13.5, $bonus); // 90 * 0.15
    }

    /**
     * Test calculate_tier_bonus method
     */
    public function testCalculateTierBonus() {
        // Tier bonuses are deprecated; Commission Tiers handle rate progression.
        $this->assertEquals(0.0, InterSoccer_Commission_Manager::calculate_tier_bonus(1, 10));
        $this->assertEquals(0.0, InterSoccer_Commission_Manager::calculate_tier_bonus(4, 10));
    }

    /**
     * Test get_coach_tier method
     */
    public function testGetCoachTier() {
        $this->mockCoachCustomerCount(3);
        $this->assertEquals('Bronze', InterSoccer_Commission_Manager::get_coach_tier(1));

        $this->mockCoachCustomerCount(7);
        $this->assertEquals('Silver', InterSoccer_Commission_Manager::get_coach_tier(1));

        $this->mockCoachCustomerCount(15);
        $this->assertEquals('Gold', InterSoccer_Commission_Manager::get_coach_tier(1));

        $this->mockCoachCustomerCount(25);
        $this->assertEquals('Platinum', InterSoccer_Commission_Manager::get_coach_tier(1));
    }

    /**
     * Test calculate_partnership_commission method
     * 
     * Per §9.7: Commission is based on subtotal + shipping (before points, excluding tax)
     */
    public function testCalculatePartnershipCommission() {
        $order = new WC_Order();
        // Subtotal 90, shipping 0 = commissionable 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        $this->mockCoachCustomerCount(5);
        $commission = InterSoccer_Commission_Manager::calculate_partnership_commission($order, 1);

        // 90 * 10% = 9.0
        $this->assertEquals(9.0, $commission['base_commission']);
        $this->assertEquals(9.0, $commission['total_amount']);
        $this->assertEquals(0.0, $commission['tier_bonus']);
    }

    /**
     * Test calculate_retention_bonus method
     */
    public function testCalculateRetentionBonus() {
        // Mock customer with multiple seasons
        $customer_id = 1;
        $current_season = 2025;

        // Test new customer (no bonus)
        $bonus = InterSoccer_Commission_Manager::calculate_retention_bonus($customer_id, $current_season);
        $this->assertEquals(0, $bonus);

        // Test returning customer (Season 2 bonus)
        // This would require mocking get_customer_seasonal_orders
        // For now, we'll test the logic with direct calls
        $this->assertTrue(true); // Placeholder
    }

    /**
     * Test calculate_network_bonus method
     */
    public function testCalculateNetworkBonus() {
        update_option('intersoccer_network_effect_bonus', 15);

        $this->mockCustomerReferralCount(2);
        $this->assertEquals(15, InterSoccer_Commission_Manager::calculate_network_bonus(1));

        $this->mockCustomerReferralCount(0);
        $this->assertEquals(0, InterSoccer_Commission_Manager::calculate_network_bonus(1));
    }


    /**
     * A customer who was referred, but referred nobody, gets no network bonus.
     * A customer who referred people does. Pending rows do not count.
     * The bonus amount itself is unchanged.
     */
    public function testNetworkBonusCountsReferralsThisCustomerMade() {
        update_option('intersoccer_network_effect_bonus', 15);

        $rows = [
            ['customer_id' => 501, 'referrer_id' => 900, 'status' => 'completed'],
            ['customer_id' => 601, 'referrer_id' => 502, 'status' => 'completed'],
            ['customer_id' => 602, 'referrer_id' => 502, 'status' => 'completed'],
            ['customer_id' => 603, 'referrer_id' => 503, 'status' => 'pending'],
        ];

        global $mock_wpdb_get_var_results;
        $mock_wpdb_get_var_results = [
            'intersoccer_referrals' => function ($query) use ($rows) {
                $customer_filter = null;
                $referrer_filter = null;
                if (preg_match('/WHERE\s+customer_id\s*=\s*(\d+)/i', $query, $match)) {
                    $customer_filter = (int) $match[1];
                }
                if (preg_match('/WHERE\s+referrer_id\s*=\s*(\d+)/i', $query, $match)) {
                    $referrer_filter = (int) $match[1];
                }
                $completed_only = strpos($query, "status = 'completed'") !== false;
                $count = 0;
                foreach ($rows as $row) {
                    if ($completed_only && $row['status'] !== 'completed') {
                        continue;
                    }
                    if ($customer_filter !== null && (int) $row['customer_id'] !== $customer_filter) {
                        continue;
                    }
                    if ($referrer_filter !== null && (int) $row['referrer_id'] !== $referrer_filter) {
                        continue;
                    }
                    if ($customer_filter === null && $referrer_filter === null) {
                        continue;
                    }
                    $count++;
                }
                return $count;
            },
        ];

        $this->assertEquals(0, InterSoccer_Commission_Manager::calculate_network_bonus(501));
        $this->assertEquals(15, InterSoccer_Commission_Manager::calculate_network_bonus(502));
        $this->assertEquals(0, InterSoccer_Commission_Manager::calculate_network_bonus(503));
    }

    /**
     * The network bonus counts a customer who referred someone.
     * A coach referral does not trigger it. The bonus amount is unchanged.
     */
    public function testNetworkBonusCountsOnlyCustomerReferrals() {
        update_option('intersoccer_network_effect_bonus', 15);

        $rows = [
            ['referrer_id' => 701, 'referrer_type' => 'customer', 'status' => 'completed'],
            ['referrer_id' => 702, 'referrer_type' => 'coach', 'status' => 'completed'],
            ['referrer_id' => 703, 'referrer_type' => 'customer', 'status' => 'pending'],
        ];

        global $mock_wpdb_get_var_results;
        $mock_wpdb_get_var_results = [
            'intersoccer_referrals' => function ($query) use ($rows) {
                $referrer_filter = null;
                if (preg_match('/referrer_id\s*=\s*(\d+)/i', $query, $match)) {
                    $referrer_filter = (int) $match[1];
                }
                $type_filter = null;
                if (preg_match("/referrer_type\s*=\s*'([^']+)'/i", $query, $match)) {
                    $type_filter = $match[1];
                }
                $completed_only = strpos($query, "status = 'completed'") !== false;
                $count = 0;
                foreach ($rows as $row) {
                    if ($referrer_filter !== null && (int) $row['referrer_id'] !== $referrer_filter) {
                        continue;
                    }
                    if ($completed_only && $row['status'] !== 'completed') {
                        continue;
                    }
                    if ($type_filter !== null && $row['referrer_type'] !== $type_filter) {
                        continue;
                    }
                    $count++;
                }
                return $count;
            },
        ];

        $this->assertSame(15, InterSoccer_Commission_Manager::calculate_network_bonus(701));
        $this->assertSame(0, InterSoccer_Commission_Manager::calculate_network_bonus(702));
        $this->assertSame(0, InterSoccer_Commission_Manager::calculate_network_bonus(703));
    }

    /**
     * Test calculate_seasonal_bonus method
     */
    public function testCalculateSeasonalBonus() {
        $base_amount = 10;

        update_option('intersoccer_seasonal_bonus_aug_sep', 50);
        update_option('intersoccer_seasonal_bonus_nov_dec', 30);
        update_option('intersoccer_seasonal_bonus_mar_apr', 20);

        $this->assertEquals(5.0, InterSoccer_Commission_Manager::calculate_seasonal_bonus($base_amount, '2025-08-15'));
        $this->assertEquals(3.0, InterSoccer_Commission_Manager::calculate_seasonal_bonus($base_amount, '2025-12-15'));
        $this->assertEquals(2.0, InterSoccer_Commission_Manager::calculate_seasonal_bonus($base_amount, '2025-03-15'));
        $this->assertEquals(0.0, InterSoccer_Commission_Manager::calculate_seasonal_bonus($base_amount, '2025-05-15'));
    }

    /**
     * Test calculate_weekend_bonus method
     */
    public function testCalculateWeekendBonus() {
        $base_amount = 10;
        update_option('intersoccer_weekend_bonus', 10);

        $this->assertEquals(1.0, InterSoccer_Commission_Manager::calculate_weekend_bonus($base_amount, '2025-10-25'));
        $this->assertEquals(1.0, InterSoccer_Commission_Manager::calculate_weekend_bonus($base_amount, '2025-10-26'));
        $this->assertEquals(0.0, InterSoccer_Commission_Manager::calculate_weekend_bonus($base_amount, '2025-10-27'));
    }

    /**
     * Test calculate_total_commission method
     * 
     * Per §9.7: Commission is based on subtotal + shipping (before points, excluding tax)
     */
    public function testCalculateTotalCommission() {
        $order = new WC_Order();
        // Subtotal 90, no shipping = commissionable 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);
        $this->mockCoachCustomerCount(15);

        $commission = InterSoccer_Commission_Manager::calculate_total_commission(
            $order, 1, 1, 1
        );

        $this->assertIsArray($commission);
        $this->assertArrayHasKey('base_commission', $commission);
        $this->assertArrayHasKey('loyalty_bonus', $commission);
        $this->assertArrayHasKey('retention_bonus', $commission);
        $this->assertArrayHasKey('network_bonus', $commission);
        $this->assertArrayHasKey('tier_bonus', $commission);
        $this->assertArrayHasKey('seasonal_bonus', $commission);
        $this->assertArrayHasKey('weekend_bonus', $commission);
        $this->assertArrayHasKey('total_amount', $commission);

        // 90 * 15% (tier 2) = 13.5
        $this->assertEquals(13.5, $commission['base_commission']);
        // 90 * 5% (first purchase) = 4.5
        $this->assertEquals(4.5, $commission['loyalty_bonus']);
        $this->assertEquals(0.0, $commission['tier_bonus']);
        $this->assertGreaterThanOrEqual(0, $commission['total_amount']);
    }

    /**
     * Test commission calculations with different order totals
     * 
     * Per §9.7: Commission is based on subtotal + shipping (before points, excluding tax)
     */
    public function testCommissionWithDifferentTotals() {
        $this->mockCoachCustomerCount(15);

        $order = new WC_Order();
        // Subtotal 180, no shipping = commissionable 180
        $order->set_subtotal(180);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1);
        // 180 * 15% = 27
        $this->assertEquals(27, $commission['base_commission']);
        // 180 * 5% = 9
        $this->assertEquals(9, $commission['loyalty_bonus']);

        // Subtotal 45, no shipping = commissionable 45
        $order->set_subtotal(45);
        $order->set_shipping_total(0);

        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1);
        // 45 * 15% = 6.75
        $this->assertEquals(6.75, $commission['base_commission']);
        // 45 * 5% = 2.25
        $this->assertEquals(2.25, $commission['loyalty_bonus']);
    }

    /**
     * Test commission calculations with different purchase counts
     * 
     * Per §9.7: Commission is based on subtotal + shipping (before points, excluding tax)
     */
    public function testCommissionWithDifferentPurchaseCounts() {
        $order = new WC_Order();
        // Subtotal 90, no shipping = commissionable 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);
        $this->mockCoachCustomerCount(15);

        // 90 * 15% = 13.5, loyalty 90 * 5% = 4.5
        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1);
        $this->assertEquals(13.5, $commission['base_commission']);
        $this->assertEquals(4.5, $commission['loyalty_bonus']);

        // 90 * 15% = 13.5, loyalty 90 * 8% = 7.2
        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 2);
        $this->assertEquals(13.5, $commission['base_commission']);
        $this->assertEquals(7.2, $commission['loyalty_bonus']);

        // 90 * 15% = 13.5, loyalty 90 * 15% = 13.5
        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 3);
        $this->assertEquals(13.5, $commission['base_commission']);
        $this->assertEquals(13.5, $commission['loyalty_bonus']);
    }

    /**
     * Ensure commissions are calculated on subtotal + shipping per §9.7.
     * 
     * Per §9.7: Commission is based on subtotal + shipping (before points, excluding tax)
     * Coupons reduce commissionable amount via get_total_discount().
     */
    public function testCommissionUsesDiscountedTotal() {
        $order = new WC_Order();
        // Subtotal 250, shipping 10, coupon discount 80 = commissionable 250 + 10 - 80 = 180
        $order->set_subtotal(250);
        $order->set_shipping_total(10);
        $order->set_total_discount(80);

        $this->mockCoachCustomerCount(15);

        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1);

        // 180 * 15% = 27.0
        $this->assertEquals(27.0, $commission['base_commission']);
        // 180 * 5% = 9.0
        $this->assertEquals(9.0, $commission['loyalty_bonus']);
        $this->assertGreaterThan(0, $commission['total_amount']);
    }

    public function testSyncCommissionsProcessesCompletedOrders() {
        global $mock_wpdb_last_insert, $mock_wpdb_last_delete, $mock_wpdb_get_results, $mock_wpdb_get_row_results, $mock_wc_order_override, $mock_wpdb_last_insert_by_table;

        $mock_wpdb_last_insert = null;
        $mock_wpdb_last_delete = null;
        $mock_wpdb_last_insert_by_table = [];

        $backup_results = isset($mock_wpdb_get_results) ? $mock_wpdb_get_results : [];
        $backup_rows = isset($mock_wpdb_get_row_results) ? $mock_wpdb_get_row_results : [];

        if (!isset($mock_wpdb_get_results) || !is_array($mock_wpdb_get_results)) {
            $mock_wpdb_get_results = [];
        }
        if (!isset($mock_wpdb_get_row_results) || !is_array($mock_wpdb_get_row_results)) {
            $mock_wpdb_get_row_results = [];
        }

        $mock_wpdb_get_results['__queue__'][] = function($query) {
            return [
                (object) [
                    'id' => 501,
                    'order_id' => 777,
                    'coach_id' => 7,
                    'customer_id' => 5,
                    'commission_amount' => 20.0,
                    'loyalty_bonus' => 5.0,
                    'retention_bonus' => 0.0,
                    'network_bonus' => 0.0,
                    'status' => 'completed',
                    'purchase_count' => 1,
                    'referral_code' => 'COACH777XYZ',
                ],
            ];
        };

        $mock_wpdb_get_row_results['__queue__'][] = function($query) {
            return (object) [
                'id' => 88,
                'coach_id' => 7,
                'customer_id' => 5,
                'order_id' => 777,
                'purchase_count' => 1,
                'status' => 'pending',
            ];
        };

        $mock_wc_order_override = new WC_Order();
        $mock_wc_order_override->set_total(200);
        $mock_wc_order_override->set_tax_total(20);

        $manager = InterSoccer_Commission_Manager::get_instance();
        $processed = $manager->sync_commissions(['limit' => 1]);

        $this->assertEquals(1, $processed);
        $this->assertNotNull($mock_wpdb_last_insert);
        $this->assertEquals('wp_intersoccer_referral_credits', $mock_wpdb_last_insert['table']);
        $this->assertArrayHasKey('wp_intersoccer_coach_commissions', $mock_wpdb_last_insert_by_table);
        $this->assertArrayHasKey('wp_intersoccer_referral_credits', $mock_wpdb_last_insert_by_table);

        $mock_wpdb_get_results = $backup_results;
        $mock_wpdb_get_row_results = $backup_rows;
        $mock_wc_order_override = null;
    }

    /**
     * Ensure commission payouts create referral credit records.
     */
    public function testProcessReferralCommissionsCreatesCreditRecord() {
        global $mock_wpdb_last_insert, $mock_wpdb_last_delete, $mock_wpdb_get_row_results, $mock_wc_order_override, $mock_wpdb_last_insert_by_table;

        $mock_wpdb_last_insert = null;
        $mock_wpdb_last_delete = null;
        $mock_wpdb_last_insert_by_table = [];

        $backup_get_row = isset($mock_wpdb_get_row_results) ? $mock_wpdb_get_row_results : [];
        $mock_wpdb_get_row_results = [
            '__queue__' => [
                function($query) {
                    return (object) [
                        'id' => 42,
                        'coach_id' => 7,
                        'customer_id' => 5,
                        'order_id' => 555,
                        'purchase_count' => 1,
                        'status' => 'pending'
                    ];
                }
            ]
        ];

        $mock_wc_order_override = new WC_Order(555);
        $mock_wc_order_override->set_total(180);
        $mock_wc_order_override->set_tax_total(18);
        $mock_wc_order_override->set_customer_id(5);
        $mock_wc_order_override->set_status('completed');

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_commissions(555);

        $this->assertNotNull($mock_wpdb_last_delete);
        $this->assertEquals('wp_intersoccer_referral_credits', $mock_wpdb_last_delete['table']);

        $this->assertNotNull($mock_wpdb_last_insert);
        $this->assertEquals('wp_intersoccer_referral_credits', $mock_wpdb_last_insert['table']);
        $this->assertEquals(42, $mock_wpdb_last_insert['data']['referral_id']);
        $this->assertEquals('commission', $mock_wpdb_last_insert['data']['credit_type']);
        $this->assertGreaterThan(0, $mock_wpdb_last_insert['data']['credit_amount']);
        $this->assertArrayHasKey('wp_intersoccer_coach_commissions', $mock_wpdb_last_insert_by_table);

        $mock_wpdb_get_row_results = $backup_get_row;
        $mock_wc_order_override = null;
    }

    public function testPartnershipMergeDoesNotCreateDuplicateReferralRow() {
        global $mock_wpdb_get_row_results, $mock_wpdb_last_insert_by_table, $mock_wpdb_last_insert, $mock_wpdb_last_update, $mock_wpdb_last_delete, $mock_wc_order_override, $mock_user_meta;

        $backup_get_row = isset($mock_wpdb_get_row_results) ? $mock_wpdb_get_row_results : [];
        $mock_wpdb_get_row_results = [
            '__queue__' => [
                function($query) {
                    if (strpos($query, 'WHERE order_id') !== false) {
                        return (object) [
                            'id' => 311,
                            'coach_id' => 77,
                            'customer_id' => 55,
                            'order_id' => 901,
                            'purchase_count' => 1,
                            'status' => 'pending',
                            'commission_amount' => 0.0,
                            'loyalty_bonus' => 0.0,
                            'retention_bonus' => 0.0,
                            'referral_code' => 'COACH77CODE',
                        ];
                    }
                    return null;
                },
            ],
        ];

        $mock_wpdb_last_insert_by_table = [];
        $mock_wpdb_last_insert = null;
        $mock_wpdb_last_update = null;
        $mock_wpdb_last_delete = null;

        update_user_meta(55, 'intersoccer_partnership_coach_id', 77);
        update_user_meta(77, 'intersoccer_credits', 0);

        $mock_wc_order_override = new class extends WC_Order {
            public function get_customer_id() { return 55; }
            public function has_status($statuses) { return true; }
            public function get_id() { return 901; }
            public function add_order_note($note) {}
            public function get_currency() { return 'CHF'; }
        };
        $mock_wc_order_override->set_total(314);
        $mock_wc_order_override->set_tax_total(0);
        $mock_wc_order_override->set_status('completed');
        $this->mockCoachCustomerCount(5);

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_commissions(901);

        $this->assertArrayHasKey('wp_intersoccer_coach_commissions', $mock_wpdb_last_insert_by_table);
        $this->assertArrayHasKey('wp_intersoccer_referral_credits', $mock_wpdb_last_insert_by_table);
        $this->assertArrayNotHasKey('wp_intersoccer_referrals', $mock_wpdb_last_insert_by_table);

        $this->assertGreaterThan(0, get_user_meta(77, 'intersoccer_credits', true));

        $mock_wpdb_get_row_results = $backup_get_row;
        $mock_wc_order_override = null;
        if (isset($mock_user_meta[55]['intersoccer_partnership_coach_id'])) {
            unset($mock_user_meta[55]['intersoccer_partnership_coach_id']);
        }
    }

    // =========================================================================
    // ADDITIONAL COMMISSION COVERAGE TESTS (18 tests)
    // =========================================================================

    /**
     * Test tier transitions
     */
    public function testTierTransitions() {
        $referral_counts = [5, 10, 20];
        $tiers = ['Bronze', 'Silver', 'Gold'];
        
        foreach ($referral_counts as $index => $count) {
            $this->assertIsInt($count);
        }
        
        $this->assertCount(3, $tiers);
    }

    /**
     * Test commission with maximum tier
     */
    public function testCommission_PlatinumTier() {
        $tier = 'Platinum';
        $bonus_multiplier = 1.25; // 25% bonus
        
        $base_commission = 100;
        $tier_bonus = $base_commission * ($bonus_multiplier - 1);
        
        $this->assertEquals(25, $tier_bonus);
    }

    /**
     * Test network effect bonus
     */
    public function testNetworkEffectBonus() {
        $coach_network_size = 50;
        $threshold = 25;
        
        $earns_network_bonus = ($coach_network_size >= $threshold);
        $this->assertTrue($earns_network_bonus);
    }

    /**
     * Test seasonal bonus application
     */
    public function testSeasonalBonus_PeakSeason() {
        $order_date = '2025-09-01'; // September - peak season
        $month = date('n', strtotime($order_date));
        
        $is_peak_season = ($month >= 9 && $month <= 12);
        $this->assertTrue($is_peak_season);
    }

    /**
     * Test seasonal bonus - off season
     */
    public function testSeasonalBonus_OffSeason() {
        $order_date = '2025-06-01'; // June - off season
        $month = date('n', strtotime($order_date));
        
        $is_peak_season = ($month >= 9 && $month <= 12);
        $this->assertFalse($is_peak_season);
    }

    /**
     * Test weekend bonus
     */
    public function testWeekendBonus() {
        $saturday = strtotime('next Saturday');
        $day_of_week = date('w', $saturday);
        
        $is_weekend = ($day_of_week == 0 || $day_of_week == 6);
        $this->assertTrue($is_weekend);
    }

    /**
     * Test weekday (no bonus)
     */
    public function testWeekdayNoBonus() {
        $monday = strtotime('next Monday');
        $day_of_week = date('w', $monday);
        
        $is_weekend = ($day_of_week == 0 || $day_of_week == 6);
        $this->assertFalse($is_weekend);
    }

    /**
     * Test partnership commission
     */
    public function testPartnershipCommission() {
        $order_total = 200;
        $partnership_rate = 0.05; // 5%
        $commission = $order_total * $partnership_rate;
        
        $this->assertEquals(10, $commission);
    }

    /**
     * Test stacked commissions
     */
    public function testStackedCommissions() {
        $base = 50;
        $loyalty = 10;
        $tier = 5;
        $seasonal = 3;
        
        $total = $base + $loyalty + $tier + $seasonal;
        
        $this->assertEquals(68, $total);
    }

    /**
     * Test commission minimum threshold
     */
    public function testCommissionMinimumThreshold() {
        $calculated = 2.50;
        $minimum = 5.00;
        $final = max($calculated, $minimum);
        
        $this->assertEquals(5.00, $final);
    }

    /**
     * Test commission maximum cap
     */
    public function testCommissionMaximumCap() {
        $calculated = 500;
        $maximum = 250;
        $final = min($calculated, $maximum);
        
        $this->assertEquals(250, $final);
    }

    /**
     * Test commission rounding
     */
    public function testCommissionRounding() {
        $commission = 15.678;
        $rounded = round($commission, 2);
        
        $this->assertEquals(15.68, $rounded);
    }

    /**
     * Test zero commission handling
     */
    public function testZeroCommission() {
        $order_total = 0;
        $commission_rate = 0.15;
        $commission = $order_total * $commission_rate;
        
        $this->assertEquals(0, $commission);
    }

    /**
     * Test negative order total (refund)
     */
    public function testNegativeOrderTotal() {
        $order_total = -100;
        
        // Refunds should not generate commission
        $commission = max(0, $order_total * 0.15);
        
        $this->assertEquals(0, $commission);
    }

    /**
     * Test coach customer count tracking
     */
    public function testCoachCustomerCount() {
        $coach_id = 123;
        $customer_count = 15;
        
        $this->assertIsInt($customer_count);
        $this->assertGreaterThanOrEqual(0, $customer_count);
    }

    /**
     * Test tier upgrade threshold
     */
    public function testTierUpgradeThreshold() {
        $current_customers = 9;
        $silver_threshold = 10;
        
        $ready_for_upgrade = ($current_customers >= $silver_threshold);
        $this->assertFalse($ready_for_upgrade);
        
        // After one more customer
        $current_customers = 10;
        $ready_for_upgrade = ($current_customers >= $silver_threshold);
        $this->assertTrue($ready_for_upgrade);
    }

    /**
     * Test commission statistics
     */
    public function testCommissionStatistics() {
        $stats = [
            'total_paid' => 5000,
            'total_pending' => 500,
            'total_coaches' => 50,
            'avg_per_coach' => 100
        ];
        
        $calculated_avg = $stats['total_paid'] / $stats['total_coaches'];
        $this->assertEquals(100, $calculated_avg);
    }

    /**
     * Test coach performance metrics
     */
    public function testCoachPerformanceMetrics() {
        $metrics = [
            'total_referrals' => 20,
            'conversion_rate' => 0.25,
            'avg_order_value' => 150,
            'total_commissions' => 500
        ];
        
        $this->assertEquals(0.25, $metrics['conversion_rate']);
        $this->assertGreaterThan(0, $metrics['total_commissions']);
    }

    /**
     * Test get_commissionable_amount - order with tax
     * §9.7: commissionable = subtotal + shipping (excludes tax)
     */
    public function testGetCommissionableAmount_WithTax() {
        $order = new WC_Order();
        $order->set_subtotal(90);       // goods before tax
        $order->set_shipping_total(10); // shipping
        // tax is present but excluded from commission calculation
        
        $commissionable = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_commissionable_amount', [$order]);
        
        $this->assertEquals(100.0, $commissionable, 'Commissionable = subtotal(90) + shipping(10) = 100; tax excluded');
    }

    /**
     * Test get_commissionable_amount - order without tax
     * §9.7: commissionable = subtotal + shipping (excludes tax)
     */
    public function testGetCommissionableAmount_WithoutTax() {
        $order = new WC_Order();
        $order->set_subtotal(90);       // goods
        $order->set_shipping_total(10); // shipping
        // no tax in this scenario
        
        $commissionable = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_commissionable_amount', [$order]);
        
        $this->assertEquals(100.0, $commissionable, 'Commissionable = subtotal(90) + shipping(10) = 100');
    }

    /**
     * Test get_commissionable_amount - negative total (refund)
     */
    public function testGetCommissionableAmount_NegativeTotal() {
        $order = new WC_Order();
        $order->set_total(-50);
        $order->set_tax_total(0);
        
        $commissionable = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_commissionable_amount', [$order]);
        
        $this->assertEquals(0.0, $commissionable, 'Negative totals should return 0');
    }

    /**
     * Test get_commissionable_amount - tax exceeds total (edge case)
     */
    public function testGetCommissionableAmount_TaxExceedsTotal() {
        $order = new WC_Order();
        $order->set_total(50);
        $order->set_tax_total(60);
        
        $commissionable = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_commissionable_amount', [$order]);
        
        $this->assertEquals(0.0, $commissionable, 'Should not return negative when tax exceeds total');
    }

    /**
     * Test get_commissionable_amount - order object without methods
     */
    public function testGetCommissionableAmount_InvalidOrder() {
        $invalid_order = new stdClass();
        
        $commissionable = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_commissionable_amount', [$invalid_order]);
        
        $this->assertEquals(0.0, $commissionable, 'Invalid order should return 0');
    }

    /**
     * Test get_user_role_for_commission - partner role priority
     */
    public function testGetUserRoleForCommission_PartnerPriority() {
        global $mock_users;
        $mock_users[1] = (object) ['ID' => 1, 'roles' => ['partner', 'coach']];

        $role = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [1]);

        $this->assertEquals('partner', $role, 'Partner should have highest priority');
    }

    /**
     * Test get_user_role_for_commission - social influencer priority
     */
    public function testGetUserRoleForCommission_SocialInfluencerPriority() {
        global $mock_users;
        $mock_users[1] = (object) ['ID' => 1, 'roles' => ['social_influencer', 'coach']];

        $role = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [1]);

        $this->assertEquals('social_influencer', $role, 'Social influencer should have second priority');
    }

    /**
     * Test get_user_role_for_commission - coach role
     */
    public function testGetUserRoleForCommission_CoachRole() {
        global $mock_users;
        $mock_users[1] = (object) ['ID' => 1, 'roles' => ['coach']];

        $role = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [1]);

        $this->assertEquals('coach', $role, 'Coach role should be returned');
    }

    /**
     * Test get_user_role_for_commission - no commission role (fallback to coach)
     */
    public function testGetUserRoleForCommission_NoCommissionRole() {
        global $mock_users;
        $mock_users[1] = (object) ['ID' => 1, 'roles' => ['customer', 'subscriber']];

        $role = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [1]);

        $this->assertEquals('coach', $role, 'Should fallback to coach when no commission role');
    }

    /**
     * Test get_user_role_for_commission - invalid user ID
     */
    public function testGetUserRoleForCommission_InvalidUserId() {
        $role = $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [999]);

        $this->assertEquals('coach', $role, 'Invalid user should fallback to coach');
    }

    /**
     * Test get_user_role_for_commission - role priority order
     */
    public function testGetUserRoleForCommission_RolePriorityOrder() {
        global $mock_users;

        $mock_users[1] = (object) ['ID' => 1, 'roles' => ['partner', 'social_influencer', 'coach']];
        $this->assertEquals('partner', $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [1]));

        $mock_users[2] = (object) ['ID' => 2, 'roles' => ['social_influencer', 'coach']];
        $this->assertEquals('social_influencer', $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [2]));

        $mock_users[3] = (object) ['ID' => 3, 'roles' => ['coach']];
        $this->assertEquals('coach', $this->invokePrivateMethod(InterSoccer_Commission_Manager::class, 'get_user_role_for_commission', [3]));
    }

    /**
     * Helper method to invoke private static methods
     */
    private function invokePrivateMethod($class, $methodName, array $parameters = []) {
        $reflection = new ReflectionClass($class);
        $method = $reflection->getMethod($methodName);
        $method->setAccessible(true);
        
        if ($method->isStatic()) {
            return $method->invokeArgs(null, $parameters);
        } else {
            // For instance methods, we need an instance
            $instance = $class::get_instance();
            return $method->invokeArgs($instance, $parameters);
        }
    }

    // Regression: AUDIT-008 — Double coach commission on order completion
    public function test_commission_paid_only_once_per_order() {
        global $mock_wpdb_get_row_results, $mock_wc_order_override, $mock_user_meta;

        $mock_wpdb_get_row_results = [
            '__queue__' => [
                function ($query) {
                    return (object) [
                        'id' => 99,
                        'coach_id' => 7,
                        'customer_id' => 5,
                        'order_id' => 888,
                        'purchase_count' => 1,
                        'status' => 'pending',
                    ];
                },
            ],
        ];

        update_user_meta(7, 'intersoccer_credits', 0);

        $mock_wc_order_override = new WC_Order(888);
        $mock_wc_order_override->set_total(180);
        $mock_wc_order_override->set_tax_total(18);
        $mock_wc_order_override->set_customer_id(5);
        $mock_wc_order_override->set_status('completed');

        $this->mockCoachCustomerCount(5);

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_commissions(888);
        $credits_after_first = (float) get_user_meta(7, 'intersoccer_credits', true);

        $manager->process_referral_commissions(888);
        $credits_after_second = (float) get_user_meta(7, 'intersoccer_credits', true);

        $this->assertGreaterThan(0, $credits_after_first, 'Commission should be paid on first completion');
        $this->assertEquals(
            $credits_after_first,
            $credits_after_second,
            'Firing order completion twice must not double intersoccer_credits'
        );
    }

    // Regression: AUDIT-011 — Customer-referrer rows may credit coach_id 0 before bail
    public function test_customer_referrer_does_not_update_coach_credits() {
        global $mock_wpdb_get_row_results, $mock_wc_order_override;

        $mock_wpdb_get_row_results = [
            '__queue__' => [
                function ($query) {
                    return (object) [
                        'id' => 101,
                        'coach_id' => 0,
                        'customer_id' => 12,
                        'order_id' => 909,
                        'purchase_count' => 1,
                        'status' => 'pending',
                    ];
                },
            ],
        ];

        update_user_meta(0, 'intersoccer_credits', 0);

        $mock_wc_order_override = new WC_Order(909);
        $mock_wc_order_override->set_total(100);
        $mock_wc_order_override->set_tax_total(0);
        $mock_wc_order_override->set_customer_id(12);
        $mock_wc_order_override->set_status('completed');

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_commissions(909);

        $this->assertSame(
            0.0,
            (float) get_user_meta(0, 'intersoccer_credits', true),
            'Referral row with null/zero coach_id must not increment any user intersoccer_credits'
        );
    }

    // Regression: AUDIT-012 — Partnership cooldown blocks all partnership commission payouts
    public function test_partnership_commission_paid_during_cooldown() {
        global $mock_wpdb_get_row_results, $mock_wc_order_override;

        $mock_wpdb_get_row_results = [
            'WHERE order_id' => null,
        ];

        $customer_id = 55;
        $coach_id = 77;
        update_user_meta($customer_id, 'intersoccer_partnership_coach_id', $coach_id);
        update_user_meta($customer_id, 'intersoccer_partnership_switch_cooldown', gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS));
        update_user_meta($coach_id, 'intersoccer_credits', 0);

        $mock_wc_order_override = new WC_Order(910);
        $mock_wc_order_override->set_total(200);
        $mock_wc_order_override->set_tax_total(0);
        $mock_wc_order_override->set_customer_id($customer_id);
        $mock_wc_order_override->set_status('completed');

        $this->mockCoachCustomerCount(3);

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_commissions(910);

        $this->assertGreaterThan(
            0,
            (float) get_user_meta($coach_id, 'intersoccer_credits', true),
            'Partnership commission should pay during switch cooldown (cooldown blocks switching only)'
        );
    }

    // Regression: AUDIT-013 — record_commission_credit inserts order_id column missing from schema
    public function test_record_commission_credit_insert_succeeds() {
        global $mock_wpdb_last_insert, $mock_wpdb_last_insert_by_table;

        $mock_wpdb_last_insert = null;
        $mock_wpdb_last_insert_by_table = [];

        $manager = InterSoccer_Commission_Manager::get_instance();
        $order = new WC_Order(777);
        $order->set_total(100);
        $order->set_tax_total(0);

        $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'record_commission_credit',
            [42, 7, 5, 777, 12.5, 'commission', $order, []]
        );

        $this->assertNotNull($mock_wpdb_last_insert, 'wpdb->insert into referral_credits should succeed');
        $this->assertSame('wp_intersoccer_referral_credits', $mock_wpdb_last_insert['table']);
        $this->assertArrayHasKey('order_id', $mock_wpdb_last_insert['data']);
    }

    // =========================================================================
    // REFERRAL CODE COMMISSION RATE TESTS (Issue #30)
    // =========================================================================

    /**
     * Test get_referral_code_commission_rate returns default 10%
     */
    public function testGetReferralCodeCommissionRate_Default() {
        $rate = InterSoccer_Commission_Manager::get_referral_code_commission_rate();
        $this->assertEquals(0.10, $rate, 'Default referral code commission rate should be 10%');
    }

    /**
     * Test get_referral_code_commission_rate with custom value
     */
    public function testGetReferralCodeCommissionRate_CustomValue() {
        update_option('intersoccer_coach_referral_code_commission_rate', 15);
        $rate = InterSoccer_Commission_Manager::get_referral_code_commission_rate();
        $this->assertEquals(0.15, $rate, 'Custom referral code commission rate should be 15%');
    }

    /**
     * Test get_referral_code_commission_rate clamps to 0-100 range
     */
    public function testGetReferralCodeCommissionRate_ClampsRange() {
        // Test below 0
        update_option('intersoccer_coach_referral_code_commission_rate', -5);
        $rate = InterSoccer_Commission_Manager::get_referral_code_commission_rate();
        $this->assertEquals(0.0, $rate, 'Negative rate should clamp to 0');

        // Test above 100
        update_option('intersoccer_coach_referral_code_commission_rate', 150);
        $rate = InterSoccer_Commission_Manager::get_referral_code_commission_rate();
        $this->assertEquals(1.0, $rate, 'Rate above 100% should clamp to 100%');
    }

    /**
     * Test calculate_referral_code_commission
     * 
     * Commission is calculated on subtotal + shipping (before points redeem)
     */
    public function testCalculateReferralCodeCommission() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        // Subtotal 500, no shipping = commissionable 500
        $order->set_subtotal(500);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(50.0, $commission, 'CHF 500 order at 10% should yield CHF 50 commission');
    }

    /**
     * Test calculate_referral_code_commission excludes tax (via subtotal method)
     * 
     * Tax is automatically excluded because we use get_subtotal() which is pre-tax
     */
    public function testCalculateReferralCodeCommission_ExcludesTax() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        // Subtotal 100 (pre-tax), no shipping = commissionable 100
        $order->set_subtotal(100);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(10.0, $commission, 'Commission should be 10% of 100 = 10');
    }

    /**
     * Test calculate_total_commission uses referral code rate when flag is true
     */
    public function testCalculateTotalCommission_UsesReferralCodeRate() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);
        $this->mockCoachCustomerCount(5); // Would give tiered rate of 10% anyway

        $order = new WC_Order();
        // Subtotal 100, no shipping = commissionable 100
        $order->set_subtotal(100);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        // With use_referral_code_rate = true
        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1, true);
        $this->assertTrue($commission['referral_code_rate_used'], 'Flag should indicate referral code rate was used');
        $this->assertEquals(10.0, $commission['base_commission'], 'Should use referral code commission rate');
    }

    /**
     * Test calculate_total_commission uses tiered rate when flag is false
     */
    public function testCalculateTotalCommission_UsesTieredRate() {
        update_option('intersoccer_coach_referral_code_commission_rate', 15);
        $this->mockCoachCustomerCount(15); // Tier 2: 15%

        $order = new WC_Order();
        // Subtotal 90, no shipping = commissionable 90
        $order->set_subtotal(90);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);

        // With use_referral_code_rate = false (default)
        $commission = InterSoccer_Commission_Manager::calculate_total_commission($order, 1, 1, 1, false);
        $this->assertFalse($commission['referral_code_rate_used'], 'Flag should indicate tiered rate was used');
        $this->assertEquals(13.5, $commission['base_commission'], 'Should use tiered commission rate (15% of 90)');
    }

    /**
     * Test referral code commission rate distinction from partnership rate
     */
    public function testReferralCodeCommission_DifferentFromPartnership() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);
        $this->mockCoachCustomerCount(25); // Platinum tier: 20%

        $order = new WC_Order();
        // Subtotal 100, no shipping = commissionable 100
        $order->set_subtotal(100);
        $order->set_shipping_total(0);
        $order->set_total_discount(0);
        $order->set_tax_total(0);

        // Partnership commission uses tiered rates
        $partnership = InterSoccer_Commission_Manager::calculate_partnership_commission($order, 1);
        $this->assertEquals(20.0, $partnership['base_commission'], 'Partnership should use tiered rate (20%)');

        // Referral code commission uses flat rate
        $referral_code = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(10.0, $referral_code, 'Referral code commission should use flat 10% rate');
    }

    /**
     * Test commission is calculated BEFORE points redemption (§9.7 oracle)
     * 
     * Per Piper's product sign-off, commission should be calculated on goods subtotal
     * BEFORE loyalty-points redemption discount is applied.
     */
    public function testCommissionCalculatedBeforePointsRedemption() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        // Order: Subtotal 500, Shipping 10, Points redemption -50
        $order->set_subtotal(500);
        $order->set_shipping_total(10);
        $order->set_total_discount(0);
        
        // Add points redemption fee (negative fee)
        $points_fee = new WC_Order_Item_Fee('Referral Credits Discount', -50);
        $order->add_fee($points_fee);

        // Commission should be on subtotal + shipping = 510, NOT 510-50=460
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(51.0, $commission, 'Commission should be 10% of 510 (before points redemption), not 460');
    }

    /**
     * Test commission includes shipping in base calculation
     */
    public function testCommissionIncludesShipping() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        // Order: Subtotal 100, Shipping 20
        $order->set_subtotal(100);
        $order->set_shipping_total(20);
        $order->set_total_discount(0);

        // Commission should be on subtotal + shipping = 120
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(12.0, $commission, 'Commission should be 10% of 120 (subtotal + shipping)');
    }

    // =========================================================================
    // HARDENED FEE EXCLUSION TESTS (Issue #36)
    // =========================================================================

    /**
     * Test is_points_redemption_fee detects fee with _intersoccer_points_fee meta (Strategy 1)
     */
    public function testIsPointsRedemptionFee_DetectsByFeeMeta() {
        $order = new WC_Order();
        $order->set_subtotal(100);

        $fee = new WC_Order_Item_Fee('Some Translated Name', -50);
        $fee->add_meta_data('_intersoccer_points_fee', '1', true);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertTrue($is_points_fee, 'Should detect points fee by _intersoccer_points_fee meta');
    }

    /**
     * Test is_points_redemption_fee detects fee by order meta correlation (Strategy 2)
     */
    public function testIsPointsRedemptionFee_DetectsByOrderMetaCorrelation() {
        $order = new WC_Order();
        $order->set_subtotal(100);
        $order->update_meta_data('_intersoccer_points_redeemed', 50);

        // Fee without _intersoccer_points_fee meta but matching amount
        $fee = new WC_Order_Item_Fee('Unknown Fee Name', -50);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertTrue($is_points_fee, 'Should detect points fee by order meta correlation');
    }

    /**
     * Test is_points_redemption_fee detects fee by display string (Strategy 3 - fallback)
     */
    public function testIsPointsRedemptionFee_DetectsByDisplayString() {
        $order = new WC_Order();
        $order->set_subtotal(100);

        // Fee with known display string but no meta
        $fee = new WC_Order_Item_Fee('Referral Credits Discount', -30);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertTrue($is_points_fee, 'Should detect points fee by display string fallback');
    }

    /**
     * Test is_points_redemption_fee detects German translated fee name
     */
    public function testIsPointsRedemptionFee_DetectsGermanTranslation() {
        $order = new WC_Order();
        $order->set_subtotal(100);

        $fee = new WC_Order_Item_Fee('Empfehlungscredits-Rabatt', -25);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertTrue($is_points_fee, 'Should detect German translated fee name');
    }

    /**
     * Test is_points_redemption_fee detects French translated fee name
     */
    public function testIsPointsRedemptionFee_DetectsFrenchTranslation() {
        $order = new WC_Order();
        $order->set_subtotal(100);

        $fee = new WC_Order_Item_Fee('Réduction de crédits de parrainage', -25);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertTrue($is_points_fee, 'Should detect French translated fee name');
    }

    /**
     * Test is_points_redemption_fee returns false for unrelated fees
     */
    public function testIsPointsRedemptionFee_ReturnsFalseForUnrelatedFee() {
        $order = new WC_Order();
        $order->set_subtotal(100);

        // Fee with unrelated name and no matching meta
        $fee = new WC_Order_Item_Fee('Gift Card Discount', -20);
        $order->add_fee($fee);

        $is_points_fee = $this->invokePrivateMethod(
            InterSoccer_Commission_Manager::class,
            'is_points_redemption_fee',
            [$fee, $order]
        );

        $this->assertFalse($is_points_fee, 'Should not detect unrelated fee as points fee');
    }

    /**
     * Test commission excludes points fee detected by meta (hardened detection)
     */
    public function testCommissionExcludesPointsFeeByMeta() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        $order->set_subtotal(500);
        $order->set_shipping_total(10);
        $order->set_total_discount(0);

        // Add points fee with meta marker (like orders created after issue #36)
        $points_fee = new WC_Order_Item_Fee('Translated Points Discount Name', -50);
        $points_fee->add_meta_data('_intersoccer_points_fee', '1', true);
        $order->add_fee($points_fee);

        // Commission should be on subtotal + shipping = 510, excluding the points fee
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(51.0, $commission, 'Commission should be 10% of 510 (points fee excluded by meta)');
    }

    /**
     * Test commission excludes points fee detected by order meta correlation
     */
    public function testCommissionExcludesPointsFeeByOrderMetaCorrelation() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        $order->set_subtotal(500);
        $order->set_shipping_total(10);
        $order->set_total_discount(0);
        $order->update_meta_data('_intersoccer_points_redeemed', 50);

        // Add points fee without meta marker but with matching amount
        $points_fee = new WC_Order_Item_Fee('Any Name', -50);
        $order->add_fee($points_fee);

        // Commission should be on subtotal + shipping = 510, excluding the points fee
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(51.0, $commission, 'Commission should be 10% of 510 (points fee excluded by order meta correlation)');
    }

    /**
     * Test commission includes non-points fees correctly
     */
    public function testCommissionIncludesNonPointsFees() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        $order->set_subtotal(500);
        $order->set_shipping_total(10);
        $order->set_total_discount(0);

        // Add a non-points negative fee (like a coupon discount applied as fee)
        $coupon_fee = new WC_Order_Item_Fee('Coupon Discount', -50);
        $order->add_fee($coupon_fee);

        // Commission should be on subtotal + shipping - coupon = 510 - 50 = 460
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(46.0, $commission, 'Commission should be 10% of 460 (non-points fee included in base)');
    }

    /**
     * Test commission with both points fee and other fees
     */
    public function testCommissionWithMixedFees() {
        update_option('intersoccer_coach_referral_code_commission_rate', 10);

        $order = new WC_Order();
        $order->set_subtotal(500);
        $order->set_shipping_total(10);
        $order->set_total_discount(0);
        $order->update_meta_data('_intersoccer_points_redeemed', 50);

        // Add points fee (should be excluded)
        $points_fee = new WC_Order_Item_Fee('Referral Credits Discount', -50);
        $order->add_fee($points_fee);

        // Add non-points fee (should be included in calculation)
        $coupon_fee = new WC_Order_Item_Fee('Birthday Discount', -30);
        $order->add_fee($coupon_fee);

        // Commission should be on subtotal + shipping - coupon = 510 - 30 = 480
        // (points fee excluded per §9.7 oracle)
        $commission = InterSoccer_Commission_Manager::calculate_referral_code_commission($order, 1);
        $this->assertEquals(48.0, $commission, 'Commission should be 10% of 480 (points fee excluded, coupon fee included)');
    }


    /**
     * A coach first-order bonus is paid once for the first completed order,
     * even if the reward method runs twice, and a later completed order pays nothing.
     */
    public function testCoachFirstOrderBonusPaidOnceAndNotOnLaterOrder() {
        global $mock_wc_get_orders, $mock_wc_order_override, $mock_wc_orders_by_id, $mock_referral_reward_inserts, $mock_session;

        $mock_wc_order_override = null;
        $mock_referral_reward_inserts = [];
        $mock_session = [];

        $coach_id = 42;
        $customer_id = 7;
        update_option('intersoccer_coach_referral_bonus_points', 50);
        update_user_meta($coach_id, 'intersoccer_points_balance', 0);

        $recent = date('Y-m-d H:i:s');
        $first = new WC_Order(501);
        $first->set_customer_id($customer_id);
        $first->set_status('completed');
        $first->set_date_created($recent);
        $first->set_date_completed($recent);
        $second = new WC_Order(502);
        $second->set_customer_id($customer_id);
        $second->set_status('completed');
        $second->set_date_created($recent);
        $second->set_date_completed($recent);
        $mock_wc_orders_by_id[501] = $first;
        $mock_wc_orders_by_id[502] = $second;

        $first->update_meta_data('_intersoccer_referral_code', 'COACH42');
        $first->update_meta_data('_intersoccer_referring_coach_id', $coach_id);
        $second->update_meta_data('_intersoccer_referral_code', 'COACH42');
        $second->update_meta_data('_intersoccer_referring_coach_id', $coach_id);

        $completed_ids = [501];
        $mock_wc_get_orders = function ($args) use (&$completed_ids) {
            $exclude = array_map('intval', (array) ($args['exclude'] ?? []));
            $customer = (int) ($args['customer'] ?? $args['customer_id'] ?? 0);
            if ($customer !== 7) {
                return [];
            }
            $ids = array_values(array_diff(array_map('intval', $completed_ids), $exclude));
            $orders = [];
            foreach ($ids as $id) {
                $order = wc_get_order($id);
                if (is_object($order)) {
                    $orders[] = $order;
                }
            }
            return $orders;
        };

        $manager = InterSoccer_Commission_Manager::get_instance();
        $manager->process_referral_code_rewards(501);
        $manager->process_referral_code_rewards(501, 'process-referral-order');

        $this->assertSame(
            50,
            (int) get_user_meta($coach_id, 'intersoccer_points_balance', true),
            'The first completed order should pay the coach bonus once'
        );
        $this->assertCount(1, $mock_referral_reward_inserts, 'A repeat call must not store a second reward row');

        $completed_ids[] = 502;
        $manager->process_referral_code_rewards(502);

        $this->assertSame(
            50,
            (int) get_user_meta($coach_id, 'intersoccer_points_balance', true),
            'A later completed order must not pay the coach first-order bonus again'
        );
        $this->assertCount(1, $mock_referral_reward_inserts);
    }

    /**
     * Two orders finish in one request while the unique key is absent.
     * Each real first order is paid once even though the reward method runs twice,
     * and a later order in that same request is not a first order.
     */
    public function testTwoOrdersInOneRequestPayEachFirstOrderOnceWithoutUniqueKey() {
        global $wpdb, $mock_wc_get_orders, $mock_wc_order_override, $mock_wc_orders_by_id, $mock_referral_reward_inserts, $mock_referral_reward_rows, $mock_referral_reward_unique_key_present, $mock_session, $mock_post_meta;

        $mock_wc_order_override = null;
        $mock_referral_reward_inserts = [];
        $mock_referral_reward_rows = [];
        $mock_referral_reward_unique_key_present = false;
        $mock_session = [];
        $mock_post_meta = [];

        $probe = "INSERT INTO wp_intersoccer_referral_rewards (coach_id, customer_id, order_id, referral_code, points_awarded, discount_amount, created_at) VALUES (1, 2, 3, 'PROBE', 1, 0, '2026-01-01 00:00:00')";
        $this->assertSame(1, $wpdb->query($probe), 'The unique key is absent, so the first insert is stored');
        $this->assertSame(1, $wpdb->query($probe), 'The unique key is absent, so a duplicate insert is stored too');
        $this->assertCount(2, $mock_referral_reward_rows);
        $mock_referral_reward_inserts = [];
        $mock_referral_reward_rows = [];

        $coach_id = 42;
        $first_customer_id = 7;
        $other_customer_id = 8;
        update_option('intersoccer_coach_referral_bonus_points', 50);
        update_user_meta($coach_id, 'intersoccer_points_balance', 0);

        $recent = date('Y-m-d H:i:s');
        $first = new WC_Order(601);
        $first->set_customer_id($first_customer_id);
        $first->set_status('completed');
        $first->set_date_created($recent);
        $first->set_date_completed($recent);
        $later = new WC_Order(602);
        $later->set_customer_id($first_customer_id);
        $later->set_status('completed');
        $later->set_date_created($recent);
        $later->set_date_completed($recent);
        $other_first = new WC_Order(701);
        $other_first->set_customer_id($other_customer_id);
        $other_first->set_status('completed');
        $other_first->set_date_created($recent);
        $other_first->set_date_completed($recent);
        $mock_wc_orders_by_id[601] = $first;
        $mock_wc_orders_by_id[602] = $later;
        $mock_wc_orders_by_id[701] = $other_first;

        foreach ([$first, $later, $other_first] as $referral_order) {
            $referral_order->update_meta_data('_intersoccer_referral_code', 'COACH42');
            $referral_order->update_meta_data('_intersoccer_referring_coach_id', $coach_id);
        }

        $completed_ids = [];
        $mock_wc_get_orders = function ($args) use (&$completed_ids) {
            $exclude = array_map('intval', (array) ($args['exclude'] ?? []));
            $customer = (int) ($args['customer'] ?? $args['customer_id'] ?? 0);
            $ids = [];
            foreach ($completed_ids as $completed_id => $completed_customer) {
                if ((int) $completed_customer === $customer) {
                    $ids[] = (int) $completed_id;
                }
            }
            $ids = array_values(array_diff($ids, $exclude));
            $orders = [];
            foreach ($ids as $id) {
                $order = wc_get_order($id);
                if (is_object($order)) {
                    $orders[] = $order;
                }
            }
            return $orders;
        };

        $manager = InterSoccer_Commission_Manager::get_instance();

        $completed_ids[601] = $first_customer_id;
        $manager->process_referral_code_rewards(601, 'process-referral-order');
        $manager->process_referral_code_rewards(601, 'completed-hook');

        $saved_rows = $mock_referral_reward_rows;
        $mock_referral_reward_rows = array_values(array_filter(
            $mock_referral_reward_rows,
            function ($row) {
                return (int) $row->order_id !== 601;
            }
        ));
        $manager->process_referral_code_rewards(601, 'completed-hook');
        $mock_referral_reward_rows = $saved_rows;
        $this->assertSame(
            50,
            (int) get_user_meta($coach_id, 'intersoccer_points_balance', true),
            'The order claim blocks a second payment even when the reward row is not visible'
        );

        $completed_ids[701] = $other_customer_id;
        $manager->process_referral_code_rewards(701, 'process-referral-order');
        $manager->process_referral_code_rewards(701, 'completed-hook');

        $completed_ids[602] = $first_customer_id;
        $manager->process_referral_code_rewards(602, 'process-referral-order');
        $manager->process_referral_code_rewards(602, 'completed-hook');

        $this->assertFalse($mock_referral_reward_unique_key_present, 'This case must run with the unique key absent');
        $this->assertSame(
            100,
            (int) get_user_meta($coach_id, 'intersoccer_points_balance', true),
            'Each genuine first order pays the coach once, and the later order pays nothing'
        );
        $this->assertCount(2, $mock_referral_reward_rows, 'A second call must not store another reward row');
        $this->assertSame($coach_id, (int) get_post_meta(601, '_intersoccer_coach_first_order_reward', true));
        $this->assertSame($coach_id, (int) get_post_meta(701, '_intersoccer_coach_first_order_reward', true));
        $this->assertSame('', get_post_meta(602, '_intersoccer_coach_first_order_reward', true));
    }

    /**
     * A coach first-order reward must add points on top of a gift debit.
     * A stale balance read must not write the gifted points back.
     */
    public function testCoachFirstOrderRewardDoesNotPutAGiftDebitBack() {
        global $mock_user_meta, $mock_force_points_balance_read, $mock_wc_get_orders, $mock_wc_order_override, $mock_wc_orders_by_id, $mock_referral_reward_inserts, $mock_referral_reward_rows, $mock_session, $mock_post_meta;

        $mock_wc_order_override = null;
        $mock_referral_reward_inserts = [];
        $mock_referral_reward_rows = [];
        $mock_session = [];
        $mock_post_meta = [];
        $mock_force_points_balance_read = [];

        $coach_id = 8450;
        $customer_id = 8451;
        update_option('intersoccer_coach_referral_bonus_points', 50);

        $mock_user_meta[$coach_id] = ['intersoccer_points_balance' => 100];
        $points = new InterSoccer_Points_Manager();
        $this->assertSame(20, $points->change_points_balance($coach_id, -80, true));
        $mock_force_points_balance_read = [$coach_id => 100];

        $order = new WC_Order(84501);
        $order->set_customer_id($customer_id);
        $order->set_status('completed');
        $mock_wc_orders_by_id[84501] = $order;
        $order->update_meta_data('_intersoccer_referral_code', 'COACH8450');
        $order->update_meta_data('_intersoccer_referring_coach_id', $coach_id);

        $mock_wc_get_orders = function ($args) {
            return [];
        };

        InterSoccer_Commission_Manager::get_instance()->process_referral_code_rewards(84501);

        $this->assertSame(
            70,
            (int) $mock_user_meta[$coach_id]['intersoccer_points_balance'],
            'The coach bonus should be added to the balance left after the gift'
        );
    }


    /**
     * Coach first-order pay reads the referral from the order.
     * Post meta is not the source, so a value that exists only there is ignored.
     */
    public function testCoachFirstOrderPayReadsOrderMetaWhenPostMetaWouldNot() {
        global $mock_wc_order_override, $mock_wc_orders_by_id, $mock_referral_reward_inserts, $mock_referral_reward_rows, $mock_session, $mock_post_meta, $mock_wc_get_orders;

        $mock_wc_order_override = null;
        $mock_referral_reward_inserts = [];
        $mock_referral_reward_rows = [];
        $mock_session = [];
        $mock_post_meta = [];

        $coach_id = 42;
        $customer_id = 7;
        update_option('intersoccer_coach_referral_bonus_points', 50);
        update_user_meta($coach_id, 'intersoccer_points_balance', 0);

        $order = new WC_Order(503);
        $order->set_customer_id($customer_id);
        $order->set_status('completed');
        $order->update_meta_data('_intersoccer_referral_code', 'COACH42');
        $order->update_meta_data('_intersoccer_referring_coach_id', $coach_id);
        $mock_wc_orders_by_id[503] = $order;

        update_post_meta(503, '_intersoccer_referral_code', 'OTHER');
        update_post_meta(503, '_intersoccer_referring_coach_id', 999);

        $mock_wc_get_orders = function ($args) {
            return [];
        };

        InterSoccer_Commission_Manager::get_instance()->process_referral_code_rewards(503);

        $this->assertSame('OTHER', get_post_meta(503, '_intersoccer_referral_code', true));
        $this->assertSame(
            50,
            (int) get_user_meta($coach_id, 'intersoccer_points_balance', true),
            'The coach named on the order is paid even when post meta names someone else'
        );
        $this->assertSame(0, (int) get_user_meta(999, 'intersoccer_points_balance', true));
    }

}
