<?php

use Init\Photon\Registry\PhotonDocumentRegistry;
use Init\Photon\Registry\PhotonIntegrationRegistry;

it('registers the marketing demo integration', function () {
    $integrations = app(PhotonIntegrationRegistry::class)->toArray();

    expect($integrations)->toHaveCount(1);
    expect($integrations[0]['module'])->toBe('marketing-demo');
});

it('registers the demo home document', function () {
    $document = app(PhotonDocumentRegistry::class)->find('home');

    expect($document)->not->toBeNull();
    expect($document?->route)->toBe('/');
});
