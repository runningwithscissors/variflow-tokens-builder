# Verifying parts

`variflow-builder/verify` loads a site's parts and checks each one, in two passes:

1. **Structure.** Every key known and every value the right type; names unique and matching their
   files; each section's and component's Twig partial present, with inline fields marked; containers naming real components; pattern and section trees well-formed (sections
   only at the top, layouts nested at most three deep); no free colours, sizes or fonts.
2. **The live token build**, through Variflow Tokens' Integration API: every scheme, token group
   (and its type), variant group and container exists; defaults are real tokens, schemes and
   variants; the presets sections name exist; `minSpan` is within the grid; every preset and
   component in a tree fits where it sits. Query components' sections and category groups,
   entries fields' sections and mapped fields, and image fields' volumes, are checked against the
   site.

It reads files (and the patterns saved in the editor, which it checks the same way: their "file"
is `saved:<name>`) and writes nothing.

```sh
php craft variflow-builder/verify [--site=<handle|id>] [--json] [--strict]
```

| Option | |
|---|---|
| `--site` | A site's handle or ID. The primary site when left out. |
| `--json` | Print the result as JSON (below). |
| `--strict` | Fail on warnings as well as errors. |

On a local stack, run it where the site's PHP runs: `ddev craft …` on DDEV, `lando php craft …`
on Lando. **Verify** on **Variflow Builder › Parts** runs the same checks for the site you've
chosen there.

## Exit codes

| Code | |
|---|---|
| `0` | The parts are clean (warnings allowed, unless `--strict`). A site with no `_sections/` folder is clean too: there's nothing to check. |
| `1` | Problems: at least one error, or with `--strict` a warning. |
| `2` | It can't run: Variflow Tokens isn't installed or enabled, its Integration API is too old, the site has no live token build, or there's no such site. |

## Output

As `variflow/verify`'s: the site and a headline, then errors grouped by code, warnings and notes.
Each problem ends with its file (in `_sections/`) and line.

```
[default] 1 error in 25 parts.
  Error · group_missing (1)
    The live build has no token group space.section. (band.section.json:14)
  Parts: 4 sections, 18 components, 3 patterns in /var/www/html/templates/_sections
```

Warnings are problems that don't stop a part working: a partial with no schema, a file that isn't
a part, a `data-vfb-field` marker on a field that isn't inline, a deprecated token as a default,
a narrow layout that can never apply, or a pattern file and a saved pattern with the same name
(`saved_shadowed`: the file wins; [Parts](PARTS.md#name-clashes)).

The folder is the same for every site (`templates/_sections/`), so `--site` changes what the
parts are checked against: that site's live token build, its sections, volumes and category
groups, and its saved patterns.

## JSON

`--json` prints one object:

| Key | |
|---|---|
| `site`, `siteId` | The site checked (its handle and ID). |
| `folder` | The `_sections/` folder (null when it couldn't run). |
| `ok`, `exitCode`, `strict` | The result, as the exit code. |
| `cantRun` | Why it couldn't run, or null. |
| `summary` | `sections`, `components`, `patterns`, `errors`, `warnings`. |
| `parts` | Each part that loaded: `kind`, `name`, `label`, `description`, `icon`, `version`, `file`, `partial`, `fields`, `appearance`, the kind's own keys, and `issues` (how many). A pattern has `source` (`file` or `db`), and a saved one `saved` (`id`, `createdBy`, `createdAt`, `updatedBy`, `updatedAt`). |
| `issues` | Each problem: `severity` (`error` or `warning`), `code`, `message`, `file`, `line`, `pointer` (the JSON pointer in the file). A problem with the site as a whole (no grid in the build) has no file. |
| `notes` | Notes, such as a missing folder. |

## In a deploy

Run it after `variflow/build` (or `variflow/verify`), so the parts are checked against the token
build you're deploying:

```sh
php craft variflow/build && php craft variflow-builder/verify --strict
```

## Exporting a saved pattern

`variflow-builder/export-pattern` writes a pattern saved in the editor to a pattern file, so you
can commit it ([Parts](PARTS.md#exporting-a-saved-pattern)), then checks the file it wrote as
verify checks a pattern file. Saved patterns live in the database, not in project config, so this
is how one travels to another environment.

```sh
php craft variflow-builder/export-pattern <name> [--site=<handle|id>] [--out=<dir>] [--force] [--delete-db]
```

| Option | |
|---|---|
| `<name>` | The saved pattern's name. |
| `--site` | A site's handle or ID. The primary site when left out. |
| `--out` | Write into this folder instead of `templates/_sections/patterns/`. |
| `--force` | Overwrite a file that's there. Without it, an existing file is never touched. |
| `--delete-db` | After a clean export into `templates/_sections/patterns/`, remove the saved pattern: the file takes over. Copies on pages keep working, since they find their pattern by name. Refused with `--out` somewhere else. |

It writes `<name>.pattern.json` (two-space indents, a final newline) and prints any problems in it,
each with its place. Exit codes are verify's:

| Code | |
|---|---|
| `0` | Written, and the file is clean. |
| `1` | Written, but the file has problems (the saved pattern names a part or token that's since gone, say): fix the saved pattern on Builder › Saved patterns and export again. With `--delete-db` nothing is removed. |
| `2` | It can't run: no name given, no saved pattern by that name on the site (it lists the ones there are), the file exists (and no `--force`), the folder can't be written, `--delete-db` outside `templates/_sections/patterns/`, or no such site. |

## Thumbnails

`variflow-builder/verify`, Builder › Parts, and **Check** and **Save** on Builder › Parts › Edit
check each part's [thumbnail](PARTS.md#thumbnails) against the site's assets:

| Code | |
|---|---|
| `thumbnail_missing` | The file isn't there: the asset is gone (deleted, or the database didn't travel with the part files). The Library shows the schematic (a component, its icon). A warning: set the thumbnail again, or fix the reference. |
| `thumbnail_not_image` | The file isn't an image. The Library shows the fallback. A warning. |

Thumbnails never block a save or an insert: a part with a missing one still works.

## Icons and groups

Verify checks [your own icons](PARTS.md#your-own-icons) and [Library groups](PARTS.md#library-groups):

| Code | |
|---|---|
| `icon_missing` | A part's `icon` is neither Builder's nor an `icons/<name>.svg`: it shows a fallback icon. A warning. |
| `icon_cleaned` | An icon file had things the editor doesn't draw (scripts, styles, links, `on…` attributes…), and says which; they're removed. A warning: edit the file to leave them out. |
| `icon_refused` | An icon file can't be used: over 16 KB, not well-formed XML, not an `<svg>`, or nothing left to draw. A warning. |
| `bad_groups` | `groups.json` isn't a list of group names, or has an item that isn't one. A warning. |

An icon with the same name as one of Builder's replaces it for your parts; verify notes that.
