# Parts

Editors build pages in Variflow Builder from **parts** that you, the developer, write as files in
the site's repo. There are three kinds:

| Kind | Files | What it is |
|---|---|---|
| Section shell | `<name>.section.json` + `<name>.section.twig` | The top level of a page: a band with a look, spacing and a width, holding layouts. |
| Component | `<name>.component.json` + `<name>.component.twig` | Something a column holds: a heading, a button, a card. A **container** holds other components; a **query component** lists entries. |
| Pattern | `patterns/<name>.pattern.json` | A saved piece of a page, built from sections and components. No partial of its own. Site builders can also save patterns from the page editor ([Saved patterns](#saved-patterns)). |

Each schema (`.json`) says what editors fill in and which design choices they get. Each partial
(`.twig`) is the Twig template that renders it. Parts style **only with design tokens**: a
schema can offer a scheme, a step from a token group or a component variant, never a colour, size
or font written out.

The schemas are the same format as Builder for ExpressionEngine's, so a part's `.json` file works
in both editions; only the partial is written for each CMS.

Check your parts with [`php craft variflow-builder/verify`](VERIFY.md), or on **Variflow Builder ›
Parts** in the control panel, where you can also
[edit sections and components](#editing-parts-in-the-control-panel). To style them with plain CSS
or a framework (Tailwind, Bootstrap and others), see [Bring your own CSS](BRING-YOUR-OWN-CSS.md).

## The folder

Parts live in one folder in your site's templates:

```
templates/_sections/
├── hero.section.json        + hero.section.twig
├── band.section.json        + band.section.twig
├── heading.component.json   + heading.component.twig
├── card.component.json      + card.component.twig          (a container)
├── latest_entries.component.json + latest_entries.component.twig   (a query component)
├── design.json              (without Variflow Tokens: schemes, styles, values, grid, motion)
├── groups.json              (optional: the Library's group order)
├── icons/                   (optional: your own icons)
│   └── people.svg
└── patterns/
    └── newsletter_card.pattern.json
```

- `_sections/` starts with an underscore, so Craft never routes a request to it.
- On a multi-site install every site uses the same folder. Each site checks the parts against its
  own live token build (without Variflow Tokens, against the one `design.json` in this folder),
  and saved patterns belong to a site.
- File names are lowercase: letters, digits and underscores, then `.section.json`,
  `.component.json` or `.pattern.json`. Three more are allowed: `design.json` (without Variflow
  Tokens: [Without Variflow Tokens](WITHOUT-TOKENS.md#designjson)), `groups.json` ([Library
  groups](#library-groups)) and SVG files in `icons/` ([Your own icons](#your-own-icons)). Anything
  else in the folder is reported as a warning and ignored.
- A site with no `_sections/` folder has no parts. That's a note, not an error.
- Change them in your code editor and deploy them like templates, or edit sections and
  components on **Variflow Builder › Parts**
  ([Editing parts in the control panel](#editing-parts-in-the-control-panel)).
  [`variflow-builder/export-pattern`](#exporting-a-saved-pattern) writes a pattern file when you
  run it. Nothing else writes them.

## Editing parts in the control panel

**Variflow Builder › Parts** lists every part, with its files and problems, checked against the
live token build (or, without Variflow Tokens, against `design.json`; if there isn't one, a note
says so). A section's or
component's name opens it; **New part** at the top starts one.

- **The edit page** has the part's **Settings** (the `.json` schema) and **Template** (the
  `.twig` partial) in two code fields. Beside them: what editors get from the part (its kind,
  version, fields and appearance), the pages that use it (linked to each entry), its revisions
  and **Delete this part**. A user who can't change it sees the files read-only.
- **Check** runs the same checks as [`variflow-builder/verify`](VERIFY.md) on your changes without
  saving them, and lists each problem with its file and line. A problem the change causes
  elsewhere (a container that accepts the component, a pattern that uses a field) is listed too,
  marked as in another file this change affects.
- **Save** checks first. Errors stop it, so a mistake never reaches the page editor or the site;
  warnings don't. Problems the site already had in other parts don't stop it either.
- **If the files changed on disk** after you opened them (a deploy, a code editor, another
  user), Save doesn't overwrite them. It shows what changed between the disk version and yours;
  **Save** again to put yours over it.
- **New part** starts from a small working section or component, or a copy of an existing part
  under a new name. Nothing is written until you create it, and it's checked first.
- **Revisions:** every save keeps the version saved, and first the version on disk when it was
  changed outside the control panel, so that isn't lost either. The last 20 per part are kept.
  Compare one with the current files, or open it and save it to restore it.
- **Delete** removes both files. It's refused while any page uses the part (they're listed), or
  when removing it would break another part. A deleted part's last version stays in its revisions,
  and **Deleted parts** on Variflow Builder › Parts brings it back.
- **Renaming** isn't offered: pages store a part's name. Make a copy under the new name instead.
- Writes are atomic: each file is written beside the old one and renamed over it, so a reader
  sees the old file or the new one, never part of either. Nothing extra is left in `_sections/`.

**Who can:** **View parts and verify them** opens the page and every part, read-only. Beneath it,
**Edit parts**, **Create parts** and **Delete parts** allow those (admins always may). If the web
server can't write to `_sections/`, the edit page opens read-only and says why
([Who can do what](README.md#who-can-do-what)).

**Version control:** an edit here changes the files on that server only. Parts are template code,
so editing them follows Craft's `allowAdminChanges`: where admin changes are off (production,
usually), Variflow Builder › Parts shows the files read-only, with a note saying why. Edit them in
the repo and deploy them. `config/variflow-builder.php` can say otherwise:

```php
return [
    'cpEditing' => false,  // off everywhere, even where admin changes are on
    // 'cpEditing' => true, // on, even where admin changes are off
];
```

With editing on where parts are deployed from a repo, copy changes made here back into it before
the next deploy overwrites them. Patterns aren't edited here: saved patterns have **Variflow
Builder › Saved patterns**, and pattern files are edited in your repo.

## Common keys

Every schema is a JSON object. Unknown keys are errors, so a typo (`"lable"`) is caught rather
than ignored; verify suggests the key you meant.

| Key | | |
|---|---|---|
| `name` | required | The part's name: lowercase letters, digits and underscores, starting with a letter. It must match the file name (`hero` for `hero.section.json`) and is unique per kind. |
| `label` | required | What editors see. |
| `description` | required | A sentence for the part picker. |
| `icon` | optional | An icon name (lowercase letters, digits, hyphens), such as `image` or `table-columns`: the part's icon in the editor's Library, Plan and the canvas's selection tab. One of Builder's, or your own in `icons/`. See [Icons](#icons). |
| `group` | optional | Components and patterns: the Library group it's listed under, such as `"Media"`. Text, at most 40 characters. Without one it's under **Other**. See [Library groups](#library-groups). |
| `thumbnail` | optional | An image the Library shows on the part's card: an asset ID, `"asset:<name>"`, a URL or a site path. See [Thumbnails](#thumbnails). |
| `version` | required | A whole number, 1 or more. Raise it when you change a part in a way stored pages should know about. |
| `$comment` | optional | Your own notes. Ignored. |
| `preview` | optional | Sections and components: how the editor's canvas shows an edit. `"swap"` (the default) redraws just the section; `"reload"` reloads the whole page. See [Previewing in the editor](#previewing-in-the-editor). |

### Icons

The editor draws its own small set of icons (it uses no icon font), and your own from
`_sections/icons/`. A part's icon is:

1. your icon `icons/<icon>.svg`, if there is one for its `icon` ([Your own icons](#your-own-icons));
2. otherwise Builder's, if its `icon` is one of the names below;
3. otherwise Builder's icon for the part's `name`, if that's one of them (a component called
   `heading` gets the heading icon, `quote` the quote, `image` the image);
4. otherwise its kind's: a section, a component or a pattern (layouts and columns have their own).

An `icon` that's neither yours nor Builder's is a warning in verify (`icon_missing`), and the part
falls back to (3) or (4). Verify also checks the name's form (lowercase letters, digits, hyphens).

| Names | |
|---|---|
| `heading` | A heading. |
| `paragraph`, `text` | Text. |
| `image`, `photo`, `picture`, `gallery`, `hero` | An image. |
| `button`, `buttons`, `actions`, `hand-pointer` | A button, or a row of them. |
| `link`, `arrow-right`, `more-link` | A link. |
| `list`, `list-ul`, `list-ol`, `features` | A list. |
| `star`, `feature` | A feature. |
| `quote`, `quote-left`, `quote-right`, `testimonial` | A quote. |
| `square`, `card` | A card. |
| `panel`, `window-maximize` | A panel. |
| `tag` | A product or a label. |
| `newspaper` | Stories, entries. |
| `calendar`, `calendar-days` | Dates, events, trips. |
| `book`, `book-open` | Reading, stories. |
| `envelope`, `newsletter` | A sign-up, email. |
| `megaphone`, `bullhorn`, `cta` | A call to action. |
| `house`, `home` | A home page part. |
| `bars`, `band` | A band. |
| `footer`, `window-minimize` | A footer. |
| `columns3`, `table-columns` | Columns. |
| `lines`, `grip-lines` | Rows. |
| `mountain`, `person-hiking` | The outdoors. |
| `video`, `film`, `circle-play` | Video. |
| `map`, `map-location-dot`, `location-dot` | A map, a place. |
| `form` | A form. |
| `divider`, `minus`, `hr` | A divider. |
| `accordion` | An accordion. |
| `table` | A table. |
| `people`, `users`, `user-group`, `team` | People. |
| `organization`, `organisation`, `building`, `company` | Organizations. |
| `venue`, `map-pin`, `location`, `place` | Venues. |
| `download`, `downloads`, `file`, `file-arrow-down` | Downloads, files. |
| `section`, `component`, `cube`, `pattern`, `layout`, `column` | The kinds' own icons. |

### Your own icons

Put an SVG in `_sections/icons/`, named for the icon (`icons/people.svg`, lowercase letters,
digits and hyphens), and use the name as a part's `icon`:

```json
{ "name": "speakers", "label": "Speakers", "description": "The people speaking.", "icon": "speakers", "version": 1 }
```

Your icon wins over Builder's of the same name (verify notes it). Nothing else changes: no
JavaScript to write, and the editor's own files stay as they are.

The editor draws only what's safe, so each file is cleaned when the parts are read:

- **Kept:** `svg`, `g`, `path`, `circle`, `ellipse`, `line`, `polyline`, `polygon`, `rect` and
  `title`; their geometry (`d`, `x`, `y`, `width`, `height`, `cx`, `cy`, `r`, `rx`, `ry`, `x1`…`y2`,
  `points`), `fill`, `fill-rule`, `stroke` and the other `stroke-` attributes, `transform`,
  `opacity`, and the root's `viewBox`.
- **Removed:** everything else, with what it holds: `script`, `style`, `foreignObject`, `use`,
  `image`, `defs`, `text`, links, every `on…` attribute, every `href`, `style="…"`, and any value
  pointing outside the icon (`url(…)`). Verify warns `icon_cleaned` and says what went. IDs,
  classes, namespaces, comments and an editor's metadata go without a word.
- **Refused:** files over 16 KB, files that aren't well-formed XML, a root that isn't `<svg>`, XML
  entities, and an icon with nothing left to draw (`icon_refused`, a warning). Parts using it get
  Builder's fallback.
- **Colours:** fixed fills and strokes become `currentColor`, so your icons take the editor's
  colours like Builder's. To keep an icon's own colours, put `data-vfb-keep-colors=""` on its
  `<svg>` (it's XML, so the attribute needs a value).
- **Size and stroke:** drawn at Builder's size; without a `viewBox` it's taken from `width` and
  `height`, else Builder's 24-unit grid. Where the file doesn't set them, strokes are 1.75 wide with
  round caps and joins, as Builder's are. Draw on a 24-unit grid with a 1.75 stroke to match.

Icons exported from Figma (stroke or fill, no extras) arrive unchanged apart from their colour.

### Library groups

Give components and patterns a `group` and the editor's Library lists them in collapsible
groups: `"group": "Media"`. Groups help editors find their way once a library grows; they change
nothing on the page. (The key is `group`, not `category`: `category` is a [query
control](#query-components).)

- Groups are listed in the order `_sections/groups.json` gives, a list of names:

  ```json
  ["Text", "Media", "Layout helpers", "Calls to action", "Listings", "Forms"]
  ```

  Without that file (or for groups it doesn't name) they follow the order parts first use them,
  by file name. Names it gives that no part uses aren't shown. A `groups.json` that isn't a list of
  names is a warning (`bad_groups`) and is ignored.
- Parts without a `group` are under **Other**, always last. If no component has a group, the
  Library lists them all under Components.
- Patterns without a group stay under **Section patterns** and **Content patterns**.
- A field that allows only some components shows only the groups that have something it allows
  ([the field's settings](PAGES.md#the-builder-field)), and its settings list the components by
  group.
- The Library's search looks through every group (group names too) and opens each group with a
  match. Which groups an editor has collapsed is remembered in their browser, per site and field.

Fernhaven's parts use Text, Media, Layout helpers, Calls to action, Listings and Forms.

### Thumbnails

Editors recognise a part faster by its look than by its name. Give a section shell, component or
pattern a `thumbnail` and the Library's **Comfortable** cards show it above the name (at 16:9,
cropped to fill; **Compact** rows keep the icon):

```json
{
  "name": "hero",
  "label": "Hero",
  "description": "A full-bleed photo with a card of content over it.",
  "icon": "image",
  "thumbnail": 42,
  "version": 1
}
```

- **A thumbnail is an image like any other**: made by you (a screenshot of the part works well),
  uploaded to Craft's Assets, and named as an image field's value is: an asset ID (`42`, or
  `"42"`), `"asset:<name>"` (a Variflow asset), a URL or a site path. Craft serves it from its own
  URL; Builder keeps no copy and has no thumbnails folder. Any size works: the Library shows it
  small, and lazily. (ExpressionEngine's `{file:…}` and `{filedir_…}` forms pass the schema check,
  so a schema shared with Builder for ExpressionEngine stays valid, but Craft finds no file for
  them.)
- **Setting one in the control panel.** Variflow Builder › Parts › Edit has a **Thumbnail**
  control, with an image field's **Upload**, **Choose file** (Craft's asset selector) and **From
  Assets** buttons, a preview and **Remove**. **Save** writes `"thumbnail"` (the asset's ID) into
  the part's settings (the rest of the file as you wrote it), checked like any edit and kept as a
  revision. Saved patterns have the same control on Variflow Builder › Saved patterns › Edit. Only users
  who can edit parts (or save patterns) there get it.
- **No thumbnail? A drawn one.** Patterns and section shells without one get a **schematic**,
  drawn in the browser from their tree: sections stacked, each layout's columns at their widths
  on the grid, and each component as a block with its icon (two layout levels deep; anything
  deeper is a plain block; at most 24 blocks, then "+N"). Components without a thumbnail keep
  their icon. So every pattern has a picture without anyone making one.
- **A thumbnail never blocks anything.** A reference whose file isn't there (the asset was
  deleted, or the database didn't travel with the part files) or isn't an image shows the
  fallback, and the part editor's Check warns (`thumbnail_missing`, `thumbnail_not_image`:
  [Verifying parts](VERIFY.md#thumbnails)). A reference that isn't one of the forms above is an
  error (`bad_thumbnail`), like any bad key.
- **Moving a site.** An asset ID means this install's asset: copy the files and the database
  together, or set the thumbnails again on the new site. A URL or a Variflow asset needs no
  asset record.

## Fields

`fields` is a list of what editors fill in. Sections and components have fields; patterns don't.

```json
"fields": [
  { "name": "text", "label": "Heading", "type": "text", "required": true, "maxLength": 160, "inline": true },
  { "name": "level", "label": "Level", "type": "select", "default": "h2",
    "options": [{ "value": "h2", "label": "Section (h2)" }, { "value": "h3", "label": "Sub-section (h3)" }] }
]
```

Every field has:

| Key | | |
|---|---|---|
| `name` | required | Unique in the part. Lowercase letters, digits and underscores; it can't start with `vfb`. |
| `label` | required | What editors see. |
| `type` | required | One of the types below. |
| `required` | optional | `true` or `false` (the default). |
| `default` | optional | The value a new part starts with. It must suit the type (below). |
| `inline` | optional | `true`: editable in place on the editor's live canvas. The partial must mark the element with `data-vfb-field="<name>"`. Text, textarea, rich text, link and image fields can be inline. |
| `instructions` | optional | Help text under the field. |
| `showWhen` | optional | Show the field only when another field has certain values ([below](#conditional-fields)). |

The types, and their own options:

| Type | Options | Default |
|---|---|---|
| `text` | `maxLength`, `placeholder` | a string (`""`) |
| `textarea` | `maxLength`, `rows`, `placeholder` | a string |
| `richtext` | `toolbar`: `minimal`, `basic` or `full` | a string |
| `url` | `placeholder` | a string |
| `link` | none; a URL and its label | `{"url": "…", "label": "…"}` or `null` |
| `image` | `directories`: `"all"` or a list of volumes (IDs, handles or names) | `null` (editors pick the file). Stored as an asset ID, a path or URL, or `asset:<name>` (a Variflow asset); with alt text `{"file": …, "alt": "…"}`; decorative `{"file": …, "decorative": true}`, whose `.alt` is `""` |
| `select` | `options` (required): a list of `{"value": …, "label": …}` | one of the values (the first, if left out) |
| `toggle` | none | `true` or `false` |
| `number` | `min`, `max`, `step` | a number within min and max, or `null` |
| `entries` | `channels` (required), `status`, `min`, `max` (required), `fields`, `hideHeadingWhenEmpty`: [Picked entries](#picked-entries) | `[]` (editors pick the entries) |

An option that belongs to another type is an unknown key. A select option's value can't be a
styling value (`"#ff0000"`, `"24px"`): offer a token group as an appearance control instead.

A `richtext` field uses Craft's CKEditor plugin, with a small toolbar, when it's installed and
enabled; without it, editors get a plain textarea. Either way the page stores HTML, cleaned when
it renders.

**Craft's names for EE's words.** The schema format is shared with Builder for ExpressionEngine,
so some keys use EE's words. On Craft a **channel** is a section (by handle), an **upload
directory** is a volume, and a **category group** is a category group (by ID, handle or name).

### Conditional fields

`showWhen` shows a field only when an earlier `select` or `toggle` field of the same part has
certain values, so editors don't see options that don't apply:

```json
{ "name": "focus", "label": "Focus", "type": "select", "default": "center",
  "options": [{ "value": "center", "label": "Centre" }, { "value": "top", "label": "Top" }],
  "showWhen": { "field": "shape", "not": "original" } },
{ "name": "align", "label": "Align", "type": "select", "default": "start",
  "options": [{ "value": "start", "label": "Start" }, { "value": "end", "label": "End" }],
  "showWhen": { "field": "size", "in": ["natural"] } }
```

- `{"field": <name>, "in": [values…]}` shows it for those values; `{"field": <name>, "not":
  <a value, or a list>}` shows it for any other. A select's values are its option values; a
  toggle's are `true` and `false`. The named field's default counts when a node hasn't set it.
- `variflow-builder/verify` checks what it names: a field of the same part (`show_when_field`),
  listed earlier, so the inspector reads top down; a `select` or `toggle` (`show_when_type`);
  values that field can have (`show_when_value`); and one level only: the named field can't have
  a `showWhen` of its own (`show_when_chain`), so there's no chain and no cycle. A field can't
  name itself.
- **A hidden field keeps its value.** The inspector doesn't show it, but the page keeps what it
  was set to, so switching back brings it back. A `required` field that's hidden isn't required.
- **The renderer still passes it.** `{{ vfb.field.focus }}` is there whether the field shows or
  not, so the partial decides what a hidden value means (Fernhaven's Image writes `data-focus`
  only when the shape crops), as it would without `showWhen`.

## Appearance

`appearance` is the design choices a part offers editors, by control name. Every control is backed
only by tokens (or, for [motion](#motion), the token file's presets) and has a `default`. There are
four kinds, and the motion controls.

```json
"appearance": {
  "look": { "schemes": "all", "default": "light" },
  "space_above": { "label": "Space above", "group": "space", "type": "dimension", "default": "space.none" },
  "variant": { "label": "Style", "group": "component.button", "default": "button:primary" },
  "container": { "allowed": ["default", "wide"], "default": "default" }
}
```

**`look`**: a scheme from the token file.

| Key | |
|---|---|
| `schemes` | `"all"` (the default) or a list of scheme names, without `scheme:` (`["light", "dark"]`). |
| `default` | A scheme name, or `"inherit"`: no scheme of its own, so it takes the section's. |
| `label` | Optional (`Look`). |

**`variant`**: a component variant group from the token file
(Variflow Tokens' guide, *Token files › Component variants*).

| Key | |
|---|---|
| `group` | `"component.button"`, or just `"button"`. |
| `default` | A variant reference: `"button:primary"`. |
| `label` | Optional (`Style`). |

**`container`** (sections only): the content width, from the grid's containers.

| Key | |
|---|---|
| `allowed` | Any of `"default"`, `"wide"` and `"full"` (all three when left out). `default` and `wide` are the token file's `grid.container.*`; `full` is the whole width. |
| `default` | One of `allowed`. It's also the section's default content width; a section without a container control is `default`. |
| `label` | Optional (`Width`). |

**Any other name** (`spacing`, `space_above`, `gap`, `tag_colour`, …): a step from a token group.

| Key | |
|---|---|
| `group` | required: a token group path, such as `space` or `color.feedback`, or a list of them (`["color.action", "color.feedback", "color.bark"]`) that don't overlap. Editors pick one of their tokens, never one the token file hides (`"hidden": true`). |
| `type` | optional: the token type the group must hold (`dimension`, `color`, …). A control named `spacing` is `dimension` unless it says otherwise. |
| `default` | required: a token in the group (in one of them, for a list), such as `space.xl`. |
| `label` | optional (from the name). |

### Motion

Three motion controls, backed only by the token file's motion presets (Variflow Tokens' guide,
*Token files › Motion presets*). Editors pick a preset by name, never a timing.

```json
"appearance": {
  "entrance": { "allowed": "all", "default": "none" },
  "interaction": { "allowed": ["lift"], "default": "none" },
  "stagger": { "default": false }
}
```

**`entrance`** (sections and components): how the part arrives as it scrolls into view.

| Key | |
|---|---|
| `allowed` | `"all"` (the default) or a list of entrance presets' names, without `motion:` (`["rise", "fade"]`). |
| `default` | `"none"` (the default) or one of `allowed`. |
| `label` | Optional (`Entrance`). |

A section's entrance also gives its **layouts** one: an editor can pick one of the same presets
for each layout (`"none"` by default, whatever the section's own default is). Builder puts it on
the layout's own `<div data-vf-layout>`.

**`interaction`** (components only): what it does on hover and keyboard focus (`lift`, `press`…).
The same keys as `entrance` (label `Hover`), with interaction presets.

**`stagger`** (sections, containers, and listings: a component with a `query` or an entries
field): the entrances of what's in it play one after another, a short step apart, instead of all
at once.

| Key | |
|---|---|
| `default` | `false` (the default) or `true`. |
| `label` | Optional (`Stagger`). |

What's stored is `motion:<name>` in the node's `appearance` (`"entrance": "motion:rise"`), so,
with Tokens, its usage, its build guard (a build that removes a preset pages use is refused) and
remap cover it, and a structured pattern can list `entrance`, `interaction` and `stagger` in
`editable`. `"none"` over a default is stored as `"none"`; stagger as `true` or `false`.

What verify checks, against the live build:

- a default preset the build doesn't have, or of the other kind (`motion_unknown`,
  `motion_wrong_kind`), fails;
- a name in `allowed` the build doesn't have is a warning (`motion_missing`): editors aren't
  offered it;
- a part with both `entrance` and `interaction` whose partial doesn't place one of them itself is a
  warning (`motion_same_element`): an element can't have both (their transitions clash), so put
  `{{ vfb.interact }}` (or `{{ vfb.enter }}`) on an inner element. Until you do, the hover preset
  is left out when both are set.

Motion needs a token file with motion presets, or, without Tokens, `motion` in `design.json`
([Without Variflow Tokens](WITHOUT-TOKENS.md#designjson)). Without them the controls are hidden,
pages output no motion, and verify says so in a note; everything else works.

The page's template outputs the motion stylesheet and script once: Tokens'
`{{ variflowMotionCss() }}` ([Pages](PAGES.md#motion)), or `{{ variflowBuilderCss() }}` (or
`{{ variflowBuilderMotionCss() }}`) without Tokens. The partial helpers are in
[Pages › Variables](PAGES.md#variables).

### Space above and Space below

Every component also gets two appearance options you don't declare: **Space above** and **Space
below**, from the site's spacing scale (the `space` token group). An editor picks a step for one
item; **Standard**, the default, outputs nothing, so your stylesheet's own spacing applies. A
picked step is an inline margin on the component's outer element (`margin-block-start` and
`margin-block-end`, such as `var(--vf-space-8)`), added to the first element of its rendered
partial, so it overrides the gap your CSS puts between items with nothing to add to the
stylesheet.

- The partial needs **one outer element**: markup that starts with text can't take the margin.
  Wrap it in an element.
- They're stored like any appearance value (`"appearance": {"space_above": "space.8"}`), so the
  checks, locks, `editable` lists in structured patterns, and Variflow Tokens' usage, renames and
  remaps cover them.
- A component that declares its own `space_above` or `space_below` control keeps it. Add
  `"spacing": false` to a component's schema to leave both out (a divider, a full-bleed band).
- Another group: `'spacing' => 'size.gap'` in `config/variflow-builder.php`. `false` (or `''`,
  `'n'`) turns them off everywhere. Verify warns (`spacing_group_missing`) when the group has no
  dimension tokens in the live build.
- Sections already offer their own spacing controls, so they don't get these.

### Tokens only

There are no free colours, sizes or fonts anywhere in a part. Verify fails a schema that tries
one, such as a `"color"` key, a control's default of `"24px"`, `"#1e2420"`, `"var(--x)"` or a
font stack, or a container width in pixels. Name a token group instead, and add the tokens to the
token file if they aren't there.

## Sections

A section shell (`*.section.json`) is the top level of a page. It holds layouts: a layout preset
from the grid with a list of items per column. Besides the common keys, fields and appearance:

| Key | | |
|---|---|---|
| `presets` | optional | `"all"` (the default: every preset in the grid) or a list of preset names (`["full", "8/4"]`). |
| `content` | optional | `"open"` (the default): editors add, remove and arrange layouts and components. `"fixed"`: the section always has the layouts in `tree`; editors fill them in. |
| `tree` | for fixed | The layouts it starts with (open) or always has (fixed), in the [tree shape](#trees). |

The section's default content width is its `container` control's default (or `default`).

#### `cta.section.json`

```json
{
  "name": "cta",
  "label": "Call to action",
  "description": "A band that asks for one thing: copy and buttons, with an optional card beside them.",
  "icon": "bullhorn",
  "version": 1,
  "appearance": {
    "look": { "schemes": ["brand", "dark", "seasonal"], "default": "brand" },
    "space_above": { "label": "Space above", "group": "space", "type": "dimension", "default": "space.3xl" },
    "space_below": { "label": "Space below", "group": "space", "type": "dimension", "default": "space.3xl" },
    "container": { "allowed": ["default", "wide"], "default": "default" }
  },
  "presets": ["full", "8/4", "6/6"],
  "content": "open",
  "tree": [
    {
      "preset": "8/4",
      "columns": [
        [
          { "type": "heading", "fields": { "level": "h2" } },
          { "type": "button", "variant": "button:primary" }
        ],
        [
          { "type": "card", "look": "scheme:light", "children": [{ "type": "heading", "fields": { "level": "h3" } }] }
        ]
      ]
    }
  ]
}
```

## Components

A component (`*.component.json`) is something a column holds. Besides the common keys, fields and
appearance (any control but `container`):

| Key | | |
|---|---|---|
| `children` | optional | Makes it a **container** (a card, tabs, an accordion): `{"accepts": [component names] or "all", "min": 0, "max": …}`. Containers hold components, not layouts or sections. Every name in `accepts` must be a component. |
| `minSpan` | optional | The narrowest column it fits, in grid columns. Between the grid's `minSpan` and its `columns`; the grid's `minSpan` when left out. |
| `narrowLayout` | optional | An alternative for narrow slots: `{"below": 8, "name": "list", "label": "List"}`. In a slot narrower than `below` grid columns the partial gets `vfb.narrow` = `list`, so three across can become a list. The editor's Plan and inspector say so where it applies ("Shown as List here": `label` is the word they use). The slot is the column's width in the grid, from the presets it's nested in, so the same markup is used on every screen. |
| `query` | optional | Makes it a **query component** (below). A query component can't also be a container. |

#### `card.component.json`

```json
{
  "name": "card",
  "label": "Card",
  "description": "A card holding a few components: Raised or Flat, in its own scheme or the band's.",
  "icon": "square",
  "version": 1,
  "appearance": {
    "variant": { "label": "Card style", "group": "component.card", "default": "card:raised" },
    "look": { "schemes": "all", "default": "inherit" }
  },
  "children": { "accepts": ["heading", "text", "button", "image"], "min": 1, "max": 6 },
  "minSpan": 3
}
```

#### `card.component.twig`

```twig
{# A container: its children render at vfb.content. #}
<div class="card" {{ vfb.attrs }}>
  <div class="card__body">{{ vfb.content }}</div>
</div>
```

### Parts that draw both sides themselves

Editors flip a layout's sides with **Swap columns** ([Editing › Swapping sides](EDITING.md#swapping-sides)):
the columns, their widths and the phone order turn round, and the markup is the layout's usual
markup. A section or component that draws a "media and text" pair itself, with no layout in it,
has nothing for Swap columns to turn round. If editors should choose the side, give the part its
own option, a `select` field, and let the partial turn it into a class or an attribute:

```json
{ "name": "media_side", "label": "Photo side", "type": "select", "default": "left",
  "options": [{ "value": "left", "label": "Left" }, { "value": "right", "label": "Right" }] }
```

```twig
<article class="media-text media-text--{{ vfb.field.media_side }}" {{ vfb.attrs }}>
  <div class="media-text__media" data-vfb-field="image">…</div>
  <div class="media-text__body">…</div>
</article>
```

```css
.media-text { display: grid; gap: var(--vf-space-xl); }
@media (min-width: 48em) {
  .media-text { grid-template-columns: 2fr 1fr; }
  .media-text--right { grid-template-columns: 1fr 2fr; }
  .media-text--right .media-text__media { order: 2; }
}
```

CSS `order` only changes where the media is drawn: the markup, and so the reading order, stays as
written, and on phones (one column, outside the media query) the media stays on top. To move it
in the markup instead, write the media element twice, each in a
`{% if vfb.field.media_side == "…" %}` (Fernhaven's story teaser does this, with
`data-vf-order="reverse"` so the photo still comes first on phones). Builder adds no field type or
attribute for this.

### Recommended image part

An image should fill its column unless the editor says otherwise. Two things go wrong without
care: `<figure>` has a 40 px margin in every browser, and an `<img>` with no width is its own
size. Fernhaven's `image` component is a pattern to copy: positioning is a few `select` fields
(fixed lists, never free values), and the partial turns each choice into a class or data
attribute that your stylesheet styles. Abridged from `image.component.json`:

```json
"fields": [
  { "name": "image", "label": "Image", "type": "image", "required": true, "inline": true },
  { "name": "alt", "label": "Alt text", "type": "text", "required": true, "maxLength": 200 },
  { "name": "size", "label": "Size", "type": "select", "default": "fill",
    "options": [{ "value": "fill", "label": "Fill the column" }, { "value": "natural", "label": "Natural (never wider than the column)" }] },
  { "name": "shape", "label": "Shape", "type": "select", "default": "original",
    "options": [{ "value": "original", "label": "Original" }, { "value": "wide", "label": "Wide (16:9)" }, { "value": "square", "label": "Square (1:1)" }] },
  { "name": "focus", "label": "Focus", "type": "select", "default": "center",
    "options": [{ "value": "center", "label": "Centre" }, { "value": "top", "label": "Top" }],
    "instructions": "The part of the photo kept when Shape crops it.",
    "showWhen": { "field": "shape", "not": "original" } },
  { "name": "align", "label": "Align", "type": "select", "default": "start",
    "options": [{ "value": "start", "label": "Start" }, { "value": "center", "label": "Centre" }, { "value": "end", "label": "End" }],
    "instructions": "Where a Natural-size photo sits in the column.",
    "showWhen": { "field": "size", "in": ["natural"] } }
],
"appearance": {
  "corners": { "label": "Corners", "group": "radius", "type": "dimension", "default": "radius.lg" }
}
```

```twig
<figure class="fh-figure fh-figure--{{ vfb.field.size }} fh-figure--{{ vfb.field.shape }}"{% if vfb.field.shape != "original" %} data-focus="{{ vfb.field.focus }}"{% endif %}{% if vfb.field.size == "natural" %} data-align="{{ vfb.field.align }}"{% endif %} style="--fh-figure-radius: {{ vfb.appearance.corners }};">
  <img src="{{ vfb.field.image }}" alt="{{ vfb.field.alt }}" data-vfb-field="image">
</figure>
```

```css
.fh-figure { margin: 0; }
.fh-figure img { display: block; width: 100%; height: auto; border-radius: var(--fh-figure-radius); }
.fh-figure--natural img { width: auto; max-width: 100%; }
.fh-figure--natural[data-align="center"] img { margin-inline: auto; }
.fh-figure--natural[data-align="end"] img { margin-inline-start: auto; }
.fh-figure--wide img, .fh-figure--square img { object-fit: cover; }
.fh-figure--wide img { aspect-ratio: 16 / 9; }
.fh-figure--square img { aspect-ratio: 1 / 1; }
.fh-figure[data-focus="top"] img { object-position: center top; }
```

- The defaults (`fill`, `original`) are what a node stored before these fields existed gets, so
  adding them later leaves existing pages as they were. Raise the part's `version` when you do.
- Focus and Align show only when they apply ([conditional fields](#conditional-fields)): Focus
  when the shape crops, Align at natural size, matching what the partial uses (it writes
  `data-focus` only when the shape crops, `data-align` only at natural size). A value set before
  it was hidden stays on the page.
- The editor's choices reach the page as class names and attribute values from your own option
  lists, never as inline CSS; the only inline style is a token (`{{ vfb.appearance.corners }}`).

### Query components

A query component lists entries. You fix the sections and the rules; editors get only the
controls you expose.

| Key in `query` | | |
|---|---|---|
| `channels` | required | Section handles. |
| `status` | optional | `["open"]`, the default: live entries (enabled, posted and not expired). It's the only status Craft understands here; a list without `"open"` shows nothing. |
| `orderBy` | optional | `date` (the default: post date), `title`, `edit_date` (date updated), `entry_id` or `random`. |
| `sort` | optional | `desc` (the default) or `asc`. |
| `limit` | required | How many, by default. |
| `maxLimit` | required | The cap: editors can never ask for more. At most 100. |
| `controls` | optional | What editors may change, by name: `{"type": "category", "label": …, "group": <category group ID, handle or name>, "multiple": false}` filters by a category (entries related to it), and `{"type": "limit", "label": …}` lets them choose how many, up to `maxLimit`. |
| `fields` | optional | Custom fields to have in `vfb.entries`, by variable name: `{"excerpt": "fh_lede"}` gives `entry.excerpt`. Each must be a field (by handle) in one of the sections' entry types. |
| `hideHeadingWhenEmpty` | optional | `true`: when nothing matches, the component isn't rendered at all, heading included. Otherwise its partial renders with no entries ([Pages](PAGES.md#query-components)). |

#### `latest_entries.component.json`

```json
{
  "name": "latest_entries",
  "label": "Latest from the journal",
  "description": "The newest journal stories, by topic if you like.",
  "icon": "newspaper",
  "version": 1,
  "fields": [
    { "name": "heading", "label": "Heading", "type": "text", "default": "From the journal", "inline": true }
  ],
  "appearance": {
    "variant": { "label": "Card style", "group": "card", "default": "card:flat" }
  },
  "minSpan": 4,
  "narrowLayout": { "below": 8, "name": "list", "label": "List" },
  "query": {
    "channels": ["fh_journal"],
    "status": ["open"],
    "orderBy": "date",
    "sort": "desc",
    "limit": 3,
    "maxLimit": 6,
    "controls": {
      "topic": { "type": "category", "label": "Topic", "group": "Fernhaven topics" },
      "limit": { "type": "limit", "label": "How many" }
    },
    "hideHeadingWhenEmpty": true
  }
}
```

#### `latest_entries.component.twig`

```twig
<div class="stack">
  {% if vfb.field.heading %}<h2 data-vfb-field="heading">{{ vfb.field.heading }}</h2>{% endif %}
  <ul class="{% if vfb.narrow == 'list' %}stack{% else %}grid-3{% endif %}" {{ vfb.stagger }}>
    {% for entry in vfb.entries %}
    <li class="card" {{ vfb.attrs }}>
      <p class="small">{{ entry.postDate|date('M j, Y') }}</p>
      <h3><a href="{{ entry.url }}">{{ entry.title }}</a></h3>
      {% if entry.excerpt %}<p class="small">{{ entry.excerpt }}</p>{% endif %}
    </li>
    {% endfor %}
  </ul>
</div>
```

### Picked entries

An `entries` field lets editors hand-pick entries (featured products, related stories) and put
them in order. The partial loops over them with the same `{% for entry in vfb.entries %}` loop
and keys as a query component ([Pages](PAGES.md#picked-entries)), in the editor's order. You fix
the sections and statuses; editors search those, pick, reorder and remove.

| Key on the field | | |
|---|---|---|
| `channels` | required | Section handles editors pick from. |
| `status` | optional | `["open"]`, the default: entries are picked and shown while they're live. |
| `max` | required | The most editors may pick. At most 50. |
| `min` | optional | The fewest (0, the default). |
| `fields` | optional | Custom fields to have in `vfb.entries`, as a query's `fields`: `{"excerpt": "fh_lede"}` gives `entry.excerpt`. Each must be a field in one of the sections' entry types. |
| `hideHeadingWhenEmpty` | optional | `true`: when nothing is picked, or none of the picks can be shown, the component isn't rendered at all, heading included. |

The rules:

- **One loop per component.** A component has at most one `entries` field, and one with an
  `entries` field can't also have a `query` (or `children`), so `vfb.entries` always means one
  list. An `entries` field on a section shell is refused too.
- **Not inline**, and its `default` is `[]`: entry IDs differ from site to site.
- **Verify** checks the sections exist on the site and each mapped field belongs to one of them,
  as for queries.
- Too few or too many picks (`min`, `max`) and a pick that can't be shown any more (deleted, or
  moved to another section or site) are content problems: they follow the field's "When the page
  has problems" setting, and the page renders without them
  ([Pages](PAGES.md#content-and-integrity-problems)).
- A pick that's disabled, scheduled or expired is only switched off: the page renders without
  it, and it's no problem at all. It shows again when the entry is live again, so disabling an
  entry never stops a page from saving.

#### `featured_entries.component.json`

```json
{
  "name": "featured_entries",
  "label": "Featured stories",
  "description": "Journal stories you pick and order yourself.",
  "icon": "star",
  "version": 1,
  "fields": [
    { "name": "heading", "label": "Heading", "type": "text", "default": "Featured stories", "inline": true },
    {
      "name": "stories",
      "label": "Stories",
      "type": "entries",
      "instructions": "Pick up to six journal stories; they show in this order.",
      "channels": ["fh_journal"],
      "status": ["open"],
      "max": 6,
      "fields": { "excerpt": "fh_lede" },
      "hideHeadingWhenEmpty": true
    }
  ],
  "appearance": {
    "variant": { "label": "Card style", "group": "card", "default": "card:flat" }
  },
  "minSpan": 4,
  "narrowLayout": { "below": 8, "name": "list", "label": "List" }
}
```

Its partial is `latest_entries`' markup: the same `vfb.entries` loop.

## Patterns

A pattern (`patterns/*.pattern.json`) is a saved piece of a page that editors insert whole. It has
the common keys and:

| Key | | |
|---|---|---|
| `lock` | required | `locked`: inserted as is; editors change only its words, links and images (field values), never its parts, layouts or appearance. `structured`: the same, but editors may also change the appearance options in `editable`. `open`: a starting point, freely editable once inserted. A page's copy records the pattern, its version and its lock ([Pages](PAGES.md#whats-checked)). |
| `root` | required | `section`: the tree is a list of sections. `content`: the tree is anything a column holds (components, containers, layouts), for any column wide enough. |
| `editable` | structured only | The appearance options editors may still change: `look`, `variant`, a control name (`space_above`, `entrance`, `interaction`, `stagger`: `entrance` covers the layouts' too) offered by a part in the tree, `order` (a layout's phone order), or `swap` (a copy may swap or reverse a layout's columns, the mirror of the pattern's: the columns in reverse order, their widths turned round and the phone order flipped; [Swapping sides](EDITING.md#swapping-sides)). `order` and `swap` are for a pattern with a layout of two or more columns. |
| `tree` | required | The pattern itself, in the [tree shape](#trees). |

A content pattern fits only where every preset and component in it fits. Verify works out the
narrowest slot it fits.

### Saved patterns

Patterns don't have to start as files. In the page editor, a user with **Save patterns** (admins,
and user groups given it in **Settings › Users › User Groups**, under Variflow Builder) can select
a section, or items side by side in a column, and choose **Save as pattern**
([Editing pages](EDITING.md#saving-a-pattern)). The pattern is stored in the database (Builder's
`variflow_builder_patterns` table), for the site it was saved on, not in `_sections/`, and from
then on it's a pattern like yours:

- It's checked exactly as a pattern file is (the same schema rules, the live token build, fit and
  depth, parts that exist), and it can't hold HTML: plain text fields hold words, rich text only
  what the editor's rich text makes.
- The Library offers it in every Builder field on its site that allows it, next to the file
  patterns, marked **Saved**; copies follow its lock; verify checks it (its "file" is
  `saved:<name>`); Variflow Builder › Parts lists it.
- **Variflow Builder › Saved patterns** in the control panel lists each site's saved patterns with
  their lock, version, where they're used (and how many copies are out of date) and who saved
  them, and lets users with Save patterns change the label, description, icon, thumbnail and lock
  (and the name, while no page uses it), edit the tree in the page editor ("Edit tree", in Plan),
  or delete one. A new lock or a new tree is a new version. Deleting a pattern leaves its copies
  on pages as they are, open.
- Saved patterns aren't in project config: they're content of the install they were saved on. To
  take one to another environment, [export it](#exporting-a-saved-pattern) and deploy the file.

### Name clashes

A pattern's name is unique on the site, file and saved patterns together:

- Saving a pattern in the editor with a file pattern's name is refused ("the file would win").
- If a pattern file appears later with a saved pattern's name (you exported it, or a colleague
  added one), **the file wins**: the saved one isn't used, and verify warns
  (`saved_shadowed`), naming the file and the saved pattern. Builder › Saved patterns says so on the
  saved one. Delete the saved one (Builder › Saved patterns, or `export-pattern --delete-db`), or rename
  it.

Copies on pages find their pattern by its name, so a saved pattern's name can't change once a
page uses it.

### Exporting a saved pattern

To keep a saved pattern in version control, write it to a file:

```sh
php craft variflow-builder/export-pattern newsletter
# writes templates/_sections/patterns/newsletter.pattern.json
```

The file is in this format, with the pattern's version, lock, editable options and tree; commit it
and deploy it like your other parts. [Verifying parts](VERIFY.md#exporting-a-saved-pattern) has the
options (`--site`, `--out`, `--force`, `--delete-db`) and exit codes. Once the file is in place,
`--delete-db` (or deleting the saved one) lets the file take over: copies keep working, because the
name is the same.

#### `newsletter_card.pattern.json`

```json
{
  "name": "newsletter_card",
  "label": "Newsletter card",
  "description": "A card asking readers to sign up for the letter. Goes in any column.",
  "icon": "envelope",
  "version": 1,
  "lock": "structured",
  "root": "content",
  "editable": ["look", "variant"],
  "tree": [
    {
      "type": "card",
      "variant": "card:raised",
      "look": "scheme:brand",
      "children": [
        { "type": "heading", "fields": { "eyebrow": "The letter", "text": "One email a month, from the shop", "level": "h3" } },
        { "type": "button", "variant": "button:primary", "fields": { "link": { "url": "/letter", "label": "Get the letter" } } }
      ]
    }
  ]
}
```

#### `home_hero.pattern.json`

```json
{
  "name": "home_hero",
  "label": "Home hero",
  "description": "The Home page's hero, as signed off.",
  "version": 1,
  "lock": "locked",
  "root": "section",
  "tree": [
    {
      "section": "hero",
      "look": "scheme:light",
      "appearance": { "space_above": "space.none", "space_below": "space.2xl" },
      "layouts": [
        { "preset": "full", "columns": [[{ "type": "heading", "fields": { "text": "Walk slower. Notice more.", "level": "h1" } }]] }
      ]
    }
  ]
}
```

## Trees

Patterns, and sections' starting layouts, are written in the same shape a Builder page stores
([Pages › The tree](PAGES.md#the-tree) has all of it):

```json
{"v": 1, "sections": [
  {"id": "s1", "section": "hero", "pattern": "home_hero", "lock": "locked", "look": "scheme:dark",
   "appearance": {"space_below": "space.2xl"},
   "layouts": [{"preset": "full", "columns": [[
     {"type": "heading", "fields": {"text": "Gear for the long way round"}},
     {"type": "button", "variant": "button:primary", "fields": {"link": {"url": "/shop", "label": "Shop now"}}}
   ]]}]}
]}
```

| Node | Keys |
|---|---|
| Section | `section` (the shell's name) and `layouts`; optional `look`, `variant`, `appearance`, `fields`. A page also stores `id`, and `pattern`, `patternVersion`, `patternSource` and `lock` on a pattern's copy (`detachedFrom` on a detached one: [Pages](PAGES.md#the-tree)). |
| Layout | `preset` (a grid preset's name) and `columns`: one list of items per column of the preset. Optional `order` (`"reverse"`) and `id`. |
| Component | `type` (the component's name); optional `look`, `variant`, `appearance`, `fields`, `children` for a container, `query` for a query component's controls. Optional `id`. |

- `look` is a scheme reference (`"scheme:dark"`) and `variant` a variant reference
  (`"button:outline"`); the other appearance options go under `appearance`, by control name, with
  a token name as the value (`"space.xl"`), or a width for `container`.
- `fields` holds field values by name, each the right kind for its field.
- Sections are top level only. A section holds layouts. A layout has one list per column. A column
  holds components, containers and further layouts, never a section.
- Layouts nest at most **3 levels** deep (a section's own layouts are level 1). Set `maxDepth` in
  `config/variflow-builder.php` to change it; each field has its own **Layout depth** too.
- Everything must fit: a nested preset needs a slot at least its `minSlot` wide, and a component a
  column at least its `minSpan`. A 3-across (minSlot 9 on a 12-column grid) fits in an 8/4's wide
  column only if the 8 is 9 or more, so it doesn't.

## Partials

The partial beside each section and component schema is a Twig template: Builder renders it with
the node's values in `vfb` ([Pages › Partials](PAGES.md#partials) lists every value). In short:
`{{ vfb.attrs }}` for the look and variant attributes, `{{ vfb.content }}` where a section's
layouts or a container's children go, `{{ vfb.field.<name> }}` for each field
(`{{ vfb.field.link.url }}`, `{{ vfb.field.image.alt }}`), `{{ vfb.appearance.<control> }}` for a
token control's CSS value (`var(--vf-space-xl)`), `{{ vfb.container }}`, `{{ vfb.narrow }}`, and
in a query component `{% for entry in vfb.entries %}` and `{{ vfb.count }}`.

```twig
<a class="btn" {{ vfb.attrs }} href="{{ vfb.field.link.url }}" data-vfb-field="link">{{ vfb.field.link.label }}</a>
```

Partials render in the site's template mode, so your globals, functions and filters work in them.
Autoescaping is off: Builder's values arrive escaped, and anything else you print needs `|e`
([Pages › Partials](PAGES.md#partials)). Use `{# … #}` for comments.

Verify checks that the partial exists, and that:

- every `inline` field's element carries `data-vfb-field="<name>"` (an error if not), and no other
  element does (a warning). Builder takes these markers out of the HTML visitors get;
- a section's or container's partial has `{{ vfb.content }}`, where its layouts or children go (a
  warning if not).

A partial with a Twig syntax error renders nothing (the rest of the page renders) and is logged
([Pages › When something's wrong](PAGES.md#when-somethings-wrong)).

## Previewing in the editor

The editor's canvas shows the entry's real page through Craft's preview: the first of the entry's
preview targets with a URL (its section's URI format gives one), rendered by your templates and
partials. The editor keeps its unsaved page on the server for that preview request, so the canvas
shows your changes before you save. In that request (and only there: never for visitors, never in
Craft's own Preview without the editor) Builder adds `data-vfb-id` to every node's element and
keeps the `data-vfb-field` markers, and the page carries a small script that talks to the editor.
When an editor changes a field or an appearance option, the editor asks the server for just that
section's HTML and swaps the section's element in place.

**`data-vfb-field="<name>"`** marks the element that shows an `inline` field, and makes it editable
on the canvas. Put it on the element that holds only the field's text: the `<h2>` around
`{{ vfb.field.heading }}`, the `<a>` around a link's label, the `<img>` or its wrapper for an image.
Text fields are edited as plain text, rich text as HTML with a small toolbar, images by
double-click.

**`"preview": "reload"`** is for parts whose markup a page-level script sets up once (a slider, a
lightbox, a masonry grid) and that would come back from a swap inert. A change anywhere in a section
holding such a part reloads the whole page instead (keeping the scroll position and the
selection). The default is `"swap"`.

```json
{ "name": "gallery", "label": "Gallery", "description": "A slider of photos.", "version": 1, "preview": "reload" }
```

Partials that preview well:

- **One outer element.** Builder puts the node's id on it (or on the element with
  `{{ vfb.attrs }}`), so the canvas can outline it, select it and swap it. A partial that starts
  with text, or has several top-level elements, can't be outlined as a whole.
- **`{{ vfb.attrs }}` on that outer element**, so the look, the variant and the id are in one
  place.
- **Markers on simple elements.** A `data-vfb-field` element that also holds other markup (an
  icon, another field) still works, but editing in place can only change its text.
- **An empty optional field isn't on the page** when its markup is inside
  `{% if vfb.field.… %}`. That's right for visitors; editors fill it in from the inspector.
- **Styles that don't depend on what came before.** A swapped section is new markup in the same
  place; CSS that targets it by structure keeps working. Scripts that bind to elements once, on
  page load, don't see it: use event delegation, or `"preview": "reload"`.
- **No IDs that clash.** Two copies of a part on one page mean two of every `id` in its partial.
- **`{{ vfb.preview }}`** is `y` in the canvas, if a partial needs to know.
