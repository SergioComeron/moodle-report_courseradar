# Product overview — Course Radar

**Course Radar** (`report_courseradar`) is a Moodle course report. It shows how students interact with the resources and activities of one course. The plugin requires Moodle 4.5+ and the standard log store (`logstore_standard_log`). Languages shipped: English and Spanish.

## Target users

| User | Access | What they see |
| --- | --- | --- |
| Teacher, editing teacher, manager | Capability `report/courseradar:view` in the course | Full report: Overview, Resources, Students |
| Enrolled student (or teacher using “Switch role to → Student”) | Enrolled in the course, without that capability | Personal self-view of their own metrics, plus anonymous class averages when those cards are enabled |
| Anyone else | Denied | Moodle capability error |

Teachers open the report from **Course administration → Reports → Course Radar**. Students get a secondary-navigation link (More menu) from `classes/hook/callbacks.php`.

## Core features

**Teacher report** (`index.php`), default date range course start → today:

- KPI cards: resource count, interactions, course visits, average engagement; week-over-week change on interactions and visits. Average time spent appears when the configured time source is available.
- Low-activity panel: students with no interactions, or with fewer than 30% of resources visited. Names link to the student profile in the course.
- Engagement score distribution and a scatter plot (coverage vs score) when more than one student is enrolled.
- Least-visited resources, activity-over-time chart, and a day-of-week × 4-hour heatmap (chart data loaded from `charts.php`).
- Resources table grouped by section: views, unique students, coverage bar, last access, optional completion; expandable lists of who has and has not viewed each item; filters by module type and hidden activities.
- Students table: coverage, views, course visits, last visit, last activity, days inactive, optional completion, time spent, engagement score (0–100), weekly sparkline. Search appears when more than five students are enrolled. Session columns and CSV export appear when the Connections API is configured.

**Student self-view** (`templates/student_view.mustache`): optional cards for score, coverage, completion, time spent, days inactive, anonymous class comparison, pending resources, activity chart, and live/on-demand session time. Site settings under **Student view** toggle each card (defaults on). If `studentshowconexiones` is off, the student currently sees only the maintenance notice `studentnotice`.

**Site settings** (`settings.php`): Connections API (reuse `block_zoom_udima` credentials, or own OAuth client, token URL, scope, base URLs, campus `udima`/`cef`); time source (`dedication` or `attendanceregister`); student-view checkboxes.

**Background work:** scheduled task `refresh_conexiones` refreshes queued rows in `report_courseradar_conex`.

## Non-goals

- Site-wide or multi-course analytics. Every query is bound to one `courseid`.
- Grading, completion editing, or changing enrolments.
- Replacing Moodle logs, the Dedication block, Attendance Register, or the Zoom UDIMA block.
- Counting teachers and managers as students. Users with `report/courseradar:view` are excluded from student metrics.
- A Privacy API implementation: this tree has no `classes/privacy/` provider.
- In-report messaging: language strings `notifyrisk` / `sendmsg` exist, but `index.php` does not render a send-message form.
- Calling the older Informes paths from the current views. Views use `GetInformeAsistenciaAlumno` without `Tipo`. Legacy client methods remain unused by the views.
