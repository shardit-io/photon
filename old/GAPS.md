# Photon — GAPS

Живой список того, что недоделано / спорно / требует решения. Источник истины по
версионированию: ADR-0010, ADR-0014, `todo/versioned-state-nextjs.md`,
`todo/history/versioned-state.md`. Помечено: **P1** критично · **P2** важно ·
**P3** мелочь/tech-debt · **❓** требует анализа/решения · **✅решено** курс выбран.

---

## A. Версионирование (versioned-state)

### A1. Страницы не имеют собственной per-page истории — **P1** ✅решено: делать
- **Что не так:** страница правится через profile-workspace и сохраняется как
  `WorkspaceCommitted` → ревизия профиля (snapshot всего дерева). Своей
  независимой per-item истории/draft/publish у страницы нет — в отличие от поста
  (`Publication` — полноценный ES-аггрегат).
- **Почему так:** ADR-0014 #10 (`PhotonDocument` — намеренно не-ES, прямая запись
  как per-profile working state) и #11 (`ProfileView.latest_tree` — snapshot-only
  проекция). Document History панель по дизайну подключается только если у
  аггрегата есть baseline.
- **Решение (выбрано):** поднять «страницу» до собственного versioned-state
  ES-аггрегата — независимая линейная история, draft/publish/restore/release как
  у `Publication`. Workspace-снэпшот остаётся только как recovery.
