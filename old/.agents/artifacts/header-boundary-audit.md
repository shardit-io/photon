# Header Boundary Audit

Дата: 2026-04-24

## Что исправлено

- `/cart` больше не является отдельной commerce-страницей в profile templates и commerce-photon documents.
- Cart flow теперь канонически ведет на `/checkout?checkoutStep=cart`.
- System header больше не определяет корзину по route, не импортирует `ShoppingCart`, не читает `commerceCartSummary`, не слушает `commerce-cart-updated` и не содержит `isCartLinkHref`/`getHeaderCartQuantity`.
- Commerce package сам регистрирует header action component `CommerceHeaderCartAction`: иконка, badge, href и cart state принадлежат commerce-модулю.
- Header extension contract расширен runtime entry points:
  - `PhotonSiteFrameActionItem.component`
  - `PhotonSiteFrameActionItem.isVisible`
  - `PhotonSiteFrameLinkItem.placement`
- Header теперь вызывает предоставленный action component как generic extension entry point, без знания о commerce.
- Старый commerce-specific catalog special case в header (`commerce:catalog-link` / `/catalog`) заменен на generic `placement: "prominent"`.

## Оставшиеся костыльные элементы

### 1. Header variant все еще называется `commerce-inline`

Это не runtime-зависимость от commerce package, но имя варианта системного блока протекает из конкретного use case. Лучше переименовать в нейтральное вроде `market-inline` / `search-inline` / `storefront-inline` с миграцией старого значения.

Риск: низкий технически, средний архитектурно. Это оставляет commerce-семантику в system module API.

### 2. Prominent category slot пока слишком узкий

`placement: "prominent"` убрал зависимость от конкретного module id/route, но слот пока один и встроен в конкретную раскладку header. Это нормальный шаг, но не финальная plugin surface.

Лучше: дать header zones/slots с именами типа `beforeSearch`, `afterBrand`, `actions`, где package может зарегистрировать либо link, либо полный component.

### 3. Link localization у extension links слабая

Prominent link сейчас рендерит `link.label`. Это переносит владение текстом в package, что правильно по границам, но сам контракт не дает нормального localized label или `labelKey`.

Лучше: добавить `labelKey` или localized label value в `PhotonSiteFrameLinkItem`, либо разрешить full component для category/utility links.

### 4. Runtime extensions теперь содержат functions/components

Это правильный DI для runtime providers, но такой объект нельзя считать serializable data. Поэтому store больше не делает `structuredClone` для `siteFrameExtensions`.

Риск: средний. Нужно явно документировать контракт: `siteFrameExtensions` являются runtime-only provider graph, не persisted content.

### 5. Admin/public header implementations дублируют много логики

`site-header-shell-definition.tsx` и `site-header-shell-public-definition.tsx` почти синхронны. Любое изменение extension contract приходится проводить в двух местах.

Лучше: вынести shared hook/helper для сборки header model и рендера extension actions.

### 6. Admin/public site-frame extension helpers дублируются

`site-frame-extensions.ts` и `public-site-frame-extensions.ts` имеют одинаковую фильтрацию/sorting с разными export names.

Лучше: shared core collector + thin public/admin aliases.

### 7. Auth action остается system-owned

Header все еще знает про `kind: "auth"`, protected account href и `requestAuth`. Это допустимо только если auth считается core shell concern.

Если auth должен быть таким же package-owned модулем, как commerce, то это нарушение IoC: auth package должен регистрировать full component или action renderer.

### 8. Dedupe по pathname слишком грубый

`getHeaderLinkDedupeKey` нормализует query/hash away. Для `/checkout?checkoutStep=cart` это может быть полезно, но это не semantic contract.

Лучше: добавить package-provided `dedupeKey`/`semanticKey`, чтобы package сам решал эквивалентность links/actions.

### 9. Commerce visibility predicate ad hoc

Commerce сам владеет `isCommerceSiteFrameVisible`, это лучше, чем system header knowing commerce. Но predicate сканирует blocks, regions и resources вручную.

Лучше: оформить общий mount policy contract для extension visibility: route/resource/block predicates как first-class API.

## Вердикт

Cart bug исправлен по правильной границе ответственности: header больше не знает, что такое commerce cart. Оставшиеся проблемы не блокируют этот фикс, но показывают, что site frame extension API стоит довести до полноценной slot/component модели, чтобы system header был только shell host, а packages владели presentation и behavior своих entry points.
