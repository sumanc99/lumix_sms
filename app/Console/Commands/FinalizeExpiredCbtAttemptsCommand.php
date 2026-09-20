<?php

namespace App\Console\Commands;

use App\Actions\Cbt\FinalizeExpiredCbtAttempts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cbt:finalize-expired')]
#[Description('Submit and grade CBT attempts whose time has run out')]
class FinalizeExpiredCbtAttemptsCommand extends Command
{
    public function handle(FinalizeExpiredCbtAttempts $finalizer): int
    {
        $count = $finalizer->sweep();

        $this->info("Finalized {$count} expired CBT attempt(s).");

        return self::SUCCESS;
    }
}
