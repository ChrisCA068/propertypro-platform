<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Step 1: Add new columns as nullable to allow backfill
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
            $table->string('first_name', 100)->nullable()->after('uuid');
            $table->string('last_name', 100)->nullable()->after('first_name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('account_status', 50)->default('active')->after('phone');
            $table->string('referral_code', 32)->nullable()->after('account_status');
            $table->foreignId('referred_by_id')->nullable()->after('referral_code')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('deactivated_at')->nullable()->after('updated_at');
            $table->softDeletes()->after('deactivated_at');
        });

        // Step 2: Self-contained migration backfill (zero dependency on domain services or models)
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $reservedCodes = DB::table('users')
            ->whereNotNull('referral_code')
            ->pluck('referral_code')
            ->mapWithKeys(fn ($code) => [$code => true])
            ->all();

        DB::table('users')->orderBy('id')->chunkById(100, function ($users) use ($alphabet, &$reservedCodes) {
            foreach ($users as $user) {
                // Safe name splitting
                $rawName = trim((string)($user->name ?? ''));
                $parts = explode(' ', $rawName, 2);
                $firstName = $parts[0] !== '' ? $parts[0] : 'User';
                $lastName = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : 'Member';

                // Collision-resistant referral code generation within migration scope
                $maxAlphabetIndex = strlen($alphabet) - 1;
                do {
                    $code = '';
                    for ($i = 0; $i < 8; $i++) {
                        $code .= $alphabet[random_int(0, $maxAlphabetIndex)];
                    }
                } while (isset($reservedCodes[$code]));

                $reservedCodes[$code] = true;

                DB::table('users')->where('id', $user->id)->update([
                    'first_name'    => $firstName,
                    'last_name'     => $lastName,
                    'uuid'          => (string) Str::uuid(),
                    'referral_code' => $code,
                ]);
            }
        });

        // Step 3: Enforce strict constraints and make legacy 'name' column nullable
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->unique()->change();
            $table->string('first_name', 100)->nullable(false)->change();
            $table->string('last_name', 100)->nullable(false)->change();
            $table->string('referral_code', 32)->nullable(false)->unique()->change();
            $table->string('phone', 30)->nullable()->unique()->change();
            $table->string('name', 255)->nullable()->change();
            $table->index(['account_status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reconstruct legacy 'name' before dropping columns
        DB::table('users')->orderBy('id')->chunkById(100, function ($users) {
            foreach ($users as $user) {
                $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                DB::table('users')->where('id', $user->id)->update([
                    'name' => $fullName ?: 'User Member',
                ]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 255)->nullable(false)->change();
            $table->dropForeign(['referred_by_id']);
            $table->dropIndex(['account_status', 'created_at']);
            $table->dropColumn([
                'uuid',
                'first_name',
                'last_name',
                'phone',
                'account_status',
                'referral_code',
                'referred_by_id',
                'deactivated_at',
                'deleted_at',
            ]);
        });
    }
};
