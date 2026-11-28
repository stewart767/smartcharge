<?php

namespace App\Http\Middleware;

use App\Domain\Devices\Models\DeviceCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $deviceKey = $request->header('X-Device-Key');
        $deviceSecret = $request->header('X-Device-Secret');

        if (! $deviceKey || ! $deviceSecret) {
            return response()->json(['message' => 'Missing device credentials.'], 401);
        }

        $credential = DeviceCredential::with('agentBox')
            ->where('device_key', $deviceKey)
            ->first();

        if (
            ! $credential
            || $credential->isRevoked()
            || $credential->isExpired()
            || ! Hash::check($deviceSecret, $credential->secret_hash)
            || ! $credential->agentBox
            || ! $credential->agentBox->is_active
        ) {
            return response()->json(['message' => 'Invalid or revoked device credentials.'], 401);
        }

        $credential->update(['last_authenticated_at' => now()]);
        $request->attributes->set('agent_box', $credential->agentBox);

        return $next($request);
    }
}
