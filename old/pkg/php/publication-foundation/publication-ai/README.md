# init/publication-ai

Расширение AI-воркфлоу для [init/publication](~/rx/pkg/php/publication-foundation/publication).

## Что добавляет

- расширяет базовую форму публикации через `PublicationFilamentExtRegistry`
- отображает плашку со статусом AI и переходом в workspace прямо в форме публикации
- добавляет отдельный Filament workspace по адресу `publications/{record}/ai`
- сохраняет сгенерированный контент публикации в формате RichEditor JSON
- выполняет генерацию по явным этапам:
  - заполнение брифа и редакторских параметров
  - генерация структурированного плана
  - явное подтверждение плана
  - параллельная отправка AI-запросов по одному на каждую секцию
  - потоковая запись текста секций в хранилище, пока страница опрашивает обновления
  - агрегация использования и примерной стоимости

## Сценарий работы

1. Откройте сохранённую публикацию и перейдите в AI workspace из блока расширения в форме публикации.
2. Задайте тональность, язык, целевой объём текста, количество секций, целевые модели, аудиторию, ограничения, заметки и другие параметры.
3. Сгенерируйте план.
4. Проверьте и подтвердите план.
5. Запустите генерацию секций. Каждая секция генерируется в собственной очереди задач.
6. Примените готовый результат обратно в публикацию.

## Структура пакета

- страница workspace: [src/Filament/Pages/PublicationAiWorkspace.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Filament/Pages/PublicationAiWorkspace.php)
- элемент-плашка в форме: [src/Filament/Resources/Publications/Components/PublicationAiPlateEntry.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Filament/Resources/Publications/Components/PublicationAiPlateEntry.php)
- генерация плана: [src/Actions/GeneratePublicationOutlineAction.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Actions/GeneratePublicationOutlineAction.php)
- параллельный запуск секций: [src/Actions/DispatchPublicationAiSectionsAction.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Actions/DispatchPublicationAiSectionsAction.php)
- потоковая запись секций: [src/Actions/GeneratePublicationAiSectionAction.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Actions/GeneratePublicationAiSectionAction.php)
- сборка rich-content JSON: [src/Support/PublicationAiRichContentBuilder.php](~/rx/pkg/php/publication-foundation/publication-ai/src/Support/PublicationAiRichContentBuilder.php)

## Примечания

- пакет предполагает, что воркеры очереди запущены, иначе параллельная генерация секций останется в очереди
- live progress реализован через потоковые дельты, сохраняемые в базе данных, и polling через Livewire на странице workspace
- зависимость на базовый пакет подключается через локальный path repository `../blog`

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/publication-ai

AI generation workflow extension for init/publication.

## Назначение

init/publication-ai — Laravel/Composer package; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\PublicationAi\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/publication-ai
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\PublicationAi\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\PublicationAi\</code>

Конфиги пакета:
- <code>publication-ai.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/AppendPublicationAiSectionStreamAction.php</code>, <code>Actions/ApplyPublicationAiGenerationToPublicationAction.php</code>, <code>Actions/ApprovePublicationAiOutlineAction.php</code>, <code>Actions/CreatePublicationAiGenerationAction.php</code>, <code>Actions/DispatchPublicationAiSectionRewriteAction.php</code>, <code>Actions/DispatchPublicationAiSectionsAction.php</code>, <code>Actions/FinalizePublicationAiGenerationAction.php</code>, <code>Actions/GeneratePublicationAiSectionAction.php</code>, ...и еще 4
- **Data**: <code>Data/PublicationAiOutlineData.php</code>, <code>Data/PublicationAiOutlineSectionData.php</code>, <code>Data/PublicationAiParametersData.php</code>, <code>Data/PublicationAiTranslatedPublicationData.php</code>, <code>Data/PublicationAiTranslationSectionData.php</code>
- **Enums**: <code>Enums/PublicationAiGenerationStatus.php</code>, <code>Enums/PublicationAiSectionStatus.php</code>
- **Filament**: <code>Filament/Pages/PublicationAiWorkspace.php</code>, <code>Filament/Resources/Publications/Components/PublicationAiPlateEntry.php</code>, <code>Filament/RootPlugin.php</code>
- **Jobs**: <code>Jobs/GeneratePublicationAiSectionJob.php</code>
- **Models**: <code>Models/PublicationAiGeneration.php</code>, <code>Models/PublicationAiGenerationSection.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PublicationAiConfig.php</code>, <code>Support/PublicationAiLocaleOptions.php</code>, <code>Support/PublicationAiPromptFactory.php</code>, <code>Support/PublicationAiRichContentBuilder.php</code>, <code>Support/PublicationAiSourceSnapshotFactory.php</code>, <code>Support/PublicationAiTranslator.php</code>, <code>Support/PublicationAiUsageCalculator.php</code>

## Основные точки расширения

Actions:
- <code>Actions/AppendPublicationAiSectionStreamAction.php</code>
- <code>Actions/ApplyPublicationAiGenerationToPublicationAction.php</code>
- <code>Actions/ApprovePublicationAiOutlineAction.php</code>
- <code>Actions/CreatePublicationAiGenerationAction.php</code>
- <code>Actions/DispatchPublicationAiSectionRewriteAction.php</code>
- <code>Actions/DispatchPublicationAiSectionsAction.php</code>
- <code>Actions/FinalizePublicationAiGenerationAction.php</code>
- <code>Actions/GeneratePublicationAiSectionAction.php</code>
- <code>Actions/GeneratePublicationOutlineAction.php</code>
- <code>Actions/RegeneratePublicationAiOutlineSectionAction.php</code>
- <code>Actions/TranslatePublicationAiGenerationAction.php</code>
- <code>Actions/UpdatePublicationAiOutlineAction.php</code>

Models:
- <code>Models/PublicationAiGeneration.php</code>
- <code>Models/PublicationAiGenerationSection.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_publication_ai_generations_table.php</code>
- <code>0001_01_01_000001_create_publication_ai_generation_sections_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/publication ^2.0 || dev-main</code>
- <code>init/filament-extensions ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>laravel/ai ^0.3</code>
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
