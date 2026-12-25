<?php

namespace App\Http\Middleware;

use App\Domain\PublicApi\Models\ApiClient;
use App\Domain\PublicApi\Models\ApiRequestLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        $start = microtime(true);
        $rawKey = $request->header('X-Api-Key');

        if (! $rawKey) {
            return response()->json(['message' => 'Missing X-Api-Key header.'], 401);
        }

        $client = ApiClient::where('api_key_hash', hash('sha256', $rawKey))
            ->where('is_active', true)
            ->first();

        if (! $client) {
            return response()->json(['message' => 'Invalid or inactive API key.'], 401);
        }

        if ($requiredScope !== null && ! $client->hasScope($requiredScope)) {
            $response = response()->json([
                'message' => "API key lacks required scope: {$requiredScope}.",
            ], 403);
            $this->logRequest($client, $request, $response, $start);

            return $response;
        }

        $rateKey = 'public-api:'.$client->id;
        $limit = max(1, (int) $client->rate_limit_per_minute);

        if (RateLimiter::tooManyAttempts($rateKey, $limit)) {
            $response = response()->json(['message' => 'Rate limit exceeded.'], 429);
            $this->logRequest($client, $request, $response, $start);

            return $response;
        }

        RateLimiter::hit($rateKey, 60);
        $client->update(['last_used_at' => now()]);
        $request->attributes->set('api_client', $client);

        $response = $next($request);
        $this->logRequest($client, $request, $response, $start);

        return $response;
    }

    private function logRequest(ApiClient $client, Request $request, Response $response, float $start): void
    {
        ApiRequestLog::create([
            'api_client_id' => $client->id,
            'endpoint' => '/'.$request->path(),
            'method' => $request->method(),
            'status_code' => $response->getStatusCode(),
            'ip_address' => $request->ip(),
            'response_time_ms' => (int) round((microtime(true) - $start) * 1000),
            'created_at' => now(),
        ]);
    }
}
