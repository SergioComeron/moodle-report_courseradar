# Security and privacy — Course Radar

Threat model for `report_courseradar` as implemented on `dev`. This plugin reads personal learning data and, when configured, calls an external attendance API.

## Assets

- Per-student interaction history derived from `{logstore_standard_log}` (views, last access, course visits).
- Names, usernames, and profile links shown to teachers.
- Cached attendance rows in `{report_courseradar_conex}` (`userid`, `courseid`, labels, seconds, JSON session rows).
- OAuth client secret and access tokens (site config and MUC `oauth_tokens`).
- Optional time-spent data from `{block_dedication}` or `{attendanceregister}` / `{attendanceregister_session}`.

## Moodle capabilities and entry points

| Surface | Gate |
| --- | --- |
| `index.php` teacher report | `require_login($course)` and `report/courseradar:view` |
| `index.php` student self-view | Login, enrolled (or role-switched), without the view capability |
| `charts.php` | Login, `report/courseradar:view`, `require_sesskey()` |
| `conexiones.php` | Login, sesskey; teachers may request a listed student; students may request only their own `userid` and must be enrolled |
| `student_extras.php` | Login, sesskey; teacher with view capability, or enrolled student / role-switch |
| Navigation | `lib.php` adds the Reports link only with the view capability; the student More-menu link is added only without that capability |

`report/courseradar:view` is `CONTEXT_COURSE`, `captype` read, `RISK_PERSONAL`, archetypes teacher / editingteacher / manager. Students do not receive it (`tests/lib_test.php`).

There is no admin-only capability beyond Moodle’s site administration for `settings.php`.

## Course and context isolation

- Course id comes from `required_param('id', PARAM_INT)` and `context_course::instance`.
- Log queries filter `courseid`, `action = viewed`, and (for modules) `contextlevel = CONTEXT_MODULE`.
- Student id lists are built inside that course context. `conexiones.php` rejects a teacher request for a user who is not in `report_courseradar_get_students($context)`.
- Cache keys include `courseid` and `userid`. The unique index on `report_courseradar_conex` is `(courseid, userid)`.
- The attendance API body uses that course’s `idnumber`, or `shortname` if `idnumber` is empty, plus the student’s `username` (UDIMA) or `idnumber` (CEF).

A user who can open course A must not receive course B’s rows. Any new query must keep the same `courseid` / context checks.

## Untrusted input

- Integers: `PARAM_INT` for `id` and `userid`. Booleans: `PARAM_BOOL` for `refresh` and `visionado`.
- Teacher date filter: `PARAM_ALPHANUMEXT`, then `strtotime`. Invalid ranges fall back to the default window.
- `charts.php` currently reads `datefrom` / `dateto` as `PARAM_RAW` before `strtotime`. Treat that as weaker than `index.php`; new code should use a typed param.
- Output of names uses `fullname()` / `s()` in the teacher table attributes. Mustache student view receives `format_string` for the course name.
- SQL uses bound named parameters. Do not interpolate request data into SQL.
- JSON endpoints set `Content-Type: application/json`. AJAX calls send the Moodle sesskey.

CSRF: state-changing or data JSON endpoints call `require_sesskey()`. The date filter is a GET form (read-only).

## Privacy API and personal data

This repository has **no** `classes/privacy` provider (`null_provider` or metadata provider). The plugin still processes personal data:

- Reads Moodle logs and user identity fields.
- Writes `{report_courseradar_conex}` keyed by user and course.
- Sends the student’s campus identifier and course aula id to the external Informes API.

Until a Privacy API provider is added, GDPR export/delete for this plugin is not implemented in-tree. Site operators should treat the conex table and MUC caches as personal data stores. The capability is marked `RISK_PERSONAL` because teachers see other users’ activity.

Student comparison JSON from `student_extras.php` returns class averages, not other students’ names. The teacher report does show names.

## External integrations

| Integration | When | Data leaving Moodle |
| --- | --- | --- |
| UDIMA/CEF Informes API `POST /Informes/GetInformeAsistenciaAlumno` | Connections API configured (own settings or `block_zoom_udima`) | `Origen`, `AlumnoId`, `AulaMoodle`; Bearer token |
| `block_zoom_udima` | `reusezoomapi` is not `0` and `block_zoom_udima\api_client` exists | Reuses that block’s token, base URLs, and campus |
| `block_dedication` | `timesource = dedication` and the class/table exist | Local DB read only |
| `mod_attendanceregister` | `timesource = attendanceregister` and tables exist | Local DB read only |

HTTP uses TLS verification (`CURLOPT_SSL_VERIFYPEER`, `CURLOPT_SSL_VERIFYHOST = 2`). HTTP 4xx stops; 5xx or connection failure tries the next base URL. Client secret is a password-unmask admin setting. Tokens are cached in application MUC, not in the browser.

Do not log raw tokens. On a live refresh, `conexiones_store::refresh_user()` includes a `request` object (URL, body, HTTP code, truncated raw response) in the JSON from `conexiones.php`. That payload can include the campus student identifier. Callers are already limited to a teacher viewing a listed student, or the student viewing their own data.

## Residual risks (current tree)

- No Privacy API provider.
- `charts.php` date params are `PARAM_RAW`.
- Student view currently short-circuits to a maintenance notice when `studentshowconexiones` is off; that path must stay free of other students’ data.
- CSV export of session data runs in the teacher browser from already-loaded table cells.
