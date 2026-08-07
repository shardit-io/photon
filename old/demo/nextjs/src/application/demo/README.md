# Photon Project Demo

Этот каталог показывает, как держать project-specific Photon код прямо в `nextjs`, если ему нет смысла жить в shared `pkg`.

Что лежит здесь:

- `blocks/project-story-callout.tsx`
  Пример локального block definition и React-компонента.
- `theme.ts`
  Пример project-level site design value. Это локальная тема/цветовая схема, применяемая starter tree без правок foundation package.
- `profile-tree.ts`
  Пример project-level starter preset. Здесь можно собрать свой дефолтный профиль и вернуть его из app-level `createProfileTree`.
- `kit.ts`
  Пример локального installable kit, который регистрируется прямо в runtime приложения.

Где это подключается:

- `src/application/photon/runtime/app.ts`
  Регистрирует локальный kit, starter sources и packaged documents в общем Photon app definition.
- `src/application/photon/runtime/server-app.ts`
  Подключает server-only SSR decorators и search providers.
- `src/application/photon/runtime/client-app.ts`
  Подключает public kits и client-side adapters.

Практический смысл:

- reusable foundation blocks и shared kits живут в `pkg`
- product-specific sections, one-off launch surfaces и локальные starter presets можно держать прямо в приложении
- если позже блок или preset станет переиспользуемым, его уже можно вытащить в отдельный пакет без переписывания runtime contract
