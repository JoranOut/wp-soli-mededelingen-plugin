# wp-soli-mededelingen-plugin

Members-only announcements (mededelingen) post type for Soli sites.

## Purpose

1. **Post type** — registers `soli_mededeling` (rewrite slug `mededelingen`), a plain
   CPT with title, editor, excerpt, featured image and revisions. No custom tables.
2. **Members-only visibility** — only users with `read_soli_mededelingen` (or the
   editing capability) see a mededeling, on any surface. Logged-out visitors and
   logged-in users whose role lacks the capability see nothing.
3. **Query Loop integration** — `show_in_rest` plus a preconfigured "Mededelingen"
   variation of `core/query`, so editors drop the latest announcements on any page.

## Architecture

```
wp-soli-mededelingen-plugin.php     constants, textdomain, GitHub updater
├── includes/
│   ├── class-soli-mededelingen-capabilities.php # read/edit caps, upgrade routine
│   ├── class-soli-mededelingen-post-type.php    # CPT + editor script enqueue
│   └── class-soli-mededelingen-visibility.php   # all hiding from non-members
└── src/index.js  →  build/index.js             # core/query block variation
```

## Capabilities

| Capability | Granted to | Purpose |
|---|---|---|
| `read_soli_mededelingen` | roles from the `soli_mededelingen_reader_roles` filter, default subscriber, contributor, author, editor, administrator | being a member |
| `edit_soli_mededelingen` and the other `*_soli_mededelingen` caps (`capability_type` `soli_mededeling`/`soli_mededelingen`, `map_meta_cap`) | editor, administrator | writing and publishing |

`Capabilities::sync()` grants them. It runs on activation and from `admin_init`
when `soli_mededelingen_db_version` is older than the plugin version or the
filtered role list differs from `soli_mededelingen_reader_roles` (the option).
Narrowing the filter removes the read cap from the dropped roles on the next
admin page load. `uninstall.php` removes every cap and both options.
`Capabilities::current_user_can_read()` is the one access check; it also lets
anyone with `edit_soli_mededelingen` through.

## Visibility policy (authoritative)

All decisions live in `Visibility` (`includes/class-soli-mededelingen-visibility.php`)
plus the registration flags in `Post_Type`. Do not re-implement checks elsewhere.
"No access" below means `current_user_can_read()` is false; `is_admin()` is not an
exemption (anonymous `admin-ajax.php` is admin).

| Surface | No access | How |
|---|---|---|
| Secondary WP_Query (Query Loop, admin-ajax, REST search) | empty | `pre_get_posts`: `post__in [0]`, or the post type is stripped from mixed-type queries |
| Main query naming the post type (string or `post_type[]`) | HTTP 403 | `pre_get_posts` empties it, `template_redirect` (priority 9) dies with 403 when the type is in `(array) get_query_var( 'post_type' )`, or on single/archive |
| Site search | hidden | `exclude_from_search` evaluated per request |
| `/?p=<id>` and slug guessing | 404, no redirect | `redirect_canonical` returns false when the target is a mededeling |
| REST (`/wp/v2/mededelingen`, revisions, autosaves) | HTTP 403 | `rest_request_before_callbacks` compares the matched handler's controller with the post type's three controllers, so the route's spelling does not matter |
| REST media | hidden / 403 | `rest_attachment_query` excludes attachments whose parent is a mededeling; single media reads of such attachments get 403 in the same handler check |
| oEmbed | 404 | `embeddable => false` plus `oembed_response_data` returning false |
| Files in `/wp-content/uploads/` | reachable | accepted; anyone with the URL can download an attached file |

The 403 for a pretty single URL comes from the `template_redirect` guard, which
runs before `redirect_canonical`. A member who follows a link while logged out
sees the login prompt in the 403 page.

Note: REST cookie auth without an `X-WP-Nonce` header counts as logged out
(WordPress core behaviour); the block editor always sends the nonce.

## Query Loop variation

`src/index.js` registers `soli-mededelingen/mededelingen-loop` on `core/query`
(post type preset, newest first, post-template with title/date/excerpt,
query-no-results). Built with `wp-scripts build` to `build/index.js`.

**`build/` and the compiled `languages/` files are committed** — the GitHub
updater installs the `main` branch zip, so shipped artifacts must be in the repo.
Run `npm run build` before committing JS changes.

## Development

```bash
npm install
npm run build          # build src/index.js -> build/
npm run wp-env:start   # localhost:8892 (admin/password), tests on 8893
npm run test:e2e       # Playwright, see /e2e
npm run i18n:build     # pot -> mo -> json (requires running wp-env)
```

E2E fixtures are seeded by `e2e/fixtures/seed.php` via `wp eval-file`
(idempotent), avoiding wp-env argument-quoting issues. It creates an attached
image and three users (`lid` subscriber, `auteur` author, `buitenstaander` with a
role that lacks the read cap), all with password `password`.
`e2e/fixtures/mu-plugins` is mapped into the tests environment only and adds an
`admin-ajax.php` probe that runs a secondary mededelingen query.

### Coding Standards

- Namespace: `Soli\Mededelingen`
- Function/hook prefix: `soli_mededelingen_`
- Text domain: `soli-mededelingen`
- Constants: `SOLI_MEDEDELINGEN__*`
- Locales: `nl_NL` and `en_US`

### i18n gotcha

`i18n:make-pot` excludes `src/` on purpose: the JS string references must point
at `build/index.js` so the `make-json` file hashes match what
`wp_set_script_translations` looks up at runtime.

## Versioning & releases

Standard Soli flow (see repo-root CLAUDE.md): version synced in 4 places
(plugin header, `SOLI_MEDEDELINGEN__PLUGIN_VERSION`, readme.md
`~Current Version:x.x.x~`, package.json), release branches, nightly builds,
GitHub updater channels.

<!-- CI smoke test: verifies the auto-merge + required test check flow. -->
