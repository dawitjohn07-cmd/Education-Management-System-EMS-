# EMS Approved Decisions and Open Requirements

Updated: 2026-12-03

This is the authoritative decision register. It contains only current approved rules and still-open policy questions. Superseded decisions and obsolete recommendations have been removed. Implementation status is in EMS_REQUIREMENTS_AUDIT.md; handover is EMS_MASTER_PROGRESS.md.

## Approved rules

### Accounts and authority

- The initial System Admin is established through the interactive bootstrap seeder. No separate system-owner account, hard-coded reusable password, or public self-registration exists.
- System Admin may manage authorized staff accounts and assign permitted staff roles and school/regional scope, except Teacher accounts. System Admin may not create, edit, deactivate, or delete Teacher, Student, or Parent accounts, and may not access attendance, marks/results, academic records, school approvals, or regional academic data.
- Record Officers manage Student, Parent, and Teacher accounts only inside their one assigned school. The server derives the school from active membership; the UI displays it as a read-only label. Record Officers cannot grant roles or scope.
- Users cannot change their own role or scope. Account changes are audited. The account UI exposes audit history read-only.
- Authorized deletion is permanent: delete the selected account, credentials, and database rows linked through declared foreign keys. Student deletion also removes the Student profile and linked student records. Parent deletion removes the Parent and its links while preserving linked Student accounts/profiles. Keep only an anonymized final purge event; remove earlier audit rows that reference the purged account. Confirmation must be an in-page UI control, not a browser alert.
- New account initial passwords are delivered to the new account holder's registered email, never shown to the creator, and changed at first login. Actual external email delivery must be verified separately.

### Student and Parent registration

- Student registration and Parent registration are separate forms and workflows. Student creation takes no parent fields and does not link a Parent.
- During Parent registration, a Record Officer may select one or more existing eligible students in the officer's assigned school. A Parent may link to multiple Students; a Student may link to at most one Parent.
- The UI lists only eligible unlinked students. The backend validates school/status/current links; a database unique constraint protects against concurrent requests. Client-supplied school or role is not trusted.

### Student and academic workflows

- Record Officers may promote a student within their school without Director approval. Preserve prior enrollment and audit history; promotion is not a transfer.
- Retain the implemented transfer workflow: destination-school active-membership requirement and authorized Director review. Do not add source-only transfer initiation or destination acceptance without a new decision.
- Teachers work only with assigned classes/sections/subjects. Directors review/approve/publish within school authority. Students and Parents see only their own/linked-child records and published results.
- Teacher announcement publishing remains disabled. Director/Record Officer school announcements and permitted assignment/participant-scoped messaging remain as implemented.
- Student documents are private behind protected routes. Current transcripts and roster outputs are unofficial; do not imply certification, signature, seal, serial/QR verification, or official status.

### Regional reporting

- Use explicit shared regional reporting periods and an explicit regional subject catalog with school-subject mappings. Do not equate terms or subjects by names/codes alone.
- Include published results for mapped school terms and subjects only. Keep marks attributed to the school/term/enrollment where earned. Do not filter historical marks through a mutable current-school field.
- Regional averages are student-weighted and deduplicate each student for the relevant regional subject. Missing, incomplete, unpublished, or unavailable results are excluded, not zero. Show represented student/school coverage and exclusions.
- Regional exports are aggregate-only and contain no student names or identifiers. Education Officers are restricted to assigned regions. Directors manage mappings only for their own school. System Admin is excluded from academic reporting.
- Regional enrollment is an as-of-period-end snapshot. If a transfer effective on the boundary or missing dates prevents reliable attribution, flag and exclude rather than inventing ownership.
- Attendance outputs remain counts/snapshots unless an approved denominator supports a rate. Do not label counts as attendance rates.

### Presentation and reporting

- Ranking is a provisional staff-only preview, not an official rank. Do not publish ranks or expose preview ranking to Students/Parents.
- In-app notifications are supported. Do not claim email/SMS delivery unless configured and verified; no external SMS provider has been approved.

## Open decisions: do not guess

1. **System Admin recovery:** The bootstrap seeder refuses to create another administrator while an assignment exists. No in-app recovery is approved for a sole inaccessible administrator. Define an identity-verified operator process; do not create an owner role or bypass audit.
2. **Official ranking:** Define cohort, period, score normalization/weights, completeness, absences/exemptions, ties, corrections, approval, export, and publication.
3. **Official transcript and records:** Define content, signers, certification/watermark, numbering/version/reissue, languages, retention, verification, and official roster requirements. Until then, label outputs unofficial.
4. **Regional denominator/coverage:** Define the population denominator and any suppression/coverage threshold. Current reports show represented counts; do not infer they equal all eligible enrollees.
5. **Transfer boundary attribution:** Define school ownership when transfer is effective exactly on regional period end. Current safe behavior flags/excludes the ambiguous case.
6. **Regional subject comparability:** Explicit mappings control inclusion, but curriculum, grade, language, and course-content equivalence is not defined. Do not map from label similarity alone.
7. **Notification delivery:** Define email/SMS provider, consent, retry, failure visibility, and delivery requirements before adding external integration.
8. **Attendance rates:** Define denominator, eligible-session rules, enrollment snapshot, excused/withdrawn handling, and period before calculating rates.
9. **Parent progress comparisons:** No cross-student comparisons or private staff/welfare data are approved. Future progress views need defined metrics and privacy boundaries.

## Migration note

2026_12_02_000001_limit_parent_student_to_one_parent.php adds a unique index on parent_student.student_id after a duplicate preflight. It encodes the approved one-parent-per-student rule and changes only parent_student. Its current migration-ledger status and duplicate data state are unknown. Do not run it until the exact target is verified and duplicate links are reviewed. Never use it on the live application database as a substitute for data cleanup.
