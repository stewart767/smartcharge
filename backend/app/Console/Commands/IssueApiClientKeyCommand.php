<?php

namespace App\Console\Commands;

use App\Domain\PublicApi\Models\ApiClient;
use Illuminate\Console\Command;

class IssueApiClientKeyCommand extends Command
{
    protected $signature = 'api-client:issue
        {name : Name of the integrating system or partner}
        {organization : Organization owning the integration}
        {--scopes=agents:read,clients:read,stations:read,sessions:read : Comma-separated scopes}
        {--rate-limit=120 : Requests per minute limit}';

    protected $description = 'Issue a scoped X-Api-Key for an external system integration';

    public function handle(): int
    {
        $scopes = array_filter(array_map('trim', explode(',', (string) $this->option('scopes'))));
        $rateLimit = max(1, (int) $this->option('rate-limit'));

        $issued = ApiClient::issueKey(
            name: (string) $this->argument('name'),
            organization: (string) $this->argument('organization'),
            createdBy: null,
            rateLimit: $rateLimit,
            scopes: $scopes,
            prefix: 'sc_int_',
        );

        $this->info('Integration API key issued successfully (save this key now — it will not be shown again):');
        $this->line('Client UUID : '.$issued['client']->uuid);
        $this->line('Name        : '.$issued['client']->name);
        $this->line('Organization: '.$issued['client']->organization);
        $this->line('Scopes      : '.implode(', ', $issued['client']->scopes));
        $this->line('Rate Limit  : '.$issued['client']->rate_limit_per_minute.' req/min');
        $this->line('X-Api-Key   : '.$issued['plain_api_key']);

        return self::SUCCESS;
    }
}
