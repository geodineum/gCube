# gCube :: CONTRACT primer (SCN)

> one-line: SCN primer — TRUTH = code on disk; this file is a point-in-time compression. Companion: CONTRACT.md (authoritative).

## ::ROLE
gCube = WordPress **child theme** = cube visual identity (3D 6-face geometry) + cube-only features (PWA, analytics, face mgmt) layered on **gTemplate** (parent) over **gCore** (framework). gNode=Sun, ValKey=backend. Stateless/state-aware: all persistent state → ValKey or WP options, never class properties. Owns ONLY cube surface; everything ecosystem-wide is inherited (gTemplate) or delegated (gCore). Composer pkg `geodineum/gcube-theme`.

## ::ANCHOR
- CLI `wp gcube viewkey [--regenerate] [--copy]` (--copy prints key only; regenerate writes wp-config-geodineum.yaml else registration.local.yaml) → `inc/cli/class-gcube-cli.php`
- REST `POST /gcube/v1/sync-face-mapping` (cap `manage_options`) → `inc/rest/resources/sync.php`; resp `{success,message,site_id}`
- REST `GET /gcube/v1/cache/stats` (stats array) | `POST /gcube/v1/cache/invalidate` (body `pattern`; resp `{invalidated,pattern}`, pattern default all) | `POST /gcube/v1/bundle/invalidate` (resp `{success,message}`, 500 on failure) — all cap `manage_options` → `inc/integrations/features/keybased.php`
- fcall `GNODE_CACHE_SET [] [$key,$json,$ttl,$site_id]`, `$key="{".$site_id."}:gnode:face_mapping"` → `inc/rendering/content-sync.php`; json flags `JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`; sync on customize_save_after, theme-mods update, ≤hourly frontend init (transient `gcube_face_mapping_sync_{site_id}`)
- customizer IDs (theme mods; full list in CONTRACT.md §1.4): per face `cube_face_N_{source,content_id,title,show_title,enabled,category_filter,posts_per_page,custom_html,bg_*,grad_*,interior_*}` N=1..6; `nav_button_N_{enabled,label,target_face,template,slug}` + `nav_button_*` style; colours/geometry (`gcube_bg_style`,`grad_color1-4`,`perspective_scene`,`default_cubeheight/width`,…); glass box `cube_splat_{url,flip,spin,credit,credit_url}`; PWA `enable_pwa`(0),`pwa_{icon_192,icon_512,short_name,background_color,theme_color,install_banner}`; THEME MODS via `gcube_mod()/gcube_face_mod()` (DOM face 0-5 → setting 1-6) → `inc/customizer/schema.php`; content-sync.php
- admin submenus under `gcore-dashboard`: `gcube-analytics`, `gcube-cache` (Cache Stats); enqueues gated on `add_submenu_page()` hook suffix, needs `AnalyticsManager` → `inc/admin/analytics.php`
- parent helpers `gtemplate_gnode() | gtemplate_gnode_keybased() | gtemplate_get_site_id()` → content-sync.php
- keybased integration → `inc/integrations/features/keybased.php`
- PWA routes `/sw.js`, `/manifest.json`, `/manifest.webmanifest` (query var `gcube_pwa_file`) → `inc/assets/pwa-rewrite.php`
- glass box (`cube_splat_url` set): module `assets/js/splat-box.js`, JSON `<script id="gcube-splat-box">{url,flip,spin,credit,creditUrl}`, parent filters `gtemplate_csp_script_src` (`'wasm-unsafe-eval'`) + `gtemplate_csp_worker_src`, upload mimes splat/spz/ksplat/ply, vendored `assets/lib/{three,spark}` → `inc/assets/enqueue.php`
- consts `GCUBE_VERSION|GCUBE_DEBUG|GCUBE_FREE_TIER(unread)|GCUBE_DIR|GCUBE_URI|GCUBE_INC_DIR`; no env vars; geodeploy.yaml: `scripts/build-css.sh` → gitignored `gcube.built.css`, CLI `geodineum gcube contract`; config priority wp-config-geodineum.yaml > registration.local.yaml > registration.yaml

