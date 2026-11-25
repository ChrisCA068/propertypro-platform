<?php

namespace App\Console\Commands;

use App\Domains\Auth\Actions\AssignRoleAction;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Referral\Services\ReferralService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class BootstrapSuperAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'propertypro:bootstrap-super-admin
                            {--first-name= : First name of the super administrator}
                            {--last-name= : Last name of the super administrator}
                            {--email= : Email address of the super administrator}
                            {--password= : Password of the super administrator}
                            {--force : Overwrite credentials if user already exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bootstrap the initial root Super Administrator account securely';

    /**
     * Execute the console command.
     */
    public function handle(AssignRoleAction $assignRoleAction, ReferralService $referralService): int
    {
        $this->info('--- PropertyPro Super Administrator Bootstrap ---');

        // 1. Gather inputs from CLI options, environment variables, or interactive prompts
        $firstName = $this->option('first-name')
            ?: env('SUPER_ADMIN_FIRST_NAME')
            ?: $this->ask('Super Admin First Name', 'System');

        $lastName = $this->option('last-name')
            ?: env('SUPER_ADMIN_LAST_NAME')
            ?: $this->ask('Super Admin Last Name', 'Administrator');

        $email = $this->option('email')
            ?: env('SUPER_ADMIN_EMAIL')
            ?: $this->ask('Super Admin Email Address');

        $password = $this->option('password')
            ?: env('SUPER_ADMIN_PASSWORD');

        if (! $password) {
            $password = $this->secret('Super Admin Password');
            $passwordConfirmation = $this->secret('Confirm Password');

            if ($password !== $passwordConfirmation) {
                $this->error('Password confirmation does not match.');
                return self::FAILURE;
            }
        }

        // 2. Validate input
        $validator = Validator::make([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email,
            'password'   => $password,
        ], [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'email'      => ['required', 'string', 'email', 'max:255'],
            'password'   => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        // 3. Check existing user
        $existingUser = User::where('email', $email)->first();
        if ($existingUser && ! $this->option('force')) {
            $this->warn("User [{$email}] already exists. Use --force to overwrite credentials.");
            return self::FAILURE;
        }

        // 4. Create or update within transaction
        DB::transaction(function () use ($existingUser, $firstName, $lastName, $email, $password, $assignRoleAction, $referralService) {
            if ($existingUser) {
                $existingUser->update([
                    'first_name'        => $firstName,
                    'last_name'         => $lastName,
                    'password'          => Hash::make($password),
                    'account_status'    => AccountStatus::ACTIVE,
                    'email_verified_at' => now(),
                ]);
                $user = $existingUser;
            } else {
                $user = User::create([
                    'first_name'        => $firstName,
                    'last_name'         => $lastName,
                    'email'             => $email,
                    'password'          => Hash::make($password),
                    'account_status'    => AccountStatus::ACTIVE,
                    'referral_code'     => $referralService->generateUniqueCode(),
                    'email_verified_at' => now(),
                ]);
            }

            // Assign super_admin role through the protected assign action
            if (! $user->hasRole('super_admin')) {
                $assignRoleAction->execute($user, 'super_admin');
            }
        });

        $this->info("Super Administrator [{$email}] bootstrapped successfully!");
        return self::SUCCESS;
    }
}
