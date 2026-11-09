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
- Graduation: only a **Promote** outcome graduates a student on the final level of their path. Any other
  outcome whose movement is "next" (e.g. Probation) keeps them on the final level for another year; they
  graduate once a later year gives Promote. (A school may never withdraw: Promote if CGPA ≥ x, then Probation
  with no conditions.)

## Phase 2 – configuration and engine

Split into releases (2A, grading schemes, is done: `grading_schemes`, `grading_scheme_bands`,
`classification_bands`, `ValidateGradingScheme`, `SaveGradingScheme` (confirmation kept only while values are
unchanged), the two templates in `GradingSchemeTemplates`, engine `RoundingMode`/`Scaled`/`GradeCalculator`,
Admin resource with "Test a score"). 2B, promotion rule sets, is done: `promotion_rule_sets` → `promotion_rules`
(outcome promote|probation|repeat|withdraw, level_movement, sets_academic_status) → `promotion_rule_criteria`
(one row per criterion, normalised values; no "all semesters finalized" criterion, since promotion only runs once every semester is), `ValidatePromotionRuleSet`, `SavePromotionRuleSet`, templates in
`PromotionRuleSetTemplates` (keyed like the grading templates), Admin resource "Promotion rules".

(2C2, workflow settings and Exam Officer view, is done: `school_result_settings` (one row per school, defaults
until first save; the Admin always finalizes/reopens), `school_result_setting_changes`, `UpdateSchoolResultSettings`,
`SchoolResultSetting::forSchool()/canFinalize()/canReopen()`, Admin page "Result workflow", staff page "Result setup"
(read-only). Phase 3 must use canFinalize/canReopen and warn_same_person; Phase 4 uses allow_self_approved_fail_to_pass.)

(2D, course equivalence groups, is done: `course_equivalence_groups`, `course_equivalence_group_members` (unique
school+course), `course_equivalence_changes` (codes/names copied, survives deletes), `ManageCourseEquivalences`
(create/add/remove/rename/delete, reason required, ≥2 courses, same school + programme, one group per course),
`Course::repeatKey()` = "group:{id}" or "course:{id}", Admin resource "Course equivalences" + link on the course
page, tab on the staff Result setup page. Phase 3: changes must restate later cumulative results with a preview.)

(2E, the rest of the engine, is done — Phase 2 is complete. `Engine\Attempt` (repeat key, units, grade point,
pass, order, elective, from opening balance), `Totals` (exact rounded division; null GPA with no units),
`GpaCalculator`, `RepeatAttemptSelector` (latest | highest (latest of equal best) | all_attempts),
`OpeningBalance` + `CumulativeCalculator` (running totals; a replaced opening-balance fail comes back out of the
carried-in totals; pass attempts up to the semester being computed), `OutstandingCourses`,
`GradeCalculator::gradeOrMissing()`, `PromotionFacts` (yearly units for units/ratio criteria, record-wide
outstanding counts) → `PromotionEvaluator` → `PromotionResult` (movement next|stay|none|graduate|final_stay, per-rule
report), `ClassificationResolver`. All in tests/Unit/ResultEngineTest.php.)

## Phase 3 – compilation, cumulative results, opening balances

Split into releases: 3A1 opening balances data + import (done), 3A2 per-student opening balance screen (done), 3B
compiling a batch (done), 3C1 lifecycle steps (done), 3C2 locks and restatements (done), 3D reports (done), 3E real-data check.

3A1 is done: `opening_balance_imports`, `opening_balances` (unique student, ctcr/ctce/ctgp, issued/computed CGPA,
cgpa_matches, policy version checked with, mismatch review fields, locked_at), `opening_balance_failed_courses`
(course_code as written + normalised_code, match_status matched|linked|other_department|ambiguous|not_found,
candidates), `opening_balance_changes`; `ImportOpeningBalances` (all checks and warnings below, all-or-nothing,
replacing needs a reason, locked refused), `GenerateOpeningBalanceXlsx` (template + Errors/Warnings report),
`OpeningBalance::toEngine()`, Admin list "Opening balances" with Import / Download template.

3A2 is done: `ManageOpeningBalance` (link/unlink any course of the student's programme, review a CGPA difference
with a note, edit figures / add / remove outstanding courses / delete with a reason; refused when locked except
linking; every change recorded with before/after), `MatchOpeningBalanceCourse` (shared with the import), view
page with actions, Exam Officer read-only list and view in the staff panel. Still for 3C: "Correct opening
balance" after lock with preview + restatement, and restating when a link changes after compiling.


3B is done: `result_compilations` (with snapshot + hash and every lifecycle column already), `result_compilation_events`,
`semester_results` (semester_order = start year × 10 + 1|2), `course_results` (copies of the course; restrict on the
registration); `CheckCompileReadiness` (blocks and warnings below; batch = the department's active students now on the
level), `CompileResultBatch` (recompile replaces while compiled/reopened), `ResultsNotReady`; "Results" screens in both
panels with a live readiness check, batch page with students and their courses. Not yet: `cumulative_restatements`
(3C), stale marking, locks.

