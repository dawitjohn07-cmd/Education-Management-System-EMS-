# Assessments and results API

All endpoints below require Sanctum authentication. Laravel returns standard JSON resources and validation errors with HTTP 422.

## Assessment workflow

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/assessments/options` | Teacher's assigned sections, subjects, terms, and common assessment type suggestions |
| GET | `/api/assessments` | Role-scoped assessment list; accepts year, term, section, subject, teacher, status, and page-size filters |
| POST | `/api/assessments` | Create a teacher-owned draft for an assigned section and subject |
| GET | `/api/assessments/{assessment}` | View assessment and permitted workflow details |
| PUT | `/api/assessments/{assessment}` | Update eligible draft assessment metadata |
| DELETE | `/api/assessments/{assessment}` | Soft archive an empty draft |
| POST | `/api/assessments/{assessment}/activate` | Open a draft for mark entry |
| POST | `/api/assessments/{assessment}/close` | Close an open assessment |
| GET | `/api/assessments/{assessment}/roster` | Retrieve eligible active students and existing marks |
| PUT | `/api/assessments/{assessment}/marks` | Save bulk draft marks and feedback |
| POST | `/api/assessments/{assessment}/submit` | Submit complete marks for director review |
| GET | `/api/assessments/review?status=submitted` | School-scoped director review queue; `status=approved` lists results awaiting publication |
| POST | `/api/assessments/{assessment}/review` | Director approves or rejects; rejection requires `review_note` |
| POST | `/api/assessments/{assessment}/publish` | Publish approved results to students and linked parents |
| POST | `/api/assessments/{assessment}/corrections` | Assigned teacher requests a correction to a result |
| POST | `/api/assessment-corrections/{correction}/review` | Director approves or rejects a correction request |

## Student, parent, and reporting

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/results/me` | Authenticated student's published results |
| GET | `/api/results/children` | Parent's linked children only |
| GET | `/api/results/students/{student}` | Published results after student/parent relationship policy check |
| GET | `/api/assessments/reports/class-results` | Record Officer/Director school-authorized CSV result export; requires `school_id` and `academic_year_id`, accepts `term_id` and `section_id` |
| GET | `/api/assessments/reports/regional-summary` | Retired (HTTP 410); regional results require an explicitly mapped shared reporting period |
| GET/POST | `/api/grading-scales` | List/create scales for an authorized school |
| POST | `/api/grading-scales/{gradingScale}/activate` | Activate one scale for its school |
| GET | `/api/notifications` | Current user's notifications |
| POST | `/api/notifications/{notification}/read` | Mark only the current user's notification as read |

## Shared regional reporting

| Method | Endpoint | Purpose |
|---|---|---|
| GET/POST | `/api/regional-reporting/periods` | Education Officer lists authorized periods/regions and creates a period |
| PUT | `/api/regional-reporting/periods/{period}` | Education Officer updates or archives a period within authorized region scope |
| GET | `/api/regional-reporting/periods/{period}/unmapped-terms` | Lists scoped unmapped terms with `not included: period not mapped` |
| GET | `/api/regional-reporting/periods/{period}/summary` | Returns published, explicitly mapped academic aggregates and period-end enrollment counts |
| GET | `/api/regional-reporting/periods/{period}/export` | Downloads aggregate-only regional CSV |
| GET | `/api/regional-reporting/periods/{period}/schools/{school}` | Education Officer school aggregate drill-down in authorized region |
| GET/POST | `/api/regional-reporting/subjects` | Education Officer lists authorized regional catalogs or adds a regional subject |
| PUT | `/api/regional-reporting/subjects/{regionalSubject}` | Education Officer edits or activates/deactivates a catalog entry in authorized region scope |
| GET | `/api/regional-reporting/schools/{school}/subject-mappings` | Director lists local subjects and active regional subjects for an actively assigned school |
| PUT/DELETE | `/api/regional-reporting/schools/{school}/subjects/{subject}` | Director maps/remaps or removes one local subject mapping for an actively assigned school |
| GET | `/api/regional-reporting/schools/{school}/term-mappings` | Director receives own-school terms and active regional periods |
| GET | `/api/regional-reporting/schools/{school}/term-mappings/status` | Director reviews own school's mapping status |
| PUT/DELETE | `/api/regional-reporting/schools/{school}/terms/{term}` | Director maps/remaps or removes a mapping only for own school |

