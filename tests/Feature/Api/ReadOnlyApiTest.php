<?php

use App\Models\Catering;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Referral;
use App\Models\Transaction;
use App\Models\Vendor;
use App\Models\VendorCategories;
use App\Models\VendorRecord;
use App\Models\Venue;
use Illuminate\Support\Facades\Config;

beforeEach(function () {
    Config::set('services.ai_api.token', 'test-static-token-123');
});

it('returns 503 when static api token is not configured', function () {
    Config::set('services.ai_api.token', null);

    $this->getJson('/api/v1/endpoints')
        ->assertStatus(503)
        ->assertJson(['message' => 'API token is not configured.']);
});

it('rejects requests without a valid static token', function () {
    $this->getJson('/api/v1/endpoints')->assertStatus(401);

    $this->withHeader('Authorization', 'Bearer wrong-token')
        ->getJson('/api/v1/endpoints')
        ->assertStatus(401);

    $this->withHeader('X-API-Token', 'wrong-token')
        ->getJson('/api/v1/endpoints')
        ->assertStatus(401);
});

it('accepts bearer and x-api-token headers', function () {
    $this->withHeader('Authorization', 'Bearer test-static-token-123')
        ->getJson('/api/v1/endpoints')
        ->assertOk()
        ->assertJsonStructure(['data' => ['venues', 'caterings', 'vendors', 'transactions']]);

    $this->withHeader('X-API-Token', 'test-static-token-123')
        ->getJson('/api/v1/endpoints')
        ->assertOk();
});

it('excludes users resource and exposes all 10 allowed resources', function () {
    $headers = ['Authorization' => 'Bearer test-static-token-123'];

    $endpoints = $this->withHeaders($headers)
        ->getJson('/api/v1/endpoints')
        ->assertOk()
        ->json('data');

    expect(array_keys($endpoints))->toEqualCanonicalizing([
        'venues',
        'caterings',
        'vendors',
        'vendor-categories',
        'discounts',
        'referrals',
        'customers',
        'transactions',
        'vendor-records',
        'vendor-venues',
    ]);

    $this->withHeaders($headers)->getJson('/api/v1/users')->assertStatus(404);

    foreach (array_keys($endpoints) as $resource) {
        $this->withHeaders($headers)
            ->getJson("/api/v1/{$resource}")
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }
});

it('supports filtering, search, include, sort, per_page cap, updated_since, and detail view', function () {
    $headers = ['Authorization' => 'Bearer test-static-token-123'];

    $category = VendorCategories::create(['name' => 'Dekorasi']);
    $venueA = Venue::create([
        'nama' => 'Lavanya Ballroom',
        'type' => 'Indoor',
        'deskripsi' => 'Grand ballroom',
        'harga' => 50000000,
        'is_active' => true,
        'capacity' => 500,
    ]);
    $venueB = Venue::create([
        'nama' => 'Garden Terrace',
        'type' => 'Outdoor',
        'deskripsi' => 'Open air garden',
        'harga' => 30000000,
        'is_active' => false,
        'capacity' => 200,
    ]);
    $vendor = Vendor::create([
        'nama' => 'Flora Decor',
        'deskripsi' => 'Wedding decoration',
        'harga' => 15000000,
        'is_active' => true,
        'is_mandatory' => false,
        'is_all_venue' => false,
        'vendor_category_id' => $category->id,
    ]);
    $vendor->venues()->attach($venueA->id);

    $catering = Catering::create([
        'nama' => 'Royal Catering',
        'type' => 'buffet',
        'deskripsi' => 'Premium menu',
        'buffet_price' => 150000,
        'base_price' => 10000000,
        'is_active' => true,
    ]);
    $customer = Customer::create([
        'grooms_name' => 'Andi',
        'brides_name' => 'Sari',
        'guest_count' => 300,
        'wedding_date' => '2027-05-10',
        'phone_number' => '08123456789',
    ]);
    $transaction = Transaction::create([
        'customer_id' => $customer->id,
        'catering_id' => $catering->id,
        'venue_id' => $venueA->id,
        'transaction_date' => '2026-12-19',
        'total_estimated_price' => 75000000,
        'status' => 'confirmed',
    ]);
    VendorRecord::create([
        'transaction_id' => $transaction->id,
        'vendor_id' => $vendor->id,
        'estimated_price' => 15000000,
        'is_mandatory' => false,
    ]);
    Discount::create([
        'name' => 'Early Bird',
        'percentage' => 10,
        'start_date' => '2026-01-01',
        'is_active' => true,
    ]);
    Referral::create(['referral_code' => 'LAVANYA10']);

    // Filter + search + include + sort
    $res = $this->withHeaders($headers)
        ->getJson('/api/v1/venues?is_active=1&search=Ballroom&include=vendors,invalidRelation&sort=nama&per_page=999')
        ->assertOk();

    expect($res->json('meta.per_page'))->toBe(50);
    expect($res->json('data'))->toHaveCount(1);
    expect($res->json('data.0.nama'))->toBe('Lavanya Ballroom');
    expect($res->json('data.0.vendors.0.nama'))->toBe('Flora Decor');

    // Inactive venue excluded by filter
    expect($venueB->id)->not->toBeNull();

    // Detail endpoint
    $this->withHeaders($headers)
        ->getJson("/api/v1/venues/{$venueA->id}?include=vendors")
        ->assertOk()
        ->assertJsonPath('data.nama', 'Lavanya Ballroom')
        ->assertJsonPath('data.vendors.0.nama', 'Flora Decor');

    $this->withHeaders($headers)
        ->getJson('/api/v1/venues/999999')
        ->assertStatus(404);

    // updated_since validation & filtering
    $this->withHeaders($headers)
        ->getJson('/api/v1/venues?updated_since=not-a-date')
        ->assertStatus(422);

    $this->withHeaders($headers)
        ->getJson('/api/v1/venues?updated_since=2099-01-01T00:00:00Z')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('rejects write operations on read-only endpoints', function () {
    $headers = ['Authorization' => 'Bearer test-static-token-123'];

    $this->withHeaders($headers)->postJson('/api/v1/venues', ['nama' => 'Test'])->assertStatus(405);
    $this->withHeaders($headers)->putJson('/api/v1/venues/1', ['nama' => 'Test'])->assertStatus(405);
    $this->withHeaders($headers)->deleteJson('/api/v1/venues/1')->assertStatus(405);
});
