<?php

use Init\Locations\Actions\DownloadCountryExtractAction;

it('resolves DownloadCountryExtractAction from the container', function () {
    expect(app(DownloadCountryExtractAction::class))->toBeInstanceOf(DownloadCountryExtractAction::class);
});

it('covers DownloadCountryExtractAction behavior')->todo();
