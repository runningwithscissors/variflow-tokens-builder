# Release Notes for Variflow Builder (Craft CMS)

## 1.0.0 - 2026-12-08

The first release of Variflow Builder for Craft CMS 5. It does what Variflow Builder 1.3 for
ExpressionEngine does, with Twig partials, a Craft field and Craft's control panel, permissions
and preview. It works with Variflow Tokens 1.0.0 or without it.

### Without Variflow Tokens
- Builder installs and works without Variflow Tokens. The schemes, component styles, groups of
  values, grid and motion that parts offer then come from `templates/_sections/design.json`, a
  small file of your own, checked by verify and drawn by the editor's pickers. With no file,
  pages get a 12-column grid and its default layouts. A site that starts with Tokens uses it,
  and `design.json` is ignored.
- **Adding Tokens later:** a site with `design.json` keeps using it after Tokens is installed, so
  live pages don't change. `php craft variflow-builder/use-tokens` checks the parts and saved pages
  against the token build of every site and switches only when nothing would break (`--force`
  switches anyway; `use-tokens/design` switches back).
- `{{ variflowBuilderCss() }}` outputs the design file's values and schemes as CSS variables,
  the layout classes and the motion presets (also separately: `variflowBuilderDesignCss()`,
  `variflowBuilderLayoutCss()`, `variflowBuilderMotionCss()`; with Tokens,
  `variflowBuilderCss()` is the layout only). The same four are `craft.variflowBuilder.css()`
  and so on.
- **The starter kit:** `php craft variflow-builder/starter` copies ten parts (Section, Hero, Call
  to action, Heading, Text, Image, Button, Buttons, Card and Quote) with Twig partials, three open
  section patterns (Hero, Text section and Call to action, so a new field has something to add),
  a `design.json` and a plain stylesheet into the site. It never overwrites a file that differs
  unless you add `--force`.
- **Builder › Design** (only without Tokens): `design.json` as lists you read at a glance
  (schemes, component styles, groups of values, the grid, motion) with a slide-out editor,
  schemes generated from a brand colour (AA contrast checked) and a spacing scale, Edit as JSON,
  Import a file and the starter kit's values. Check and Save show errors with their line, and
  Save refuses to remove a scheme, style or value that pages still use (naming them), or to
  overwrite a file that changed since the page loaded. The last 20 versions are kept and can be
  loaded back. Read-only without the "Edit parts" permission or when CP editing is off.
- Builder › Parts says when there's no `design.json` yet, with a link to Builder › Design.
- The guide's new page, **Without Variflow Tokens**: `design.json`, Builder › Design, the starter
  kit, Builder's stylesheet functions and moving to Tokens later.

### Parts
- Sections, components and patterns in `templates/_sections/`: each a JSON schema (the same
  format as the ExpressionEngine add-on's) and a Twig partial, with Builder's values as
  `{{ vfb.field.heading }}`, `{{ vfb.attrs }}` and `{{ vfb.content }}`.
- Every look comes from the live token build: spacing, colour schemes, variants, the layout grid
  and motion presets.
- `php craft variflow-builder/verify` checks parts against their rules and the live build, for
  deploy scripts; Builder › Parts shows the same problems.

### The Variflow Builder field
- Editors compose a page from your parts in a plan view, with drag and drop, a parts library,
  per-field limits on what may be added, and problems shown where they are.
- The live canvas shows the page as the site renders it, through Craft's preview targets; click
  a part to select it.
- Rich text uses Craft's CKEditor plugin when it's installed. Images come from Craft's asset
  modal or upload into the field's volumes, under the editor's asset permissions; entry lists
  pick from the sections the editor may view.
- The page is stored as JSON in Craft's content, with drafts, revisions and multi-site handled by
  Craft. Tokens and entries a page uses are tracked by Variflow Tokens, so a build can't remove a
  token a page still uses.
- An empty column is never a reason to refuse a save: it's blank space an editor may want, so
  Publish checks list it as advice, with a fix that removes the column.
- A stored value that can't be read is never saved over with an empty page: the save is refused
  with the reason.
- `{{ entry.pageBuilder }}` renders the page. In GraphQL the field is a `VariflowBuilderPage`:
  the page's HTML, its sections, or its tree as JSON.
- A Builder field can sit inside a Matrix field: each nested page is checked, rendered and
  tracked like any other (edited in Plan, since nested entries have no preview of their own).

### Patterns
- Save a selection as a pattern from the editor (the "Save patterns" permission), with a lock:
  open, structured (only chosen fields editable) or locked.
- Builder › Saved patterns: where each saved pattern is used, Edit, Edit tree, a thumbnail and Delete.
- `php craft variflow-builder/export-pattern` writes a saved pattern to a file for version
  control.

### Editing parts in the control panel
- Builder › Parts › Edit: a part's settings and Twig template, Check without saving, and Save
  only when nothing breaks. New parts start from a small Twig part or a copy; a part pages use
  can't be deleted; the last 20 versions of each part can be compared and restored.
- Off where Craft's `allowAdminChanges` is off (production), unless `cpEditing` in
  `config/variflow-builder.php` says otherwise.
- Builder › Docs: the user guide in the control panel.
- Permissions: View parts, Edit parts, Create parts, Delete parts. On a multi-site install,
  patterns and thumbnails also need Craft's "Edit site" permission for their site.
