<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trial & Grace
    |--------------------------------------------------------------------------
    */

    'trial_days' => 14,
    'trial_plan' => 'pro',
    'grace_days' => 7,

    // Days before the trial ends to email the office owner (once per trial end date).
    'trial_reminder_days' => 3,

    // Where subscription / manual activation requests are sent (billing page mailto links).
    'contact_email' => env('BILLING_CONTACT_EMAIL', 'hello@awraq.app'),

    // Manual activation period limits enforced by the `office:activate` command.
    'min_months' => 1,
    'max_months' => 36,

    /*
    |--------------------------------------------------------------------------
    | Plans (single source of truth for limits and display prices)
    |--------------------------------------------------------------------------
    */

    'plans' => [

        'starter' => [
            'name_ar' => 'الأساسية',
            'name_en' => 'Starter',
            'tagline_ar' => 'للمحاسب الفردي والمكاتب الصغيرة جداً',
            'tagline_en' => 'For sole accountants and very small offices',
            'price_usd' => 19,
            'price_sar' => 69,
            'price_egp' => 299,
            'limits' => [
                'users' => 1,
                'active_requests' => 25,
                'storage_mb' => 5120,
            ],
            'features' => [
                'branding' => false,
                'audit_export' => false,
                'priority_support' => false,
            ],
        ],

        'pro' => [
            'name_ar' => 'الاحترافية',
            'name_en' => 'Pro',
            'tagline_ar' => 'للمكاتب الصغيرة التي تعمل مع عشرات العملاء',
            'tagline_en' => 'For small offices working with dozens of clients',
            'price_usd' => 39,
            'price_sar' => 149,
            'price_egp' => 599,
            'limits' => [
                'users' => 5,
                'active_requests' => 100,
                'storage_mb' => 25600,
            ],
            'features' => [
                'branding' => true,
                'audit_export' => true,
                'priority_support' => true,
            ],
        ],

        'firm' => [
            'name_ar' => 'المكتب',
            'name_en' => 'Firm',
            'tagline_ar' => 'للمكاتب متعددة الموظفين',
            'tagline_en' => 'For multi-staff offices',
            'price_usd' => 79,
            'price_sar' => 299,
            'price_egp' => 1199,
            'limits' => [
                'users' => 15,
                'active_requests' => 400,
                'storage_mb' => 102400,
            ],
            'features' => [
                'branding' => true,
                'audit_export' => true,
                'priority_support' => true,
            ],
        ],

    ],

];
