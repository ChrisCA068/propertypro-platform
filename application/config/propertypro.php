<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Referral Engine Configuration
    |--------------------------------------------------------------------------
    |
    | Controls referral code generation and multi-tier tree depth.
    |
    */
    'referral' => [
        'code_length'     => env('PROPERTYPRO_REF_LENGTH', 8),
        'alphabet'        => env('PROPERTYPRO_REF_ALPHABET', '23456789ABCDEFGHJKMNPQRSTUVWXYZ'),
        'max_generations' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Onboarding Configuration
    |--------------------------------------------------------------------------
    |
    | Dictates requirements for affiliate agent registration and verification.
    |
    */
    'agent' => [
        'allow_basic_registration'    => env('PROPERTYPRO_AGENT_BASIC_REG', true),
        'require_agency_for_approval' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | KYC Verification Gates
    |--------------------------------------------------------------------------
    |
    | Defines where KYC verification is required across the platform.
    |
    */
    'kyc' => [
        'required_for_browsing'   => env('PROPERTYPRO_KYC_BROWSING', false),
        'required_for_investment' => env('PROPERTYPRO_KYC_INVESTMENT', true),
        'required_for_withdrawal' => env('PROPERTYPRO_KYC_WITHDRAWAL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication & Security Policies
    |--------------------------------------------------------------------------
    |
    | Governs session handling, email verification, and password checks.
    |
    */
    'auth' => [
        'require_email_verification_for_financials' => env('PROPERTYPRO_EMAIL_VERIFY_FINANCIALS', true),
        'allow_limited_dashboard_unverified'        => env('PROPERTYPRO_UNVERIFIED_DASHBOARD', true),
        'check_uncompromised_passwords'             => env('AUTH_CHECK_UNCOMPROMISED_PASSWORDS', false),
        'registration_session_ttl_days'             => (int) env('PROPERTYPRO_REG_SESSION_TTL_DAYS', 7),
        'agreement_versions'                        => [
            'terms_and_conditions'      => '2026.1',
            'privacy_policy'            => '2026.1',
            'data_processing'           => '2026.1',
            'agent_affiliate_agreement' => '2026.1',
            'investor_risk_declaration' => '2026.1',
        ],
    ],
];
