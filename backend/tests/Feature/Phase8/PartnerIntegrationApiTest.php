<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\PublicApi\Models\ApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('enforces scoped X-Api-Key auth and shares agent and client information securely', function (): void {
    $agentUser = User::create([
        'name' => 'Stewart Amri',
        'email' => 'stewart@smartcharge.co.tz',
        'phone' => '+255712000101',
        'password' => bcrypt('SecretPass123!'),
        'user_type' => UserType::Agent,
        'status' => 'active',
    ]);

    $agent = Agent::create([
        'user_id' => $agentUser->id,
        'business_name' => 'Kinondoni Charge Hub',
        'region' => 'Dar es Salaam',
        'status' => AgentStatus::Approved,
    ]);

    AgentStation::create([
        'agent_id' => $agent->id,
        'name' => 'Kinondoni Hub Station',
        'region' => 'Dar es Salaam',
        'address' => 'Mwai Kibaki Rd',
    ]);

    $clientUser = User::create([
        'name' => 'Peter Joseph',
        'email' => 'peter@example.co.tz',
        'phone' => '+255712000202',
        'password' => bcrypt('ClientSecret123!'),
        'user_type' => UserType::Customer,
        'status' => 'active',
    ]);

    $customer = Customer::create([
        'user_id' => $clientUser->id,
        'preferred_language' => 'sw',
        'status' => 'active',
    ]);

    // 1. Unauthenticated request -> 401
    $this->getJson('/api/v1/integrations/agents')->assertUnauthorized();
    $this->getJson('/api/v1/integrations/clients')->assertUnauthorized();

    // 2. Standard EWURA public key (no agents:read / clients:read scope) -> 403 Forbidden
    $publicKey = ApiClient::issueKey('EWURA Public Portal', 'EWURA');
    $this->withHeader('X-Api-Key', $publicKey['plain_api_key'])
        ->getJson('/api/v1/integrations/agents')
        ->assertForbidden();
    $this->withHeader('X-Api-Key', $publicKey['plain_api_key'])
        ->getJson('/api/v1/integrations/clients')
        ->assertForbidden();

    // 3. Scoped Integration Key -> 200 OK with agent & client data and zero password leakage
    $integrationKey = ApiClient::issueKey(
        name: 'Partner ERP',
        organization: 'SmartCharge Partner',
        rateLimit: 120,
        scopes: ['agents:read', 'clients:read', 'stations:read', 'sessions:read'],
        prefix: 'sc_int_',
    );

    $agentsRes = $this->withHeader('X-Api-Key', $integrationKey['plain_api_key'])
        ->getJson('/api/v1/integrations/agents?region=Dar%20es%20Salaam')
        ->assertOk()
        ->assertJsonPath('data.0.business_name', 'Kinondoni Charge Hub')
        ->assertJsonPath('data.0.owner_name', 'Stewart Amri')
        ->assertJsonPath('data.0.stations_count', 1);

    expect($agentsRes->getContent())->not->toContain('SecretPass123!');

    $this->withHeader('X-Api-Key', $integrationKey['plain_api_key'])
        ->getJson("/api/v1/integrations/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.stations.0.name', 'Kinondoni Hub Station');

    $clientsRes = $this->withHeader('X-Api-Key', $integrationKey['plain_api_key'])
        ->getJson('/api/v1/integrations/clients?q=Peter')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Peter Joseph')
        ->assertJsonPath('data.0.phone', '+255712000202');

    expect($clientsRes->getContent())->not->toContain('ClientSecret123!');

    $this->withHeader('X-Api-Key', $integrationKey['plain_api_key'])
        ->getJson("/api/v1/integrations/clients/{$customer->uuid}")
        ->assertOk()
        ->assertJsonPath('data.customer_code', $customer->customer_code);

    // Every call was audit logged
    expect($integrationKey['client']->requestLogs()->count())->toBe(4);
});
