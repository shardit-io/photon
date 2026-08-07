<?php

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Registry\PhotonDocumentRegistry;

it('returns 404 for unknown document', function () {
    $this->getJson('/api/photon/v1/documents/unknown')
        ->assertNotFound();
});

it('can register a document in the registry', function () {
    $registry = app(PhotonDocumentRegistry::class);
    $registry->register('home', [
        'id' => 'home',
        'name' => 'Home',
        'route' => '/',
        'updatedAt' => '2026-03-30T12:00:00.000Z',
        'blocks' => [],
    ]);

    expect($registry->find('home'))->not->toBeNull();
});

it('backfills updatedAt when creating document data from a payload', function () {
    $document = PhotonDocumentData::createFromPayload([
        'id' => 'home',
        'name' => 'Home',
        'route' => '/',
        'blocks' => [],
    ]);

    expect($document->updatedAt)
        ->toBeString()
        ->not->toBe('');
});
