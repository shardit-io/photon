<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\Document;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * Real-stack coverage for the page-studio lifecycle API
 * (pkg/php/photon-foundation/photon/routes/page-studio-api.php). Drives the
 * default-workspace per-page draft -> publish -> discard lifecycle against the
 * installed Photon package + real Postgres, exactly as a studio client would.
 *
 * es_draft_body defaults to false, so a saveDraft without a bodySnapshot is a
 * metadata-only draft (no blob/temporary-upload machinery needed); the body
 * draft path is exercised by the package's own Pest suite.
 */
function pageStudioAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function createPageStudioPage(object $test): string
{
    $slug = 'studio-lifecycle-'.Str::lower(Str::random(8));

    $created = $test->postJson('/api/photon/v1/pages', [
        'name' => 'Studio Lifecycle',
        'route' => $slug,
    ])->assertCreated();

    $pageKey = $created->json('page.key');
    expect($pageKey)->toBeString()->not->toBe('');

    return (string) $pageKey;
}

beforeEach(function (): void {
    Sanctum::actingAs(pageStudioAdminUser());
});

it('drives a page through the page-studio draft -> publish -> discard lifecycle on the real stack', function (): void {
    $pageKey = createPageStudioPage($this);

    // GET state: published surface, no server draft yet.
    $state = $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/state')->assertOk();
    $state->assertJsonPath('document.status', Document::STATUS_PUBLISHED)
        ->assertJsonPath('editorState.has_server_draft', false);

    // POST draft (metadata-only — es_draft_body is off).
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [
        'document' => ['id' => 'photon-studio', 'name' => 'Studio Lifecycle (WIP)', 'route' => '/wip', 'blocks' => []],
    ])->assertOk()->assertJsonPath('ok', true);

    // GET state: the server draft now exists; the published surface is unchanged.
    $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/state')->assertOk()
        ->assertJsonPath('editorState.has_server_draft', true)
        ->assertJsonPath('document.status', Document::STATUS_PUBLISHED)
        ->assertJsonPath('document.draftPayload.name', 'Studio Lifecycle (WIP)')
        ->assertJsonPath('document.currentPayload.name', 'Studio Lifecycle');

    // POST publish: the draft is promoted onto the published surface.
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/publish', [])
        ->assertOk()->assertJsonPath('ok', true);

    $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/state')->assertOk()
        ->assertJsonPath('editorState.has_server_draft', false)
        ->assertJsonPath('document.currentPayload.name', 'Studio Lifecycle (WIP)');

    // POST a fresh draft then DELETE it (discard): the published surface stays put.
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [
        'document' => ['id' => 'photon-studio', 'name' => 'Discard Me', 'route' => '/wip', 'blocks' => []],
    ])->assertOk();

    $this->deleteJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [])
        ->assertOk()->assertJsonPath('ok', true);

    $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/state')->assertOk()
        ->assertJsonPath('editorState.has_server_draft', false)
        ->assertJsonPath('document.currentPayload.name', 'Studio Lifecycle (WIP)');

    // GET conflict: no stale draft on a clean default-workspace page.
    $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/conflict')->assertOk()
        ->assertJsonPath('staleDraft', null);
});

it('rejects page-studio access for a non-admin user', function (): void {
    $pageKey = createPageStudioPage($this);

    // Re-authenticate as a plain user without the admin role / su permission.
    Sanctum::actingAs(UserFactory::new()->create());

    $this->getJson('/api/page-studio/v1/pages/'.$pageKey.'/state')->assertForbidden();
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [
        'document' => ['id' => 'photon-studio', 'name' => 'Nope', 'route' => '/nope', 'blocks' => []],
    ])->assertForbidden();
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/publish', [])->assertForbidden();
    $this->deleteJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [])->assertForbidden();
});

it('rejects a draft body snapshot while es_draft_body is off (metadata-only contract)', function (): void {
    $pageKey = createPageStudioPage($this);

    // The body draft path is dark by default — a bodySnapshot is prohibited
    // (it would be lost on publish without the per-draft body machinery).
    $this->postJson('/api/page-studio/v1/pages/'.$pageKey.'/draft', [
        'document' => ['id' => 'photon-studio', 'name' => 'With body', 'route' => '/wip', 'blocks' => []],
        'bodySnapshot' => ['locale' => 'en', 'temporaryUploadId' => 'tmp-1'],
    ])->assertStatus(422)->assertJsonValidationErrors(['bodySnapshot']);
});
