<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Seo\Models\SeoPage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Laravel\Sanctum\Sanctum;

function packageApiUser(array $attributes = []): User
{
    return UserFactory::new()->create($attributes);
}

function packageApiCatalogItem(array $attributes = []): CatalogItem
{
    return app(ProjectorContext::class)->applying(fn (): CatalogItem => CatalogItem::query()->create([
        'id' => (string) Str::uuid7(),
        'type' => CatalogItemType::PRODUCT,
        'status' => CatalogItemStatus::ACTIVE,
        'sku' => 'PKG-'.Str::upper(Str::random(8)),
        'name' => 'Package API Product',
        'slug' => 'package-api-product-'.Str::lower(Str::random(8)),
        'base_price_amount' => 1500,
        'currency' => 'KZT',
        'inventory_mode' => CatalogInventoryMode::TRACKED,
        ...$attributes,
    ]));
}

it('covers auth credentials and authorized package api routes against the real backend', function (): void {
    $email = 'package-api-'.Str::lower(Str::random(8)).'@init.kz';

    $registered = $this->postJson('/api/auth/v1/register', [
        'name' => 'Package API User',
        'email' => $email,
        'password' => 'Admin123!',
        'password_confirmation' => 'Admin123!',
    ])->assertCreated();

    $token = $registered->json('token');
    expect($token)->toBeString()->not->toBe('');

    $this->postJson('/api/auth/v1/login', [
        'email' => $email,
        'password' => 'Admin123!',
    ])->assertSuccessful()->assertJsonPath('user.email', $email);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/auth/v1/me')
        ->assertOk()
        ->assertJsonPath('email', $email);

    $completeRole = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/auth/v1/complete-role', ['role' => 'partner']);
    expect($completeRole->status())->not->toBe(404);

    $this->postJson('/api/auth/v1/restore-send', [
        'email' => $email,
    ])->assertUnprocessable();

    $this->postJson('/api/auth/v1/restore-password', [
        'email' => $email,
        'token' => 'invalid-token',
        'password' => 'Admin1234!',
        'password_confirmation' => 'Admin1234!',
    ])->assertUnauthorized();

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/auth/v1/logout')
        ->assertOk();

    $logoutAllToken = $this->postJson('/api/auth/v1/login', [
        'email' => $email,
        'password' => 'Admin123!',
    ])->assertSuccessful()->json('token');

    $this->withHeader('Authorization', "Bearer {$logoutAllToken}")
        ->postJson('/api/auth/v1/logout-all')
        ->assertOk();

    $this->getJson('/api/auth/v1/google/redirect')
        ->assertUnprocessable();

    $this->getJson('/api/auth/v1/google/callback')
        ->assertBadRequest()
        ->assertJsonPath('message', 'Invalid Google state');

    $this->postJson('/api/auth/v1/google/callback-code', [
        'code' => 'invalid',
        'redirect_url' => 'http://localhost:3000/auth/google/callback',
    ])
        ->assertBadRequest()
        ->assertJsonPath('message', 'Invalid Google callback code');
});

it('covers commerce cart and order package api routes with visitor and authenticated actors', function (): void {
    $item = packageApiCatalogItem([
        'inventory_mode' => CatalogInventoryMode::UNTRACKED,
    ]);
    $visitorSession = (string) Str::uuid();

    $this->withHeader('X-Visitor-Session', $visitorSession)
        ->getJson('/api/commerce/cart/v1/current')
        ->assertOk()
        ->assertJsonCount(0, 'data.items');

    $cart = $this->withHeader('X-Visitor-Session', $visitorSession)
        ->postJson('/api/commerce/cart/v1/current/items', [
            'catalog_item_id' => $item->id,
            'quantity' => 2,
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.catalog_item_id', $item->id);

    $cartItemId = $cart->json('data.items.0.id');
    $cartId = $cart->json('data.id');

    $this->withHeader('X-Visitor-Session', $visitorSession)
        ->patchJson("/api/commerce/cart/v1/current/items/{$cartItemId}", [
            'quantity' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('data.items.0.quantity', 3);

    $removableItem = packageApiCatalogItem(['name' => 'Package API Removable Product']);
    $cartWithTwoItems = $this->withHeader('X-Visitor-Session', $visitorSession)
        ->postJson('/api/commerce/cart/v1/current/items', [
            'catalog_item_id' => $removableItem->id,
            'quantity' => 1,
        ])
        ->assertOk()
        ->assertJsonCount(2, 'data.items');
    $removableCartItemId = collect($cartWithTwoItems->json('data.items'))
        ->firstWhere('catalog_item_id', $removableItem->id)['id'];

    $this->withHeader('X-Visitor-Session', $visitorSession)
        ->deleteJson("/api/commerce/cart/v1/current/items/{$removableCartItemId}")
        ->assertOk()
        ->assertJsonCount(1, 'data.items');

    $order = $this->withHeader('X-Visitor-Session', $visitorSession)
        ->postJson('/api/commerce/order/v1/checkout', [
            'cart_id' => $cartId,
            'customer_snapshot' => [
                'name' => 'Visitor Buyer',
                'email' => 'visitor-buyer@example.test',
            ],
        ])
        ->assertOk();

    expect($order->json('data.id'))->toBeString();

    $user = packageApiUser();
    $token = $user->createToken('orders-test')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/commerce/order/v1/orders')
        ->assertOk()
        ->assertJsonStructure(['data']);

    $this->postJson('/api/commerce/cart/v1/current/sync')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('covers publication, taxonomy and seo package api routes', function (): void {
    SeoPage::query()->create([
        'path' => '/package-api-seo',
    ]);

    $this->getJson('/api/publications/v1/entities')
        ->assertOk()
        ->assertJsonStructure(['data']);

    $this->getJson('/api/publications/v1/publications?per_page=1')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);

    $this->getJson('/api/publications/v1/publications/news/missing-publication')
        ->assertNotFound();

    $this->getJson('/api/taxonomies/v1/news-categories/terms/tree?locale=en')
        ->assertOk()
        ->assertJsonStructure(['data']);

    $this->postJson('/api/seo/page', [
        'path' => '/package-api-seo',
    ])->assertOk();
});

it('covers lightweight package api routes for stock, parties and temporary uploads', function (): void {
    $this->getJson('/api/commerce/stock/health')
        ->assertOk()
        ->assertJson([
            'package' => 'commerce-stock',
            'status' => 'ok',
        ]);

    $this->getJson('/api/parties/test')
        ->assertOk()
        ->assertJsonPath('message', 'Hello, World!');

    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    Sanctum::actingAs(packageApiUser());

    $temporaryUpload = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'generic-media'],
        [],
        ['file' => packageApiFakePngUpload('package-api-upload.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )
        ->assertCreated()
        ->assertJsonPath('upload.kind', 'temporary-upload')
        ->json('upload');

    expect($temporaryUpload['id'] ?? null)->toBeString()->not->toBe('');
    expect(TemporaryUpload::query()->count())->toBe(1);

    $this->deleteJson('/api/temporary-uploads/v1/uploads/'.$temporaryUpload['id'])
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(TemporaryUpload::query()->count())->toBe(0);
});

function packageApiFakePngUpload(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WnSUs0AAAAASUVORK5CYII=',
            true,
        ) ?: '',
    );
}
