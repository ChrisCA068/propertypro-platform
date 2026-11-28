<?php

namespace App\Console\Commands;

use App\Domains\Auth\Models\RegistrationSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneExpiredRegistrationSessionsCommand extends Command
{
    protected $signature = 'onboarding:prune-expired';

    protected $description = 'Expire stale onboarding registration sessions and delete temporary staged KYC files.';

    public function handle(): int
    {
        $stale = RegistrationSession::where('status', 'in_progress')
            ->where('expires_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($stale as $session) {
            $tempFiles = $session->temp_files_json ?? [];
            $this->deleteTempEntriesRecursively($tempFiles);

            if (Storage::disk('private_kyc')->exists("staging/{$session->uuid}")) {
                Storage::disk('private_kyc')->deleteDirectory("staging/{$session->uuid}");
            }

            $session->update([
                'status'            => 'expired',
                'payload_encrypted' => null,
                'temp_files_json'   => null,
            ]);
            $count++;
        }

        $this->info("Pruned {$count} expired registration session(s).");

        return self::SUCCESS;
    }

    protected function deleteTempEntriesRecursively(array $entries): void
    {
        $path = $entries['file_path'] ?? ($entries['path'] ?? null);
        if (is_string($path) && $path !== '') {
            $disk = $entries['file_disk'] ?? 'private_kyc';
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }

            return;
        }

        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $this->deleteTempEntriesRecursively($entry);
            }
        }
    }
}
