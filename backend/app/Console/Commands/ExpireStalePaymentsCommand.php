<?php

namespace App\Console\Commands;

use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use Illuminate\Console\Command;

class ExpireStalePaymentsCommand extends Command
{
    protected $signature = 'payments:expire-stale {--dry-run : Report without updating}';

    protected $description = 'Expire pending/initiated payments that have passed their expires_at timestamp.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $query = Payment::whereIn('status', [
            PaymentStatus::Initiated->value,
            PaymentStatus::Pending->value,
        ])->whereNotNull('expires_at')
            ->where('expires_at', '<', now());

        $count = $query->count();

        if ($count === 0) {
            $this->info('No stale payments found.');

            return self::SUCCESS;
        }

        $this->warn("Found {$count} stale payment(s) to expire.");

        if ($dryRun) {
            $query->get()->each(fn (Payment $p) => $this->line("  [DRY-RUN] Would expire: {$p->reference} (expires_at={$p->expires_at})"));

            return self::SUCCESS;
        }

        $query->get()->each(function (Payment $payment) {
            $payment->update([
                'status'         => PaymentStatus::Expired,
                'failure_reason' => 'Payment expired: no confirmation received within the allowed window.',
            ]);
            $this->line("  Expired: {$payment->reference}");
        });

        $this->info("Marked {$count} payment(s) as expired.");

        return self::SUCCESS;
    }
}
