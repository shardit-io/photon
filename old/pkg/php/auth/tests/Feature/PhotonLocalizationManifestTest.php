<?php

it('registers auth photon block localization manifest entries', function () {
    $manifest = config('photon.localization_manifest');

    expect($manifest)->toHaveKey('auth-photon::auth-account-shell');
    expect($manifest)->toHaveKey('auth-photon::auth-account-overview');
    expect($manifest)->toHaveKey('auth-photon::auth-page');
    expect($manifest['auth-photon::auth-account-shell']['localized'])->toContain('eyebrow');
    expect($manifest['auth-photon::auth-account-shell']['localized'])->toContain('signedOutTitle');
    expect($manifest['auth-photon::auth-account-shell']['shared'])->toContain('disabledTabIds');
    expect($manifest['auth-photon::auth-account-overview']['localized'])->toContain('statusLabel');
    expect($manifest['auth-photon::auth-page']['localized'])->toContain('actionLabel');
    expect($manifest['auth-photon::auth-page']['shared'])->toContain('route');
});
