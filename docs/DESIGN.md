# Design reference — Course Radar

The single official design system is **Moodle Boost**, using the **Bootstrap tokens shipped with that Moodle**. Do not introduce a second palette, type scale, or spacing scale.

The plugin requires Moodle 4.5 and CI also runs Moodle 5.2:

| Moodle | Boost Bootstrap | Token source in Moodle core |
| --- | --- | --- |
| 4.5 | 4.6.2, plus `theme/boost/scss/moodle/bs5-bridge.scss` | `theme/boost/scss/bootstrap/_variables.scss` on `MOODLE_405_STABLE` |
| 5.2 | 5.3 | same path on Moodle 5.x (`MOODLE_500_STABLE` / 5.2 Boost) |

Prefer Boost/Bootstrap utility classes already used in this plugin (`card`, `table`, `btn`, `badge`, `nav-tabs`, `row` / `col-*`, `mb-3`, `ms-1`, `table-light`). Plugin-specific classes keep the `cr-` prefix.

## Closed design tokens

Use only these values. Arbitrary one-off lengths, radii, or type sizes are forbidden in new or changed UI.

### Spacing (`$spacer: 1rem`)

| Token | Value | Typical classes |
| --- | --- | --- |
| 0 | 0 | `m-0`, `p-0`, `g-0` |
| 1 | 0.25rem | `m-1`, `p-1`, `mb-1`, `ms-1`, `gap-1` |
| 2 | 0.5rem | `m-2`, `p-2`, `g-2` |
| 3 | 1rem | `m-3`, `p-3`, `g-3`, `mb-3` |
| 4 | 1.5rem | `m-4`, `p-4`, `g-4`, `mb-4` |
| 5 | 3rem | `m-5`, `p-5` |

### Radii

Moodle 4.5 (Bootstrap 4.6):

| Token | Value | Class |
| --- | --- | --- |
| `$border-radius-sm` | 0.2rem | `rounded-sm` |
| `$border-radius` | 0.25rem | `rounded` |
| `$border-radius-lg` | 0.3rem | `rounded-lg` |
| `$rounded-pill` | 50rem | `rounded-pill` |

Moodle 5.2 (Bootstrap 5.3) adds `$border-radius` 0.375rem, `sm` 0.25rem, `lg` 0.5rem, `xl` 1rem, `xxl` 2rem, `pill` 50rem. On 4.5, stay within the 4.6 set.

### Typography

| Token | Value |
| --- | --- |
| Base size | 1rem |
| Small / large | 0.875rem / 1.25rem |
| Body weight / line height | 400 / 1.5 |
| Headings h1–h6 | 2.5 / 2 / 1.75 / 1.5 / 1.25 / 1 rem |
| Heading weight / line height | 500 / 1.2 |
| Font | Boost / Bootstrap sans-serif stack of that Moodle |

Use heading tags or `.h1`–`.h6`, `.small`, `.fw-bold`, `.text-muted`. Do not set custom `font-size` values.

### Grid

| Token | Moodle 4.5 | Moodle 5.2 |
| --- | --- | --- |
| Columns | 12 | 12 |
| Gutter | 30px | 1.5rem |
| Containers | sm 540 / md 720 / lg 960 / xl 1140 | same, plus xxl 1320px |

Layout uses `.container-fluid`, `.row`, `.col-*`, `.g-*`. The teacher report already wraps content in `container-fluid px-0`.

### Breakpoints

| Name | Min width | Moodle 4.5 | Moodle 5.2 |
| --- | --- | --- | --- |
| xs | 0 | yes | yes |
| sm | 576px | yes | yes |
| md | 768px | yes | yes |
| lg | 992px | yes | yes |
| xl | 1200px | yes | yes |
| xxl | 1400px | no | yes |

New responsive rules must use these breakpoints only. Do not invent widths such as 800px or 1100px.

## UI change verification

After any UI change, verify **rendered** screenshots of the affected screens:

1. Desktop viewport at least 1200px wide.
2. Mobile viewport at most 576px wide.

Capture the teacher tabs that changed (Overview, Resources, Students) and the student self-view when that path changed. Check wrapping, table overflow (`table-responsive`), tap targets, and that Boost styles still apply. A code diff alone is not verification.
