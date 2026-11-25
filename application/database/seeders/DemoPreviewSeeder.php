<?php

namespace Database\Seeders;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\MediaType;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Domains\Property\Models\PropertyMedia;
use App\Domains\RentalYield\Actions\ApproveAndExecuteRentalDistributionAction;
use App\Domains\RentalYield\Actions\CalculateRentalDistributionAction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoPreviewSeeder extends Seeder
{
    /**
     * Run the preview demo database seeds non-destructively.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CurrencySeeder::class,
        ]);

        $ledgerService = app(LedgerService::class);

        // 1. Super Admin Account
        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@propertypro.test'],
            [
                'name'              => 'Alexander Wright',
                'first_name'        => 'Alexander',
                'last_name'         => 'Wright',
                'phone'             => '+2348011112222',
                'password'          => Hash::make('password'),
                'account_status'    => AccountStatus::ACTIVE,
                'email_verified_at' => now(),
            ]
        );
        $superAdmin->syncRoles(['super_admin']);

        // 2. Admin Account
        $admin = User::firstOrCreate(
            ['email' => 'admin@propertypro.test'],
            [
                'name'              => 'Victoria Sterling',
                'first_name'        => 'Victoria',
                'last_name'         => 'Sterling',
                'phone'             => '+2348022223333',
                'password'          => Hash::make('password'),
                'account_status'    => AccountStatus::ACTIVE,
                'email_verified_at' => now(),
            ]
        );
        $admin->syncRoles(['admin']);

        // 3. Agent Account (Approved Affiliate)
        $agent = User::firstOrCreate(
            ['email' => 'agent@propertypro.test'],
            [
                'name'              => 'Fatima Bello',
                'first_name'        => 'Fatima',
                'last_name'         => 'Bello',
                'phone'             => '+2348033334444',
                'password'          => Hash::make('password'),
                'account_status'    => AccountStatus::ACTIVE,
                'email_verified_at' => now(),
            ]
        );
        $agent->syncRoles(['agent']);

        AgentProfile::firstOrCreate(
            ['user_id' => $agent->id],
            [
                'agency_name'      => 'Bello Capital & Premier Realty',
                'license_number'   => 'NIESV-2024-889',
                'business_address' => '14 Admiralty Way, Lekki Phase 1',
                'city'             => 'Lagos',
                'state'            => 'Lagos',
                'country'          => 'Nigeria',
                'agent_status'     => AgentStatus::APPROVED,
                'reviewed_by_id'   => $superAdmin->id,
                'reviewed_at'      => now(),
                'submitted_at'     => now()->subDays(5),
            ]
        );

        // 4. Investor Account (KYC Approved)
        $investor = User::firstOrCreate(
            ['email' => 'investor@propertypro.test'],
            [
                'name'              => 'Emeka Okonkwo',
                'first_name'        => 'Emeka',
                'last_name'         => 'Okonkwo',
                'phone'             => '+2348055556666',
                'password'          => Hash::make('password'),
                'account_status'    => AccountStatus::ACTIVE,
                'email_verified_at' => now(),
                'referred_by_id'    => $agent->id,
            ]
        );
        $investor->syncRoles(['investor']);

        KycProfile::firstOrCreate(
            ['user_id' => $investor->id],
            [
                'kyc_status'         => KycStatus::APPROVED,
                'verification_level' => 'tier_3_enhanced',
                'reviewed_by_id'     => $superAdmin->id,
                'reviewed_at'        => now(),
                'reviewer_notes'     => 'Verified government NIN and certified utility document.',
            ]
        );

        // 5. Seed Financial Configurations
        $this->call(FinancialConfigurationSeeder::class);

        // 6. Fund Investor and Agent Wallets in the Ledger
        // Fund Investor Wallet: NGN 15,000,000
        $platformCashNgn = $ledgerService->getOrCreateSystemAccount(
            'SYS-CASH-NGN',
            'Platform Cash Reserve NGN',
            AccountType::ASSET,
            'NGN'
        );
        $investorWalletNgn = $ledgerService->getOrCreateSystemAccount(
            "INV-WALLET-U{$investor->id}-NGN",
            "Investor Wallet (User #{$investor->id} - NGN)",
            AccountType::LIABILITY,
            'NGN'
        );
        if ($investorWalletNgn->getBalance() < 15000000.00) {
            $ledgerService->post(
                'NGN',
                'Demo Initial Deposit: Investor Emeka Okonkwo',
                [
                    ['account' => $platformCashNgn, 'direction' => PostingDirection::DEBIT, 'amount' => 15000000.00],
                    ['account' => $investorWalletNgn, 'direction' => PostingDirection::CREDIT, 'amount' => 15000000.00],
                ],
                User::class,
                $investor->id,
                $superAdmin
            );
        }

        // Fund Agent Wallet: NGN 1,500,000 (Commission earnings)
        $agentWalletNgn = $ledgerService->getOrCreateSystemAccount(
            "INV-WALLET-U{$agent->id}-NGN",
            "Investor Wallet (User #{$agent->id} - NGN)",
            AccountType::LIABILITY,
            'NGN'
        );
        if ($agentWalletNgn->getBalance() < 1500000.00) {
            $commissionClearingNgn = $ledgerService->getOrCreateSystemAccount(
                'SYS-COMMISSION-CLEARING-NGN',
                'Affiliate Commission Clearing NGN',
                AccountType::ASSET,
                'NGN'
            );
            $ledgerService->post(
                'NGN',
                'Demo Commission Earnings Release: Agent Fatima Bello',
                [
                    ['account' => $commissionClearingNgn, 'direction' => PostingDirection::DEBIT, 'amount' => 1500000.00],
                    ['account' => $agentWalletNgn, 'direction' => PostingDirection::CREDIT, 'amount' => 1500000.00],
                ],
                User::class,
                $agent->id,
                $superAdmin
            );
        }

        // 7. Seed Properties
        // Property 1: Eko Atlantic Horizon Towers (Fractional Residential - Cleared & Producing Rental Yield)
        $property1 = Property::firstOrCreate(
            ['slug' => 'eko-atlantic-horizon-towers'],
            [
                'uuid'                              => (string) Str::uuid(),
                'title'                             => 'Eko Atlantic Horizon Towers',
                'property_type'                     => PropertyType::RESIDENTIAL,
                'investment_model'                  => InvestmentModel::FRACTIONAL,
                'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
                'total_legal_ownership_percent'     => 100.000000,
                'allocated_legal_ownership_percent' => 30.000000,
                'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
                'title_document_type'               => 'Certificate of Occupancy (C of O)',
                'title_registration_number'         => 'EKO/LAND/2023/VOL-98/PAGE-12',
                'issuing_land_registry'             => 'Lagos State Lands Bureau, Alausa',
                'regulatory_framework_notes'        => 'Legal title and deed of fractional assignment verified by Bloomfield Law Practice.',
                'legal_counsel_signoff_by'          => $superAdmin->id,
                'legal_cleared_at'                  => now()->subMonths(6),
                'status'                            => PropertyStatus::ACTIVE,
                'currency'                          => 'NGN',
                'price_total'                       => 200000000.00,
                'price_per_unit'                    => 1000000.00,
                'total_units'                       => 200,
                'available_units'                   => 140,
                'min_investment_amount'             => 1000000.00,
                'max_investment_amount'             => 50000000.00,
                'projected_tenure_months'           => 36,
                'location_address'                  => 'Tower 3, Coastal Boulevard, Eko Atlantic City',
                'location_city'                     => 'Victoria Island',
                'location_state'                    => 'Lagos',
                'location_country'                  => 'Nigeria',
                'description'                       => 'Luxury seaside residences in Eko Atlantic City featuring high rental yield tenancies, smart home automation, and private beach club access. Fully tenanted with premier multinational expatriates.',
                'features'                          => ['Ocean View', 'Infinity Pool', '24/7 Power', 'Concierge', 'High-Speed Elevators', 'Gym & Spa'],
                'created_by_id'                     => $superAdmin->id,
                'published_at'                      => now()->subMonths(6),
            ]
        );

        // Add Media for Property 1
        PropertyMedia::firstOrCreate(
            ['property_id' => $property1->id, 'is_featured' => true],
            [
                'uuid'         => (string) Str::uuid(),
                'media_type'   => MediaType::IMAGE,
                'title'        => 'Exterior Oceanfront View',
                'external_url' => 'https://images.unsplash.com/photo-1545324418-cc1a3fa10c00?auto=format&fit=crop&w=1200&q=80',
                'sort_order'   => 1,
            ]
        );

        // Seed Investment and Ownership for Investor Emeka in Property 1 (30 Units = 30,000,000 NGN)
        $investment1 = Investment::firstOrCreate(
            ['property_id' => $property1->id, 'user_id' => $investor->id],
            [
                'uuid'             => (string) Str::uuid(),
                'investment_model' => InvestmentModel::FRACTIONAL,
                'currency'         => 'NGN',
                'units_count'      => 30,
                'unit_price'       => 1000000.00,
                'total_amount'     => 30000000.00,
                'status'           => InvestmentStatus::ALLOTTED,
                'payment_method'   => PaymentMethod::OFFLINE_BANK_TRANSFER,
                'allotted_at'      => now()->subMonths(4),
            ]
        );

        $ownershipRecord1 = PropertyOwnershipRecord::firstOrCreate(
            ['property_id' => $property1->id, 'user_id' => $investor->id],
            [
                'uuid'                         => (string) Str::uuid(),
                'certificate_number'           => 'CERT-EKO-2026-001',
                'investment_id'                => $investment1->id,
                'ownership_percentage'         => 15.000000, // 15% title share
                'units_count'                  => 30,
                'acquisition_value'            => 30000000.00,
                'acquisition_date'             => now()->subMonths(4),
                'status'                       => OwnershipStatus::LEGALLY_CONFIRMED,
                'legal_instrument_type'        => 'Deed of Fractional Assignment',
                'legal_registration_reference' => 'REG/FRACTION/EKO/2026/044',
                'confirmed_at'                 => now()->subMonths(4),
                'notes'                        => 'Legally documented and stamped fractional ownership interest.',
            ]
        );

        // Execute Q1 2026 Rental Distribution on Property 1
        $calculateAction = app(CalculateRentalDistributionAction::class);
        $executeAction = app(ApproveAndExecuteRentalDistributionAction::class);

        $existingQ1 = \App\Domains\RentalYield\Models\PropertyRentalDistribution::where('property_id', $property1->id)
            ->whereDate('period_start_date', '2026-01-01')
            ->first();

        if (! $existingQ1) {
            $distQ1 = $calculateAction->execute($property1, [
                'period_start_date'    => '2026-01-01',
                'period_end_date'      => '2026-03-31',
                'distribution_date'    => '2026-04-10',
                'gross_rental_revenue' => 10000000.00, // 10M Gross
                'operating_expenses'   => 1200000.00,  // 1.2M Expenses
                'management_fees'      => 800000.00,   // 800k Mgt
                'statutory_tax_rate'   => 0.1000,      // 10% WHT
                'notes'                => 'Q1 2026 Residential Rental Income Yield - Fully Settled.',
            ], $superAdmin);

            $executeAction->execute($distQ1, $superAdmin);
        }

        // Property 2: Victoria Island Commercial Hub (Ready for Admin to test staging / executing)
        $property2 = Property::firstOrCreate(
            ['slug' => 'victoria-island-commercial-hub'],
            [
                'uuid'                              => (string) Str::uuid(),
                'title'                             => 'Victoria Island Commercial Hub',
                'property_type'                     => PropertyType::COMMERCIAL,
                'investment_model'                  => InvestmentModel::FRACTIONAL,
                'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
                'total_legal_ownership_percent'     => 100.000000,
                'allocated_legal_ownership_percent' => 50.000000,
                'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
                'title_document_type'               => 'Governor\'s Consent',
                'title_registration_number'         => 'LAG/VI/COMM/2022/451',
                'issuing_land_registry'             => 'Lagos State Lands Bureau',
                'regulatory_framework_notes'        => 'Clear commercial title with institutional anchor tenant lease agreements.',
                'legal_counsel_signoff_by'          => $superAdmin->id,
                'legal_cleared_at'                  => now()->subMonths(3),
                'status'                            => PropertyStatus::ACTIVE,
                'currency'                          => 'NGN',
                'price_total'                       => 500000000.00,
                'price_per_unit'                    => 1000000.00,
                'total_units'                       => 500,
                'available_units'                   => 250,
                'min_investment_amount'             => 1000000.00,
                'max_investment_amount'             => 100000000.00,
                'projected_tenure_months'           => 60,
                'location_address'                  => '88 Adeola Odeku Street',
                'location_city'                     => 'Victoria Island',
                'location_state'                    => 'Lagos',
                'location_country'                  => 'Nigeria',
                'description'                       => 'Grade-A multi-tenanted commercial tower situated on prestigious Adeola Odeku. Generates stable quarterly USD/NGN rental cashflows from financial services and telecom corporate tenants.',
                'features'                          => ['Grade A Offices', 'Underground Parking', 'Fiber Internet', 'Borehole & Water Treatment', 'CCTV Security'],
                'created_by_id'                     => $superAdmin->id,
                'published_at'                      => now()->subMonths(3),
            ]
        );

        PropertyMedia::firstOrCreate(
            ['property_id' => $property2->id, 'is_featured' => true],
            [
                'uuid'         => (string) Str::uuid(),
                'media_type'   => MediaType::IMAGE,
                'title'        => 'Commercial Plaza Facade',
                'external_url' => 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?auto=format&fit=crop&w=1200&q=80',
                'sort_order'   => 1,
            ]
        );

        // Assign Investor Emeka 50% confirmed title to Property 2 for staging demonstration
        PropertyOwnershipRecord::firstOrCreate(
            ['property_id' => $property2->id, 'user_id' => $investor->id],
            [
                'uuid'                         => (string) Str::uuid(),
                'certificate_number'           => 'CERT-VIC-2026-050',
                'ownership_percentage'         => 50.000000,
                'units_count'                  => 250,
                'acquisition_value'            => 250000000.00,
                'acquisition_date'             => now()->subMonths(2),
                'status'                       => OwnershipStatus::LEGALLY_CONFIRMED,
                'legal_instrument_type'        => 'Deed of Fractional Assignment',
                'legal_registration_reference' => 'REG/VIC/2026/088',
                'confirmed_at'                 => now()->subMonths(2),
            ]
        );

        // Stage Q2 2026 Distribution on Property 2 (Status: calculated -> Ready for live Super Admin execution click!)
        $existingQ2 = \App\Domains\RentalYield\Models\PropertyRentalDistribution::where('property_id', $property2->id)
            ->whereDate('period_start_date', '2026-04-01')
            ->first();

        if (! $existingQ2) {
            $calculateAction->execute($property2, [
                'period_start_date'    => '2026-04-01',
                'period_end_date'      => '2026-06-30',
                'distribution_date'    => now()->toDateString(),
                'gross_rental_revenue' => 15000000.00, // 15M Gross
                'operating_expenses'   => 1500000.00,  // 1.5M Expenses
                'management_fees'      => 1000000.00,  // 1M Mgt
                'statutory_tax_rate'   => 0.1000,
                'notes'                => 'Staged Q2 Commercial Yield Dividend — Ready for Super Admin Executive Sign-off.',
            ], $superAdmin);
        }

        // Property 3: Lekki Phase 1 Luxury Duplex (Outright Sale with Booked Inspection)
        $property3 = Property::firstOrCreate(
            ['slug' => 'lekki-phase-1-luxury-duplex'],
            [
                'uuid'                              => (string) Str::uuid(),
                'title'                             => 'Lekki Phase 1 Waterfront Duplex',
                'property_type'                     => PropertyType::RESIDENTIAL,
                'investment_model'                  => InvestmentModel::WHOLE,
                'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
                'total_legal_ownership_percent'     => 100.000000,
                'allocated_legal_ownership_percent' => 0.000000,
                'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
                'title_document_type'               => 'Deed of Sublease',
                'title_registration_number'         => 'LEK/PH1/2021/SUB-12',
                'issuing_land_registry'             => 'Lagos State Lands Bureau',
                'regulatory_framework_notes'        => 'Clear private residential title.',
                'legal_counsel_signoff_by'          => $superAdmin->id,
                'legal_cleared_at'                  => now()->subMonths(1),
                'status'                            => PropertyStatus::ACTIVE,
                'currency'                          => 'NGN',
                'price_total'                       => 280000000.00,
                'min_investment_amount'             => 280000000.00,
                'location_address'                  => 'Plot 12, Wole Olateju Crescent, Lekki Phase 1',
                'location_city'                     => 'Lekki',
                'location_state'                    => 'Lagos',
                'location_country'                  => 'Nigeria',
                'description'                       => 'Exquisite 5-bedroom contemporary fully detached duplex with private boat jetty, cinema room, smart security perimeter, and swimming pool.',
                'features'                          => ['Private Jetty', 'Cinema Room', 'Swimming Pool', 'Smart Home', 'BQ'],
                'created_by_id'                     => $superAdmin->id,
                'published_at'                      => now()->subDays(20),
            ]
        );

        PropertyMedia::firstOrCreate(
            ['property_id' => $property3->id, 'is_featured' => true],
            [
                'uuid'         => (string) Str::uuid(),
                'media_type'   => MediaType::IMAGE,
                'title'        => 'Waterfront Villa Exterior',
                'external_url' => 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1200&q=80',
                'sort_order'   => 1,
            ]
        );

        // Booked Inspection for Investor Emeka on Property 3
        PropertyInspection::firstOrCreate(
            ['property_id' => $property3->id, 'user_id' => $investor->id],
            [
                'uuid'              => (string) Str::uuid(),
                'inspection_date'   => now()->addDays(3)->toDateString(),
                'time_slot'         => '10:00 AM - 12:00 PM',
                'attendees_count'   => 2,
                'status'            => InspectionStatus::PENDING,
                'notes'             => 'Investor requesting physical structural tour and title document verification with legal representative.',
                'assigned_guide_id' => $superAdmin->id,
            ]
        );

        // Property 4: Ikoyi Prime Residences (Pending Due Diligence - Demonstrates Legal Oversight Queue)
        Property::firstOrCreate(
            ['slug' => 'ikoyi-prime-residences'],
            [
                'uuid'                              => (string) Str::uuid(),
                'title'                             => 'Ikoyi Prime Residences',
                'property_type'                     => PropertyType::RESIDENTIAL,
                'investment_model'                  => InvestmentModel::FRACTIONAL,
                'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
                'total_legal_ownership_percent'     => 100.000000,
                'allocated_legal_ownership_percent' => 0.000000,
                'legal_clearance_status'            => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
                'status'                            => PropertyStatus::DRAFT,
                'currency'                          => 'NGN',
                'price_total'                       => 450000000.00,
                'price_per_unit'                    => 1000000.00,
                'total_units'                       => 450,
                'available_units'                   => 450,
                'min_investment_amount'             => 1000000.00,
                'location_address'                  => 'Glover Road, Old Ikoyi',
                'location_city'                     => 'Ikoyi',
                'location_state'                    => 'Lagos',
                'location_country'                  => 'Nigeria',
                'description'                       => 'Ultra-prime residential development currently undergoing root of title verification and registry searches.',
                'created_by_id'                     => $superAdmin->id,
            ]
        );
    }
}
