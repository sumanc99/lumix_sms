# Result compiler – after version 1

Version 1 is done (2026-11-09). The real-data check (comparing Lumix's figures with the school's own for a
Degree and a Diploma department), the school's confirmations of its settings, the production GST/SIWES query
and a guard against deletes cascading through registrations and marks were left out by choice.

This file keeps what any later version builds on: how to work, the settled decisions, and what was deferred.
Add a section for each new release here and delete it in the commit that finishes it.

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

## Deferred (not in version 1)

Course-level and band-level "doesn't count in GPA"; per-student exceptions (incl. waivers after department
change); shared compulsory courses and retiring courses (course management, needed before moving GST etc. to
shared courses — don't delete or repurpose old per-department courses, create equivalence groups first, switch
at a session boundary); course-level legacy import; pre-Lumix standing import; retiring an unmatched old course;
department/level policy overrides; HND rules that differ from ND; weighted_average; policy awards; configurable
workflows; automatic promotion; semester-level history criteria; excluding/weighting years in final CGPA; more
than two semesters a year; linking Diploma and Degree records / shared login; transfer credits; student-facing
results; audit log export; department/level summaries, GPA/CGPA ranking lists, standing report, classification list.
