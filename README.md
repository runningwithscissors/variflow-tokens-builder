# Variflow Builder for Craft CMS

`bison-digital/craft-variflow-builder`, handle `variflow-builder`, namespace
`BisonDigital\VariflowBuilder\Craft\`.

A page builder whose sections, layouts and components ("parts") you write as Twig partials with
JSON schemas, and whose looks come only from your design tokens. Editors compose pages from those
parts in the Variflow Builder field, with a plan view and a live canvas; the field stores the page
as JSON in Craft's content, and every token and entry it refers to is tracked by Variflow Tokens.

The user guide is in [docs/](docs/README.md).

## Requirements

Craft CMS 5, PHP 8.2 or newer, and [Variflow Tokens](https://plugins.craftcms.com/variflow) 1.0 or
later with a live build. Rich text uses Craft's CKEditor plugin (`craftcms/ckeditor`) when it's
installed, else a plain text area with the same allowed tags.

## Install

```sh
composer require bison-digital/craft-variflow-builder
php craft plugin/install variflow-builder
php craft variflow-builder/verify
```

Parts go in `templates/_sections/` (`hero.section.json` beside `hero.section.twig`; saved
patterns as files in `templates/_sections/patterns/`). Add a **Variflow Builder** field to an
entry type, and output the page in its template:

```twig
{{ entry.pageBuilder }}
```

## Configuration

Optional: `config/variflow-builder.php`.

```php
<?php

return [
    'maxDepth' => 3,             // how deeply layouts may nest
    'spacing' => null,           // the token group for Space above and below (null: 'space'; false: off)
    'saveWithProblems' => null,  // true: every field saves unfinished pages with a notice (dev sites)
    'jsonEditor' => false,       // a JSON view of the page in the editor (developers)
    'cpEditing' => null,         // editing parts in the CP; null: on where allowAdminChanges is
];
```

## Console

| Command | What it does |
|---|---|
| `php craft variflow-builder/verify [--site=] [--json] [--strict]` | Checks every part against its rules and the live token build, for deploy scripts. Exit 0 clean, 1 problems, 2 can't run |
| `php craft variflow-builder/export-pattern <name> [--site=] [--out=] [--force] [--delete-db]` | Writes a pattern saved in the editor to `<name>.pattern.json` for version control, and checks the file |

## Control panel

**Variflow Builder** in the CP nav, per site:

- **Parts:** every section, component and pattern, with problems. Edit a part's settings and Twig
  template, Check without saving, create and delete parts, and compare or restore revisions.
- **Patterns:** patterns saved from the page editor, where they're used, Edit, Edit tree and
  Delete.

Permissions, under "Variflow Builder": *View parts* (with *Edit parts*, *Create parts* and
*Delete parts*) and *Save patterns*. Admins have all of them. Editing parts is off where Craft's
`allowAdminChanges` is off, unless `cpEditing` says otherwise: parts are template code, so change
them in development and deploy.

## Development

The shared Library (`ee/system/user/addons/variflow_builder/Library`), the editor bundle (built in
`components/`) and EE's language strings are copied into `lib/` by `php tools/build.php` (not
committed). Link both plugins into a dev site with `php tools/link-craft.php <site>`.

`src/console/controllers/dev/` holds devMode-only checks (`variflow-builder/dev/fernhaven/seed`
and `/content`, `dev/editor`, `dev/patterns`, `dev/parts`, `dev/permissions`), which
`tools/craft-smoke-builder.sh` runs, and `dev/session` (a single-use CP sign-in link for
`tools/demo-site/craft-listing-shots.mjs`); release zips leave them and `fernhaven/` out.

Release: `php tools/package-craft.php --plugin=builder`, `php tools/package-check-craft.php
dist/craft-variflow-builder-<version>.zip`, then `php tools/craft-release.php <checkout>
--plugin=builder`.
