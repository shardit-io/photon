<?php

namespace App\Photon\Documents;

use Init\Photon\Contracts\PhotonDocumentDefinition;
use Init\Photon\Data\PhotonDocumentData;

class NotFoundPhotonDocumentDefinition implements PhotonDocumentDefinition
{
    public function resolve(): array|PhotonDocumentData
    {
        return PhotonDocumentData::createFromPayload([
            'id' => 'photon-not-found',
            'name' => $this->copy('Page not found', 'Страница не найдена'),
            'route' => '/__not_found',
            'updatedAt' => now()->toISOString(),
            'blocks' => [
                [
                    'id' => 'not-found-hero',
                    'module' => 'marketing-demo',
                    'type' => 'not-found',
                    'props' => [
                        'variant' => 'default',
                        'eyebrow' => '404',
                        'title' => $this->copy(
                            'This page is off the map',
                            'Такой страницы здесь нет',
                        ),
                        'body' => $this->copy(
                            'The link you followed may be broken, or the page may have been moved. Pick a destination below — the rest of the site is still online.',
                            'Ссылка может быть устаревшей, либо страницу перенесли. Выберите, куда отправиться дальше — остальной сайт работает как обычно.',
                        ),
                        'primaryLabel' => $this->copy('Back to homepage', 'На главную'),
                        'primaryHref' => '/',
                        'secondaryLabel' => $this->copy('Browse the site', 'Посмотреть сайт'),
                        'secondaryHref' => '/',
                    ],
                ],
            ],
        ]);
    }

    protected function isRussian(): bool
    {
        return $this->locale() === 'ru';
    }

    protected function locale(): string
    {
        $locale = trim((string) app()->getLocale());

        return $locale !== '' ? strtolower($locale) : 'en';
    }

    protected function copy(string $english, string $russian): string
    {
        return $this->isRussian() ? $russian : $english;
    }
}
