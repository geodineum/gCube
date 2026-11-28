# gCube — Integration Contract

**Role:** WordPress child theme (composer package `geodineum/gcube-theme`) providing 3D cube visual identity and cube-specific features (glass box, PWA, analytics, face management) on top of the **gTemplate** parent theme and the **gCore** framework. gCube owns the cube surface and its content sync; ecosystem infrastructure (config, REST base, CLI base, gNode connectivity) is inherited from gTemplate or delegated to gCore.

---

## 1. PROVIDES

Interfaces other components may rely on.

### 1.1 WP-CLI command — `wp gcube viewkey`
Cube-only ViewKey command.
```
wp gcube viewkey [--regenerate] [--copy]
```
`--copy` prints only the viewkey. `--regenerate` writes a new viewkey into `wp-config-geodineum.yaml` (site root) or, if absent, `registration.local.yaml` (theme dir). Registration, config and AIO commands live in `wp gtemplate`.
Evidence: `inc/cli/class-gcube-cli.php`; `inc/cli/commands/utilities.php`

### 1.2 REST endpoint — `POST /gcube/v1/sync-face-mapping`
Triggers synchronization of the cube face mapping to ValKey.
- **Auth:** requires `manage_options` capability.
- Evidence: `inc/rest/resources/sync.php`
- **Response (200):** `{ "success": bool, "message": string, "site_id": string }`
- **Response (500):** `{ "success": false, "message": string }`
- Evidence: `inc/rest/resources/sync.php`

Additional cube cache/bundle endpoints (all `permission_callback` = `manage_options`):
- **`GET /gcube/v1/cache/stats`** — 200 with the gNode-Client cache statistics array. Evidence: `inc/integrations/features/keybased.php`
- **`POST /gcube/v1/cache/invalidate`** — optional body param `pattern`; 200 `{ "invalidated": int, "pattern": string }` (`pattern` echoes `all` when omitted). Evidence: `inc/integrations/features/keybased.php`
- **`POST /gcube/v1/bundle/invalidate`** — 200 `{ "success": true, "message": string }`; 500 with `success: false` on failure. Evidence: `inc/integrations/features/keybased.php`

Face-mapping sync runs on `customize_save_after`, on `update_option_theme_mods_<stylesheet>`, and at most hourly on frontend `init` (transient `gcube_face_mapping_sync_{site_id}`, single event `gcube_async_face_mapping_sync`). Evidence: `inc/rendering/content-sync.php`; `inc/rest/resources/sync.php`

### 1.3 Face mapping persistence — ValKey key `{site_id}:gnode:face_mapping`
gCube writes the cube's face mapping as a JSON-encoded ValKey STRING via gNode-Client.
```
gNodeClient::fcall('GNODE_CACHE_SET', [], [$key, $json, $ttl, $site_id])
  where $key = '{' . $site_id . '}:gnode:face_mapping'
```
- Literal braces `{…}` are intentional (ValKey cluster hash-tag).
- JSON encoded with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`.
- `ttl` is passed as 0, which `GNODE_CACHE_SET` turns into the gNode default of 3600 s; the key is re-written by the hourly sync above.
- Evidence: `inc/rendering/content-sync.php`

### 1.4 Customizer settings schema
WordPress **theme mods**, resolved through `gcube_mod()`/`gcube_face_mod()` with the defaults in `gcube_customizer_defaults()`; for `N` in `1..6` (customizer numbering; DOM face ids 0–5 are translated by `gcube_face_mod()`):
```
per face:  cube_face_N_{source,content_id,title,show_title,enabled,category_filter,
           posts_per_page,custom_html,
           bg_type,bg_color,bg_image,bg_position,bg_size,
           grad_type,grad_direction,grad_animate,grad_color1..4,
           interior_enabled,interior_type,interior_color,interior_image,
           interior_grad1,interior_grad2}
nav:       nav_button_N_{enabled,label,target_face,template,slug}
           nav_button_{style,padding,margin,font_size,border_style,border_width,
           border_radius,min_width,max_height,bg_color,text_color,hover_bg_color,
           hover_text_color,border_color}, nav_wrapper_width
colours:   gcube_bg_style, grad_color1..4, color_border, color_highlight, color_hover,
           color_background_button, color_text_button
geometry:  perspective_scene, perspective_origin_scene, default_cubeheight,
           default_cubewidth, semi_transparant, cube_four_bg_image, cube_four_bg_size
