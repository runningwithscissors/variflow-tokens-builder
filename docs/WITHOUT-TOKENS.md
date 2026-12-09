# Without Variflow Tokens

Variflow Builder works with or without Variflow Tokens. With Tokens, every choice an editor makes
comes from your token build: its schemes, its token groups, its component variants, its grid and
its motion presets. Without it, the same choices come from a small file of your own,
**`design.json`**, next to your parts. Everything else is the same: the parts, the field, the
editor, Plan and the canvas, patterns, the checks when an entry is saved and
`variflow-builder/verify`.

Builder knows which it is from whether the Variflow Tokens plugin is installed. On a site with
Tokens, `design.json` is ignored. A Tokens that's installed but disabled, too old or without a
live build is a problem Builder reports, not a reason to fall back to `design.json`: uninstall
Tokens to use the file instead.

## The quickest start: the starter kit

Builder comes with a starter kit: ten parts (a Section, a Hero, a Call to action, and Heading,
Text, Image, Button, Buttons, Card and Quote components) with Twig partials, a `design.json` with
four schemes, button and card styles, spacing, accent colours, corners and motion (Rise, Fade,
Pop and Lift), and a plain stylesheet that styles them all.

```sh
php craft variflow-builder/starter
```

It copies the parts and `design.json` into `templates/_sections/` and the stylesheet to
`css/builder-starter.css` in your web root (`--css=<file>` puts it elsewhere). It never
overwrites a file that differs from the kit's unless you add `--force`; it lists them and copies
nothing. Then, in the `<head>` of the templates that show Builder pages:

```twig
<link rel="stylesheet" href="/css/builder-starter.css">
{{ variflowBuilderCss() }}
```

