<?php

namespace Init\Photon\Site\Frame;

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Site\Contracts\PhotonSiteFrameRegionDefinition;

class HeaderPhotonSiteFrameRegion implements PhotonSiteFrameRegionDefinition
{
    public function key(): string
    {
        return 'header';
    }

    public function label(): string
    {
        return 'Site header';
    }

    public function order(): int
    {
        return 10;
    }

    public function documentKey(): string
    {
        return 'site:header';
    }

    public function lockedOnCanvas(): bool
    {
        return true;
    }

    public function fallbackDocument(): PhotonDocumentData
    {
        $russian = $this->isRussian();

        return PhotonDocumentData::createFromPayload([
            'id' => 'photon-site-header',
            'name' => 'Site Header',
            'route' => '/_site/header',
            'updatedAt' => now()->toISOString(),
            'blocks' => [
                [
                    'id' => 'photon-site-header-shell',
                    'module' => 'photon-system',
                    'type' => 'site-header-shell',
                    'props' => [
                        'brandLabel' => 'Photon',
                        'brandHref' => '/',
                        'logoImage' => null,
                        'utilityLinks' => $russian
                            ? [
                                ['label' => 'Услуги', 'href' => '/services'],
                                ['label' => 'Партнеры', 'href' => '/partners'],
                                ['label' => 'Блог', 'href' => '/blog'],
                                ['label' => 'Контакты', 'href' => '/contacts'],
                            ]
                            : [
                                ['label' => 'Services', 'href' => '/services'],
                                ['label' => 'Partners', 'href' => '/partners'],
                                ['label' => 'Blog', 'href' => '/blog'],
                                ['label' => 'Contacts', 'href' => '/contacts'],
                            ],
                        'catalogLabel' => $russian ? 'Каталог' : 'Catalog',
                        'searchPlaceholder' => $russian ? 'Поиск по сайту' : 'Search the website',
                        'contactValue' => '+7 (707) 040-43-43',
                        'contactCaption' => $russian ? 'Ежедневно с 09:00 до 18:00' : 'Daily from 09:00 to 18:00',
                        'primaryCtaLabel' => $russian ? 'Связаться' : 'Contact us',
                        'primaryCtaHref' => '/contacts',
                        'secondaryCtaLabel' => 'WhatsApp',
                        'secondaryCtaHref' => 'https://wa.me/77070404343',
                        'showLoginAction' => true,
                        'loginLabel' => $russian ? 'Вход для админа' : 'Admin sign in',
                        'sticky' => true,
                        'compactOnScroll' => true,
                        'mobile' => [
                            'sticky' => false,
                            'menu' => [
                                'type' => 'drawer',
                                'triggerPlacement' => 'header',
                                'scrollLock' => true,
                                'floating' => false,
                                'disableFloatingOnSmallScreens' => true,
                            ],
                            'bottomMenu' => [
                                'enabled' => true,
                                'showBurger' => true,
                                'floating' => false,
                                'disableFloatingOnSmallScreens' => true,
                            ],
                        ],
                        'categoryLinks' => $russian
                            ? [
                                ['label' => 'Инфраструктура', 'href' => '/infrastructure'],
                                ['label' => 'Операции', 'href' => '/operations'],
                                ['label' => 'Исследования', 'href' => '/research'],
                            ]
                            : [
                                ['label' => 'Infrastructure', 'href' => '/infrastructure'],
                                ['label' => 'Operations', 'href' => '/operations'],
                                ['label' => 'Research', 'href' => '/research'],
                            ],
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