glass box: cube_splat_{url,flip,spin,credit,credit_url}
pwa:       enable_pwa (default 0), pwa_icon_192, pwa_icon_512, pwa_short_name,
           pwa_background_color, pwa_theme_color, pwa_install_banner
```
Evidence: `inc/customizer/schema.php` (`gcube_customizer_defaults()`); `inc/rendering/content-sync.php`

### 1.5 Admin analytics dashboard
`wp-admin` submenu mounted under `gcore-dashboard`; page asset enqueues are gated on the hook suffix returned by `add_submenu_page()`. Requires the `AnalyticsManager` service from gCore. Submenu slug `gcube-analytics`; a second submenu `gcube-cache` ("Cache Stats") renders the cache statistics.
Evidence: `inc/admin/analytics.php`; `inc/integrations/features/keybased.php`

### 1.6 PWA routes
Rewrite rules `/sw.js`, `/manifest.json`, `/manifest.webmanifest` (query var `gcube_pwa_file`). Served only when the Chapter-2 `gcore-manifest` extension is present (`gcube_manifest_available()`) **and** theme mod `enable_pwa` is on; otherwise `/manifest.json` is 404 and `/sw.js` is a self-unregistering worker.
Evidence: `inc/assets/pwa-rewrite.php`

### 1.7 Glass box
When `cube_splat_url` is set: module `assets/js/splat-box.js` is enqueued, config is printed as JSON in `<script id="gcube-splat-box">` (`url, flip, spin, credit, creditUrl`), and gCube extends the parent filters `gtemplate_csp_script_src` (`'wasm-unsafe-eval'`) and `gtemplate_csp_worker_src` (`'self'`, `data:`, `blob:`). `upload_mimes` / `wp_check_filetype_and_ext` accept `.splat .spz .ksplat .ply` for users who can `upload_files`. Vendored renderer libraries: `assets/lib/three`, `assets/lib/spark`.
Evidence: `inc/assets/enqueue.php`

### 1.8 Constants and packaging
Constants: `GCUBE_VERSION`, `GCUBE_DEBUG`, `GCUBE_FREE_TIER` (defined, read by nothing), `GCUBE_DIR`, `GCUBE_URI`, `GCUBE_INC_DIR`. No environment variables are read. `geodeploy.yaml` runs `scripts/build-css.sh` when `assets/css/**` changes, producing the gitignored `gcube.built.css` (served when present, else `main.css`), and registers the CLI handler `geodineum gcube contract` (`scripts/cli/gcube-contract.sh`). Site config priority: `wp-config-geodineum.yaml` > `registration.local.yaml` > `registration.yaml`.
Evidence: `inc/bootstrap/constants.php`; `geodeploy.yaml`

---

## 2. CONSUMES / REQUIRES

What gCube needs, and from which component.

| Requirement | From | Expected form | Evidence |
|---|---|---|---|
| **gTemplate parent theme** | gTemplate | Child-theme relationship `Template: gtemplate` in `style.css` | `style.css` |
| **gCore framework** | gCore | Service locator singleton `$gCore` (WP global) with `getService(name)` returning managers implementing `ModuleInterface` | `inc/rendering/content-sync.php` |
| **gNode-Client** | gCore (provides client) | `$gCore->getService('gnode_client')`; methods: `registerTemplate`, `templateFragment`, `renderTemplate`, `fcall(luaName,keys,args)`, `manifestSet`, `assetStore`, `getBundled`, `getBundle`, `luaSet`, `luaDel`, `invalidateBundle`, `invalidateCache`, `getCacheStats`, `getNavigationMenu`, `getPostsList`, `getSiteMetadata` | `inc/rendering/content-sync.php`; `inc/integrations/features/keybased.php` |
| **gCore services** | gCore | `Cache` (page-variable caches and registration locks), `AssetManager` (optional: `syncFaceMapping()` when the site has one), `AnalyticsManager` | `inc/rendering/content-sync.php`; `inc/admin/analytics.php` |
| **Parent helper functions** | gTemplate | `gtemplate_gnode()`, `gtemplate_gnode_keybased()` → gNode-Client instances; `gtemplate_get_site_id()` → site ID string; `gtemplate_sanitize_option` (customizer sanitizer) | `inc/rendering/content-sync.php` |
| **ValKey stream** `{site_id}:gnode:unified:{environment}` | ValKey (via gNode-Client) | XREAD/XADD command/response stream; used internally by gNode-Client, **not directly accessed by gCube** | gNode-Client internals (gCore); no direct reference in gCube code |
| **ValKey key** `{site_id}:gnode:face_mapping` | ValKey (written by gCube) | JSON face-mapping structure (see §4.1) | `inc/rendering/content-sync.php` |

**Hard dependency note:** Activating gCube without gTemplate as the parent theme causes a fatal error — the `gtemplate_*` helpers above are required and not vendored.

---

## 3. CROSS-DEPENDENCY FLOW

```
gCube → gTemplate (parent) → gCore        inherits operational infrastructure; calls gtemplate_* helpers
gCube → gCore.getService('gnode_client')  obtains gNode-Client for ValKey ops
gCube → gNode-Client → ValKey             writes face_mapping JSON for daemon's bundle builder
gCube → gTemplate REST (contact-form face)  form posts go to the parent's endpoint; the comms/email wire is gTemplate-owned
gCube → gNode daemon (via gNode-Client)   registerTemplate() → daemon renders Tera templates
gCube ← gNode daemon (via bundle)         daemon reads face_mapping, builds bundle; gCube reads via getBundled()
```

---

## 4. WIRE FORMATS & STREAM KEYS

### 4.1 `{site_id}:gnode:face_mapping` — ValKey STRING (JSON)
Written by gCube; read by the gNode daemon's bundle builder.

| Field | Type | Req | Notes |
|---|---|---|---|
| `site_id` | string | yes | scalar |
| `faces` | array of Face | yes | see §5 Face |
| `metadata` | object | yes | `{site_name, site_url, description, theme_version, synced_at:int}` |
| `navigation` | object | yes | |
| `posts` | array | yes | |

Evidence: `inc/rendering/content-sync.php`

### 4.2 FCALL — `GNODE_CACHE_SET`
RESP form: function name + empty key list + args `[key (string), value (JSON string), ttl (int; 0 = the gNode default of 3600 s, not "no expiry"), site_id (string)]`. gCube treats any result other than `false`/`null` as success.
Key is passed **brace-literal**: `"{".$site_id."}:gnode:face_mapping"`. The consumer Lua `build_key` (gNode `gnode_cache.lua`, Case 1) returns an already-braced key unchanged.
Evidence: `inc/rendering/content-sync.php`

### 4.3 Outbound comms — parent-owned (not a gCube wire)
gCube no longer writes the `{site_id}:gnode:comms:{environment}` stream: no `CommsManager`/`queueCommsMessage` references remain in gCube code (removed together with the duplicate email-to-post bridge). The contact-form face ships markup only (`templates/faces/contact-form.tera`); submissions go to the parent gTemplate endpoint, whose contract documents the comms message wire.
Evidence: `grep -r "Comms\|comms" inc/ functions.php` → no matches; `templates/faces/contact-form.tera`

### 4.4 Customizer setting names
`cube_face_N_source`, `cube_face_N_content_id`, `cube_face_N_title`, `cube_face_N_enabled`, `cube_face_N_category_filter` for `N = 1..6`, stored as WordPress **theme mods** and read via `gcube_mod()`/`gcube_face_mod()` (see §1.4).
Evidence: `inc/customizer/schema.php`; `inc/rendering/content-sync.php`

### 4.5 REST sync response
See §1.2.

---

## 5. PUBLIC TYPES

**Face**
```
{
  id: int (0-5),
  label: string,
  source: string  (glass|glass_page|glass_custom|demo|page|post|posts|custom),
  enabled: bool,
  position: string (top|front|right|back|left|bottom),
  css_class: string (one|two|three|four|five|six),
  content_id?: int,
  template_id?: string,
  html?: string,
  category_filter?: string,   // source posts
  posts_per_page?: int,       // source posts
  css: string|null,
  js: null
}
```

**FaceMapping**
```
{
  site_id: string,
  faces: Face[],
  metadata: { site_name, site_url, description, theme_version: string, synced_at: int },
  navigation: object,
  posts: array
}
```

**Manifest**
```
{ layout: string, type: string, version: string,
  slots: [{id, asset_key, type}],
  sections: { navigation, meta },
  build_options: { compress: bool, ttl: int } }
```

**Bundle** (from keybased integration)
```
{ faces: [{ id: int, html: string, css?: string, js?: string }], posts, navigation, metadata, built_at, version }
```
Built by the gNode daemon (`FaceData` in `asset_builder.rs`); gCube reads it through `getBundled()`/`getBundle()`.
```
```

---

## 6. EXAMPLE — sync face mapping

```bash
# Trigger a face-mapping sync via REST (requires manage_options auth).
curl -X POST https://site.example/wp-json/gcube/v1/sync-face-mapping \
  -H "X-WP-Nonce: <wp_rest_nonce>" \
  --cookie "<authenticated wp cookies>"
# 200 -> {"success":true,"message":"...","site_id":"site.example"}
```

Internally this builds the FaceMapping JSON and calls:
```php
$key = '{' . $site_id . '}:gnode:face_mapping';
$json = wp_json_encode($mapping, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$client->fcall('GNODE_CACHE_SET', [], [$key, $json, $ttl, $site_id]);
```

---

## 7. ADHERENCE — known cross-component notes

- **ADHERES (face_mapping key):** gCube writes the brace-literal key `"{".$site_id."}:gnode:face_mapping"` (`content-sync.php`). gNode `GNODE_CACHE_SET` `build_key` Case 1 (`gnode_cache.lua`) returns the already-braced key unchanged → correct final key `{site_id}:gnode:face_mapping`.
- **LATENT DRIFT (low):** a child theme may write the *same* artifact key **unbraced**; `build_key` Case 2 (`gnode_cache.lua`) normalizes it to the identical key. Harmless today because both spellings go through `GNODE_CACHE_SET`, but they rely on consumer leniency — any future write via raw `XADD`/`SET` (bypassing `build_key`) would split the keyspace and orphan one theme's bundle.
- **Comms is parent-owned:** gCube emits no comms messages itself (see §4.3); the comms wire adherence notes live with gTemplate / Geodineum-COMMS.
- **ACL note:** gCube's write surface, all through gNode-Client: the `{site_id}:gnode:face_mapping` STRING (`GNODE_CACHE_SET`); DEL of `{site_id}:gnode:bundle:full` and PUBLISH to `{site_id}:events:invalidate` = `{event: "bundle_invalidated", reason, timestamp, rebuild_priority}` (gNode-Client `invalidateBundle()`, called after each face-mapping sync, on `save_post` and on theme-option updates); custom bundle keys `{site_id}:gnode:bundle:{key}` (`luaSet`/`luaDel`); nav manifests `nav:{slug}` and assets `wp_{post_type}_{id}` / `wp_term_{id}` (`manifestSet`/`assetStore`); Tera templates `wp_page_{id}` and the direct face, fragment and component templates (`registerTemplate`); cache invalidation `invalidateCache('cache:*')`; lock/cache entries through the `Cache` service. An operator scoping a ValKey ACL must grant these. gCube does **not** write `{site_id}:config:*` (owned by gTemplate `inc/integrations/gnode/config.php`); all persistence flows through gCore's service layer (no raw Redis/ValKey wire).

---

## 8. LIMITATIONS (contract-relevant)

- **No template deletion:** gCube never deletes templates on page delete (gNode-Client `deleteTemplate()` exists but is unused); orphaned templates persist in the daemon (`content-sync.php`).
- **Synchronous registration:** `registerTemplate()` blocks on the daemon; page saves may time out (mitigated by `wp_schedule_single_event()` deferral).
- **Non-atomic sync:** `fcall()` face_mapping write has no transaction/rollback; a mid-sync crash can leave a partially-written key.
- **No REST nonce enforcement:** `POST /gcube/v1/sync-face-mapping` does not explicitly validate a nonce; it relies on WordPress's standard REST auth (`manage_options`).
- **Unversioned bundle keys:** `{site_id}:gnode:bundle:{key}` has no version suffix; structural changes can leave incompatible cached bundles.
- **Hard gTemplate dependency:** requires `gtemplate_get_site_id()`, `gtemplate_gnode()`, `gtemplate_gnode_keybased()` from the parent.
- **i18n:** strings use text domain `gcube` (the cache page uses `gcore`); no `.pot` or `languages/` directory ships.
- **Free tier:** `GCUBE_FREE_TIER` is defined but nothing reads it; there is no transient/PHP-render fallback.
- **Helpers in `keybased.php`:** `gcube_get_face_from_bundle()` reads `face_id`/`content_html`, which the daemon bundle does not carry (see §5 Bundle); nothing in gCube calls it.
- **Face-mapping expiry:** an idle site (no frontend request for over an hour) can lose `{site_id}:gnode:face_mapping` until the next sync.