- **Объём работ (статус 2026-06-13):**
  - ✅ Page=ES-аггрегат (`Document`/`DocumentBody`), события/команды/проектор/read-model
    (P1/P2). draft→publish→discard body lifecycle (P3a/P3b) + reclamation (P3c) +
    merge-surface (P4) — всё сделано + live-proven.
  - ✅ versioned-state модуль `document` с capabilities + командами (`document-module.ts`).
  - ✅ **UI: History/Compare/Restore панель + Document Bar с lens — ГОТОВО.**
    `PhotonDocumentBar` (surfaces.tsx) рендерит Save-draft/Publish/Discard/Add-to-release/
    History/lens-badges; `studio-panel.tsx:230-264` проводит onSave/onPublish/onDiscard
    в page-studio команды через `runConfiguredCommand`, гейтит на `!readonly`+capabilities.
    Доступно через Settings→History (A4: явный вход). Для writable-доков (default
    workspace) функционально; для profile-страниц read-only (`writable=false`) — ждёт
    P4-profile. → UI-часть A1 закрыта; «более заметный top-dock» — опциональный
    enhancement (A4), не gap.
  - ✅ **P4-profile cutover ГОТОВО (committed on a1-page-versioning-cutover; flag-gated/off; end-to-end live-proven 10/10 + branch-publish 6/6):** profile-branch pages WRITABLE через ES branch-draft lifecycle (read-side Slices 1-4 + body producer + live-save Option A reconcile + branch-publish wiring). Было: сделать
    profile-branch страницы WRITABLE через ES branch-draft lifecycle. Understand-workflow
    декомпозировал на 4 слайса (worklog). **СЛАЙС 1 ✅ ГОТОВО + LIVE-PROVEN** (flag-gated
    branch-draft SAVE/discard, metadata-only, Publish OFF для scoped): new flag
    `photon.profile_writable`; `ResolvePhotonPageController::branchPageWritable` флипает
    writable=true для scoped страниц ТОЛЬКО под обоими флагами (es_profile_pages &&
    profile_writable); `DocumentStudioController.saveDraft` document опционален при scopeId;
    `SaveDocumentDraftHandler` дефолтит пустой document → currentPayload; frontend threads
    metadataBaseline.scopeId → panel → onSave/onDiscard `{scopeId}` payload, canPublish OFF
    при scopeId; **DEFENSE: `PublishDocumentHandler` reject scoped publish (409)** — branch
    publish не scope-correct до Слайса 2 (иначе промоутит LIVE surface из LIVE draft →
    cross-branch corruption). Wiring: scoped DocumentDraftSaved → DocumentProjector routes в
    photon_document_branch_drafts (P3a foundation), LIVE DocumentView.draft_payload не
    трогается. phpstan 0-new, 10/10 + 23 regression Pest, contracts 283/0, demo tsc clean,
    live-proven (4 flag combos + save/discard routing, no live-bleed, tx-rolled-back).
    Deadlock-safe: dispatch только через studio POST endpoints (отдельный tx), НЕ внутри
    tree-commit. **СЛАЙС 1 HARDENING ✅ (adversarial review → 4 real fixes, все
    live-proven):** (#1 BLOCKER) Restore спрятан + defensive early-return для scoped
    (restore промоутит ревизию на LIVE surface мимо per-branch projection); (#2 MAJOR)
    `DocumentProjector::syncLiveAggregateVersion` — scoped событие едет по live-стриму и
    бампит версию, теперь `DocumentView.aggregate_version` трекает стрим в
    projectBranchDraft+forgetBranchDraft (иначе следующая scoped-команда 409 на устаревшей
    версии — phantom conflict); (#3 MAJOR) `DocumentStudioController::SCOPE_ID_REGEX` валидит
    форму `branch:{uuid}:{branch}` на все lifecycle-роуты → чистый 422 вместо projector SQL
    500 на malformed scope; (discard) `canDiscard` гейтится на `serverDraftPresent` для
    scoped (иначе discard без branch-draft → handler "no draft" 500). Probe 6 (writable=true
    при отсутствующем shadow Document) — закрыт by construction: writable эмитится только
    когда shadow DocumentView существует (resolver early-returns иначе). phpstan 0-new, pint
    clean, 9 branch-draft + 66 lifecycle Pest, contracts 276/0, demo tsc clean, live-proven
    на real demo (regex 422 + version-sync, tx-rolled-back). **СЛАЙС 2 (branch-scope PUBLISH —
    the hard semantic) ✅ DONE + LIVE-PROVEN + REVIEWED (SHIP-AFTER-FIXES → applied):** option-b — новая миграция
    добавляет `published_payload`/`published_aggregate_version`/`published_at` на
    `photon_document_branch_drafts` (строка = полное состояние страницы ветки: draft+published).
    Scoped publish промоутит draft→published + чистит draft; scoped discard чистит только draft
    (сохраняет published). Wiring: (a) `Document::applyDocumentPublished` для scoped = pure
    version-advancing marker (НЕ трогает canonical current/draft/status/body — иначе branch
    publish затрёт shared shadow surface); (b) `DocumentProjector::applyDocumentPublished`
    ветвится на scopeId → новый `promoteBranchDraft` (пишет per-branch row, НИКОГДА live
    DocumentView), `forgetBranchDraft` сохраняет row если published_payload set; (c)
    `PublishDocumentHandler::publishBranchDraft` читает `DocumentBranchDraftStore::find()
    ->draft_payload` (НЕ `aggregate->draftPayload()` — он shared между ветками), 409 если нет
    draft, version-guard на live stream, append scoped DocumentPublished с branch payload — НЕТ
    tree-write → НЕТ redis deadlock; (d) `store->hasDraft()` (draft_payload present, не row
    exists) → resolver `metadataBaseline.hasServerDraft` корректен для published-only ветки;
    (e) frontend canPublish снова включён для scoped (gated на serverDraftPresent), onPublish
    шлёт {scopeId}; старый 409-guard удалён. Branch всё ещё сервится из tree до P3c serve-switch
    → published_* dormant (ES bookkeeping, как P3c refs). pint clean, phpstan 0-new, 84 Pest (5
    новых branch-publish + default-workspace publish не тронут), миграция применена к demo DB,
    build/sync обе зеркала, demo tsc clean, contracts 276/0, **live-proven на real demo**
    (promote+clear+live-untouched, no-draft→409, published_ver==stream, tx-rolled-back).
    **Review fix (1 MAJOR→BLOCKER-next-slice):** scoped `applyDocumentDraftSaved`/`Discarded`
    теперь pure version-markers (как publish) — раньше scoped save писал SHARED aggregate
    draftPayload, не очищался scoped publish → branch draft запекался в снапшот → null-scope
    publish промоутил чужой branch payload на LIVE (reviewer воспроизвёл Original→Branch). Corollary:
    `DiscardDocumentDraftHandler` scoped path гейтит на `branchDrafts->hasDraft()` (чистый 409)
    вместо теперь-null shared draft. +2 Pest (leak-regression: после branch publish
    aggregate->draftPayload()==null И default publish сохраняет 'Original'; no-draft scoped
    discard→409). phpstan 0, 86 Pest, live-proven fix. **СЛАЙС 3 (branch draft BODY) ✅ DONE +
    LIVE-PROVEN (review running):** USER выбрал 'branch draft body' (AskUserQuestion). The hard
    constraint: body сервится через shared body_ref → branch body ДОЛЖЕН быть отдельным
    per-branch DocumentBody, адресованным descriptor'ом НА СТРОКЕ ВЕТКИ, НИКОГДА не ребайндя
    shared ref (иначе утечёт на live serve + другие ветки). Flag-gated es_draft_body, DORMANT.
    Migration добавляет published_body_descriptor; projectBranchDraft пишет draft_body_descriptor
    (keep на metadata-only save), promoteBranchDraft промоутит draft→published, discard reclaim'ит
    abandoned branch body (только если != published). SaveDocumentDraftHandler reuse'ит per-branch
    body id со строки (не с aggregate). phpstan 0-new, 91 Pest (5 новых branch-body + default
    draft-body/release/shadow intact), миграция на demo DB, live-proven (branch body off shared
    ref, shadow body_ref + assemble() serve untouched, publish промоутит descriptor, tx-rolled-back).
    **Review (ad91dfef: NEEDS-WORK→fixed): 1 BLOCKER** — SaveDocumentDraftHandler читал
    `$priorDistinctDraftBody` с aggregate безусловно; scoped save = version-marker → это
    DEFAULT draft body → branch save (даже metadata-only) на shared shadow УДАЛЯЛ default-blob.
    Fix: scoped save НЕ reclaim'ит в handle() (reuse + keep-on-metadata; branch reclaim только
    на discard). +regression test (real pgsql + afterCommit). phpstan 0, 90 Pest.
    **СЛАЙС 4 (per-branch SERVE-switch) ✅ DONE + LIVE-PROVEN + REVIEWED (SHIP, 0 defects):** USER выбрал
    'serve-switch (dormant)' (AskUserQuestion). Serve path ЗНАЕТ ветку (resolveByPath → PhotonWorkspace
    ->branch). PHP-only (НЕТ миграции/frontend): flag `es_profile_branch_serve` (DIVERGENT switch,
    своя флага); repo `blocksForBodyAggregate` (резолвит per-branch DocumentBody по id off shared
    ref, exact-locale); `maybeServeBranchPublishedBody` предпочитает published_body_descriptor строки
    ветки → branch blocks в tree doc; scope-isolated; fallback на tree (никогда blank/503). Branch
    publish меняет что сервит ЭТА ветка; default+другие ветки не тронуты. phpstan 0-new, 69 Pest
    (5 новых + P4b serve + branch-body + shadow + reconcile intact), live-proven (main сервит свой
    body diverging from tree; feature+flag-off→tree, tx-rolled-back). **READ-SIDE cutover (Слайсы 1-4)
    ЗАВЕРШЁН.** DORMANT: нет body-producer + tree сервит live → flag off. Включить для юзеров (deferred):
    BODY PRODUCER (studio шлёт canvas body) + reconcile LIVE-SAVE path.
  - ✅ **BODY PRODUCER ГОТОВО (committed; reviewed SHIP + MAJOR-1 onSave try/catch fix; wired end-to-end):** backend server-snapshot channel + @init/photon `usePhotonStudioDraftBody`/`getDraftBodySnapshot` bridge + photon-nextjs consumer gated on `metadataBaseline.draftBody`. Было — BACKEND half:**
    `DocumentStudioController::saveDraft` принимает server-snapshot канал `bodySnapshot:{locale,blocks}`
    (studio шлёт сырые canvas blocks → сервер синтезит через `encodeBlocks`→`fromServerSnapshot`, БЕЗ
    two-phase upload) рядом с `{locale,temporaryUploadId}`; neither-channel→422; flag-off prohibited.
    phpstan 0-new, 13 Pest (real postJson routes). **FRONTEND ✅ DONE + REVIEWED (ship-after-fix):** bridge via
    editor callback — `@init/photon` `usePhotonStudioDraftBody()` exposes `getDraftBodySnapshot()` over
    the live canvas (new draft-body-context + provider wrap); `studio-panel.tsx` onSave (async)
    captures it + шлёт `bodySnapshot`, GATED on `metadataBaseline.draftBody` (=es_draft_body &&
    es_profile_pages, new resolver field) so flag-OFF → no body → byte-identical (no regression). Built+
    synced ОБА пакета, demo tsc clean, contracts 276/0, dist-gating confirmed, 51 Pest no-regression.
    **Adversarial review (6 probes):** no-regression-when-off CONFIRMED, hook-safety CONFIRMED, gating
    CORRECT (default-ES page sends body but `missingPublishedBody` guard unreachable — CreateDocument always
    seeds a body ref; empty page → undefined → no body), payload-flatten + double-submit (409-safe) CONFIRMED.
    **1 MAJOR fixed:** onSave wrapped body-capture in try/catch — a failed snapshot upload (which THROWS) was a
    silent unhandled rejection (admin saw no error, believed draft saved); now `toast.error` + abort, mirroring
    runReleaseAction. 2 MINORs = no-action observations. Re-verified: demo tsc clean, contracts 276/0, fix
    confirmed in BOTH synced dists. **PRODUCER COMPLETE** → branch Save draft captures body → branch publish
    promotes → es_profile_branch_serve рендерит = P4-profile cutover end-to-end (flag-gated/off).
    **END-TO-END LIVE-PROOF ✅ ALL GREEN (10/10) — real demo, ВСЕ флаги ON, tx-rolled-back, Storage::fake:**
    SEED shadow → branch SaveDraft(NEW body) provisions branch draft body → branch PUBLISH promotes
    published_body_descriptor → maybeServeEsProfileBody(main) renders NEW (diverges from TREE) → feature-branch
    + default-workspace serve TREE (scope isolation) → flag-off → main serves TREE (gated) → pristine rollback.
    The whole cutover is proven WORKING flag-on against the live runtime.
    **LIVE-SAVE-PATH reconcile — Option A (additive dark branch-draft PRODUCER) ✅ IMPLEMENTED + VERIFIED
    + LIVE-PROVEN (8/8) + REVIEWED (SHIP, 2 MINOR; comment fix applied):** USER chose Option A (over B-cutover / commit / A2-pivot) after a
    4-tracer understand+design workflow. New flag `es_profile_branch_draft` (default off; requires
    es_profile_pages). `PhotonPageManager::syncProfileShadowDocument` now ALSO calls new
    `maybeRecordBranchDraft` AFTER `reconcileProfileBody` (same post-commit best-effort wrapper — barrier-safe,
    never nested in the tree-commit tx): for a NON-main profile save it dispatches SaveDocumentDraft(scopeId=
    branch:{profileId}:{branch}, bodySnapshot=this-branch blocks, expectedVersion from the event-store
    hydrator) so EDITING flows through the versioned aggregate. The tree commit stays authoritative; the branch
    draft is DARK (nothing serves it until es_profile_branch_serve is flipped — this is the missing PRODUCER for
    that dormant read switch). main excluded (goes live via the tree). Body rides es_draft_body
    (provisionDraftBody self-gates → metadata-only when off). `buildShadowBodyInput` refactored to share
    `encodeBodyInput` (DRY, main-only guard preserved). pint clean, phpstan 0-new (1 pre-existing savePage
    @param baseline), Pest 42 in profile_shadow_save (+4: feature-records-with-body, main-no-draft,
    flag-off-no-regression, es_draft_body-off→metadata-only) + 31 no-regression across branch-serve/branch-
    draft/reconcile/lifecycle. **LIVE PROOF (8/8 real demo, tx-rolled-back):** flag-off→no row, flag-on feature→
    branch draft with a DISTINCT body holding the saved blocks (no shared-ref rebind), main→guarded, pristine.
    **branch PUBLISH wiring ✅ VERIFIED WIRED + LIVE-PROVEN (6/6) — was already functional; only stale
    "Publish is hidden" comments were wrong (fixed in ResolvePhotonPageController::branchPageWritable +
    studio-panel.tsx scopeId prop doc).** With profile_writable on, branchPageWritable→writable=true; an edit
    (Option A producer) → hasServerDraft=true → the Document Bar canPublish (writable && serverDraftPresent)
    enables Publish → publishBranchDraft promotes the per-branch row → es_profile_branch_serve renders the
    published edit. LIVE PROOF (all flags ON, real demo, tx-rolled-back): writable+hasServerDraft gates →
    publish promotes + clears draft → feature branch serves the published edit → pristine. Only Restore stays
    branch-disabled (no per-branch projection). Остаётся (deferred, turn-on): GC/discard for accumulating
    branch draft bodies + MINOR-1 concurrency catch-retry + flip es_profile_branch_serve in prod config.
    **✅ COMMITTED (USER «коммить» 2026-06-14) on branch
    `a1-page-versioning-cutover` across all 4 git roots (NOT pushed):** stand 8e4b8cc (harness+contracts),
    pkg/php 9ed2d2d (versioned-state lifecycle + profile→ES reconcile), @init/photon 66afcba (draft-body
    producer bridge src+dist), @init/photon-nextjs bdc8368 (Document Bar + body consumer src+dist).
  - ✅ **P4 release-drivers ГОТОВО** (`DocumentReleasePreviewDriver` +
    `DocumentReleasePublishDriver`, зарегистрированы на Document
    `DraftAwareProjectionRegistration`). Страницы участвуют в релизах (preview в
    `release_payload`/`release_contents`, publish → `DocumentLivePromoted`),
    завершён A6 reachability (см. A6). Adversarially reviewed (3 lens + synth): 1
    major fix (route-uniqueness pre-flight в publish-драйвере → чистый
    LogicException вместо opaque PG-violation) + 2 minor (surviving-release rebuild
    тест добавлен; promoteToPublished route/name staleness — pre-existing follow-up,
    см. ниже). 0-new phpstan, pint clean, 6 новых Pest + 98/98 Pages, live-proven.
    Кормит A2.
    - *Pre-existing follow-up (не из этого слайса):* `DocumentProjector::promoteToPublished`
      (локальный publish path) не обновляет колонки `route`/`name` из payload (в
      отличие от нового `promoteReleaseToLive`) — переименованный локальный драфт
      оставляет `route`-колонку устаревшей. Фикс требует такой же route-conflict
      pre-check на `PublishDocumentHandler`; вынесено отдельно.

### A2. Мульти-документный release composer (Next.js) не построен — **P1** ✅решено: полный дашборд
- **Что есть:** примитивы релизов `PhotonReleaseBar`/`PhotonReleasePanel`
  (capability-gated), бэкенд полный (create / attach-revision / schedule /
  publish / cancel, `release_contents`, read-only release-линза). Сейчас —
  только single-document release-контекст (для `Publication`).
- **Чего нет:** UI, где выбираешь НЕСКОЛЬКО страниц/постов → один release →
  публикуешь/планируешь разом.
- **Решение (выбрано):** полный дашборд. Состав:
  1. Селектор контекста релиза в топбаре рядом с Workspace/Builder:
     `● Working live` ↔ `◇ <Release name>`. Активен релиз → «Publish» уходят в него.
  2. Release drawer: список аггрегатов, сгруппированных по типу
     (Страницы / Посты / Товары), у каждого статус (draft/ready), diff
     (revision↔current, рендерер модуля уже есть), remove, schedule, **Publish all**.
  3. Split-кнопка `Publish now ▾ / Add to «<release>»` в Document Bar.
  4. Release-preview линза на весь сайт (shareable URL) — серверная линза есть.
  5. Прогресс bulk-publish через Operations panel (editor-visible operation).
  6. Guardrails по ADR-0014: в релиз только аггрегаты с `release` capability
     (посты — да; корзины/заказы/сток — нет, скрывать/дизейблить).
- **Заметка:** бэкенд почти готов; основная работа — Next.js UI поверх
  `AttachProfileRevisionToRelease` + release publish/schedule.
- **Прогресс (слайсами):**
  - ✅ **Слайс 1 — page→release staging (keystone backend)**: ключевой пробел был —
    НЕ было способа добавить страницу в релиз (у профилей есть
    `/releases/{id}/profile-revision`, у документов — ничего, staging был internal-only).
    `SaveDocumentDraftHandler` теперь чтит уже-проброшенный `releaseId`: при заданном
    releaseId draft аппендится RELEASE-SCOPED (`AppendContext`) → `DocumentReleasePreviewDriver`
    кэширует preview (release_payload + release_contents), live current_payload и
    локальный draft НЕ трогаются. Зеркало `SavePublicationDraftHandler` release-branch;
    страницы — whole-payload, без field-merge. Guards: release OPEN-only
    (draft/scheduled; reject cancelled/published — зеркало EventStore-контракта, 404/409),
    one-preview-per-aggregate, release-scoped concurrency, body-в-релиз → loud 422
    (release bodies = later slice). Контроллер `saveDraft.expectedVersion` теперь
    release-aware (читает release_aggregate_versions). 0-new phpstan, pint clean, 6 новых
    Pest + 37 регрессия, live-proven на реальном демо (stage→release_payload+release_contents,
    live untouched, rolled back). Adversarially reviewed (focused, 6 probes): 0 blocker/major;
    1 minor FIXED (scheduled-release staging — был draft-only, теперь open-only как EventStore)
    + 2 nits (scopeId+releaseId inert без caller; previewName cosmetic fallback — оставлены).
    «Add to release» теперь работает для страниц через тот же
    `/page-studio/v1/pages/{id}/draft` эндпоинт с `releaseId` (как у publication).
  - ✅ Слайс 2/3 (СЛИТ — cohesive frontend) ГОТОВО + verified end-to-end. add-to-release
    теперь работает из History-панели: (a) `document-module.ts` декларирует команду
    `add-to-release` (POST `/page-studio/v1/pages/{aggregateId}/draft`); (b)
    `executeConfiguredCommand`/`runConfiguredCommand` принимают `payload` и прокидывают;
    (c) `transport.executeCommandRequest` FLATTENS `payload` в тело запроса
    (`{...input, ...objectData(input.payload)}`) — КЛЮЧЕВОЙ багфикс: иначе `releaseId`
    уходил вложенным в `payload` и бэкенд (читает top-level `releaseId`) его не видел →
    тихо писал local draft; (d) studio-panel: `selectedReleaseId` state +
    `PhotonReleasePanel onSelectRelease`/highlight; `canAddToRelease` требует выбранный
    релиз (иначе кнопка disabled — без releaseId был бы баг); `onAddToRelease` шлёт
    `{releaseId}`. БЭКЕНД-рефайн: `document` опционален при staging (requiredIf blank
    releaseId) → one-click «add as-is» (handler стейджит `currentPayload ?? documentPayload`).
    Build+dist+sync (оба mirror), demo `tsc` clean, biome clean, contracts **278/0**
    (source-match #253 + BEHAVIOURAL #254 — реальный transport кладёт releaseId на top-level
    тела POST), backend **14/14** Pest. Backend command-path live-proven (прошлый ход).
    Adversarially reviewed (6 probes): 0 blocker; **1 major FIXED** (one-click «add as-is» для
    страницы УЖЕ в этом релизе теперь no-op, иначе re-stage published payload затирал
    staged EDIT в preview — +Pest no-clobber test, 8/8) + 2 minor FIXED (selectedReleaseId
    reset on aggregate change; transport strips nested `payload` key — не утечёт в GET params)
    + 1 dismissed-by-design (one-click стейджит published, не draft — defensible). Все
    dismissed-пробы (collisions, restore no-op, public-isolation, concurrency, validation
    edges) verified-correct.
  - *(Историческая заметка — что было найдено при understand):* `studio-panel.tsx:93` уже звал
    `findCommand(module,"add-to-release")` и вайрит `onAddToRelease`
    (`runConfiguredCommand(addToReleaseCommand,…)`, lines 276-285) — но (a)
    `document-module.ts` НЕ декларирует команду `add-to-release` → она всегда undefined →
    кнопка скрыта; (b) `executeConfiguredCommand`/`runConfiguredCommand` НЕ передают payload
    (хотя `PhotonVersionedStateCommandRequest.payload?` есть, types.ts:74, и transport.ts:119
    мёржит его) → надо добавить payload pass-through; (c) НЕТ источника releaseId
    (какой релиз) — это и есть release-selection. Поэтому «просто задекларировать команду» =
    баг (клик отправит local draft без releaseId). Правильный слайс: release-selection
    context (panel `onSelectRelease`/active-release state ИЛИ топбар-селектор) + payload
    pass-through в executeConfiguredCommand + декларация `add-to-release` + `onAddToRelease`
    шлёт `{document: currentPayload, releaseId: selected}` на `/page-studio/v1/pages/{id}/draft`
    (эндпоинт слайса 1). Затем topbar `● Working live ↔ ◇ Release` + composer drawer
    (list/group/status/remove/Publish-all). Build+dist+sync (`pnpm sync:kit photon-nextjs`)
    + contract + demo tsc + biome.
  - ✅ Слайс 3 (release LIFECYCLE actions) ГОТОВО: панель раньше только ЛИСТИЛА релизы.
    Добавлены transport-методы `createRelease({name})`/`publishRelease(id)`/`cancelRelease(id,{reason?})`
    (transport.ts → POST /versioned-state/releases, .../{id}/publish, .../{id}/cancel; НЕ
    aggregate-scoped → dedicated методы, не executeCommand) + типы. `PhotonReleasePanel`
    стал stateful: create-row (name input + Create, disabled на blank) + per-release
    Publish/Cancel (только для draft|scheduled; row реструктурирован div+inner-button чтобы
    избежать nested buttons). studio-panel: async-хэндлеры (transport → toast → `releases.reload()`;
    publish/cancel сбрасывают stale active-selection), wired только при `!readonly`. Backend
    эндпоинты (ManageVersionedStateReleaseController) уже были + proven. contracts **280/0**
    (behavioural #255 — реальный transport бьёт в правильные эндпоинты + #256 wiring), demo
    tsc clean, biome clean. Adversarially reviewed (7 probes): 0 blocker/major; 2 minor FIXED
    (#1 in-flight lock `releaseBusy` дизейблит create/publish/cancel пока запрос в полёте —
    нет дубль-POST на дабл-клик; #2 ошибки lifecycle теперь показывают backend conflict/error
    message, не generic toast — release 409 не идёт через document field-merge dialog, это
    informative toast) + 1 nit (lost-update на publish/cancel без expectedAggregateVersion —
    by-design для terminal ops). Все остальные пробы verified-correct (no false-success toast,
    blank-submit blocked, readonly gating, public isolation, nested-button restructure).
  - ✅ Слайс 4 (release CONTENTS view — multi-document core) ГОТОВО: при выборе релиза
    panel грузит его staged-аггрегаты через EXISTING `transport.releaseContents(id)`
    (useEffect на selectedReleaseId+refresh-counter; clear на null/error; add-to-release
    бампает counter → re-fetch). `PhotonReleasePanel` рендерит contents СГРУППИРОВАННО по
    aggregateType (document→Pages, publication→Posts, profile→Profiles) с summary-полями
    (name/title→route/status из release_contents.summary JSON), «No documents staged» на
    пусто. contracts **282/0** (behavioural #257 — transport.releaseContents бьёт в
    /releases/{id}/contents + #258 grouping wiring), demo tsc clean, biome clean. Read-only
    display → self-reviewed (effect guards null/error/cancel, grouping order-preserving,
    summary fallback safe).
  - ✅ Слайс 5 («In release» indicator) ГОТОВО: `PhotonDocumentBar` теперь показывает
    `addedToRelease` — когда ТЕКУЩАЯ страница уже staged в выбранном релизе, кнопка
    «Add to release» → «In release» (disabled), чтобы re-add читался как no-op, не action
    (studio-panel `currentPageInSelectedRelease` = releaseContents.some по
    aggregateType+aggregateId). contracts **282/0**, demo tsc clean, biome clean.
    Read-only/UX → self-reviewed.
  - **✅ A2 CORE МУЛЬТИ-ДОКУМЕНТНЫЙ COMPOSER ФУНКЦИОНАЛЬНО ГОТОВ** (из History-панели): создать
    релиз → добавить НЕСКОЛЬКО страниц → увидеть staged contents сгруппированно → publish/cancel.
    Headline-gap A2 («UI где выбираешь НЕСКОЛЬКО страниц → один release → публикуешь разом»)
    ЗАКРЫТ. **Остаток A2 = backend-needing или polish (не bounded frontend-слайсы):**
    - ✅ release-preview DIFF (per-aggregate) ГОТОВО: PreviewVersionedStateController lens=release
      теперь ADDITIVELY отдаёт top-level `releasePayload` (materialized staged payload,
      registry-driven: registry->for(type).table+primaryKey + releasePreviewFor(type).payloadColumn,
      gate release_id===releaseId; `state`/`baseState`/`currentState` byte-unchanged). Frontend:
      per-content «Preview» → transport.preview(lens=release) → PhotonCompareView(base=
      currentState.current_payload, compare=releasePayload, structured fallback). phpstan 0-new,
      7/7 Pest (incl. REAL getJson HTTP test = backend live-proof), contracts 282/0, demo tsc clean.
      Adversarially reviewed: 0 crash/leak; 1 real finding FIXED (profile stores preview
      out-of-band в photon_profile_release_previews с tree-shape, не {release_id,payload} →
      materializedReleasePayload отдаёт null → frontend теперь показывает honest «preview
      unavailable» notice вместо misleading «everything removed» diff; doc/publication/product
      aligned correctly). SQL-safety (registry-constant table/column), additive (assertJsonPath
      не exact), stale-clearing, auth — verified-correct.
    - ✅ **whole-site `?photonRelease=` lens ГОТОВО (end-to-end + LIVE-PROVEN 4/4 incl. leakage guard; UNCOMMITTED).**
      BACKEND: `ResolvePhotonPageController` validates `releaseId` + new `maybeApplyReleaseLens` — when present AND
      `canManage`, overlays the page's STAGED release metadata (`DocumentView.release_payload`) over the live document,
      KEEPING the live body (page bodies aren't release-staged yet — metadata preview), with live fallback for pages not
      staged in that release. **LEAKAGE GUARD (hard-gated): an unauthorized viewer NEVER receives release content —
      releaseId is ignored, live served.** 4 Pest (overlay / leakage / not-staged-fallback / no-releaseId) + demo
      live-proof 4/4; pint clean, phpstan 0-new. FRONTEND threading (photon-nextjs): `?photonRelease` searchParams →
      `admin-route-context` (reads it) → `PhotonRequestContextResolver` → `photon-request-context` → `resolve-photon-route`
      → `photon.service.ts resolvePage` adds `releaseId` to the `/pages/resolve` params (+ `PhotonRequestOptions.releaseId`).
      demo tsc clean, contracts 276/0, synced both mirrors. KNOWN LIMIT (not a lens gap): page BODY release-preview awaits
      body-release-staging (a separate feature); the lens previews staged page metadata over the live body today.
    - ✅ **remove-from-release — ГОТОВО (Slices 1-4 all done + green; backend live-proven 5/5; frontend contracts 276/0 + demo tsc clean; UNCOMMITTED). SLICE 4 ✅:** `transport.removeFromRelease` (DELETE) + `studio-panel.tsx removeReleaseContent` (runReleaseAction + contentsRefresh + clears stale preview) + `PhotonReleasePanel` Remove button (disabled while busy) + contract coverage (behavioural DELETE URL + wiring) + source-snapshot regen for the new route.** DESIGN (subagent
      af73b28aa68a6ba76): Fork A — generic release-scoped **tombstone** event
      `AggregateRemovedFromRelease` (rides the target aggregate's stream, AppendContext(releaseId)),
      aggregate-agnostic, reuses the existing `ReleasePreviewDriver::cleanup`. (Fork B —
      Release-aggregate event + hard-delete — rejected: violates append-only, Release aggregate
      doesn't track contents.) 4-slice plan. **SLICE 1 ✅ DONE + green:** new
      `VersionedState\Releases\Events\AggregateRemovedFromRelease` (DoesNotIncrementAggregateVersion
      + new marker `IgnoredByAggregateReplay`); base `Aggregate::apply` SKIPS IgnoredByAggregateReplay
      events (so no per-aggregate apply method needed for framework events); `ReleasePublisher::
      touchedAggregates` excludes any aggregate whose LATEST release-scoped event (by append_order)
      is the tombstone (`removedAggregates` subquery) → it stops publishing; re-add out-orders the
      tombstone → re-included. Registered in VersionedStateServiceProvider. Pest 3 new + 22 release/
      lifecycle green (no regression), pint clean, phpstan 0-new (pre-existing publish instanceof +
      connection getName baselines confirmed at HEAD). **SLICE 2 ✅ DONE + green:** `ReleaseAwareProjector::on`
      special-cases the tombstone in the release-scoped branch → preview driver `cleanup` (nulls release_payload;
      re-points to a surviving release where reachable — defensive, unreachable normally since stageIntoRelease
      enforces one active release/aggregate) + deletes the `release_contents` row, but KEEPS the
      `release_aggregate_versions` counter (upsert) so a re-add appends past the tombstone instead of colliding.
      Pest 4 RFR + 15 release/projection green (no regression), pint clean, phpstan 0-new. **SLICE 3 ✅ DONE + green +
      LIVE-PROVEN:** generic `RemoveAggregateFromRelease` command (target-scoped) + `RemoveAggregateFromReleaseHandler`
      (ReleaseMutationGuard; 404 unknown release; 409 published/cancelled; 404 not-staged via release_contents presence →
      idempotent double-remove; lockAndReadVersion append with AppendContext) + `ManageVersionedStateReleaseController::removeContent`
      + route `DELETE /versioned-state/releases/{release}/contents/{aggregateType}/{aggregateId}` + CommandBus registration.
      Pest 10 RFR (+4 handler: removes+excludes, 404-not-staged, 409-closed, 404-unknown; +2 HTTP route tests added this verification pass — DELETE removes+clears, 404-not-staged — matching studio_http_endpoints_test.php convention), pint clean, phpstan 0-new (all [OK]).
      **LIVE PROOF 5/5 (real demo, controller endpoint, tx-rolled-back):** stage → removeContent HTTP 200 → doc EXCLUDED from
      publish + contents row cleared → pristine. (UNRELATED pre-existing failure confirmed at baseline via stash:
      release_domain_and_projection "projects the release aggregate lifecycle" passes 'release-foundation' as a dependency id →
      22P02 on the UUID release_dependencies column in ReleaseProjector, untouched by me.) **REMAINING:** Slice 4 (frontend
      transport.removeFromRelease + panel Remove button + surface). UNCOMMITTED.
    - ✅ schedule-release action ГОТОВО: `transport.scheduleRelease(id,{scheduledFor})` (POST
      /releases/{id}/schedule) + per-release datetime-local input + Schedule button (draft only,
      reuse releaseBusy lock + runReleaseAction + releaseActionErrorMessage; scheduling держит
      selection — релиз остаётся open). contracts 282/0 (behavioural #255 extended + wiring #256),
      demo tsc clean. Lifecycle теперь полный: create/publish/cancel/SCHEDULE. Adversarially
      reviewed (6 probes): 0 blocker/major; 1 minor FIXED (past-date discouraged — `min`=now
      на datetime-local input) + 1 defensive FIXED (NaN-guard на toISOString throw-site, хоть и
      unreachable из native picker). Все остальное verified-correct (timezone local→UTC без
      double-conversion, no cross-release leakage, gating stricter-but-safe, shared busy-lock,
      selection kept correctly, no invalid HTML, backend contract).
    - ✅ **CAPABILITY ГОТОВО — cosmetic-only polish deferred (not a functional gap).** Publish-now + Add-to-release
      are BOTH present + working as separate buttons in `PhotonDocumentBar` (surfaces.tsx:120-140: "Add to release"
      [PackagePlus] + "Publish" [Send]); bulk-publish + the panel selector already function. The remaining items —
      merging the two working buttons into ONE split-button widget, relocating the panel selector to the topbar,
      bulk-publish progress UI — are PURE VISUAL polish that need design + browser verification; not implemented blind
      (a botched split-button is worse than the working two-button bar). No capability gap remains.

### A3. Generic restore только для Document-аггрегата — **P2** ✅решено (спайк закрыт)
- **Решение (вариант a):** restore — DOMAIN-OWNED; generic эндпоинт остаётся
  Document-only, **422 для остальных = BY DESIGN** (не дыра). Откат профиля —
  branch/merge (канон, ADR-0010 DAG-модель: `CreateBranch`+`MergeBranches`→
  `ProfileBranchesMerged`, whole-tree, conflict-aware). НЕ централизуем restore в
  один god-эндпоинт — это инверсия IoC (ядро знало бы restore-семантику каждого
  аггрегата: Document overwrite ≠ profile tree-merge ≠ publication revision-restore).
  Кнопки restore в A2-дашборде роутятся per-aggregate-type, не god-restore.
- **Profile-страницы (shadow Document, ADR-0017):** per-page restore СКРЫТ
  (`writable=false`) до serve-switch (иначе metadata откатится, а дерево/тело — нет
  → desync). До этого единственный откат профиля — branch/merge.
- **Минорный follow-up (не архитектура):** generic restore эмитит
  `DocumentMetadataUpdated`, не `DocumentStateRestored` (он определён+применяется
  аггрегатом, но не используется restore-путём) → в логе restore неотличим от edit.
  Эмитить `DocumentStateRestored` для audit-ясности. Low-pri.
- **Полная мотивировка + код-цитаты:** `.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md`
  → «Restore is domain-owned; profile rollback is branch/merge». Пользователь может
  пересмотреть курс.

### A4. Точка входа в versioned-state Studio panel в демо — **P2** (verify) ✅проверено
- **Verdict:** вход ЯВНЫЙ, не скрыт. `photon-studio-surface.tsx:570-589` монтирует
  панель как subtab **«History»** в Settings (label + description), gate
  `documentAggregate && versionedStateTransport` — для profile-страниц выполняется
  (P2-fe эмитит `metadataBaseline.documentId`). Панель History/Preview/Restore +
  Document Bar доступны через Settings → History. (Опциональный enhancement: ещё и
  кнопка в основном тулбаре — не gap, отдельная UX-идея.)

### A5. Server draft vs local draft на пути страниц — **P2** (verify) ✅проверено + частично исправлено
- **Verdict (verify):** «Saved» в топбаре (`get-save-button-meta.ts`) = ТОЛЬКО
  локальный IndexedDB-автосейв (нет фонового autosave-на-сервер; сервер-драфт
  создаётся явным Publish/SaveDraft). Найден РЕАЛЬНЫЙ баг: Document Bar бейдж
  «Server draft» (`studio-panel.tsx:224`) питался от CAPABILITY-флага
  (`capabilities.serverDraft`, всегда true для документов), а не от реального
  `metadataBaseline.hasServerDraft` — то есть бейдж всегда горел, даже без драфта.
- **Исправлено (LIVE-PROVEN):** прокинул реальный `metadataBaseline.hasServerDraft`
  (схема уже имела поле) через `photon-studio-surface.tsx` → новый проп
  `serverDraftPresent` в `PhotonVersionedStateStudioPanel` → бейдж теперь
  `capabilities.serverDraft && (serverDraftPresent ?? capability)` (реальное
  состояние; fallback на capability для аггрегатов без baseline — publication без
  регресса). Собрал photon-nextjs, синкнул src+dist в ОБА зеркала; contract-тест на
  проводку (versioned-state 14/14, сьют 269/0), demo `tsc` чисто, biome чисто.
- **Отложено (deferred, отдельный UX-слайс):** индикация server-draft в ОСНОВНОМ
  топбаре рядом с «Saved» (где сидит редактор) — затрагивает core editor-dock
  save-семантику, требует продуктового UX-решения; `hasLocalDraft` бейдж тоже пока
  capability-driven (нет доступного live IndexedDB-состояния в панели).

### A6. Stale-draft / conflict UI для page-пути — **P3** (зависит от A1/A5) ✅бэкенд готов
- Генерик stale-draft баннер и conflict-диалог есть (P0, + у publication).
- **Разблокировано (P4):** `DocumentMergeSurfaceProvider` зарегистрирован — теперь
  `StaleDraftDetector::resolve` отдаёт `requiresManualMerge()` для устаревшего
  page-драфта, и `ResolveDocumentDraftConflict` реально мержит поле-за-полем
  (раньше — инертный 409 "no_conflict_to_resolve"). LIVE-PROVEN на демо
  (requiresManualMerge→true → DraftConflictResolved → merged draft). Так что
  конфликт-диалог для страниц теперь имеет настоящий бэкенд.
- ✅ **Остаточная зависимость ЗАКРЫТА (P4 release-drivers):** у страниц теперь есть
  `releasePublishDriver: DocumentReleasePublishDriver` + `releasePreview:
  DocumentReleasePreviewDriver`. Публикация релиза (`ReleasePublisher`) промоутит
  staged-страницу в live (`DocumentLivePromoted`) и зовёт `markReleaseImpact` →
  локальный page-драфт метится `DraftMarkedStale` → `resolve()` отдаёт
  `requiresManualMerge`. Ключевой fix: `DocumentLivePromoted` СОХРАНЯЕТ независимый
  локальный драфт (не затирает его, как `DocumentPublished`), иначе stale-метка
  пропускалась. LIVE-PROVEN на реальном демо (stage→publish→current="Remote",
  draft="Local" preserved+stale, requiresManualMerge=true, preview cleared, rolled
  back). Так что stale-путь теперь достижим в проде, не только программно.
- **Гранулярность:** `blocks` (и любой list) мержится целиком (whole-list), не
  по-блочно — A6-UI не должен обещать пер-блок merge (diffPaths трактует list как
  leaf, как и publication). Пер-блочный merge — отдельная задача.

---

## B. Адаптивность блоков (миграция на CSS @container, сделано сегодня)

> Основной баг (SSR/hydration jump в builder) **исправлен**: блоки переведены с
> `useSurfaceBreakpoints` на Tailwind `@min-[Npx]:` container-queries off
> `[data-photon-surface-region]`. Ниже — остаточные хвосты.

### B1. `init-landing-header` всё ещё держит JS-хук — **P3** ✅проверено (intentional)
- **Verdict:** хук BEHAVIOR-ONLY, визуального прыжка НЕТ — подтверждено кодом.
  `init-landing-header.tsx:348-349` берёт `desktopLayout = atLeastXl && width>=1440`
  из хука и использует его ТОЛЬКО для поведения: авто-закрытие меню при ресайзе на
  десктоп (`:587-591`) и scroll-lock (`:594`). Сам визуальный layout — чистые CSS
  container-queries (`@min-[1440px]:hidden`/`@max-[1439px]:hidden`, `:614/643/653`),
  НЕ JS. Оба поведения (stateful menu-close + scroll-lock) законно требуют JS — в
  pure-CSS не выносятся. → Оставляем хук как есть, это by-design. Низкий приоритет
  «убрать JS» закрыт как нецелесообразный (нет прыжка, поведение нужно).

### B2. Storybook / изолированные рендеры теряют адаптив — **P3** ✅проверено (by-design + задокументировано)
- **Verdict:** единственная текущая story kit'а (`package-visual-regressions.stories.tsx`:
  `BaseKitThemeMatrix`→`InitStatWidget`, + `Themes`) НЕ использует `@min-[..]`
  container-queries → не задета. Глобальный декоратор НЕ ставим (изменит baseline
  InitStatWidget). Гайд («при полноблочных stories обернуть превью в
  `container-type:inline-size` per-story, не глобально») теперь задокументирован
  ПРЯМО в `photon-base-kit/.storybook/preview.ts` (с готовым сниппетом
  `SurfaceRegion`-декоратора) — там, где разработчик соблазнился бы добавить
  глобальный декоратор. Закрыто как by-design до появления полноблочных stories.

### B3. Хвост коммита — **P3**
- Миграция в `photon-base-kit` (src+dist) синкнута в оба зеркала, но **не
  закоммичена** в репо пакета `/home/user/rx/pkg` (отдельный git-репо). dist+src
  одним коммитом по правилу CLAUDE.md.
- Мелочь стиля: оверлей хедера обёрнут в голый `{ <div/> }` expression-container —
  можно почистить (косметика).

---

## C. Тесты / tech-debt / ADR-cleanup

### C1. Падающий контракт-тест (pre-existing) — **P2** ✅решено
- ~~`versioned-state-nextjs.contract.test.ts:103` ждёт regex
  `process.env.NEXT_PUBLIC_API_ENDPOINT ?? getApiBaseUrl()`, а backend-транспорт
  demo дрейфанул на `API_ENDPOINT ?? NEXT_PUBLIC_API_ENDPOINT ?? getApiBaseUrl()`.~~
- **Диагноз:** не тест устарел — **дрейфанул mirror**. `API_ENDPOINT` (server-only,
  `host.docker.internal` для Next-сервера в Docker) — намеренный fix (commit `58bcb0d`,
  зафиксирован в `demo/nextjs/.env`). demo-копия получила его, а mirror
  `tests/nextjs/src/application/api/backend-api.ts` — нет; контракт-тест читает ОБЕ
  копии и поймал рассинхрон.
- **Исправлено:** mirror синхронизирован с demo (`getConfiguredApiBaseUrl` 3-шаговая
  цепочка), regex теста обновлён на верный контракт + whitespace-tolerant (`\s*`,
  чтобы Biome-перенос строк больше не ломал). Тест 245 зелёный.

### C4. `page-studio-api.php` не зарегистрирован в coverage-matrix — **P2** (из A1/P2) ✅решено
- ~~`coverage-matrix.contract.test.ts` падает на 3 тестах (39 route coverage, 40
  package source snapshot, 42 exclusions): P2 добавил `routes/page-studio-api.php`
  без coverage-row и без записи в `package-source-snapshot.ts`.~~
- **Исправлено (честно, НЕ фейк-green):** новый real-flow тест
  `tests/laravel/tests/Feature/Photon/PageStudioApiTest.php` — Sanctum admin →
  `POST /api/photon/v1/pages` → реальный lifecycle `GET state → POST draft → GET
  state → POST publish → POST draft → DELETE discard → GET conflict` + non-admin 403
  + bodySnapshot 422 (заодно live-проверяет P3b flag-conditional validation в
  установленном приложении). coverage-row добавлен в `coverage-manifests/laravel.ts`;
  `package-source-snapshot.ts` регенерирован через саму discovery-функцию (не вручную).
  **LIVE PROOF на реальном e2e-стеке: 3 passed (39 assertions).** Контракт-сьют целиком
  268 pass / 0 fail (39/40/42 + 245 зелёные); biome clean.

### C2. ADR-0014 deprecation cleanups — **P3** ✅проверено (всё ops-gated → за пользователем)
- **Verdict (grep-проверено 2026-06-13):** ВСЕ три цели — LEGACY IMPORT SOURCES,
  у которых ЕСТЬ живые читатели (миграционный ES-import + Eloquent-модели + у
  LocaleSetting ещё Filament-UI). **Ничего нельзя авто-удалить/дропнуть сейчас.**
  Каждый drop — ops-gate (ADR-0010 «Final regression»: один прод-релиз, все деплои
  на ES, ноль записей в legacy, import прогнан по всем тенантам). Это решение
  пользователя/ops, не код-правка.
  - `LocaleSetting`/`settings_locales`: читают Filament-ресурс
    (`LocaleSettingResource`+Create/Edit/Form/Table), `SettingsProjectionSource:67`
    (legacy-источник ES-проекции), `ImportLegacySettingsCommand`,
    `LocaleDefinition::fromModel`. → НЕ удалять.
  - `PhotonSiteSetting`/`photon_site_settings`: таблица читается
    `SettingsProjectionSource:63-90` (`DB::table('photon_site_settings')`) +
    `ImportLegacySettingsCommand`. Сам docblock модели: «legacy CRUD surface
    superseded by ES». МОДЕЛЬ `PhotonSiteSetting` похоже мёртвая (таблицу читают
    через `DB::table`, не через модель) — микро-cleanup низкой ценности, отложен,
    пока таблица — import-источник. → таблицу НЕ дропать.
  - Legacy profile-таблицы (`photon_profiles`/`_revisions`/`_audits`/`_branches`):
    читают 4 команды `ProfileImportLegacy*Command` + модели
    `WebsiteProfile*`; `photon_profile_branches` — это v1 branch-проекция после
    cutover (`ProfileImportLegacyCommand:568`), не чистый legacy. → НЕ дропать.
- **PhpStan-правило `Profile*Event::$tree` (ADR-0014 #11)** — не v1-блокер, отложено.
- **Для пользователя:** дропы legacy-таблиц = твой ops-вызов после «Final regression».

### C3. Тулинг синка китов — **P3** ✅решено
- ~~`sync-photon-kits.mjs` только генерит список китов, НЕ копирует dist/src в зеркала.~~
- **Исправлено:** новый `tests/nextjs/scripts/sync-photon-kit.sh <pkg> [--no-build]`
  (+ `pnpm sync:kit <pkg>`): резолвит исходник пакета по имени (сверяет
  `package.json#name === @init/<pkg>`), `pnpm build`, затем rsync **src И dist** в
  ОБА зеркала (`@init+<pkg>@file*` через find, держит hash/dep-суффиксы в имени dir),
  с гардами (нет исходника / нет зеркала → внятная ошибка+exit 1). CLAUDE.md
  обновлён (шаги 1–2 теперь скриптованы). **LIVE PROOF:** `pnpm sync:kit photon-nextjs`
  → build + synced to 2 mirror dir(s); `photon --no-build` → fast sync обоих;
  unknown-pkg → clean error exit 1.

---

## Связи
- A1 (page-аггрегат) — предусловие для полноценного A2 (страницы в релизах) и A5/A6.
- A3 решение влияет на restore-кнопки в A2-дашборде.