3C1 is done: `ResultBatchLifecycle` (submit, approve, finalize, submitApproveAndFinalize, discard (only compiled and
never finalized; status `discarded`, results deleted, batch + history kept), reopen (reason; refused while later
semesters exist until 3C2), samePersonWarning, finalize/reopen per SchoolResultSetting, stale blocks every step,
finalizing locks the students' opening balances); `ActivateResultPolicyVersion::applyToCompiledResults` (finalized
batches whose resolved version would change refuse activation; the rest are marked stale with an event);
`canBeRecompiled` also for discarded and stale-unfinalized; buttons on the batch page.

3C2 is done: locks while a batch is compiled and not reopened (`ResultCompilation::scopeLocking`,
`CourseRegistration::hasLockedResult`, `Assessment::hasLockedResults`, `SemesterResult::lockedFor`): `record()` /
`recordMany()` refuse, assessments can't be reopened or deleted (model hooks; CBT reopen goes through them), electives
can't be added/removed/swapped and bulk allocation skips the student, CBT retakes refused. `cumulative_restatements` +
`RestateCumulativeResults` (each later semester with its own frozen rules via `PolicySnapshot::fromArray`; only
cumulative figures and standing change; recorded old/new) triggered by compiling (later semesters), every
opening-balance change (incl. an import replacing one), and equivalence changes (stored repeat keys refreshed first).
Reopen is no longer refused; its confirmation previews the later results to be restated; batch page lists the
restatements it caused; opening-balance page says how many semesters a change restates.

3D is done: `BuildBroadsheet` + `GenerateBroadsheet` (PDF landscape, A3 above 8 courses, PROVISIONAL until finalized,
signature lines; Excel with a Broadsheet and a Courses sheet), `GenerateStudentRecord` (cumulative record PDF:
opening-balance line, every semester with courses and figures, CGPA now, class it falls in, outstanding),
`GenerateOpeningBalanceXlsx::checkReport()`; downloads on the batch page (Download menu), per student (Record) and on
Opening balances (Check report).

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

## Phase 5 – promotion

Split into releases: 5A decisions data + evaluate/approve/apply actions (done), 5B Promotions page (done), 5C reports.

5A is done: `promotion_decisions` (one current per student + year via `is_current` true|null, superseded rows kept with the status they had;
recommended outcome/movement/status, rule number, criteria_report, facts, outcomes map for overrides, warnings, final
outcome/movement/status + override reason, who/when per step, `supersedes_id`), FK from `student_level_histories`;
`EvaluatePromotions` (yearStatus: every semester of the year finalized, at least the path's semesters_per_year;
handle: rules from the year's last batch snapshot, unchanged decisions kept, changed ones superseded;
afterFinalizing, called by `ResultBatchLifecycle::finalize`, also re-evaluates later years already decided);
`ManagePromotionDecisions` (approve with optional override (reason + an outcome the rules have), approveMany,
reject (note), apply/applyMany (next academic year only, student still active on the level, refused when it replaces
an applied decision), movementFor). `CheckCompileReadiness`: a batch compiled again keeps the students already in it,
even if promoted since.

5B is done: "Promotions" in both panels (tabs Recommended / Needs review (warnings, rejected, replaces an applied
one) / Not meeting / Approved, to apply / Applied / All; filters year, department, level; "Work out promotions" with a
live year status; bulk approve as recommended and bulk apply, listing what was skipped), promotion page (decision,
facts, outstanding courses, rules tried with each condition, warnings, earlier decisions; approve with another outcome
+ reason, reject, apply), `PromotionDecisionPolicy`, `PromotionDecision::displayStatus()`; the batch reopen
confirmation lists the year's promotion decisions by status (`reopenPreview()['promotions']`).

### Release 5C – reports
- Promotion list (incl. graduating students and classes), failed and outstanding courses list (PDF + Excel).

### Phase 5 design (all releases)

- Add the foreign key `student_level_histories.promotion_decision_id` → `promotion_decisions` (column exists since B2;
  set `$student->levelChangePromotionDecisionId` / `levelChangeReason` before changing the level).
- `promotion_decisions` (unique student + academic_year; policy version, recommended outcome,
  criteria_report, final outcome, override reason, status recommended|approved|rejected|applied|superseded).
- Evaluate when every semester of the year is finalized; outstanding = failed with no later pass (by repeat
  key) + unresolved opening-balance failed courses; failed electives only if `failed_electives_outstanding`;
  never-registered courses are not outstanding.
- Final level: only outcome `promote` graduates (status graduated, no level move); other outcomes with movement
  `next` stay on the final level (settled decision). Show this in the review ("stays on final level: not promoted").
- Apply (one transaction): level move or academic status, level-history row; refused unless the current
  session is in the next academic year. Later corrections re-evaluate or supersede, never undo.
- Blank `entry_level_code` = the student started at the first level of their path (existing students have none).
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
