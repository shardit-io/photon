<?php

namespace App\Photon\Documents;

use Init\Photon\Contracts\PhotonDocumentDefinition;
use Init\Photon\Data\PhotonDocumentData;

class HomePhotonDocumentDefinition implements PhotonDocumentDefinition
{
    public function resolve(): array|PhotonDocumentData
    {
        return PhotonDocumentData::createFromPayload([
            'id' => 'photon-home',
            'name' => $this->copy('Photon Showcase', 'Витрина Photon'),
            'route' => '/',
            'updatedAt' => now()->toISOString(),
            'blocks' => [
                [
                    'id' => 'hero-spotlight',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => [
                        'eyebrow' => $this->copy('Package-first builder system', 'Package-first система builder'),
                        'title' => $this->copy(
                            'Edit the real website, not a fake admin copy',
                            'Редактируйте реальный сайт, а не отдельную админскую копию',
                        ),
                        'body' => $this->copy(
                            'Photon turns your actual Next.js surface into the editing canvas. Content mode keeps edits inline, while Builder mode opens a full control room with palette, inspector, autosave and nested layout composition.',
                            'Photon превращает вашу реальную Next.js-поверхность в холст редактирования. Content mode оставляет правки инлайновыми, а Builder mode открывает полноценный control room с palette, inspector, autosave и вложенной композицией layout-блоков.',
                        ),
                        'primaryLabel' => $this->copy('Enter builder mode', 'Открыть builder mode'),
                        'primaryMetaLabel' => $this->copy('Launch', 'Запуск'),
                        'primaryHref' => '#builder',
                        'secondaryLabel' => $this->copy('See package architecture', 'Смотреть архитектуру пакетов'),
                        'secondaryHref' => '#packages',
                        'spotlightLabel' => $this->copy('Target shape', 'Целевая форма'),
                        'spotlightValue' => 'Next.js + Laravel + installable block kits',
                        'imageUrl' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=900&q=80',
                        'imageAlt' => $this->copy(
                            'Creative team controlling digital product surfaces',
                            'Креативная команда управляет цифровыми продуктовыми поверхностями',
                        ),
                    ],
                ],
                [
                    'id' => 'proof-strip',
                    'module' => 'marketing-demo',
                    'type' => 'proof-strip',
                    'props' => [
                        'title' => $this->copy('What the current runtime proves', 'Что доказывает текущий рантайм'),
                        'items' => $this->isRussian()
                            ? [
                                [
                                    'value' => 'Live auth',
                                    'label' => 'Админы получают builder прямо на том же публичном сайте',
                                ],
                                [
                                    'value' => 'Autosave',
                                    'label' => 'Черновики синхронизируются с бэкендом или остаются в browser storage до готовности',
                                ],
                                [
                                    'value' => 'Split layout',
                                    'label' => 'Настоящий горизонтальный контейнер 50/50 теперь входит в демо-документ',
                                ],
                                [
                                    'value' => 'Installable kits',
                                    'label' => 'Фронтенд-киты и backend-интеграции остаются согласованными, но развязанными',
                                ],
                            ]
                            : [
                                [
                                    'value' => 'Live auth',
                                    'label' => 'Admins unlock the builder on the same public website',
                                ],
                                [
                                    'value' => 'Autosave',
                                    'label' => 'Drafts sync to backend or stay in browser storage until ready',
                                ],
                                [
                                    'value' => 'Split layout',
                                    'label' => 'A true 50/50 horizontal container now ships in the demo document',
                                ],
                                [
                                    'value' => 'Installable kits',
                                    'label' => 'Frontend kits and backend integrations stay coordinated but decoupled',
                                ],
                            ],
                    ],
                ],
                [
                    'id' => 'editorial-split-showcase',
                    'module' => 'photon-system',
                    'type' => 'split-layout',
                    'props' => [
                        'eyebrow' => $this->copy('Horizontal container system', 'Система горизонтальных контейнеров'),
                        'title' => $this->copy(
                            'A visible 50/50 split with one sticky rail and one editorial stack',
                            'Наглядный 50/50 split с одной sticky-колонкой и одним editorial stack',
                        ),
                        'body' => $this->copy(
                            'This is the exact scenario that was missing from the demo. The left side stays sticky with a visual anchor, the right side stacks richer content blocks, and mobile collapses back to a single readable column.',
                            'Именно этого сценария не хватало в демо. Левая сторона остается sticky с визуальным якорем, правая собирает более богатые контентные блоки, а на мобильных все снова схлопывается в читабельную одноколоночную структуру.',
                        ),
                        'gap' => 22,
                        'surface' => 'glass',
                        'columns' => [
                            [
                                'areaId' => 'primary',
                                'label' => $this->copy('Sticky visual', 'Sticky-визуал'),
                                'width' => 'minmax(0,1fr)',
                                'sticky' => true,
                            ],
                            [
                                'areaId' => 'secondary',
                                'label' => $this->copy('Editorial stack', 'Editorial stack'),
                                'width' => 'minmax(0,1fr)',
                                'sticky' => false,
                            ],
                        ],
                    ],
                    'areas' => [
                        [
                            'id' => 'primary',
                            'label' => $this->copy('Sticky visual', 'Sticky-визуал'),
                            'blocks' => [
                                [
                                    'id' => 'sticky-media-frame',
                                    'module' => 'marketing-demo',
                                    'type' => 'media-frame',
                                    'props' => [
                                        'eyebrow' => $this->copy('Sticky media rail', 'Sticky media-колонка'),
                                        'title' => $this->copy(
                                            'Horizontal containers finally become obvious in the live demo',
                                            'Горизонтальные контейнеры наконец стали очевидными в живом демо',
                                        ),
                                        'caption' => $this->copy(
                                            'The left column can stay pinned while the right column scrolls through richer editorial blocks. On mobile the same structure collapses into a clean single-column stack.',
                                            'Левая колонка может оставаться закрепленной, пока правая скроллится через более богатые editorial-блоки. На мобильных та же структура схлопывается в чистый одноколоночный стек.',
                                        ),
                                        'imageUrl' => 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=1200&q=80',
                                        'imageAlt' => $this->copy(
                                            'Laptop workspace showing a design and editing setup',
                                            'Рабочее место с ноутбуком и экраном редактирования',
                                        ),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'id' => 'secondary',
                            'label' => 'Editorial stack',
                            'blocks' => [
                                [
                                    'id' => 'rich-text',
                                    'module' => 'marketing-demo',
                                    'type' => 'rich-text',
                                    'props' => [
                                        'content' => $this->copy(
                                            '<h2>Content mode can now persist richer editorial structure</h2><p>The builder no longer has to flatten everything into plain textareas. This block stores real rich text markup, keeps it in the manifest, survives autosave and still renders directly on the public website.</p><p>The point is not a detached CMS page. The point is staying on the live surface while editing:</p><ul><li>short narrative paragraphs</li><li>lists for product proof</li><li>quotes or subheads when a section needs rhythm</li></ul><blockquote>The same saved document feeds preview, content mode and the builder shell.</blockquote>',
                                            '<h2>Content mode теперь сохраняет более богатую editorial-структуру</h2><p>Builder больше не обязан сплющивать все в обычные textareas. Этот блок хранит настоящий rich text markup, сохраняет его в manifest, переживает autosave и при этом рендерится прямо на публичном сайте.</p><p>Смысл не в отдельной CMS-странице. Смысл в том, чтобы оставаться на живой поверхности во время редактирования:</p><ul><li>короткие повествовательные абзацы</li><li>списки для продуктовых доказательств</li><li>цитаты и подзаголовки, когда секции нужен ритм</li></ul><blockquote>Один и тот же сохраненный документ питает preview, content mode и builder shell.</blockquote>',
                                        ),
                                    ],
                                ],
                                [
                                    'id' => 'publication-spotlight',
                                    'module' => 'marketing-demo',
                                    'type' => 'publication-spotlight',
                                    'props' => [
                                        'tag' => 'publication-photon',
                                        'title' => $this->copy(
                                            'A publication package should bring its own blocks and backend manifest producers',
                                            'Publication package должен приносить свои блоки и backend manifest producers',
                                        ),
                                        'excerpt' => $this->copy(
                                            'This block represents the future integration path: a publication package exposes manifest fragments on Laravel, and the mirrored npm kit renders the same block family in Next.js with zero copy-paste glue.',
                                            'Этот блок показывает будущий путь интеграции: publication package отдает manifest fragments на Laravel, а зеркальный npm kit рендерит ту же семью блоков в Next.js без copy-paste glue-кода.',
                                        ),
                                        'author' => 'Lead package architecture',
                                        'readTime' => $this->copy('6 min walkthrough', '6 минут чтения'),
                                        'imageUrl' => 'https://images.unsplash.com/photo-1495020689067-958852a7765e?auto=format&fit=crop&w=900&q=80',
                                        'imageAlt' => $this->copy(
                                            'Editorial workspace with notebooks and camera',
                                            'Editorial-рабочее место с блокнотами и камерой',
                                        ),
                                        'ctaLabel' => $this->copy('Open package strategy', 'Открыть package strategy'),
                                        'ctaHref' => '#packages',
                                    ],
                                ],
                                [
                                    'id' => 'media-gallery',
                                    'module' => 'marketing-demo',
                                    'type' => 'media-gallery',
                                    'props' => [
                                        'eyebrow' => $this->copy('Media workflow', 'Медиа workflow'),
                                        'title' => $this->copy(
                                            'Temporary uploads now have a real home inside the builder',
                                            'Временные загрузки теперь по-настоящему живут внутри builder',
                                        ),
                                        'body' => $this->copy(
                                            'Upload a few images, reorder them, annotate captions and let autosave finalize them into the document record on the backend.',
                                            'Загрузите несколько изображений, поменяйте их порядок, добавьте подписи и позвольте autosave финализировать их в document record на бэкенде.',
                                        ),
                                        'emptyTitle' => $this->copy('Build a live media gallery', 'Соберите живую медиа-галерею'),
                                        'emptyBody' => $this->copy(
                                            'Upload stills, product frames or editorial images and keep them editable directly on the page.',
                                            'Загружайте stills, product frames и editorial-изображения и редактируйте их прямо на странице.',
                                        ),
                                        'items' => $this->isRussian()
                                            ? [
                                                [
                                                    'id' => 'gallery-1',
                                                    'media' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Команда продукта работает за ноутбуком',
                                                    'caption' => 'Живые правки происходят прямо на реальной поверхности сайта.',
                                                ],
                                                [
                                                    'id' => 'gallery-2',
                                                    'media' => 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Рабочий стол с ноутбуком и клавиатурой',
                                                    'caption' => 'Sticky-колонки и темные поверхности делают холст читаемым.',
                                                ],
                                                [
                                                    'id' => 'gallery-3',
                                                    'media' => 'https://images.unsplash.com/photo-1516321497487-e288fb19713f?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Руки работают в редакторе сайта',
                                                    'caption' => 'Autosave и финализация должны быть почти незаметны для редактора.',
                                                ],
                                            ]
                                            : [
                                                [
                                                    'id' => 'gallery-1',
                                                    'media' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Product team aligning on a laptop',
                                                    'caption' => 'Live edits happen on the actual website surface.',
                                                ],
                                                [
                                                    'id' => 'gallery-2',
                                                    'media' => 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Desk setup with laptop and keyboard',
                                                    'caption' => 'Sticky rails and dark surfaces keep the canvas legible.',
                                                ],
                                                [
                                                    'id' => 'gallery-3',
                                                    'media' => 'https://images.unsplash.com/photo-1516321497487-e288fb19713f?auto=format&fit=crop&w=900&q=80',
                                                    'alt' => 'Hands working in a website editor',
                                                    'caption' => 'Autosave and finalize flow should feel invisible to the editor.',
                                                ],
                                            ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'feature-grid',
                    'module' => 'marketing-demo',
                    'type' => 'feature-grid',
                    'props' => [
                        'eyebrow' => $this->copy('Editor capabilities', 'Возможности редактора'),
                        'title' => $this->copy('One framework, two editor personalities', 'Один фреймворк, два режима работы редактора'),
                        'body' => $this->copy(
                            'The same manifest powers public rendering, inline content edits and the full builder chrome. Domain teams can ship their own kits instead of patching a single giant application.',
                            'Один и тот же manifest питает публичный рендер, inline-редактирование контента и полный builder chrome. Доменные команды могут поставлять собственные kit-пакеты вместо патчей в одно гигантское приложение.',
                        ),
                        'features' => $this->isRussian()
                            ? [
                                [
                                    'title' => 'Inline-контролы контента',
                                    'body' => 'Текст превращается в inputs, rich text surfaces и media controls прямо на живой странице.',
                                ],
                                [
                                    'title' => 'Builder chrome в пакете',
                                    'body' => 'Studio shell теперь живет в npm foundation package, а app оставляет себе только auth и backend wiring.',
                                ],
                                [
                                    'title' => 'Контракт installable kit',
                                    'body' => 'Apps потребляют runtime entries и document maps на уровне kit, а не регистрируют модули и demo data по отдельности.',
                                ],
                            ]
                            : [
                                [
                                    'title' => 'Inline content controls',
                                    'body' => 'Text becomes inputs, rich text surfaces and media controls directly in the live page.',
                                ],
                                [
                                    'title' => 'Builder chrome in package',
                                    'body' => 'The studio shell now lives in the npm foundation package while the app keeps only auth and backend wiring.',
                                ],
                                [
                                    'title' => 'Installable kit contract',
                                    'body' => 'Apps consume kit-level runtime entries and document maps instead of registering modules and demo data separately.',
                                ],
                            ],
                    ],
                ],
                [
                    'id' => 'command-center-cta',
                    'module' => 'marketing-demo',
                    'type' => 'command-center-cta',
                    'props' => [
                        'badge' => 'MVP control room',
                        'title' => $this->copy(
                            'Ship the foundation now, then let domain packages plug into it cleanly',
                            'Сначала выпускайте foundation, а затем чисто подключайте доменные пакеты',
                        ),
                        'body' => $this->copy(
                            'The pragmatic path is to stabilize the contract, show the experience on the real site and keep enough extension points so future kits register themselves instead of editing core app code every time.',
                            'Прагматичный путь состоит в том, чтобы стабилизировать контракт, показать реальный опыт на живом сайте и оставить достаточно extension points, чтобы будущие kit-пакеты регистрировали себя сами вместо постоянных правок core app.',
                        ),
                        'primaryLabel' => $this->copy('Publish foundation packages', 'Опубликовать foundation packages'),
                        'primaryHref' => '#publish',
                        'secondaryLabel' => $this->copy('Read manual', 'Читать manual'),
                        'secondaryHref' => '#manual',
                        'panelEyebrow' => $this->copy('System mode', 'Системный режим'),
                        'panelLabel' => $this->copy('Builder chrome online', 'Builder chrome в онлайне'),
                        'panelItems' => $this->isRussian()
                            ? [
                                'Content editor превращает живой сайт в inputs, uploads и textareas.',
                                'Builder mode открывает настоящий layout chrome с drag-and-drop блоками.',
                                'Foundation packages определяют контракты, интеграции и рендереры.',
                            ]
                            : [
                                'Content editor turns the live site into inputs, uploads and textareas.',
                                'Builder mode exposes real layout chrome with drag-and-drop blocks.',
                                'Foundation packages define contracts, integrations and renderers.',
                            ],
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
