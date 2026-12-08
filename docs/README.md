# Variflow Builder for Craft CMS

Variflow Builder is a page builder for Craft CMS 5 from Bison Digital. Editors compose pages from
**parts** you write as files in the site's repo (section shells, components and patterns), and
every design choice they make is one you allowed: a scheme, a step from a group of values, a
component style. There are no free colours, sizes or fonts.

Builder works **with or without Variflow Tokens**. With Tokens for Craft (1.0 or later), those
choices come from your token build, read through Tokens' Integration API. Without it, they come
from a small file of your own, `design.json`, edited on **Variflow Builder › Design**, and a
starter kit gets a site going in one command ([Without Variflow Tokens](WITHOUT-TOKENS.md)).

**1.0.0** is the first release for Craft. It does what Variflow Builder 1.3 for ExpressionEngine
does, with Twig partials, a Craft field, and Craft's control panel, permissions and preview. The
parts' JSON schemas and `design.json` are the same files in both editions.

## What's in it

- The [parts format](PARTS.md): JSON schemas with a Twig partial each, in
  `templates/_sections/`.
- [`variflow-builder/verify`](VERIFY.md): checks every part against its schema rules and the live
  token build (or `design.json`), reporting each problem with its file and line. Use it in deploy scripts.
- **Variflow Builder › Parts** in the control panel: every section, component and pattern with
  its files and problems, and a **Verify** button. Sections and components can be
  [edited there](PARTS.md#editing-parts-in-the-control-panel) too: settings and Twig template,
  checked before they're saved, with revisions.
- The **Variflow Builder** field ([Pages](PAGES.md)): an entry's page, stored as a tree of your
  parts (never HTML), checked when it's saved and rendered with your partials by
  `{{ entry.myField }}`. With Tokens, its usage, build guard, renames, remaps and Undo cover the
  token references in it. It works in Matrix fields and in GraphQL
  ([Pages](PAGES.md#graphql)).
- The page editor ([Editing pages](EDITING.md)): full screen over the entry's edit page, with a
  Library of what fits and of your design choices, the live page in the centre (your templates
  through Craft's preview, on desktop, tablet and phone, with selection, editing in place and a
  grid overlay) or Plan (the page as an outline you drag items and tokens around in), and an
  inspector with Variflow Tokens' pickers (or Builder's own, drawn from `design.json`). Locked pattern copies offer only what their lock
  allows. Everything works from the keyboard; Craft's own Save saves the page.
- **Saved patterns** ([Parts](PARTS.md#saved-patterns), [Editing pages](EDITING.md#saving-a-pattern)):
  users with **Save patterns** save a section, or items in a column, as a pattern from the
  editor; **Variflow Builder › Saved patterns** manages them; `variflow-builder/export-pattern` writes
  one to a file for version control ([Verifying parts](VERIFY.md#exporting-a-saved-pattern)).
  Where a field allows it, editors can detach a locked copy.
- **Per field** ([Pages](PAGES.md#components-and-layouts-per-field)): which components and
  layouts editors may use, and [limits per page](PAGES.md#limits-per-page).
- **The Library** ([Parts](PARTS.md#library-groups)): groups, [thumbnails](PARTS.md#thumbnails)
  and [your own icons](PARTS.md#your-own-icons).
- **Swap columns** ([Editing pages](EDITING.md#swapping-sides)): mirror a two-column layout in
  one step; **Reverse columns** for three or more.
- **Motion** ([Editing pages](EDITING.md#motion), [Parts](PARTS.md#motion)): an **Entrance** for a
  section, layout or component, a **Hover** effect for a card or button, and **Stagger** for a
  section's or list's items, all from the token file's named motion presets (or `design.json`'s).
- **Without Variflow Tokens** ([Without Variflow Tokens](WITHOUT-TOKENS.md)): schemes, component
  styles, groups of values, the grid and motion from `templates/_sections/design.json`;
  **Variflow Builder › Design** to edit it, with schemes made from a brand colour (AA contrast
  checked), a spacing-scale maker and motion previews; `{{ variflowBuilderCss() }}` for the
  design's variables, the layouts and motion; and a starter kit,
  `php craft variflow-builder/starter`.
- **Variflow Builder › Docs** in the control panel: this guide, offline, for anyone with access to
  Variflow Builder.

## Requirements

- Craft CMS 5.0 or later, PHP 8.2 or later.
- Nothing else: without Variflow Tokens, Builder uses `design.json`
  ([Without Variflow Tokens](WITHOUT-TOKENS.md)).
- With Variflow Tokens for Craft, version 1.0 or later, installed and enabled, with a live build
  for the primary site. Builder refuses to install on a disabled, older or unbuilt Tokens and
  says why. Layouts need a grid in the token file.
- For rich text fields in parts: Craft's CKEditor plugin (`craftcms/ckeditor`), if you want a
  rich text editor. Builder uses it when it's installed and enabled; without it, a rich text
  field is a plain textarea. Builder doesn't require it.

## Installing

1. Install the plugin from the Plugin Store (**Settings › Plugins**, or the **Plugin Store** in
   the control panel), or with Composer:

   ```sh
   composer require bison-digital/craft-variflow-builder
   php craft plugin/install variflow-builder
   ```

2. Check the parts (there are none yet, which is fine):

   ```sh
   php craft variflow-builder/verify
   ```

Without Variflow Tokens, the starter kit is the quickest way in: `php craft
variflow-builder/starter` ([Without Variflow Tokens](WITHOUT-TOKENS.md#the-quickest-start-the-starter-kit)).

**Variflow Builder** is now in the control panel's nav, with **Parts**, **Saved patterns**,
**Design** (without Tokens) and **Docs**. People who aren't admins need the plugin's permissions
first: see [Who can do what](#who-can-do-what).

**Updating:** update with Composer (or the Plugin Store), then run `php craft up` (or apply the
pending migrations in the control panel). Pages and parts need no changes.

## The config file

Five settings, all optional, live in `config/variflow-builder.php`. Builder has no Settings page:
they come from this file only.

```php
<?php

return [
    'maxDepth' => 3,
    'spacing' => 'space',
    'jsonEditor' => false,
    'saveWithProblems' => false,
    'cpEditing' => null,
];
```

| Key | Default | |
|---|---|---|
| `maxDepth` | `3` | How many levels layouts may nest (a section's own layouts are level 1): what [verify](VERIFY.md) checks patterns against, and a new field's **Layout depth**. Each field can set its own (up to 6). |
| `spacing` | `'space'` | The token group (or `design.json` group) behind every component's **Space above** and **Space below** ([Parts](PARTS.md#space-above-and-space-below)). `false` turns them off (so do `''` and `'n'`). |
| `jsonEditor` | `false` | `true` adds **Edit JSON** to the page editor, for developers ([Editing pages](EDITING.md#for-developers)). |
| `saveWithProblems` | `false` | `true` makes every Builder field save pages with content problems instead of refusing them, whatever its own setting, for development sites ([Pages](PAGES.md#content-and-integrity-problems)). Integrity problems are still refused. |
| `cpEditing` | follows `allowAdminChanges` | Editing parts on **Variflow Builder › Parts**, and `design.json` on **Variflow Builder › Design**. Unset, it's on where Craft's `allowAdminChanges` is on and off where it's off (production, usually). `false` turns it off everywhere; `true` turns it on even with admin changes off ([Parts](PARTS.md#editing-parts-in-the-control-panel)). |

## Getting started

1. **Parts.** Write your first parts in `templates/_sections/` ([Parts](PARTS.md)): a section
   shell, a component or two, and a section pattern to start pages from, or start from the
   starter kit (`php craft variflow-builder/starter`). Without Tokens, add `design.json` there
   too, or make it on Variflow Builder › Design ([Without Variflow Tokens](WITHOUT-TOKENS.md)).
   Run `php craft variflow-builder/verify` until it's clean.
2. **The field.** In **Settings › Fields**, add a **Variflow Builder** field, put it in an entry
   type's field layout ([Pages](PAGES.md#the-builder-field)), and give an entry a page: **Edit the
   page** on the entry's edit page ([Editing pages](EDITING.md)).
3. **The template.** Output `{{ entry.myField }}` in the entry's template, with
   `{{ variflowBuilderCss() }}` in the `<head>` (with Tokens, Tokens' `{{ variflowCss() }}` and
   `{{ variflowMotionCss() }}` beside it) ([Pages](PAGES.md#in-your-templates)). For the live canvas, the entry's section needs
   a URI format or a preview target.
4. **Your CSS.** Style the parts with your own CSS or a framework: Tailwind, Bootstrap and others
   ([Bring your own CSS](BRING-YOUR-OWN-CSS.md)).

## Who can do what

Builder's permissions are under **Variflow Builder** in a user group's (or user's) permissions.
Admins have them all.

| Permission | Lets you |
|---|---|
| **Access Variflow Builder** | Craft's own permission for a plugin's section (under **General**): Builder in the nav. Every Builder page needs it. |
| **View parts and verify them** | Open **Variflow Builder › Parts**: every part, its problems, **Verify**, and each part's files read-only; and, without Tokens, **Variflow Builder › Design** read-only. |
| ↳ **Edit parts (their settings and Twig templates)** | Change a section or component on Builder › Parts, and restore a revision; without Tokens, edit `design.json` on Builder › Design. |
| ↳ **Create parts** | **New part**, and bring back a deleted part. |
| ↳ **Delete parts** | Delete a section or component. |
| **Save patterns from the page editor, and manage them** | **Save as pattern** in the editor, and **Variflow Builder › Saved patterns** (edit, Edit tree, delete). |

- **Editing pages** needs no Builder permission: anyone who can save an entry can edit its
  Builder field. The editor's requests check that you may save that entry. Choosing images
  follows Craft's asset permissions (uploading needs permission to save assets in a volume), and
  picking entries offers only entries you can view.
- **Editing parts** is also off wherever Craft's `allowAdminChanges` is off, unless
  `config/variflow-builder.php` sets `cpEditing` ([above](#the-config-file)): parts are template
  code, which a production site usually gets from a deploy.
- **Multi-site:** saved patterns belong to a site. On a multi-site install, Builder › Saved patterns
  (its Edit, Edit tree and Delete) and the Thumbnail control also need Craft's **Edit site**
  permission for the pattern's site.
- **Craft Solo** has one account, an admin, so it can do everything.

Every action checks its permission on the server, not only by hiding buttons.

## Uninstalling

Uninstall in **Settings › Plugins** (or `php craft plugin/uninstall variflow-builder`). Builder
drops its two tables: the patterns saved in the editor, and part revisions. **Export the saved
patterns you want to keep first** (`variflow-builder/export-pattern`): copies on pages keep
working from a pattern file of the same name. Your part files in `templates/_sections/` stay
where they are, and Craft keeps the Builder fields' content. Take `{{ entry.myField }}` out of
your templates before you uninstall: without Builder there's nothing to render the page.

## Licensing

Variflow Builder is a commercial plugin, licensed through the Craft Plugin Store. Buy it there,
and Craft handles the licence like any other plugin's. Nothing in Builder checks a licence or
counts down a trial: every page, command and template works the same on every site. Variflow
Tokens, if you use it, needs its own licence.

The full terms are in [LICENSE.md](LICENSE.md). The page editor uses Lit.

## The guide

1. [Parts](PARTS.md): the folder, the schema format, sections, components, patterns, trees and
   partials, and editing parts in the control panel.
2. [Pages](PAGES.md): the Builder field and its settings, what's checked on save, the tree, and
   the Twig for pages and partials.
3. [Editing pages](EDITING.md): the page editor, for editors.
4. [Without Variflow Tokens](WITHOUT-TOKENS.md): `design.json`, Variflow Builder › Design, the
   starter kit and Builder's stylesheet functions.
5. [Verifying parts](VERIFY.md): `variflow-builder/verify` and `variflow-builder/export-pattern`.
6. [Bring your own CSS](BRING-YOUR-OWN-CSS.md): styling parts with plain CSS or a framework.

## Support

- This guide online:
  [gobison.digital/docs-craft/variflow-builder-craft](https://gobison.digital/docs-craft/variflow-builder-craft).
  Variflow Tokens for Craft's guide is at
  [gobison.digital/docs-craft/variflow-tokens-craft](https://gobison.digital/docs-craft/variflow-tokens-craft).
- Help and questions: [gobison.digital/support](https://gobison.digital/support) or
  [jon@gobison.digital](mailto:jon@gobison.digital).
- Version history: [CHANGELOG.md](CHANGELOG.md).
- Before you ask for help, run `php craft variflow-builder/verify` and include its output.

Variflow Builder is made by Bison Digital.
