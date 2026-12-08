# Pages

A Builder page is one **Builder field** on an entry. The field stores the page as a tree of your
[parts](PARTS.md): sections, the layouts in them and the components in those. Output the field in
Twig and it renders the tree with your partials, so the HTML is always your own markup, styled by
your design tokens.

## Getting a page on the site

1. **Parts.** Write section shells and components in `templates/_sections/` ([Parts](PARTS.md)),
   and run `php craft variflow-builder/verify`.
2. **The field.** In **Settings › Fields**, add a field of type **Variflow Builder** (settings
   below), and add it to the field layout of the entry types that have pages.
3. **The template.** Output it in the entry's template, with Variflow Tokens' CSS, layout
   stylesheet and (for [motion](#motion)) motion stylesheet in the page's `<head>`:

```twig
<head>
  {{ variflowCss() }}
  {{ variflowLayoutCss() }}
  {{ variflowMotionCss() }}
</head>
<body>
  {{ entry.pageBuilder }}
</body>
```

Without Variflow Tokens ([Without Variflow Tokens](WITHOUT-TOKENS.md)), the `<head>` has your
stylesheet and Builder's (the design's variables, the layouts and motion):

```twig
<head>
  <link rel="stylesheet" href="/css/site.css">
  {{ variflowBuilderCss() }}
</head>
```

`pageBuilder` is the field's handle; use yours. For the editor's live canvas, the entry's section
needs a URI format or a preview target ([Editing pages](EDITING.md#when-the-canvas-cant-show-the-page)).

## The Builder field

| Setting | | Default |
|---|---|---|
| Section shells | The shells editors may add. All ticked means all, including shells added later. | All |
| Components | The components editors may add, ticked by [Library group](PARTS.md#library-groups). All ticked means all, including components added later. See [Components and layouts per field](#components-and-layouts-per-field). | All |
| Layouts | **Any** (every preset, and custom widths where Column dividers allow), **Only these** (the presets ticked) or **None: content stacks in one column**. | Any |
| Section patterns | The section patterns editors may insert. A pattern holding a component or layout the field doesn't allow can't be ticked; the form says why. All the others ticked means all. | All |
| Open sections | Whether editors may add sections that don't come from a pattern. | Off |
| Default section | The shell of the new section a drop outside any section makes ([dragging](EDITING.md#dragging-and-dropping) a component onto page area). None: no such drops. Needs Open sections. | None |
| Layout depth | How many levels layouts may nest; a section's own layouts are level 1. Up to 6. | 3, or `maxDepth` in `config/variflow-builder.php` |
| Column dividers | Dragging a [column divider](EDITING.md#resizing-columns): snap to the layout presets, or also (holding Alt/⌥) to any whole grid column, stored as custom spans (below). | Presets only |
| Allow detaching | Whether editors may detach a locked or structured pattern copy. | Off |
| When the page has problems | What Craft's Save does with a page that has [content problems](#content-and-integrity-problems): **Refuse to save**; **Save only while the entry isn't live**; or **Save and warn** (always save). Integrity problems always refuse the save. | Save only while the entry isn't live |

The form lists the parts and presets of the primary site's live build. The shell, pattern and
open-section rules apply to what an editor adds or changes; a section already on a page stays when
you change them. Field settings are in project config, like any field's.

**Sites.** A Builder field is translated per site by default (Craft's **Translation Method**): each
site has its own page, checked against that site's live token build, since sites may have
different token files. If you share a page across sites, it must pass on every one of them: Craft
refuses the save for the site where it doesn't.

### Components and layouts per field

One design system can serve fields that need different amounts of freedom: an article body that
takes only text, images and video in one column, and a landing page that takes everything. Each
Builder field says which components and layouts its editors may use.

- **Components.** Tick the ones editors may add. The editor's Library, its add menus, drag and
  drop, the start prompt and the Tokens tab offer only those, and only the Library groups that
  have one. A pattern holding a component the field doesn't allow is listed greyed out, saying
  why, and can't be inserted. Duplicate and **Save as pattern** don't copy what the field doesn't
  allow, and detaching a pattern copy doesn't get round it.
- **Layouts: Only these.** Editors choose among the ticked presets (new sections, the preset
  picker, column dividers, side drops); custom widths aren't offered. A blank section starts with
  **Full width** if it's ticked and its shell takes it, else the first preset both allow.
- **Layouts: None (single-column mode).** Content stacks in one column. A section always holds
  one full-width layout (Builder's tree keeps that layer), which editors can't change: they can't
  add, split or resize layouts or columns, nothing nests, and the Library's Layouts group, the
  column dividers, side drops and the preset picker are hidden. Shells that start with columns
  (a call to action's 8/4, say) can't be the field's default section, and their blank sections
  can't be added.
- **What's checked when you save the settings.** A ticked section pattern must hold only what the
  field allows, the default section's shell must be one editors can make here, and **Only these**
  needs at least one preset ticked.

**Existing content is never removed.** Tighten a field and its pages keep what they hold: they
render exactly as before. In the editor, a part the field no longer allows is marked **Not
allowed in this field** in Plan and listed in the publish check with **Remove** (inside a locked
or structured pattern copy, or a shell whose content is fixed, Remove takes the copy or the
section, since editors can't take a part out of those). Saving follows the field's **When the
page has problems** setting, like any other content problem. A part that's new in the save (an
editor can't add one; only a crafted request could) is refused.

### Limits per page

A field can also say how many of something a page may hold: one hero, two quotes, at most six
sections.

- **At most [ ] per page**, beside each section shell and component in the field's settings: a
  whole number from 1 to 99 (1: only once). Blank is no limit.
- **Most sections per page**, after the section shells: the same, for all sections.
- **Counting** is over the whole page, pattern copies included: a copy counts by what it holds (a
  hero pattern adds a hero). Layouts are never limited. Moving a part never counts as adding it.
- **In the editor**, a Library item at its limit is greyed out and says so (**Only 1 per page: in
  use**, **At most 3 sections per page: all in use**); one under its limit shows how many are used
  on Comfortable cards (**1 of 2 used**). A pattern that would go over is greyed out with why.
  Inserting, the start prompt, drag and drop, **Duplicate** (the inspector's and the canvas
  toolbar's) and a new section from a drop all respect the limits, and the editor's endpoints
  refuse what would go over.
- **What's checked when you save the settings.** Each limit is 1–99 or blank. A section pattern
  holding more of a part (or more sections) than the field allows on a page can't be ticked, and
  the form says why.

**Existing content is never removed.** A page already over a limit keeps everything and renders as
before. The extras (those after the first N, top to bottom and left to right) are marked **Over
this field's limit** in Plan and listed in the publish check, saying the limit ("Over this field's
limit: 1 Hero per page."), with **Remove** (a section goes whole; a part inside a locked copy
takes the copy). Saving follows the field's **When the page has problems** setting. An extra
that's new in the save is refused in every mode, and a new one added above kept ones is the extra
itself, so adding can't push an old one out.

**Storage.** The page is JSON in the field's own column of Craft's content. Only part names, token
references, field values and query settings are stored, never HTML. A page with no sections
stores nothing, so the field is empty. The words in its text fields go into Craft's search index,
so a search for an entry finds the words on its page.

**Saving** checks the whole page against the parts and the live token build (below) and, by the
field's **When the page has problems** setting, refuses it with a message for each problem on the
field, naming the node:

```
Section 2 (Section) › layout 1 (full) › column 1 › item 2: Sections are top level only: a column can't hold a section.
Section 1 (Section) › appearance accent: "#ff0000" is a colour. Pick a token from color.
```

### Content and integrity problems

Problems come in two kinds.

**Content problems** mean the page isn't finished. It still renders: what's there shows, an
empty required field renders an empty element (or nothing), a query limit out of range is held
to `maxLimit`. These follow the field's **When the page has problems** setting:

| Problem | Code |
|---|---|
| A required field is empty | `required` |
| A container holds fewer (or more) items than its schema asks for | `children_count` |
| Text longer than its field's `maxLength` | `too_long` |
| A number outside its field's `min` and `max` | `out_of_range` |
| A query control's `limit` outside 1 to `maxLimit` | `limit_range` |
| A query control's category isn't in its group | `category_missing` |
| A component in a column narrower than its `minSpan` | `too_narrow` |
| An `entries` field picks fewer than its `min` or more than its `max` (the first `max` render) | `entries_count` |
| A picked entry can't be shown: deleted, or in another section or site (the page renders without it). A disabled, scheduled or expired pick is only switched off: no problem | `entry_unavailable` |
| A section with nothing in it: no components in its layouts and none of its own text, link, image or picks fields filled in (it renders as its empty shell) | `empty_section` |
| A component or layout the field doesn't allow (any more), already on the page ([per field](#components-and-layouts-per-field)) | `component_not_allowed`, `layout_not_allowed` |

An empty column isn't a problem: it renders as blank space beside the other columns, which can
be what the editor wants. The editor lists it as advice, with a fix that removes the column. An
empty section's columns aren't listed one by one. Empty sections and columns in a locked or
structured pattern copy, or in a shell whose content is fixed, aren't listed at all: their
structure is the pattern's or the shell's, and editors can't remove them.

Before the entry goes live, the editor lists these with a one-click fix where there is one
([Editing pages › Publish checks](EDITING.md#publish-checks)).

**Integrity problems** are everything else, and always refuse the save, whatever the setting:
they could break rendering or token safety, and the editor never makes them (only hand-edited
JSON, or parts and tokens that changed under the page). They include malformed JSON and a tree
of the wrong shape (unknown keys, so no HTML can be put in the tree; values of the wrong type;
sections in columns), unknown parts and presets, free styling values (`#ff0000`) and tokens or
schemes the live build doesn't have, layouts the grid can't hold (columns that don't match the
preset, the depth cap, a preset too wide for its slot), ids, the field's rules for what editors
add (allowed shells and patterns, open sections, and a component or layout it doesn't allow that's
new in this save: `new_component_not_allowed`, `new_layout_not_allowed`), and the lock rules on
pattern copies and fixed shells.

**A value that can't be read at all** (broken JSON from a GraphQL mutation, an import or a
hand-edited request) is refused the same way: "The page couldn't be read, so nothing was saved",
with the reason, so it never replaces the stored page with an empty one. Until it's fixed, the
field renders nothing and the reason goes to Craft's log.

The setting's three choices:

- **Refuse to save:** any problem refuses the save.
- **Save only while the entry isn't live** (the default for a new field): content problems are
  allowed while what's being saved isn't the live entry: a draft, or an entry that's disabled
  (for the site). Saving the entry itself, enabled, refuses them.
- **Save and warn:** content problems never stop the save.

When a save goes through with problems, nothing else changes: the editor still shows each problem
on its node, Variflow Tokens' usage is recorded as for any save, and the page renders what it has.

**For development**, `'saveWithProblems' => true` in `config/variflow-builder.php` makes every
Builder field on the site **Save and warn**, whatever its setting says. Integrity problems are
still refused. Use it while page structure and templates are changing; leave it out in
production.

**Drafts, revisions and statuses** work as for any field: a draft holds its own page, a revision
holds the page as it was, and reverting to a revision brings the page back. Variflow Tokens'
usage is recorded when the entry itself is saved, not its drafts.

**The entry's edit page** shows the field as one button, **Edit the page**, with how many
sections the page has (or the field's problem, if the editor can't open). It opens the page
editor over the edit page ([Editing pages](EDITING.md)). The editor writes the tree into the
field as you work; Craft's Save saves it. With `'jsonEditor' => true` in
`config/variflow-builder.php`, developers also get **Edit JSON** in the editor's toolbar; what
they apply is checked like any other change.

**Inside a Matrix field.** A Builder field can sit in a Matrix field's entry type, so one entry
holds several pages (nested entries). Each nested page is saved, checked and counted in usage
like any other, and refused with its problems shown on the nested entry. Render it through the
Matrix field: `{% for block in entry.blocks.all() %}{{ block.page }}{% endfor %}`. The live canvas
needs the entry being edited to have a preview target of its own, which nested entries don't, so
there the editor opens in Plan.

The editor's scripts come with the plugin and are published to Craft's `cpresources` like any
plugin's. Editors need no Builder permission: anyone who may save the entry may edit its page
([Who can do what](README.md#who-can-do-what)).

## The tree

```json
{"v": 1, "sections": [
  {"id": "s1", "section": "hero", "pattern": "home_hero", "patternVersion": 1, "lock": "locked",
   "look": "scheme:light", "appearance": {"space_below": "space.2xl"},
   "fields": {"caption": "The Hoh valley in November rain"},
   "layouts": [
     {"id": "l2", "preset": "full", "columns": [[
       {"id": "c3", "type": "heading", "fields": {"text": "Walk slower. Notice more.", "level": "h1"}},
       {"id": "c4", "type": "button", "variant": "button:outline", "fields": {"link": {"url": "/shop", "label": "Shop"}}}
     ]]}
   ]}
]}
```

The tree is the same as Builder for ExpressionEngine's, so a page's JSON moves between the two.

| Node | Keys |
|---|---|
| Page | `v` (the tree's version, 1) and `sections`. |
| Section | `id`, `section` (the shell), `layouts`; optional `look`, `variant`, `appearance`, `fields`. A copy of a pattern also has `pattern`, `patternVersion`, `patternSource` and `lock`; a detached copy `detachedFrom` instead (below). |
| Layout | `id`, `preset` (a grid preset's name), `columns` (one list of items per column of the preset); optional `order` (below). Or custom spans: `"preset": "custom"` with `spans` (below). |
| Component | `id`, `type` (the component); optional `fields`, `look`, `variant`, `appearance`, `children` (a container's components), `query` (a query component's controls), and `pattern`, `patternVersion` and `patternSource` for a copy of a content pattern (or `detachedFrom`). |

- **Ids** are Builder's: every node has one, unique on the page, and it never changes while the
  node exists. Tokens' usage list, the live canvas and pattern copies rely on them. A tree
  without ids (a pattern, a JSON file) gets them when it's saved.
- `look` is a scheme reference (`"scheme:dark"`), `variant` a component variant
  (`"button:outline"`), and the other appearance options are under `appearance` by control name:
  a token (`"space.xl"`), or a width for `container`. Nothing else: no colours, sizes or fonts.
- `fields` holds field values by name: a string, a link `{"url", "label"}`, an image (an asset
  ID, a URL or site path, or `asset:<name>`; `{"file": …, "alt": "…"}` when the editor gave it alt
  text), `true`/`false`, a number.
- **Pattern copies** record where they came from: `pattern` (its name), `patternVersion` (its
  version when inserted) and `patternSource`: `"file"` for a pattern file, `"db"` for a pattern
  saved in the editor. The name is what links a copy to its pattern, so a copy keeps working
  when a saved pattern is exported and the file takes over. A section copy also stores its
  `lock`. Each item of a content pattern's copy carries the same three keys.
- **A detached copy** (Detach in the editor, where the field allows it) is open: it keeps where it
  came from, for reports, and nothing else of the link:

  ```json
  {"id": "s4", "section": "cta", "detachedFrom": {"pattern": "newsletter", "version": 2, "source": "db"}, "layouts": []}
  ```

  A node has `pattern` or `detachedFrom`, never both.
- An **`entries`** field's value is the picked entries' IDs, in the editor's order:
  `"fields": {"stories": [1657, 1702, 1658]}`, `[]` when nothing's picked. Only IDs: no titles,
  no URLs, so a renamed or moved entry stays picked. IDs are whole numbers above 0, each once
  (anything else is an integrity problem); too few or too many, or an entry that can't be shown
  any more, are content problems ([Picked entries](#picked-entries)). A pattern keeps the IDs as
  they are: on another site or install, they're that install's IDs (usually other entries, or
  none).
- `query` holds a query component's control values: `{"topic": "trips", "limit": 4}`. A category
  is its ID or slug (a list of them when the control is `multiple`), or `null` for any.
- **`order`** is a layout's phone order: `"reverse"` stacks its columns last column first when
  they stack (on phones), and left out they stack in order. It's what the editor's **On phones**
  sets ([Editing pages](EDITING.md#phone-order)): **In order** or **Last column first**. Those are
  the only two, whatever the number of columns: a 3-across set to Last column first stacks 3, 2,
  1. It renders as `data-vf-order="reverse"`, which Variflow Tokens' layout stylesheet lays out.
  It's appearance: a locked pattern copy keeps its pattern's, and a structured copy may change it
  when the pattern lists `order` in `editable` (or flip it with its columns, with `swap`).
- **Custom spans** are what a column divider dragged to a width no preset has stores (with the
  field's Column dividers set to Any column): `{"id": "l5", "preset": "custom", "spans": [7, 5],
  "columns": [[…], […]]}`. `spans` are whole columns of the page grid, one per column, adding up
  to the grid's columns; none may make a column narrower than the grid's `minSpan` where the
  layout sits, and only a section shell that allows every preset (`"presets": "all"`) may hold
  them. They render as `<div data-vf-layout="custom">` with each column's span on it,
  `<div style="--vf-span: 7">`, which Variflow Tokens' layout stylesheet lays out: stacked below
  the grid's `md` breakpoint, side by side from there, like a preset with no tablet spans.
  Choosing a preset for the layout drops its spans. (`custom` is Builder's name for this; don't
  name a grid preset `custom`.)

### What's checked

Saving checks:

- **Nesting:** sections only at the top, layouts with one list per column, components and layouts
  in columns, containers holding the components they accept; layouts no deeper than the field's
  depth.
- **Fit:** each nested preset fits the slot it's in (its `minSlot`), and each component its column
  (its `minSpan`). Custom spans add up to the grid and keep every column at least `minSpan` wide.
- **Fields:** each value the right type for its field (lengths, select options, min and max), and
  required fields filled in.
- **Appearance:** each value one the part offers, and in the site's live token build (through the
  Integration API). A token renamed in Tokens is followed. A motion preset the live build doesn't
  have, or not of that kind, is a content problem (`motion_missing`): the page renders without
  it.
- **Picked entries:** IDs once each; `min` and `max`; each picked entry on this site, in the
  field's sections, enabled, and neither scheduled nor expired (content problems, so they follow
  the save setting).
- **Query controls:** only the controls the schema gives, `limit` up to `maxLimit`, categories that
  exist in the control's group.
- **Pattern copies:** a copy of a `locked` pattern can change only its field values: the same
  parts, layouts and appearance as the pattern. A `structured` copy can also change the
  appearance options its pattern lists in `editable`; with `swap` there, a layout of two or more
  columns may also be the pattern's mirror (its columns in reverse order, each checked against the
  pattern's column it came from; its spans reversed, as the preset with those spans or as custom
  spans; its `order` flipped). An `open` copy is the editor's. A copy's `lock` can't be changed,
  and it can be detached (its `pattern` replaced by `detachedFrom`) only when the field allows it
  ("Allow detaching"). A detached copy is open. A copy made from an older version of its pattern
  isn't checked against the new one (the editor marks it "Out of date"). A copy whose pattern has
  been deleted is open too: nothing holds it to a pattern any more.
- **Fixed shells:** a section whose shell has `"content": "fixed"` keeps the shell's layouts and
  components; editors fill them in and style them.

### Versions

`v` is the tree's version. When a later release changes the shape, a stored tree is upgraded as
it's read, one version at a time; nothing has to be migrated. A tree newer than the installed
Builder isn't rendered or saved over.

## In your templates

The field's value renders the page. It's Twig Markup, so it prints as HTML with no `|raw`:

| Twig | Output |
|---|---|
| `{{ entry.pageBuilder }}` | Every section, rendered. |
| `{% for section in entry.pageBuilder.sections %}…{% endfor %}` | A loop over the sections that render, for wrapping them yourself (below). |
| `{{ entry.pageBuilder.outline }}` | A list of the sections' headings (`<ul class="vfb-outline">`), each linked to its section when the section's outer element has an `id`. Sections without a heading are left out. |
| `{{ entry.pageBuilder.totalSections }}` | How many sections render. |
| `{% if entry.pageBuilder %}` | False when nothing renders. |

Each section in the loop has:

| Key | |
|---|---|
| `section.html` | The section, rendered, ready to print. |
| `section.id` | Its id (`s1`). |
| `section.type` | Its shell's name (`hero`). |
| `section.look` | Its scheme's name (`dark`), or empty. |
| `section.pattern` | The pattern it came from, or empty. |
| `section.heading`, `section.anchor` | Its first heading's text, and its outer element's `id`. |

Twig's `loop.index` and `loop.length` give its place and how many there are.

```twig
{% for section in entry.pageBuilder.sections %}
  <div class="page-section page-section--{{ section.type }}">{{ section.html }}</div>
{% endfor %}
```

**A hand-built fallback.** `totalSections` is 0 for a page with no sections, so a template can
fall back to other markup:

```twig
{% if entry.pageBuilder.totalSections > 0 %}{{ entry.pageBuilder }}{% else %}{{ entry.body }}{% endif %}
```

The page renders once per request, however many times you output it.

### GraphQL

A Builder field resolves to a `VariflowBuilderPage` object, under Craft's own schema permissions:

```graphql
{ entry(slug: "about") { ... on page_Entry {
    pageBuilder {
      html            # the whole page, as {{ entry.pageBuilder }} outputs it
      totalSections
      sections { id type look pattern heading anchor html }
      outline
      tree            # the stored page as JSON, for front ends that render it themselves
    }
} } }
```

Mutations take the page as a JSON string, the same tree the editor saves, and it's checked as any
save is. A string that isn't a readable tree is refused, so a broken mutation never replaces a
page with an empty one.

## Partials

Each section and component renders its partial (`<name>.section.twig`, `<name>.component.twig`)
as a Twig template in the site's template mode, with Builder's values in `vfb`. Your site's own
globals, functions and filters work in it (`{{ url('shop') }}`, `{{ siteUrl }}`).

**Autoescaping is off in partials.** Builder escapes its values before a partial gets them, so
`{{ vfb.field.heading }}` prints safely as it is, and values compare as strings
(`{% if vfb.field.spots == 0 %}`). Anything else a partial prints (a global, a variable of your
own) isn't escaped for you: use `|e`.

### Variables

| Twig | |
|---|---|
| `{{ vfb.attrs }}` | The node's token attributes: `data-vf-scheme="dark"` for its look, `data-vf-variant="button:outline"` for its variant (its schema's defaults when the node has none; a look of `inherit` adds nothing), and its motion attributes unless the partial places them itself (below). In the editor's canvas, also `data-vfb-id` (a partial without `{{ vfb.attrs }}` gets it on its first element). Put it on the element the look and variant style. |
| `{{ vfb.enter }}`, `{{ vfb.interact }}`, `{{ vfb.stagger }}` | [Motion](PARTS.md#motion): the whole attribute, `data-vf-enter="rise"`, `data-vf-interact="lift"` or `data-vf-stagger`, or nothing. Each goes where you put it; one you don't use goes in `{{ vfb.attrs }}`, or on the partial's first element when there's no `{{ vfb.attrs }}`. Never an entrance and a hover preset on one element: give one of them its own helper on an inner element. |
| `{{ vfb.appearance.entrance }}`, `{{ vfb.appearance.interaction }}`, `{{ vfb.appearance.stagger }}` | The preset's name (`rise`, `lift`) or nothing; stagger `y` or nothing. |
| `{{ vfb.content }}` | A section's layouts, or a container's children. |
| `{{ vfb.field.<name> }}` | A field's value, escaped for HTML (below). |
| `{{ vfb.appearance.<name> }}` | A token control's value as CSS: `var(--vf-space-xl)`, following schemes. Also `.var` (the `var()` reference), `.value` (the build's value, `48px`), `.name` (`space.xl`) and `.label`. |
| `{{ vfb.appearance.container }}`, `{{ vfb.container }}` | A section's content width: `default`, `wide` or `full`. Put it on your wrapper as `data-vf-container="{{ vfb.container }}"`. |
| `{{ vfb.look }}`, `{{ vfb.variant }}` | The scheme's name (`dark`, or nothing) and the variant (`button:outline`). |
| `{{ vfb.narrow }}` | The component's `narrowLayout` name when its column is narrower than `below` grid columns, otherwise nothing. The column's width is in grid columns, from the presets it sits in (the editor works it out the same way for its "Shown as List here"), so it doesn't change with the screen. |
| `{{ vfb.span }}` | The width of the column the node sits in, in grid columns (12, 8, 4 …), from the presets it's nested in. |
| `{{ vfb.id }}`, `{{ vfb.type }}`, `{{ vfb.pattern }}` | The node's id, its part's name, and the pattern it came from. |
| `{{ vfb.preview }}` | `y` in the editor's canvas, otherwise nothing. |
| `{% for entry in vfb.entries %}`, `{{ vfb.count }}` | A query component's (or picked) entries, and how many (below). |

Write the helpers Builder looks for as they are here: `{{ vfb.attrs }}`, `{{ vfb.content }}`,
`{{ vfb.enter }}`, `{{ vfb.interact }}`, `{{ vfb.stagger }}` (whitespace control, `{{-`, and
`|raw` are fine). That's how verify, and the renderer, know the partial places them.

Each field, by type:

| Type | `{{ vfb.field.<name> }}` | Also |
|---|---|---|
| text, textarea, select, url | The value, escaped. | textarea: `.br` (line breaks as `<br>`) |
| richtext | The HTML, cleaned by Craft's HTML Purifier (no scripts or event attributes). | |
| link | The URL. | `.url`, `.label` |
| image | The file's URL. | `.url`, `.alt` (the alt text the page gives it, else the asset's alt text, else its title unless that's just its file name), `.title`, `.width`, `.height` |
| toggle | `1` when on, nothing when off. | |
| number | The number. | |

A value with children (an image, a link) prints as its own text, and its children are keys:
`{{ vfb.field.image }}` is the URL and `{{ vfb.field.image.alt }}` its alt text. It's false in
`{% if %}` when its own text is empty, and a child that isn't set is empty.

A field that its `showWhen` hides in the editor ([Parts](PARTS.md#conditional-fields)) still
has its value, the one it was last set to (or its default): the partial decides what it means.

Use `{% if %}` with any of them: `{% if vfb.field.eyebrow %}`, `{% if vfb.narrow == 'list' %}`,
`{% if vfb.count > 0 %}`.

Builder takes your `data-vfb-field` markers (and any other `data-vfb-` attribute) out of the HTML
it sends to visitors; they're only for the live canvas.

### Layouts

A layout renders as the preset's attributes from Variflow Tokens' layout stylesheet, with one
`<div>` per column:

```html
<div data-vf-layout="8/4" data-vf-order="reverse">
  <div>…the first column's items…</div>
  <div>…the second column's…</div>
</div>
```

The layout stylesheet (`{{ variflowLayoutCss() }}`, or `{{ variflowBuilderLayoutCss() }}` with or
without Tokens) sets the columns, the gutter and how they
stack. Each column's width is worked out from the presets around it (a 6/6 in the 8 of an 8/4
gives two columns of 4), for `vfb.span` and `vfb.narrow`. A layout with an entrance has it on the
same element: `<div data-vf-layout="8/4" data-vf-enter="rise">`.

### Motion

Builder's motion controls ([Parts](PARTS.md#motion)) output Variflow Tokens' motion attributes;
Tokens' `{{ variflowMotionCss() }}` styles and plays them. Output it **once**, in the page's
`<head>` (with `{{ variflowCss() }}` and `{{ variflowLayoutCss() }}`): a stylesheet and a small
deferred script. Without Tokens, `{{ variflowBuilderCss() }}` includes the same for
`design.json`'s presets (`{{ variflowBuilderMotionCss() }}` on its own).

- Entrances play once: those on the first screen as the page loads, the rest as each part scrolls
  into view. Without the script (no JavaScript, a crawler), nothing is ever hidden.
- `data-vf-stagger` on a section, container or listing plays the entrances inside it one after
  another (up to eight steps).
- Hover presets (`data-vf-interact`) play on hover and keyboard focus.
- Visitors who ask for reduced motion get the token file's reduced motion (`soften` by default:
  short fades, no movement, no stagger).

Without it the attributes are harmless, and nothing moves. The editor's **Play** says when the
page's template doesn't output it ([Editing](EDITING.md#motion)).

### Query components

A query component runs its query itself, through Craft's entry queries: the schema's sections and
order, on the current site, live entries only (enabled, posted and not expired), filtered by the
editor's categories, up to the editor's limit (never more than `maxLimit`). Each distinct query
runs once per request, however many times it's on the page.

In `{% for entry in vfb.entries %}…{% endfor %}` each `entry` is a row of Builder's values, not a
Craft entry element:

| Key | |
|---|---|
| `entry.title` | Its title. |
| `entry.url` | Its URL (empty for an entry without one). |
| `entry.postDate` | Its post date, as a timestamp: format it with `\|date` (`{{ entry.postDate\|date('M j, Y') }}`). |
| `entry.id`, `entry.slug` | |
| `entry.channel`, `entry.author_id` | Its section's handle, and its author's ID. |
| `entry.count`, `entry.total_results` | Its place (from 1), and how many there are. |
| the schema's `fields` | Each custom field the schema maps (`"fields": {"excerpt": "fh_lede"}` gives `entry.excerpt`): plain text escaped, rich text (CKEditor) as it is, an assets field as its first asset's URL. |

The rows also carry Builder for ExpressionEngine's names (`entry.entry_id`, `entry.url_title`,
`entry.entry_date`, `entry.permalink`), so a partial ported from EE keeps working. Twig's `loop`
works too.

When nothing matches, `vfb.entries` is empty and `vfb.count` is 0. With
`"hideHeadingWhenEmpty": true` the component isn't rendered at all, heading included; without it,
the partial still renders, so it can say there's nothing yet.

### Picked entries

A component with an `entries` field ([Parts](PARTS.md#picked-entries)) gives its partial the
same `vfb.entries` loop and keys as a query component, with the editor's picks in the editor's
order. They're fetched in **one query** however many are picked: the field's sections, on the
current site, live entries only.

A pick that's been deleted, disabled, moved to a section the field doesn't take, scheduled or
expired since is left out, quietly: no error on the page, and the rest keep their order. The
editor names a disabled, scheduled or expired pick with a quiet note ("Not shown while it's
disabled"); it isn't a page problem, and it shows again when the entry is enabled. A deleted pick,
or one in another section or site, shows as unavailable, saying why, with Remove.
`entry.count`, `entry.total_results` and `vfb.count` count what's rendered. More picks than `max`
(a page saved with that problem) render the first `max`.

With nothing to show (nothing picked, or none of them can be shown) and
`"hideHeadingWhenEmpty": true`, the component isn't rendered at all, heading included; without
it, the partial renders with an empty loop and `vfb.count` 0.

### When something's wrong

A node whose part has gone, that no longer validates against the parts or the live build (a token
removed, a preset renamed: an integrity problem), or whose partial is missing or doesn't parse (a
Twig syntax error), **renders nothing** on the site, and Builder writes what and why to Craft's
log, as a warning under `variflow-builder`. The rest of the page renders. In the editor's canvas
a notice shows in its place.

A node with only a [content problem](#content-and-integrity-problems) (an empty required field,
text over its `maxLength`, a component in too narrow a column) renders what it has, with no
notice: a page saved with problems shows what's there.

In the editor's canvas every node's element also carries `data-vfb-id` (on the element with
`{{ vfb.attrs }}`, else on the partial's first element), for selection
([Parts › Previewing in the editor](PARTS.md#previewing-in-the-editor)). Visitors' pages, and
Craft's own Preview, never have `data-vfb-*` attributes or the canvas's script.

## A worked example

A component (`product_card.component.json`) and its partial:

```json
{
  "name": "product_card",
  "label": "Product card",
  "description": "A product: photo, tag, name and price.",
  "version": 1,
  "fields": [
    { "name": "image", "label": "Photo", "type": "image", "inline": true },
    { "name": "name", "label": "Name", "type": "text", "required": true, "maxLength": 80, "inline": true },
    { "name": "price", "label": "Price", "type": "text", "maxLength": 20 },
    { "name": "tag", "label": "Tag", "type": "text", "maxLength": 24 },
    { "name": "url", "label": "Product link", "type": "url" }
  ],
  "appearance": {
    "variant": { "label": "Card style", "group": "card", "default": "card:raised" },
    "tag_colour": { "label": "Tag colour", "group": "color", "type": "color", "default": "color.feedback.info" }
  },
  "minSpan": 3
}
```

```twig
<article class="card" {{ vfb.attrs }}>{% if vfb.field.image %}
  <img src="{{ vfb.field.image }}" alt="{{ vfb.field.image.alt }}" data-vfb-field="image">{% endif %}{% if vfb.field.tag %}
  <span class="badge" style="--tone: {{ vfb.appearance.tag_colour }};">{{ vfb.field.tag }}</span>{% endif %}
  <h3><a href="{{ vfb.field.url }}" data-vfb-field="name">{{ vfb.field.name }}</a></h3>
  <p class="price">{{ vfb.field.price }}</p>
</article>
```

A page with a band holding two of them side by side:

#### The tree

```json
{"v": 1, "sections": [
  {"section": "band", "look": "scheme:light", "appearance": {"space_above": "space.xl"},
   "layouts": [
     {"preset": "6/6", "columns": [
       [{"type": "product_card", "fields": {"name": "Alder 28L Daypack", "price": "$148", "tag": "Repairable for life", "url": "/shop/alder"},
         "appearance": {"tag_colour": "color.feedback.success"}}],
       [{"type": "product_card", "variant": "card:flat", "fields": {"name": "Cedar Camp Mug", "price": "$24", "url": "/shop/mug"}}]
     ]}
   ]}
]}
```

And what `{{ entry.pageBuilder }}` outputs (the band's partial is `<section class="band"
{{ vfb.attrs }} style="padding-top: {{ vfb.appearance.space_above }};"><div class="wrap"
data-vf-container="{{ vfb.container }}">{{ vfb.content }}</div></section>`):

```html
<section class="band" data-vf-scheme="light" style="padding-top: var(--vf-space-xl);"><div class="wrap" data-vf-container="default"><div data-vf-layout="6/6"><div><article class="card" data-vf-variant="card:raised">
  <span class="badge" style="--tone: var(--vf-color-feedback-success);">Repairable for life</span>
  <h3><a href="/shop/alder">Alder 28L Daypack</a></h3>
  <p class="price">$148</p>
</article></div><div><article class="card" data-vf-variant="card:flat">
  <h3><a href="/shop/mug">Cedar Camp Mug</a></h3>
  <p class="price">$24</p>
</article></div></div></div></section>
```

Rename `color.feedback.success` in Variflow Tokens with **Rewrite references** and this page's tree
is rewritten with it; **Undo** puts it back. Token usage lists the page, and a token build that
removes a token this page uses is refused.
