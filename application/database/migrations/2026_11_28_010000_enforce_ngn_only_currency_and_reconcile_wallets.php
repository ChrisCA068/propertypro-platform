<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Enforce NGN as the sole platform currency and unify any legacy INV-WALLET-U* balances onto WALLET-U*.
     */
    public function up(): void
    {
        // 1. Update schema defaults on MySQL/PostgreSQL where supported
        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true) && Schema::hasTable('properties')) {
            Schema::table('properties', function (Blueprint $table) {
                $table->char('currency', 3)->default('NGN')->change();
            });
        }

        // 2. Ensure NGN exists as the sole enabled & default reporting currency
        if (Schema::hasTable('currencies')) {
            DB::table('currencies')->updateOrInsert(
                ['code' => 'NGN'],
                [
                    'name'                 => 'Nigerian Naira',
                    'symbol'               => '₦',
                    'decimal_places'       => 2,
                    'is_enabled'           => true,
                    'is_default_reporting' => true,
                    'updated_at'           => now(),
                    'created_at'           => now(),
                ]
            );

            // Clean up any non-NGN withdrawal configurations not referenced by existing withdrawal requests
            if (Schema::hasTable('withdrawal_configurations')) {
                $referencedConfigIds = Schema::hasTable('withdrawal_requests')
                    ? DB::table('withdrawal_requests')->distinct()->pluck('withdrawal_configuration_id')->all()
                    : [];

                DB::table('withdrawal_configurations')
                    ->where('currency', '!=', 'NGN')
                    ->when(count($referencedConfigIds) > 0, fn ($q) => $q->whereNotIn('id', $referencedConfigIds))
                    ->delete();
            }

            if (Schema::hasTable('currency_exchange_rates')) {
                DB::table('currency_exchange_rates')->delete();
            }

            // Collect any currency codes referenced in historical tables before deleting non-NGN currencies
            $referencedCurrencies = collect();
            $currencyTables = [
                'withdrawal_configurations',
                'foreign_exchange_conversions' => ['source_currency', 'destination_currency'],
                'ledger_accounts',
                'ledger_journal_entries',
                'ledger_postings',
                'properties',
                'investments',
                'payments',
                'commissions',
                'withdrawal_requests',
                'property_ownership_records',
                'property_ownership_transactions',
                'property_exits',
                'investment_exit_settlements',
                'property_rental_distributions',
                'property_rental_settlements',
            ];

            foreach ($currencyTables as $key => $val) {
                $table = is_string($key) ? $key : $val;
                $cols = is_array($val) ? $val : ['currency'];
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach ($cols as $col) {
                    if (Schema::hasColumn($table, $col)) {
                        $referencedCurrencies = $referencedCurrencies->merge(
                            DB::table($table)->whereNotNull($col)->distinct()->pluck($col)
                        );
                    }
                }
            }

            $protectedCodes = $referencedCurrencies->map(fn ($c) => strtoupper((string) $c))->unique()->all();

            // Disable any historically referenced non-NGN currencies and permanently delete all unused non-NGN currencies
            DB::table('currencies')
                ->where('code', '!=', 'NGN')
                ->whereIn('code', $protectedCodes)
                ->update([
                    'is_enabled'           => false,
                    'is_default_reporting' => false,
                ]);

            DB::table('currencies')
                ->where('code', '!=', 'NGN')
                ->whereNotIn('code', $protectedCodes)
                ->delete();
        }

        // 3. Reconcile any legacy INV-WALLET-U{id}-{currency} balances onto canonical WALLET-U{id}-{currency}
        if (Schema::hasTable('ledger_accounts') && Schema::hasTable('ledger_postings') && Schema::hasTable('ledger_journal_entries')) {
            $legacyAccounts = DB::table('ledger_accounts')
                ->where('account_number', 'like', 'INV-WALLET-U%')
                ->get();

            foreach ($legacyAccounts as $legacy) {
                if (! preg_match('/^INV-WALLET-U(\d+)-([A-Z]{3})$/', $legacy->account_number, $matches)) {
                    continue;
                }

                $userId = (int) $matches[1];
                $currency = $matches[2];
                $userExists = DB::table('users')->where('id', $userId)->exists();
                if (! $userExists) {
                    continue;
                }

                $credits = (float) DB::table('ledger_postings')
                    ->where('ledger_account_id', $legacy->id)
                    ->where('direction', 'credit')
                    ->sum('amount');
                $debits = (float) DB::table('ledger_postings')
                    ->where('ledger_account_id', $legacy->id)
                    ->where('direction', 'debit')
                    ->sum('amount');
                $balance = round($credits - $debits, 2);

                if ($balance <= 0.00) {
                    continue;
                }

                $canonicalNumber = "WALLET-U{$userId}-{$currency}";
                $canonicalId = DB::table('ledger_accounts')->where('account_number', $canonicalNumber)->value('id');

                if (! $canonicalId) {
                    $canonicalId = DB::table('ledger_accounts')->insertGetId([
                        'uuid'           => (string) Str::uuid(),
                        'user_id'        => $userId,
                        'account_number' => $canonicalNumber,
                        'name'           => "User Wallet ({$currency})",
                        'type'           => 'liability',
                        'currency'       => $currency,
                        'status'         => 'active',
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);
                }

                $entryId = DB::table('ledger_journal_entries')->insertGetId([
                    'uuid'           => (string) Str::uuid(),
                    'entry_number'   => 'JE-' . date('Ymd') . '-' . strtoupper(Str::random(8)),
                    'currency'       => $currency,
                    'reference_type' => 'WALLET_RECONCILIATION',
                    'reference_id'   => $legacy->id,
                    'description'    => "Reconcile {$legacy->account_number} to {$canonicalNumber}",
                    'posted_at'      => now(),
                    'created_by_id'  => null,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);

                DB::table('ledger_postings')->insert([
                    [
                        'journal_entry_id'  => $entryId,
                        'ledger_account_id' => $legacy->id,
                        'direction'         => 'debit',
                        'amount'            => $balance,
                        'currency'          => $currency,
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ],
                    [
                        'journal_entry_id'  => $entryId,
                        'ledger_account_id' => $canonicalId,
                        'direction'         => 'credit',
                        'amount'            => $balance,
                        'currency'          => $currency,
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ],
                ]);
            }
        }
    }

    public function down(): void
    {
        // Forward-only NGN currency consolidation and ledger reconciliation.
    }
};