## ::ARCHITECTURE
PHP (`inc/`). **No PSR-4** — explicit `require_once` via 8-phase bootstrap (`inc/bootstrap/autoload.php`). Dep `geodineum/gcore` (composer). Modules: (1) Bootstrap [constants, autoload] (2) Assets [CSS/JS enqueue (built-bundle-or-main.css), PWA manifest/sw rewrite gated on TWO conditions — Chapter-2 `gcore-manifest` ext present (`gcube_manifest_available()`, false under inert Ch.1 stub) AND `enable_pwa` default OFF; inert in base Ch.1] (3) Rendering [face content sources incl. glass, template sync, content-sync→ValKey] (4) Integrations [bundle-manifest nav sync, keybased cache — email→post is parent-owned, child copy deleted] (5) REST [sync-face-mapping] (6) Admin [analytics] (7) CLI [viewkey only] (8) Customizer [schema (canonical IDs+defaults), face controls, CSS out — sanitization parent-side `gtemplate_sanitize_option`]. Design: ALL gNode/ValKey ops route through `$gCore->getService()` — never direct client instantiation, never raw Redis/ValKey. Daemon comms via (a) `registerTemplate()` Tera sync (b) `fcall('GNODE_CACHE_SET')` face_mapping persist (c) `manifestSet/assetStore` bundle build. Philosophy: single-responsibility (cube-only); zero parent duplication (e.g. `wp gcube register`→`wp gtemplate register`); platform-aware (gCore auto-detect env+site_id → multi-tenant, no hardcoding); transparent abstraction (gCore service layer respects ACL, enables backend swap).

## ::IO
INPUTS:
- read gCore svc locator `$gCore->getService(name)` → managers (ModuleInterface)
- read gNode-Client via `getService('gnode_client')`
- read parent helpers `gtemplate_*` (site_id, client instances)
- read customizer THEME MODS `cube_face_N_*` via `gcube_mod/gcube_face_mod` (canonical defaults in schema.php)
- read bundle cache `getBundled(key)` ← daemon-built from face_mapping
- read env+site_id ← gCore auto-detect (WP_ENVIRONMENT_TYPE | domain); `registration.yaml`
OUTPUTS:
- write ValKey STRING `{site_id}:gnode:face_mapping` = JSON{site_id, faces[], metadata{site_name,site_url,description,theme_version,synced_at}, navigation{}, posts[]} via `fcall(GNODE_CACHE_SET,[],[key,json,ttl,site_id])`
- DEL `{site_id}:gnode:bundle:full` + PUBLISH `{site_id}:events:invalidate` = JSON{event:bundle_invalidated,reason,timestamp,rebuild_priority} via gNode-Client `invalidateBundle()` (after each face_mapping sync, on save_post, on theme-option update) (ACL must grant)
- write bundle keys `{site_id}:gnode:bundle:{key}` (luaSet/luaDel); nav manifests `nav:{slug}`, assets `wp_{post_type}_{id}`/`wp_term_{id}` (manifestSet/assetStore); templates `wp_page_{id}` + direct face/fragment/component templates (registerTemplate); `invalidateCache('cache:*')`; Cache-service lock/page-var entries
- write theme mods (customizer)
- register Tera templates via `registerTemplate(id,content)`
- emit `manifestSet/assetStore` for bundle building
- REST JSON `{success,message,site_id}`
NON-OUTPUT: comms STREAM `{site_id}:gnode:comms:{env}` — parent-owned; zero CommsManager/queueCommsMessage refs in gCube; contact-form face = markup only, posts to gTemplate endpoint.
WIRE: face_mapping key brace-literal `{`+site_id+`}` (cluster hash-tag); fcall ttl=0→gNode default 3600 s (NOT no-expiry; key refreshed by ≤hourly sync).

## ::CONTRACT
PROVIDES:
- `wp gcube viewkey [--regenerate]`
- REST `POST /gcube/v1/sync-face-mapping` + `GET /gcube/v1/cache/stats` + `POST /gcube/v1/cache/invalidate` + `POST /gcube/v1/bundle/invalidate` (all manage_options)
- ValKey `{site_id}:gnode:face_mapping` (FaceMapping JSON)
- customizer schema `cube_face_N_*` N=1..6 (theme mods, `gcube_mod/gcube_face_mod`)
- admin analytics panel (under gcore-dashboard)
CONSUMES:
- gTemplate: parent theme (`style.css Template: gtemplate`), helpers `gtemplate_*`, sanitizer `gtemplate_sanitize_option`, contact-form/email endpoint — HARD dep (fatal if absent)
- gCore: `$gCore` svc locator, `gnode_client` svc {registerTemplate, templateFragment, renderTemplate, fcall, manifestSet, assetStore, getBundled, getBundle, luaSet, luaDel, invalidateBundle, invalidateCache, getCacheStats, getNavigationMenu, getPostsList, getSiteMetadata}, `AnalyticsManager`, `Cache`, `AssetManager` (optional, `syncFaceMapping`)
- ValKey (via client): face_mapping key (write), `{site_id}:gnode:unified:{environment}` stream (indirect, NOT direct), bundle cache (read)

