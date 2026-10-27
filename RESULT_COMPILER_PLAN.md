# Result compiler – remaining work

Working plan for the result compiler (approved as "revision 4" plus later adjustments).
**This file lists only what is left.** When a release or phase is finished and committed,
delete its section here in the same commit. When everything is gone, delete the file.

## How to work on this

- Branch: `result-compiler`. One commit per release, so each can be merged and deployed alone.
- After each release: **stop** and report what changed, what to run after deploying, and how to
  roll it back. Wait for approval before starting the next release.
- Tests: Pest feature tests for behaviour; **no Filament/Livewire tests** (UI is checked by hand).
  Never reset or `migrate:fresh` the local database. Run `vendor/bin/pint --dirty --format agent`.
- PHPStan: run with `--debug` (the parallel worker can't load its extension on this machine).
- Known failure on `main`, not ours: `tests/Feature/Models/DepartmentTest.php` "prevents duplicate
  department names within the same school".
- The local DB is SQLite dev data, **not production**. Production facts come from the user.

## Waiting on someone else

- **Production, after deploying Release A** (migrations + backfill), for every school:
  1. `php artisan migrate --force`
  2. `php artisan lumix:set-level-programme-types <school id|slug> --map="100L,200L,300L,400L,500L=degree" --map="D1,D2,D3=diploma" --dry-run`
  3. Same with `--by="Name"` instead of `--dry-run`; output must not end with "still have no programme type".
  Release C can't ship until no level anywhere is empty.
- **User runs this on production** and pastes the result (shows how per-department GST/SIWES courses are coded;
  until then the opening-balance import instructions use a generic GST example):
  ```sql
  SELECT c.code AS course_code, c.title AS course_title, d.code AS department_code, d.name AS department_name
  FROM courses c LEFT JOIN departments d ON d.id = c.department_id
  WHERE c.school_id = 14
    AND (UPPER(c.code) LIKE '%GST%' OR UPPER(c.code) LIKE '%SIW%' OR UPPER(c.title) LIKE '%USE OF ENGLISH%'
         OR UPPER(c.title) LIKE '%SIWES%' OR UPPER(c.title) LIKE '%INDUSTRIAL%')
  ORDER BY c.code, d.code;
  ```
- **School confirmations** (configuration only, none block building): Diploma grading scale (polytechnic
  4-point or university 5-point); every ⚠ value in the two templates, including `failed_electives_outstanding`;
  that listed failed courses are already inside the supplied CTCR/CTGP (assumed yes).
- **Optional follow-up to A0**: department, academic-session and student deletes still cascade through
  registrations and marks at database level (not guarded). Offer a guard if wanted.

## Settled decisions (don't re-open)

- Engine lives in `app/Actions/Results/Engine` (pure PHP, scaled-integer arithmetic); orchestration actions in
  `app/Actions/Results`. No new top-level folders.
- Admin and Exam Officer can both do every step (compile, submit, approve, finalize, reopen); every step is
  logged as an event. Per-school setting can later restrict finalize/reopen to the Admin. The client has
  **one Admin only**; he must be able to do everything.
- Refuse to compile if a course's assessment maximums don't add up to the scheme's course total. Never scale.
- Student-facing results: out of scope.
- Inheritance: two levels only — school default, then programme type (Degree/Diploma).
- GPA only; **every course counts in GPA** (no course- or band-level exclusion in v1).
- Electives fully supported; nothing may assume a course is compulsory.
- Adjustments: corrections and moderation only. A fail→pass change needs a second person, unless the school
  turns on `allow_self_approved_fail_to_pass` (then: reason + confirmation + `self_approved` flag + its own list).
- Policy versions are tied to an academic year (`effective_from_academic_year`): one version governs both
  semesters and that year's promotion. Activating for a year with finalized batches is refused; unfinalized
  batches in affected years become stale and must be recompiled.
- Retakes change figures only from the retake semester onward; finalized semesters are never rewritten.
  Corrections, opening-balance corrections and equivalence changes **restate** later semesters' cumulative
  figures (recorded in `cumulative_restatements`), never their own GPA.
- Repeat key = `equivalence_group_id ?? course_id`, across the student's whole record.
- Past results come in as **opening balances** (CTCR, CTCE, CTGP, issued CGPA as a check, and unpassed failed
  courses), not a course-level import. Failed courses are assumed to be already inside CTCR/CTGP.
- Levels: 100L–500L Degree, D1–D3 Diploma (confirmed, three Diploma levels is correct).
- Changing the programme type of a level **in use** is refused in the UI (only the command with `--force`).
- Diploma graduate joining Degree = new student record (needs a different email), fresh CGPA.
- HND later is configuration-only only if it shares the Diploma rules.

## Phase 1 – prerequisites (remaining releases)

### Release B1 – levels screens and ranking fix
- Level model: `PROGRAMME_TYPES` constant, `programme_type` fillable.
- Level form: programme type required on create, and on edit when empty (can't save without it).
  Levels list: programme-type column, "Not set" warning badge, filter.
- Refuse changing programme type of a level in use (students, courses, registrations; paths once B3 exists),
  with a message. Setting it where it's empty is allowed. UI changes write `level_programme_type_changes`
  with `source = admin`, `user_id`, `changed_by` = user's name.
- `CourseRegistrationSubmission::levelRanks()` / `eligibleCourses()` / `createRegistration()`: rank only
  levels whose programme type equals the student's department's. If the student's own level isn't among
  them (unset or mismatched), use only their own level and `is_carryover = false`. Never compare Degree
  with Diploma.
- Warning badge + filter "Programme mismatch" on Students lists (level type ≠ department type) and Courses
  lists (level type ≠ course programme type), both panels. Warning only.
- `Level::isInUse()` also counts registrations.
- Tests: form rule is covered by model/policy-level tests (no Filament tests); refusal for in-use levels;
  levelRanks never mixes Degree and Diploma; unset level → own level only; mismatch detection.

### Release B2 – student fields and level history
- `students.entry_level_code`, `entry_academic_year`, `academic_status` (active | graduated | withdrawn).
- `student_level_histories` (student, from, to, academic_year, promotion_decision_id nullable, changed_by, reason);
  `StudentObserver` writes a row on every level change.
- No automatic core-course allocation for students who aren't active.
- Student form: entry level, entry year, status.

### Release B3 – progression paths
- `progression_paths` (school, name, programme_type, semesters_per_year = 2),
  `progression_path_levels` (path, school, level_code, position, is_final), `departments.progression_path_id`.
- A path only accepts levels of its own programme type (not empty); positions continuous; exactly one final.
- Admin resource for paths; department picks its path. Built by hand, no guessing from existing levels.
- A level used by a path counts as in use.

### Release B4 – mark guards
- `AssessmentResult::record()` / `recordMany()` refuse changes on a finalized assessment (model level,
  not only the UI policy).
- (The "can't reopen an assessment once results are compiled" lock comes in Phase 3.)

### Release C – make `levels.programme_type` required (separate, later release)
- A separate, testable check class that throws, listing every school + level code still empty; the
  migration calls it first and changes nothing if any exist; then makes the column NOT NULL.
- Test: the migration refuses to run while any level is empty.

## Phase 2 – configuration and engine

- `grading_schemes` (course_total_score, score_precision + rounding mode, max_grade_point, result_decimals +
  rounding mode, template_key, confirmed_by/at), `grading_scheme_bands` (label, min, max, grade_point,
  is_pass, remark), `classification_bands` (kind standing|final, label, min/max CGPA).
- `promotion_rule_sets` → `promotion_rules` (position, outcome, level_movement next|stay|none,
  sets_academic_status) → `promotion_rule_criteria` (min_cgpa, min_earned_units, min_earned_ratio,
  max_failed_courses, max_outstanding_units, all_semesters_finalized, must_pass_courses,
  previous_session_outcome). First matching rule wins; last rule must have no criteria.
- `result_policies` (school, programme_type nullable, generated scope_key) + `result_policy_versions`
  (draft|active|retired, effective_from_academic_year + int year, scheme, rule set, repeat_policy
  latest|highest|all_attempts, missing_score_policy fail|incomplete, max_moderation_delta,
  `failed_electives_outstanding`, activated_by/at). Locked once used; edits = duplicate as new version.
- `school_result_settings` (finalize_roles, reopen_roles, warn_same_person, allow_self_approved_fail_to_pass)
  + `school_result_setting_changes`.
- `course_equivalence_groups` (school, programme_type, name, reason, created_by),
  `course_equivalence_group_members` (unique school+course), `course_equivalence_changes`.
- Templates defined in code, copied into the school as drafts; can't activate until "values confirmed" is
  ticked. "Nigerian University 5-point" ⚠: A 70–100=5, B 60–69=4, C 50–59=3, D 45–49=2, E 40–44=1, F 0–39=0;
  First 4.50–5.00, 2:1 3.50–4.49, 2:2 2.40–3.49, Third 1.50–2.39, Pass 1.00–1.49; withdraw if CGPA<1.00 and
  probation previous session, probation if CGPA<1.00, else promote. "Nigerian Polytechnic 4-point" ⚠:
  A 75–100=4.00, AB 70–74=3.50, B 65–69=3.25, BC 60–64=3.00, C 55–59=2.75, CD 50–54=2.50, D 45–49=2.25,
  E 40–44=2.00, F 0–39=0; Distinction 3.50–4.00, Upper Credit 3.00–3.49, Lower Credit 2.50–2.99,
  Pass 2.00–2.49; same rules at 2.00. Both: 2 decimals, half-up, score rounded to whole number before
  banding, repeat `latest`, `failed_electives_outstanding = true`.
- Resolver (`ResolveResultPolicy`) → immutable `PolicySnapshot`. Engine: GradeCalculator, GpaCalculator,
  CumulativeCalculator, RepeatAttemptSelector (repeat key, opening-balance attempts), PromotionEvaluator,
  ClassificationResolver.
- Validation: bands cover 0..total with no gaps/overlaps, ≥1 pass and ≥1 fail band, grade points within
  0..max and never lower for a higher band, unique labels; equivalence groups same school + programme type,
  ≥2 courses, reason required.
- Admin UI (Exam Officer read-only): Grading Schemes (bands repeater, "test a score"), Promotion Rule Sets,
  Result Policies (versions, Activate with year picker, Create from template), Workflow settings.
- Tests: band edges 39.4/39.5/40 per rounding mode; the 2.425 Diploma rounding case; null GPA with no
  units; CGPA from running totals; each repeat policy; templates pass validation; version resolution per year;
  stale batches on activation; activation refused for a year with finalized batches.

## Phase 3 – compilation, cumulative results, opening balances

- `result_compilations` (unique session+department+level; policy version, snapshot + hash, status, is_stale,
  who/when per step), `result_compilation_events`, `semester_results` (unique student+session; TCR/TCE/TCF,
  TGP, GPA, cumulative CTCR/CTCE/CTGP/CGPA, standing, is_incomplete), `course_results` (unique registration,
  **restrict** delete; snapshots of code, title, department, is_elective, credit_units, course level),
  `cumulative_restatements`.
- Readiness check (blocks): assessment not finalized; course max total ≠ scheme total; missing mark (per
  missing_score_policy); pending submission; session without academic_year; department without path; no
  active policy version; unreviewed opening-balance CGPA mismatch. Warnings: programme mismatches, level
  without type, continuing student without opening balance.
- Lifecycle: compiled → submitted → approved → finalized; finalized → reopened → compiled. Stale flag.
  Combined "Submit, approve and finalize" action (three events). Discard before submission (logged).
  Same-person warning (setting). Locks from compile: no assessment reopen, `record()` refuses, no elective
  add/remove/swap, CBT reopen/retake blocked.
- Reopen preview page: batch, later semesters to be restated, promotion decisions by status (recommended,
  approved-not-applied, applied, graduations), pending adjustments, required reason + confirmation; impact
  report after re-finalizing. Same preview for opening-balance corrections and equivalence changes.
- Opening balances: `opening_balance_imports`, `opening_balances` (unique student; ctcr, ctce, ctgp,
  issued/computed CGPA, match flag, mismatch review, locked_at), `opening_balance_failed_courses`
  (course_code as given, course_id once matched/linked), `opening_balance_changes`.
  - XLSX template, two sheets: "Balances" (Matric number, Department code optional, CTCR, CTCE, CTGP, CGPA)
    and "Outstanding courses" (Matric number, Department code optional, Course code, Credit units, Grade point).
    Instructions (dialog + note row): only unpassed failed courses; their units/points must already be in
    CTCR/CTGP; total listed units per student ≤ CTCR − CTCE; use the course code as it is in Lumix for the
    student's department (generic GST example until production codes are known).
  - All-or-nothing on errors; XLSX error report (errors and warnings tabs). Errors: matric not found /
    ambiguous without department code; inactive or no level; duplicate row; non-numeric; CTCR ≤ 0;
    CTCE > CTCR; CTGP < 0 or > CTCR × max GP; CGPA out of range; balance already locked; no active policy
    for first Lumix year; failed-course matric not on Balances; bad units/grade point; duplicate course;
    outstanding units > CTCR − CTCE. Warnings: CGPA mismatch (blocks that student's compile until reviewed);
    course code not found; units differ from Lumix; grade point not a fail band's; student at first path level.
  - Course matching (codes compared without spaces/case, stored as given): one candidate in the student's
    department (or an available faculty/school course of the same programme type) → matched; one candidate
    in another department → unmatched + warning; several → ambiguous, unmatched, candidates listed; none →
    unmatched, prefix suggestions from the student's department, never auto-applied. Unmatched still counts
    as outstanding; Link action (logged, restates if needed).
  - Before lock (first finalized semester): edit or re-import with reason. After: "Correct opening balance"
    with preview and restatement. All changes logged.
- Equivalence groups screen on the course page (Admin): add/remove with reason, preview, history.
- Reports: semester broadsheet (PDF + XLSX), cumulative sheet (shows opening-balance line), opening-balance
  check report.
- **Real-data check**: checkpoint A at import (CTGP ÷ CTCR vs issued CGPA); checkpoint B after compiling the
  first Lumix session and before finalizing, against the school's own calculation for ≥1 Degree and ≥1 Diploma
  department. Classify mismatches (source data, rounding, repeat handling incl. unmatched courses, missing
  equivalence after department change, wrong policy value); fix by config, audited data correction, or record
  as a school error. Acceptance: all match or each is explained. Real data never enters the repo; an
  anonymised sample becomes a regression test.

## Phase 4 – adjustments

- `score_adjustment_batches`, `score_adjustments` (correction | moderation, course_result, assessment_result
  for corrections, original/delta/result, crosses_pass_threshold, reason, requested_by/at, decided_by/at,
  status, self_approved).
- Corrections change the raw mark via `record()` with reason; moderation is a separate delta within
  `max_moderation_delta`, refused (never clamped) if any score leaves 0..total. Approval on a finalized
  batch only after reopen. Approving marks the batch stale. Gap to pass shown, never applied.
- Fail→pass rule as in settled decisions. UI: request form, approval queue ("needs second person" badge),
  history, "Self-approved fail→pass" filter.

## Phase 5 – promotion

- `promotion_decisions` (unique student + academic_year; policy version, recommended outcome,
  criteria_report, final outcome, override reason, status recommended|approved|rejected|applied|superseded).
- Evaluate when every semester of the year is finalized; outstanding = failed with no later pass (by repeat
  key) + unresolved opening-balance failed courses; failed electives only if `failed_electives_outstanding`;
  never-registered courses are not outstanding.
- Apply (one transaction): level move or academic status, level-history row; refused unless the current
  session is in the next academic year. Later corrections re-evaluate or supersede, never undo.
- **Warning at final-level review**: "no record of core course X from this student's path" (non-elective
  courses of the student's department for path levels from their entry level that never appear on their
  record). Warning only, not a block.
- No pre-Lumix history: `previous_session_outcome` finds nothing in the first year; Admin overrides at review.
- UI: Promotions page (Recommended / Needs review / Not meeting tabs, reasons, bulk approve, apply).
- Reports: promotion list (incl. graduating students and classes), failed and outstanding courses list.

## Deferred (not in version 1)

Course-level and band-level "doesn't count in GPA"; per-student exceptions (incl. waivers after department
change); shared compulsory courses and retiring courses (course management, needed before moving GST etc. to
shared courses — don't delete or repurpose old per-department courses, create equivalence groups first, switch
at a session boundary); course-level legacy import; pre-Lumix standing import; retiring an unmatched old course;
department/level policy overrides; HND rules that differ from ND; weighted_average; policy awards; configurable
workflows; automatic promotion; semester-level history criteria; excluding/weighting years in final CGPA; more
than two semesters a year; linking Diploma and Degree records / shared login; transfer credits; student-facing
results; audit log export; department/level summaries, GPA/CGPA ranking lists, standing report, classification list.