Add a **Variflow Builder** field to an entry type and give an entry a page
([Getting started](README.md#getting-started)). The parts, `design.json` and the stylesheet are
yours to change: rename the schemes, add a component, restyle everything.

## Variflow Builder › Design

**Variflow Builder › Design** in the control panel edits `design.json` (the schemes, styles,
values, layouts and motion editors pick from, saved to `templates/_sections/design.json`) so
nobody has to write it by hand. It appears on sites without Tokens.

The page lists what the file holds, to read at a glance: nothing on it is a form field. **Edit**
on any row opens a slide-out with that item's fields and **Delete**; **Done** puts the change in
the page (marked *Unsaved*), **Cancel** or Escape drops it. **Add** buttons open the same
slide-out empty, with a **Name** to give: the code name pages and templates use, which can't be
changed later. Nothing is written until you **Save**.

- **Schemes:** one row each, with a card showing how it looks, its four colours (background,
  text, quiet text, links and buttons) and which is the default. The slide-out has the colour
  pickers and *Make this the default scheme*. **Generate from brand color** turns one colour into
  Light, Tint, Dark and Brand schemes whose text and links all have at least 4.5:1 contrast
  (WCAG AA); you see them, with each ratio, before you choose **Use these**.
- **Styles:** a line per component (Button: Primary, Secondary…) that opens to its styles. Edit
  on the line changes the component's label and default style; Edit on a style changes its label
  and description.
- **Values:** a line per group (Spacing, Accent, Corners) showing a peek of its values, colours as
  swatches; open it for the values, lengths drawn to scale. **Generate spacing scale** turns a
  base size and a ratio into None and XS to 2XL.
- **Grid:** columns, gutter, widths, breakpoints and layouts at a glance, *(default)* where the
  file leaves Builder's; Edit opens all of them, and your own layouts.
- **Motion:** entrances (▶ plays one) and hover effects (hover the box), each with a line saying
  what it does; and the stagger step and what visitors who ask for less motion get.
- **More › Import a file…** loads a `design.json` from your computer into the page, unsaved, and
  checks it at once, so problems show before you Save. A file that isn't valid JSON opens in
  Edit as JSON with the reason. **More › Use the starter kit's values…** asks before it replaces
  anything.
- **Edit as JSON** for anything the page doesn't show; keys it doesn't show (a `$comment`, a
  value's description) are kept through every edit.
- **Check** and **Save** check the whole file the way verify does. Save won't remove a scheme,
  style, value or motion preset that a page still uses, on any site: it names the pages, so you
  can change them first. The last 20 versions are kept: the versions list puts one in the page to
  save again. If the file changed since the page loaded (someone else saved, or a deploy), Save
  refuses rather than overwrite it.

It's there for users who may see parts (**View parts and verify them**), and editable by admins
and users with **Edit parts**. It's read-only (the lists, without Edit, Add or the generators)
where editing parts in the control panel is off: by default wherever Craft's `allowAdminChanges`
is off, or everywhere with `'cpEditing' => false` in `config/variflow-builder.php`
([The config file](README.md#the-config-file)), for servers deployed from version control.

## design.json

`templates/_sections/design.json`: one file for every site, as the parts are. Every key is
optional; with no file at all, pages get Builder's default 12-column grid and no schemes, styles
or token choices, and **Variflow Builder › Parts** says so.

```json
{
  "schemes": {
    "light": { "label": "Light", "preview": { "surface": "#ffffff", "text": "#1d2430", "action": "#2f5bd3" } },
    "dark": "Dark"
  },
  "defaultScheme": "light",
  "variants": {
    "button": { "label": "Button", "default": "primary", "variants": { "primary": "Primary", "secondary": "Secondary" } }
  },
  "tokens": {
    "space": { "type": "dimension", "label": "Spacing", "values": { "m": "1.5rem", "xl": { "value": "4rem", "label": "XL · 64px" } } },
    "color.accent": { "type": "color", "values": { "blue": "#2f5bd3", "brand": { "value": "var(--brand)", "preview": "#c2365c" } } }
  },
  "grid": { "columns": 12, "minSpan": 3, "gutter": "24px" }
}
```

**schemes** are the looks a section (or a card) can have. Each is a label, or an object with a
`label`, a `description` and a `preview`: the `surface`, `text`, `muted` and `action` colours the
editor's scheme cards draw. A section in the scheme `dark` gets `data-vf-scheme="dark"` from
`{{ vfb.attrs }}`; your CSS styles `[data-vf-scheme="dark"]`. **defaultScheme** is the one your
page has without one.

**variants** are a component's styles. `"button"` gives `button:primary`, `button:secondary` and
so on; a part offers them with `"variant": { "group": "component.button", "default":
"button:primary" }`, and `{{ vfb.attrs }}` outputs `data-vf-variant="button:secondary"`, which
your CSS styles as `[data-vf-variant~="button:secondary"]`. `default` is the style a component
has without one (the first, if you leave it out). Each style is a label, or an object with a
`label` and a `description`.

**tokens** are the groups that appearance controls offer: spacing, colours, corners, anything
with a CSS value. Each group has a `type` (`color`, `dimension`, `number`, `duration`,
`fontFamily`, `fontWeight`, `shadow` or `string`), an optional `label`, and `values`: a name and
its CSS value, or an object with `value`, `label`, `description`, `preview` (a colour to draw when
the value is a variable), `deprecated` (kept for pages that use it, not offered) or `hidden`
(never offered), and `type` when it differs from the group's. A part names a token as `space.xl`
or `color.accent.blue`; the partial gets **its value as you wrote it**: `4rem`, `#2f5bd3`, or
`var(--brand)` when you'd rather keep the values in your CSS. Labels default to the name
(`space.xl` is "Space xl").

**motion** holds the presets editors pick for **Entrance**, **Hover** and **Stagger** (the
`entrance`, `interaction` and `stagger` controls in [Parts](PARTS.md#motion)). Every value is
plain CSS:

```json
"motion": {
  "entrances": {
    "rise": { "label": "Rise", "from": "below", "distance": "24px", "duration": "500ms", "easing": "cubic-bezier(0.2, 0.8, 0.2, 1)", "fade": true },
    "pop": { "label": "Pop", "scale": 0.94, "duration": "350ms", "fade": true }
  },
  "interactions": {
    "lift": { "label": "Lift", "duration": "200ms", "hover": { "move": "-3px", "shadow": "0 12px 28px rgb(16 24 40 / 0.16)" }, "press": { "scale": 0.98 } }
  },
  "stagger": "80ms",
  "reducedMotion": "soften"
}
```

An **entrance** has a `duration` (`"400ms"`), an optional `easing` (a keyword such as `ease-out`,
or `cubic-bezier(…)`, `linear(…)` or `steps(…)`; `ease-out` by default) and `delay`, and does at
least one of: `"fade": true`; `from` (`below`, `above`, `start` or `end`) with a `distance`;
`scale` (a number such as `0.94`). An **interaction** has a `duration` and `easing` and a `hover`
(also used for keyboard focus) or `press` state, or both, each with any of `move` (`"-3px"` up,
or `"x y"`), `scale`, `shadow`, `background` and `color`. Each takes a `label` and a
`description`, which the editor's motion cards show. **stagger** is the step between staggered
items (`60ms` by default). **reducedMotion** is what visitors who ask for less motion get:
`soften` (entrances become short fades and nothing moves; the default), `off` (nothing
animates) or `none` (your CSS decides).

**grid** is the page grid: `columns` (12), `minSpan` (3, the narrowest a column may be),
`gutter` (`24px`), `containers` (`default` 1200px and `wide` 1440px), `breakpoints` (`sm` 640px,
`md` 768px and `lg` 1024px, in px, rem or em) and `presets`, the layouts editors pick from
(the defaults when you leave it out: Full width, 6 / 6, 8 / 4, 4 / 8, 3 across and 4 across). A
preset is `{ "name": "8/4", "label": "Wide and narrow", "spans": [8, 4] }`, with an optional
`stackBelow` breakpoint and `tablet` spans, as in Variflow Tokens' token files.

Mistakes are reported by **verify** and **Variflow Builder › Parts** with the line in
`design.json`, and the rest of the file still works. A part that names a scheme, a style or a
group that isn't in `design.json` is reported against the part.

## On the page: variflowBuilderCss()

`{{ variflowBuilderCss() }}` outputs all of Builder's styles for a site without Tokens, in the
`<head>`: the design (`{{ variflowBuilderDesignCss() }}`), the layouts
(`{{ variflowBuilderLayoutCss() }}`) and motion (`{{ variflowBuilderMotionCss() }}`). Each can be
used on its own, and each is also `craft.variflowBuilder.css()` and so on. With Tokens,
`variflowBuilderCss()` outputs only the layouts: use Tokens' `{{ variflowCss() }}` and
`{{ variflowMotionCss() }}` for the rest.

**The design** is `design.json` as CSS variables, in the `variflow.design` cascade layer:

- every value, named as Variflow Tokens names it: `space.xl` is `--vf-space-xl`,
  `color.accent.blue` is `--vf-color-accent-blue` (so your CSS keeps working if you move to
  Tokens);
- each scheme's colours on its sections, `[data-vf-scheme="dark"]`: `--vf-scheme-surface`,
  `--vf-scheme-text`, `--vf-scheme-muted`, `--vf-scheme-action`, and `--vf-scheme-on-action`
  (white or near-black, whichever reads better on the action colour). The default scheme's are on
  `:root` too.

Your stylesheet reads them (`background: var(--vf-scheme-surface)`), so a colour changed in
Variflow Builder › Design changes the site. The starter stylesheet does exactly that.

## Motion: variflowBuilderMotionCss()

`{{ variflowBuilderMotionCss() }}` outputs the motion stylesheet for `design.json`'s presets as a
`<style>`, with the small script that plays entrances as they scroll into view. Nothing stays
hidden without the script, printouts show everything, and the editor's canvas stays still until
you press **Play**. With Tokens it outputs nothing: use Tokens' `{{ variflowMotionCss() }}`.

## Layouts: variflowBuilderLayoutCss()

`{{ variflowBuilderLayoutCss() }}` outputs the layout stylesheet as a `<style>` (about 3 KB): the
grid, the containers and every preset, stacking on narrow screens. Without Tokens it also
declares the grid's variables (`--vf-grid-columns`, `--vf-grid-gutter` and the containers). It's
in the `variflow.layout` cascade layer, so your own CSS wins without fighting specificity. With
Tokens it outputs the same rules as `{{ variflowLayoutCss() }}`, so either works there.

## What's different without Tokens

- **Motion is plain CSS values.** `design.json`'s presets have no spring easings, no values that
  change per scheme, and no Figma reduced-motion mode; those come with Tokens. With no `motion`
  in `design.json`, the motion controls are hidden and verify notes the parts that offer them.
- **No build guard, usage index, renames or Undo.** Tokens refuses a build that would remove a
  token a page uses, and can rename one across every page; without it, Variflow Builder › Design
  refuses to remove what pages use, and a value you take out of `design.json` by hand is reported
  by verify and by the checks when an entry is saved, so editors choose another.
- **Pickers draw what they can.** A colour written as a literal (`#2f5bd3`, `rgb(…)`, `oklch(…)`)
  or with a `preview` is drawn as a swatch; one that's a variable shows its label. Schemes with a
  `preview` are drawn in their colours.
- **One file for every site.** On a multi-site install, every site's pages pick from the same
  `design.json`, as they use the same parts.
- The editor's Library calls its third tab **Design**, not Tokens.

Images are the same either way: image fields use Craft's Assets.

## Moving to Variflow Tokens later

Tokens is the upgrade: a managed design system with real pickers, contrast checks, schemes that
work at any depth, motion, a build guard and usage across the site. The references Builder stores
are the same either way (`scheme:dark`, `button:secondary`, `space.xl`), so pages keep working:

Installing Tokens doesn't switch Builder over by itself. While `templates/_sections/design.json`
is there, Builder keeps using it, so live pages and parts carry on as they are; the Parts page
says so. You switch when the token build is ready:

1. Install Variflow Tokens for Craft (`composer require bison-digital/craft-variflow`, then
   `php craft plugin/install variflow`), write a token file with the same schemes, component
   variants, token groups and motion presets (Tokens' guide: Token files), and build it.
2. Run `php craft variflow-builder/use-tokens`. It checks the parts and the saved pages against
   the token build of every site and lists anything missing, with its file and line. It switches
   only when nothing would break; otherwise nothing changes. Add what's missing, build, and run it
   again. (`--force` switches anyway: pages that name something the build lacks won't save until
   they're fixed.)
3. Add `{{ variflowCss() }}` and `{{ variflowMotionCss() }}` to your templates' `<head>` (keep
   `{{ variflowBuilderCss() }}`, which then outputs the layouts). Keep your stylesheet for your
   parts, and move colours and sizes to the tokens' variables as you go
   ([Bring your own CSS](BRING-YOUR-OWN-CSS.md)).

The switch is stored in project config (`variflowBuilder.source`), so it deploys like any other
setting. `php craft variflow-builder/use-tokens/design` switches back while `design.json` is still
there. Once switched, Builder doesn't read `design.json`, and Variflow Builder › Design leaves the
menu. A site with no `design.json` (one that started with Tokens) uses Tokens as soon as it's
installed.