## ::USECASES
- deploy 3D cube WP site (gCube+gTemplate identity + gCore+daemon accel)
- multi-tenant: one theme → many sites, per-site auto-detect site_id/env/creds, face_mapping per `{site_id}`
- offline PWA: Chapter-2-gated — requires BOTH Chapter-2 `gcore-manifest` ext (`gcube_manifest_available()`, false under inert Ch.1 stub) AND OPT-IN `enable_pwa` theme mod (default OFF); inert in base Ch.1; disabled → self-unregistering sw.js; runtime-rewritten manifest.json + sw.js; manifest URLs exempt non-prod gate
- face analytics: AnalyticsManager visitor-journey, hashed identifiers
- bundle render: sync face_mapping → daemon builds compressed HTML bundle → `getBundled()`
- CSS3 GPU cube transforms (will-change, backface-visibility, contain)
- glass box: Gaussian splat rendered inside the cube when `cube_splat_url` set

## ::LIMITATIONS
- gCube never deletes templates on page delete (gNode-Client `deleteTemplate()` exists, unused) — orphaned templates persist (content-sync.php)
- `registerTemplate()` SYNCHRONOUS/blocking — page-save timeout risk; mitigated `wp_schedule_single_event()`
- face_mapping sync NON-ATOMIC — no txn/rollback on fcall() fail; partial write possible on crash
- REST sync has NO explicit nonce check — relies on WP standard REST auth (manage_options)
- bundle key `{site_id}:gnode:bundle:{key}` UNVERSIONED — schema change → incompatible stale bundles
- `GCUBE_FREE_TIER` defined, read by nothing — no free-tier fallback
- NO circular-dependency guard (face→page→template→face = infinite recursion possible)
- i18n: text domain `gcube` (cache page `gcore`); no .pot/languages dir
- per-site manifest only — no shared/global manifest for multisite
- `gcube_get_face_from_bundle()` reads `face_id`/`content_html`, absent from daemon bundle `{id,html,css,js}`; unused
- idle site >1 h can lose face_mapping key until next sync (ttl 3600)
- HARD gTemplate helper dependency — no parent ⇒ fatal

## ::GRAPH
DEPENDS_ON: gTemplate (parent theme, helpers, configloader alias, sanitizers, contact-form endpoint) · gCore (svc locator, gnode_client, Analytics/Cache managers) · ValKey (face_mapping, bundle) · gNode daemon (Tera render, bundle build — indirect via client)
PROVIDES_TO: WordPress (child theme + REST + filter + WP-CLI + customizer + admin panel) · gNode daemon (face_mapping JSON to bundle-build)
ADHERES_TO: GNODE_CACHE_SET build_key contract of gNode (gnode_cache.lua) · FCALL allowlist `^(GNODE|GCUBE|COMMS|GC|GCORE_MGR_(CONFIG|SECRETS))_[A-Z0-9_]+$` of gNode-Client
ISOLATED_FROM: `{site_id}:config:*` keyspace (owned by gTemplate config.php) · `{site_id}:gnode:comms:{env}` stream (parent-owned; child email-to-post bridge deleted) · `{site_id}:gnode:unified:{env}` stream (client-internal, gCube never touches directly) · direct Redis/ValKey wire (always via gCore svc layer)

## ::LATENT
- "child theme over gTemplate over gCore; cube identity only; everything else inherited/delegated"
- "face_mapping JSON → {site_id}:gnode:face_mapping via fcall GNODE_CACHE_SET, brace-literal key, daemon builds bundle"
- "all ValKey through gCore service locator $gCore->getService('gnode_client') — never direct, ACL-respecting"
- "braced (gCube) vs unbraced (other child themes) face_mapping key both normalized by build_key — latent drift, low severity"
- "customizer = theme mods cube_face_N_* keyed 1..6; gcube_face_mod translates DOM face 0-5; schema.php single source of defaults"
- "comms/email wire is parent-owned; gCube ships contact-form markup only, zero CommsManager refs"
- "synchronous registerTemplate blocks; templates never deleted; non-atomic fcall sync"
- "8-phase require_once bootstrap, no PSR-4; inc/"
- "auto-detect site_id+env from domain"
