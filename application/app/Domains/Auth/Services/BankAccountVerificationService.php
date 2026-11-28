<?php

namespace App\Domains\Auth\Services;

use Illuminate\Support\Facades\Http;

class BankAccountVerificationService
{
    /**
     * Curated CBN-licensed Nigerian commercial & digital banks for onboarding.
     *
     * @return array<int, array{code: string, name: string}>
     */
    public function supportedBanks(): array
    {
        return [
            ['code' => '044', 'name' => 'Access Bank'],
            ['code' => '058', 'name' => 'Guaranty Trust Bank (GTBank)'],
            ['code' => '057', 'name' => 'Zenith Bank'],
            ['code' => '011', 'name' => 'First Bank of Nigeria'],
            ['code' => '033', 'name' => 'United Bank for Africa (UBA)'],
            ['code' => '214', 'name' => 'First City Monument Bank (FCMB)'],
            ['code' => '232', 'name' => 'Sterling Bank'],
            ['code' => '035', 'name' => 'Wema Bank'],
            ['code' => '221', 'name' => 'Stanbic IBTC Bank'],
            ['code' => '070', 'name' => 'Fidelity Bank'],
            ['code' => '032', 'name' => 'Union Bank of Nigeria'],
            ['code' => '050', 'name' => 'Ecobank Nigeria'],
            ['code' => '101', 'name' => 'Providus Bank'],
            ['code' => '090267', 'name' => 'Kuda Bank'],
            ['code' => '999992', 'name' => 'OPay Digital Services'],
            ['code' => '999991', 'name' => 'PalmPay'],
        ];
    }

    /**
     * Resolve and verify a 10-digit NUBAN account number against Paystack bank resolve API
     * when configured, or deterministic verification in testing/local sandbox.
     *
     * @return array{verified: bool, account_name: ?string, bank_name: ?string, reference: ?string, status: string, message: string}
     */
    public function resolveAccount(string $accountNumber, string $bankCode, ?string $fallbackName = null): array
    {
        $cleanNumber = preg_replace('/\D/', '', $accountNumber);
        if (strlen($cleanNumber) !== 10) {
            return [
                'verified'     => false,
                'account_name' => null,
                'bank_name'    => $this->bankNameForCode($bankCode),
                'reference'    => null,
                'status'       => 'failed',
                'message'      => 'Nigerian NUBAN bank account number must be exactly 10 digits.',
            ];
        }

        $secretKey = config('services.paystack.secret_key');
        if ($secretKey && ! app()->environment('testing')) {
            $baseUrl = rtrim((string) config('services.paystack.payment_url', 'https://api.paystack.co'), '/');
            $response = Http::withToken($secretKey)
                ->timeout(10)
                ->get("{$baseUrl}/bank/resolve", [
                    'account_number' => $cleanNumber,
                    'bank_code'      => $bankCode,
                ]);

            if ($response->successful() && ($response->json('status') === true)) {
                $data = $response->json('data');
                return [
                    'verified'     => true,
                    'account_name' => (string) ($data['account_name'] ?? ''),
                    'bank_name'    => $this->bankNameForCode($bankCode),
                    'reference'    => 'NUBAN-' . substr(hash('sha256', $cleanNumber . $bankCode . now()->timestamp), 0, 12),
                    'status'       => 'verified',
                    'message'      => 'Bank account name verified successfully.',
                ];
            }

            return [
                'verified'     => false,
                'account_name' => null,
                'bank_name'    => $this->bankNameForCode($bankCode),
                'reference'    => null,
                'status'       => 'failed',
                'message'      => (string) ($response->json('message') ?? 'Unable to verify bank account details with provider.'),
            ];
        }

        // Sandbox / testing deterministic verification without external network calls
        $resolvedName = strtoupper(trim($fallbackName ?: 'VERIFIED ACCOUNT HOLDER'));

        return [
            'verified'     => true,
            'account_name' => $resolvedName,
            'bank_name'    => $this->bankNameForCode($bankCode),
            'reference'    => 'SANDBOX-' . strtoupper(substr(hash('sha256', "{$bankCode}:{$cleanNumber}"), 0, 10)),
            'status'       => 'sandbox_verified',
            'message'      => 'Bank account verified in sandbox mode.',
        ];
    }

    public function bankNameForCode(string $bankCode): ?string
    {
        foreach ($this->supportedBanks() as $bank) {
            if ($bank['code'] === $bankCode) {
                return $bank['name'];
            }
        }

        return null;
    }
}
