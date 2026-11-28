<?php

namespace App\Infrastructure\Payments\Concerns;

use Illuminate\Http\Request;

trait VerifiesHmacWebhook
{
    protected function verifyHmac(Request $request, string $headerName, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $provided = $request->header($headerName);
        if (! is_string($provided) || $provided === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $provided);
    }
}
