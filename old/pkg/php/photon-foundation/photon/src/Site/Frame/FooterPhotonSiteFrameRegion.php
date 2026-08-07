<?php

namespace Init\Photon\Site\Frame;

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Site\Contracts\PhotonSiteFrameRegionDefinition;

class FooterPhotonSiteFrameRegion implements PhotonSiteFrameRegionDefinition
{
    public function key(): string
    {
        return 'footer';
    }

    public function label(): string
    {
        return 'Site footer';
    }

    public function order(): int
    {
        return 90;
    }

    public function documentKey(): string
    {
        return 'site:footer';
    }

    public function lockedOnCanvas(): bool
    {
        return true;
    }

    public function fallbackDocument(): PhotonDocumentData
    {
        $russian = $this->isRussian();

        return PhotonDocumentData::createFromPayload([
            'id' => 'photon-site-footer',
            'name' => 'Site Footer',
            'route' => '/_site/footer',
            'updatedAt' => now()->toISOString(),
            'blocks' => [
                [
                    'id' => 'photon-site-footer-shell',
                    'module' => 'photon-system',
                    'type' => 'site-footer-shell',
                    'props' => [
                        'variant' => 'classic-dark',
                        'brandTitle' => 'Photon',
                        'brandBody' => $russian
                            ? 'Package-first редактирование живого сайта для команд, которым нужны переиспользуемые пакеты и настоящая композиция страниц.'
                            : 'Package-first live website editing for teams that want reusable packages and real page composition.',
                        'logoImage' => null,
                        'subscriptionTitle' => $russian
                            ? 'Получайте продуктовые заметки и обновления релизов'
                            : 'Get product notes and release updates',
                        'subscriptionBody' => $russian
                            ? 'Подпишитесь, чтобы получать крупные релизы builder, новые integration kits и архитектурные заметки.'
                            : 'Subscribe for major builder releases, new integration kits and architecture notes.',
                        'subscriptionPlaceholder' => $russian ? 'Введите ваш email' : 'Enter your email',
                        'subscriptionButtonLabel' => $russian ? 'Подписаться' : 'Subscribe',
                        'navigationColumns' => $russian
                            ? [
                                [
                                    'title' => 'Продукт',
                                    'links' => [
                                        ['label' => 'Обзор', 'href' => '/'],
                                        ['label' => 'Публикации', 'href' => '/news'],
                                        ['label' => 'Контакты', 'href' => '/contacts'],
                                    ],
                                ],
                                [
                                    'title' => 'Компания',
                                    'links' => [
                                        ['label' => 'О нас', 'href' => '/about'],
                                        ['label' => 'Блог', 'href' => '/blog'],
                                        ['label' => 'Приватность', 'href' => '/privacy'],
                                    ],
                                ],
                            ]
                            : [
                                [
                                    'title' => 'Product',
                                    'links' => [
                                        ['label' => 'Overview', 'href' => '/'],
                                        ['label' => 'Publication', 'href' => '/news'],
                                        ['label' => 'Contacts', 'href' => '/contacts'],
                                    ],
                                ],
                                [
                                    'title' => 'Company',
                                    'links' => [
                                        ['label' => 'About', 'href' => '/about'],
                                        ['label' => 'Blog', 'href' => '/blog'],
                                        ['label' => 'Privacy', 'href' => '/privacy'],
                                    ],
                                ],
                            ],
                        'contactItems' => [
                            '+7 (707) 040-43-43',
                            'hello@example.test',
                            $russian ? 'Алматы, Казахстан' : 'Almaty, Kazakhstan',
                        ],
                        'legalLabel' => $russian ? 'Политика конфиденциальности' : 'Privacy policy',
                        'legalHref' => '/privacy',
                        'copyrightLabel' => 'Photon 2026',
                        'developerLabel' => $russian ? 'Сделано init' : 'Built by init',
                        'developerHref' => 'https://init.kz',
                    ],
                ],
            ],
        ]);
    }

    protected function isRussian(): bool
    {
        return str((string) app()->getLocale())->trim()->lower()->value() === 'ru';
    }
}
