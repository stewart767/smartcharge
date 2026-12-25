<?php

namespace App\Domain\PublicApi\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ApiClient extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'organization',
        'api_key_hash',
        'api_key_prefix',
        'scopes',
        'rate_limit_per_minute',
        'is_active',
        'last_used_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $client): void {
            if (empty($client->uuid)) {
                $client->uuid = (string) Str::uuid();
            }
        });
    }

    public static function issueKey(
        string $name,
        string $organization,
        ?User $createdBy = null,
        int $rateLimit = 60,
        array $scopes = ['stations:read', 'availability:read', 'pricing:read'],
        string $prefix = 'sc_pub_',
    ): array {
        $plainKey = $prefix.Str::random(40);
        $client = self::create([
            'name' => $name,
            'organization' => $organization,
            'api_key_hash' => hash('sha256', $plainKey),
            'api_key_prefix' => substr($plainKey, 0, 12),
            'scopes' => array_values(array_unique($scopes)),
            'rate_limit_per_minute' => $rateLimit,
            'is_active' => true,
            'created_by' => $createdBy?->id,
        ]);

        return ['client' => $client, 'plain_api_key' => $plainKey];
    }

    public function hasScope(string $scope): bool
    {
        $scopes = $this->scopes ?? [];

        return in_array('*', $scopes, true) || in_array($scope, $scopes, true);
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(ApiRequestLog::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
