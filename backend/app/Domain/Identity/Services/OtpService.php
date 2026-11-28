<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class OtpService
{
    public function generate(string $phone, string $purpose = 'phone_verification', ?User $user = null): string
    {
        $length = (int) config('smartcharge.auth.otp_length', 6);
        $ttlMinutes = (int) config('smartcharge.auth.otp_ttl_minutes', 10);

        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);

        OtpVerification::where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->delete();

        OtpVerification::create([
            'user_id' => $user?->id,
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        // In production this dispatches to an SMS gateway adapter.
        if (app()->environment('local', 'testing')) {
            Log::info('OTP generated for development/testing', [
                'phone' => $phone,
                'purpose' => $purpose,
            ]);
        }

        return $code;
    }

    public function verify(string $phone, string $code, string $purpose = 'phone_verification'): bool
    {
        $record = OtpVerification::where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $record || $record->isExpired() || $record->attempts >= 5) {
            return false;
        }

        $record->increment('attempts');

        if (! Hash::check($code, $record->code_hash)) {
            return false;
        }

        $record->update(['verified_at' => now()]);

        if ($record->user) {
            $record->user->update(['phone_verified_at' => now()]);
        }

        return true;
    }
}
