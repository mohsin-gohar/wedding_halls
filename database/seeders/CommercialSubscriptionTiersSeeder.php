<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Additive canonical commercial tiers (Free Listing, Starter, Growth,
 * Professional, Enterprise). Sample pricing and commission rates are
 * editable by Super Admin; they are seeds, not hardcoded logic. Legacy
 * plans are left intact for backward compatibility; existing tenants are
 * never reassigned and existing configuration is never overwritten.
 */
class CommercialSubscriptionTiersSeeder extends Seeder
{
    public function run(): void
    {
        $tiers = [
            [
                'name' => 'Free Listing',
                'slug' => 'free-listing',
                'description' => 'Verified business listing, portfolio teaser and inquiry intake. No paid features; higher platform commission on any successful transaction; upgrade anytime.',
                'price_weekly' => 0.00,
                'price_monthly' => 0.00,
                'price_yearly' => 0.00,
                'max_halls' => 1,
                'max_staff' => 1,
                'max_monthly_bookings' => 10,
                'max_branches' => 1,
                'max_portfolio_items' => 10,
                'commission_rate' => 25.00,
                'has_custom_domain' => false,
                'has_kitchen_kot' => false,
                'has_whatsapp_automation' => false,
                'has_accounting_reports' => false,
                'support_level' => 'community',
                'trial_days' => 0,
                'is_active' => true,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Small vendors get a full public profile, one location, service catalogue, inquiry pipeline and basic booking history.',
                'price_weekly' => 1250.00,
                'price_monthly' => 5000.00,
                'price_yearly' => 54000.00,
                'max_halls' => 1,
                'max_staff' => 3,
                'max_monthly_bookings' => 20,
                'max_branches' => 1,
                'max_portfolio_items' => 30,
                'commission_rate' => 18.00,
                'has_custom_domain' => false,
                'has_kitchen_kot' => true,
                'has_whatsapp_automation' => false,
                'has_accounting_reports' => true,
                'support_level' => 'community',
                'trial_days' => 14,
                'is_active' => true,
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'description' => 'More bookings, multiple team members, extra branches, expanded portfolio, WhatsApp updates and custom website.',
                'price_weekly' => 3000.00,
                'price_monthly' => 12000.00,
                'price_yearly' => 129600.00,
                'max_halls' => 3,
                'max_staff' => 10,
                'max_monthly_bookings' => 60,
                'max_branches' => 3,
                'max_portfolio_items' => 100,
                'commission_rate' => 14.00,
                'has_custom_domain' => true,
                'has_kitchen_kot' => true,
                'has_whatsapp_automation' => true,
                'has_accounting_reports' => true,
                'support_level' => 'email',
                'trial_days' => 14,
                'is_active' => true,
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'Advanced category ERP, complete reporting, automation, larger teams and branches, higher booking volume, priority support.',
                'price_weekly' => 6000.00,
                'price_monthly' => 25000.00,
                'price_yearly' => 270000.00,
                'max_halls' => 10,
                'max_staff' => 50,
                'max_monthly_bookings' => 200,
                'max_branches' => 10,
                'max_portfolio_items' => 500,
                'commission_rate' => 10.00,
                'has_custom_domain' => true,
                'has_kitchen_kot' => true,
                'has_whatsapp_automation' => true,
                'has_accounting_reports' => true,
                'support_level' => 'priority',
                'trial_days' => 14,
                'is_active' => true,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Custom pricing, unlimited scale, all modules, multi-branch operations, highest booking volume, dedicated support. Owner can re-price.',
                'price_weekly' => 25000.00,
                'price_monthly' => 100000.00,
                'price_yearly' => 1080000.00,
                'max_halls' => -1,
                'max_staff' => -1,
                'max_monthly_bookings' => -1,
                'max_branches' => -1,
                'max_portfolio_items' => -1,
                'commission_rate' => 8.00,
                'has_custom_domain' => true,
                'has_kitchen_kot' => true,
                'has_whatsapp_automation' => true,
                'has_accounting_reports' => true,
                'support_level' => 'dedicated',
                'trial_days' => 30,
                'is_active' => true,
            ],
        ];

        foreach ($tiers as $tier) {
            // Never overwrite existing admin-edited configuration.
            SubscriptionPlan::firstOrCreate(['slug' => $tier['slug']], $tier);
        }
    }
}