Mapping an existing reporting period from another region returns HTTP 403 because it is outside the director's school scope. A missing or inactive period ID returns HTTP 422 validation errors. A term outside the director's school returns 404.

## Permissions and isolation

- Teacher: `assessments.manage` and `results.manage`; access is limited to the assigned teacher profile, active school membership, assigned section/subject, and active student enrollments.
- Director: `results.view`, `results.approve`, `results.publish`, and `results.correct`; operations require active membership in the assessment school.
- Record officer: `results.view`, `grading.manage`, and `reports.view_school`; school membership is checked.
- Education officer: `results.view` and `reports.view_region`; scope is checked against the officer profile's school/region/global access level.
- Regional-period management: Education Officer `regional_periods.manage` (regional/global access only); mapping: Director `regional_periods.map_school_terms` with active own-school membership. System Admin remains blocked by accounts-only middleware.
- Regional-subject catalog: Education Officer `regional_subjects.manage`, scoped by the officer's authorized region (including the region containing a school-level officer's assigned school); catalog view requires `reports.view_region`. School-subject mapping: Director `regional_subjects.map_school_subjects` plus active membership in the local subject's school. System Admin, Record Officers, Teachers, Students, and Parents are denied.
- Student and parent result routes use student ownership and parent-child linkage policies; unpublished batches are excluded from calculation.

## Workflow and calculations

Marks are saved as drafts until the teacher submits a complete roster. The submitted batch can be approved or rejected by an authorized director. Rejected batches can be edited and resubmitted. Approved batches may be published separately. Approved/published marks cannot be edited through the draft endpoint; a correction request and director decision produce a new mark-change audit row.

Subject and term results aggregate obtained marks and maximum marks without invented weights. Percentage is `(sum of marks / sum of maximum marks) * 100`, rounded to two decimal places. Grade and grade point come from the active school grading scale. A zero total maximum yields a null percentage and grade.

Regional academic results include only terms explicitly mapped to the selected shared period, published result batches, and local subjects explicitly mapped to an active regional subject. Student percentages are aggregated by distinct student and regional subject across mapped local subjects before averaging, so one student contributes once to each shared regional subject; missing marks are omitted from that student's denominator. Local subjects with no mapping are excluded and returned with `not included: subject not mapped to regional subject`; subjects mapped to an inactive catalog entry are excluded with `not included: regional subject inactive`. Enrollment counts are separate and deduplicate students. A transfer effective before the period end is evaluated against the recorded transfer date. Students with a transfer effective exactly on the period end date, or with an unresolved transfer date, are excluded from school attribution and counted in the unresolved-transfer warning; the report does not infer ownership for that boundary date. Academic marks remain joined to the mapped original school, term, enrollment, and local subject; changing a regional mapping never rewrites those records. Regional and school aggregates are included in CSV without student identifiers.

Local subjects remain school-owned records (`subjects.id`). The shared catalog is region-owned, and explicit school-subject mappings identify which local subjects may be combined. Regional catalog name and code uniqueness is region-scoped. No name, abbreviation, code, or similarity matching is automatic. A local subject has at most one current mapping; changes/removals preserve before/after history in `regional_reporting_audit_events`. Inactive catalog entries are retained and excluded from current regional comparisons; local subjects mapped to them appear in the exclusion list.

The existing school-level class-results export uses the enrollment's academic year and the assessment's school as the historical attribution. It does not filter published marks by the student's mutable current school or by the enrollment's current status, so a transfer does not remove earned marks from the source-school report.

## Known implementation limits

The current Angular workspace provides teacher assessment creation, bulk mark entry, submission, director review and publication, published student/parent result viewing, and school-level CSV export. Regional period management and school-term mapping are in the separate regional reporting workspace. Runtime verification status is recorded in `EMS_MASTER_PROGRESS.md`.
