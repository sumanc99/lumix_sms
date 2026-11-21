# Lumix

**Lumix is a multi-school school management platform: it runs the academic and administrative workflows of many schools from a single system.**

- **Lumix** is the platform — one codebase, one database, one deployment.
- A **school** is an organization that uses Lumix. Every school has its own faculties, departments, levels, staff, students, courses, sessions, CBTs and results, and never sees another school's data.
- **Users** are the people who act on the platform: a platform Super Admin, and — inside each school — one Admin and any number of Exam Officers, plus Students. (There is no separate HOD or Lecturer role — see [Roles and authorization](#3-roles-and-authorization).)

What it is used for today (everything below exists in the code):

- Setting up a school's academic structure (faculties → departments → levels, each faculty and department tagged Degree or Diploma) and its staff and students.
- Managing courses (department courses, faculty-shared electives, school-wide electives), which inherit their Degree/Diploma programme from their department or faculty automatically.
- Student **course registration**: core courses are allocated into the student's draft automatically as soon as they're given or change level; the student adds their own electives and submits the whole list for review; the Admin or Exam Officer reviews, and either may also assign or swap a student's elective directly at any time.
- **Assessments and results**: continuous-assessment and exam marks, marks-sheet download/upload, attendance and CA sheets.
- **CBT (computer-based tests)**: authoring and direct publishing by the Admin or Exam Officer, a timed, resilient student test-taking screen, automatic scoring into results, score sheets.

> **Status:** the project is under active development. See [Current implementation status](#15-current-implementation-status) for what is complete, partial or absent, and [Known inconsistencies](#16-known-inconsistencies-in-the-current-code) for places where the code and its intent disagree.

---

## Table of contents

1. [Actors](#1-actors)
2. [Multi-school architecture](#2-multi-school-architecture)
3. [Roles and authorization](#3-roles-and-authorization)
4. [Panels and authentication](#4-panels-and-authentication)
5. [Modules](#5-modules)
6. [Workflows](#6-workflows)
7. [Database architecture](#7-database-architecture)
8. [Technology stack](#8-technology-stack)
9. [Project structure](#9-project-structure)
10. [Installation and setup](#10-installation-and-setup)
11. [Test / development environment](#11-test--development-environment)
12. [Testing and code quality](#12-testing-and-code-quality)
13. [Development guidelines](#13-development-guidelines)
14. [Where to look when changing…](#14-where-to-look-when-changing)
15. [Current implementation status](#15-current-implementation-status)
16. [Known inconsistencies in the current code](#16-known-inconsistencies-in-the-current-code)

---

## 1. Actors

| Actor                                | Who they are                                          | Uses                                                    | Can generally do                                                                                                                                                                                                                                                                      | Data they can reach                                                       |
| ------------------------------------ | ------------------------------------------------------ | -------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| **Super Admin**                      | Platform operator. Belongs to no school.               | Lumix panel (`/lumix`)                                    | Create/edit schools; create each school's one Admin                                                                                                                                                                                                                                    | Everything, but only through the Lumix panel's two screens (Schools, Users) |
| **School Admin** (`Admin` role)      | The one administrator of one school                    | Admin panel (`/admin`)                                    | Build the academic structure (faculties, departments, levels, sessions, each Degree or Diploma); create and delete Exam Officers and students (one by one or in bulk); create/edit/delete courses; review/approve/reject course registrations and assign/change student electives; author, publish, close and reopen CBTs; record CA and exam marks; generate sheets and score sheets; see school statistics | Their own school only                                                     |
| **Exam Officer**                     | A second staff account per school, for day-to-day exam and records work | Staff panel (`/staff`)                                     | Everything the Admin can do for course registrations, students (view/update, not create/delete), courses (read-only), CBTs (author, publish, close, reopen) and marks/sheets — the only things reserved to the Admin are academic-structure management (faculties/departments/levels/sessions) and creating/deleting staff or students                                           | Their own school only                                                     |
| **Student**                          | A learner. Separate table and login guard from staff.  | Student panel (`/student`) and the CBT screens (`/cbt`)   | Register courses and submit the list each semester; view approved courses and print them (current or a previous session); take CBTs                                                                                                                                                  | Their own records and CBTs of their school that they are registered for   |

Access is **not the same for every actor** — see the [authorization model](#3-roles-and-authorization).

---

## 2. Multi-school architecture

### Hierarchy

```text
Lumix (platform)
└── School
    ├── Level              (100L, 200L… — a per-school list, NOT nested under a faculty)
    ├── Academic session   (one row per semester, e.g. "2026/2027 - First Semester";
    │                       two sibling semesters of the same year share an academic_year value)
    └── Faculty            (Degree or Diploma programme)
        └── Department     (inherits its faculty's programme automatically)
            ├── Student    (has a faculty, department and level code)
            └── Course     (owned by the department, at a level, in a semester;
                             inherits its department's — or faculty's, for a faculty
                             elective — programme automatically)

School-level: Admin (exactly one), any number of Exam Officers, school-wide elective courses
Faculty-level (no department): faculty-shared elective courses
```

Points worth knowing:

- **Levels belong to a school**, not to a faculty or department. A level is identified by `(school_id, code)`, e.g. `(3, '200L')`. Students and courses reference it by that code through a composite foreign key. The level's `sort_order` decides what counts as a "lower" level (used for carry-overs).
- **A department belongs to one faculty; a student belongs to one department** and therefore one faculty. Matric numbers are unique per `(school, faculty, department)`.
- **Every faculty and department is tagged Degree or Diploma** (`programme_type`, nullable for legacy/untagged rows). A department's programme is never picked directly — it is always whichever programme its chosen faculty is for, so a school can have, say, two "Computer Science" departments: one under a Degree faculty, one under a Diploma faculty. A course's programme is likewise derived automatically (from its department, or from its faculty for a faculty-wide elective), never picked on the course form. See [5.2](#52-academic-structure).
- **Courses have three scopes** (`Course::scope`, derived from which columns are set):

    | Scope        | Columns                         | Meaning                                                                              |
    | ------------ | ------------------------------- | ------------------------------------------------------------------------------------ |
    | `department` | `department_id` set             | Owned by one department (core or elective)                                           |
    | `faculty`    | `faculty_id` set, no department | An elective shared by chosen departments of that faculty (`course_department` pivot) |
    | `school`     | neither                         | An elective open to every department of the school                                   |

- **Semesters are sessions.** An `academic_sessions` row _is_ a semester (`semester` = `first`/`second`); exactly one per school is `is_current` (saving one as current retires the previous one). Course registrations, CBTs and assessments are all tied to a session. Two sessions that are the two halves of one academic year share the same `academic_year` string, which is how the system finds "the other semester" for a session (`AcademicSession::siblingSemester()`) — used to allocate core courses for both semesters at once and to print both on one PDF.
- **Staff** are `users` with a `school_id` and a `role` (`Admin` or `ExamOfficer`); there is no department-level staff role any more. The Super Admin is the only user with no school. (`users.department_id` still exists as a column but is no longer used by any policy or access rule — see [inconsistencies](#16-known-inconsistencies-in-the-current-code).)

### How school isolation is enforced

There is **no global Eloquent scope**; isolation is applied in layers, all of which a new feature must respect:

1. **Every core table carries `school_id`** (users, students, faculties, departments, levels, academic sessions, courses, assessments). CBTs, registrations and attempts inherit it through their course or student.
2. **Composite foreign keys keep rows in one school** at the database level — e.g. `students(school_id, level) → levels(school_id, code)`, `students(department_id, faculty_id) → departments`, `courses(faculty_id, school_id) → faculties`, `course_department(course_id, school_id)`.
3. **Every Filament resource filters its query** in `getEloquentQuery()` by the signed-in user's `school_id` (and, for HODs and Lecturers, by department or assigned courses). A new resource must do this itself — `SchoolIsolationTest` fails if any Admin- or Staff-panel resource does not bind its query to the user's school, or returns a row of another school.
4. **Policies re-check the school** (e.g. `belongsToUsersSchool`, `canReview`), so knowing a record's ID or URL is not enough.
5. **Actions verify too** — e.g. `ImportAssessmentMarks` authorizes `recordResults` before touching data; student CBT routes only ever look attempts up through the signed-in student (another student's attempt is a 404).
6. **The public landing page is platform-only**: it reads no school data, so every school sees the same Lumix identity. A school's own name/logo appears only inside its authenticated context (e.g. on generated PDFs).

---

## 3. Roles and authorization

There are exactly **three staff-side roles**, a plain `role` column on `users` cast to the `UserRole` enum — `SuperAdmin`, `Admin`, `ExamOfficer` — plus `Student` on its own guard/table. There used to be a separate HOD role, a Lecturer role, and a full Role/Permission many-to-many permission system (editable in the Lumix panel); **all of that was removed** in favor of this simpler model, because in practice every school ran its Admin and Exam Officer as the two people who did everything, and the extra layer of role/permission records added nothing but screens to maintain. If you find a reference to `isHod()`, `isLecturer()`, `hasPermissionTo()`, `Role`, `Permission`, or `RolePermissionSeeder`, it is leftover from before this change.

### What each role can do

- **`isSuperAdmin()`** — the platform operator; belongs to no school; only the Lumix panel's `canAccessPanel()` check cares about this role.
- **`isAdmin()`** — the one administrator of a school. Can do everything school-scoped: academic structure (faculties/departments/levels/sessions), staff (create/delete Exam Officers) and students (create/delete, on top of view/update), courses (create/delete), course registration review, CBTs (author/publish/close/reopen), and marks/sheets.
- **`isExamOfficer()`** — a second staff account per school for day-to-day work. Can do everything above **except** academic-structure management and creating/deleting staff or students (view/update of existing students is fine). In practice this means an Exam Officer has full parity with the Admin on course registration review, CBT authoring/publishing, and marks/sheets — there is no longer an "author vs. reviewer" split between two different roles for any of this.

### How access is actually decided — role plus data scope, straight in the policies

There is **no permission table and no Gate-ability-per-permission layer any more**. `app/Providers/AppServiceProvider.php` registers no Gate abilities at all. Every `app/Policies/*.php` file just calls `$user->isAdmin()` / `$user->isExamOfficer()` / `$user->isSuperAdmin()` directly, combined with a school/data-scope check (e.g. `CoursePolicy::recordResults()`: "the Admin or Exam Officer of the course's own school"; `CourseRegistrationSubmissionPolicy::canReview()`: "the Admin or Exam Officer of the student's own school"). There is no distinction left between, say, who may record continuous-assessment marks versus exam marks, or who may author a CBT versus approve it: it's the same two roles, the same school, every time. See [inconsistencies](#16-known-inconsistencies-in-the-current-code) for the leftover columns this change didn't bother cleaning up.

### How authorization is enforced (server-side, in layers)

1. **Panel access** — `canAccessPanel()` on `User`/`Student`, run by Filament's `Authenticate` middleware on every panel request (403 if refused). Typing another panel's URL does not help.
2. **Query scope** — resources only fetch rows the user may see (see [isolation](#how-school-isolation-is-enforced)).
3. **Policies** — `app/Policies/*` for each resource and action (`view`, `update`, `approve`, `recordResults`, `generateSheets`, CBT `publish`/`close`/`reopen`/`downloadScores`…).
4. **Action-level checks** — `->authorize(...)` on Filament actions.
5. **Domain rules in models/actions** — e.g. registrations are locked after approval, an attempt only accepts writes with its own session token, a CBT's own go-live is guarded against a double-approval race.

---

## 4. Panels and authentication

### Panels

Lumix uses four [Filament](https://filamentphp.com) panels (server-rendered, Livewire). The student-facing CBT screens are React/Inertia pages, not a panel.

| Panel                    | Path       | Guard     | Who may enter (`canAccessPanel`) | Contains                                                                                                                                                                                        |
| ------------------------ | ---------- | --------- | --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Lumix**                | `/lumix`   | `web`     | Super Admin                       | Schools, Users (creates each school's Admin)                                                                                                                                                      |
| **Admin** (School Admin) | `/admin`   | `web`     | Admin                             | School dashboard stats; Faculties, Departments, Levels, Academic Sessions, Users (creates Exam Officers), Students, Courses, Course-registration review, Manage Student Elective, CBT Tests, Manage Live CBTs, Manage Closed CBTs; bulk create for faculties/departments/users/students |
| **Staff**                | `/staff`   | `web`     | Admin or Exam Officer             | Courses (read-only with assessments and sheets), Students, Course-registration review, Manage Student Elective, CBT Tests, Manage Live CBTs, Manage Closed CBTs                                  |
| **Student**              | `/student` | `student` | Any student                       | Course Registration page (two semesters), My Courses (approved ones, with PDF download), link to CBT Tests                                                                                       |
Two guards, one session cookie: staff authenticate on `web` (`users` table), students on `student` (`students` table). Each guard keeps its own login key, and panels use `AuthenticateSession` with their own guard.

A **deactivated user** (`users.is_active = false`) and every user or student of a **deactivated school** (`schools.is_active = false`) are refused by `canAccessPanel()` for every panel, including an existing session. The student CBT screens apply the same rule through the `EnsureStudentAccountIsActive` middleware, which signs the student out. The Super Admin belongs to no school, so a school's status never affects them.

### Shared login flow

There is **one login page: `/login`** (Laravel Fortify with an Inertia React view). Each panel's own `/…/login` address only forwards to it, so old bookmarks keep working.

```text
POST /login  (email + password)
   │  AttemptToAuthenticateAnyAccount: try `web` (staff), then `student`; stay signed in as ONE account
   ▼
SharedLoginResponse  — asks each panel "may this person enter?" via canAccessPanel()
   ├─ no panel        → signed out again, "no access" message on /login
   ├─ intended URL    → go there, only if it is inside a panel they may enter (or /cbt for students)
   ├─ exactly one     → straight to that panel
   └─ several         → /choose-panel (server re-checks the choice; a panel not in the list is refused)
```

- The decision is made by `App\Actions\Auth\ResolvePanelAccess`, which holds **no role names** — it only calls `canAccessPanel()`.
- **Multiple roles:** there are none to combine any more — Admin and Exam Officer both map to exactly one panel each, so nobody is ever asked to choose between two accounts for the same login. A person who may enter _several_ panels (an Admin can enter both Admin and Staff) still gets routed to their single preferred panel by `ResolvePanelAccess::preferredPanel()`, not the choice screen, unless that preference is ambiguous. CBT Tests is the one Staff-panel resource (`CbtTestResource`, namespaced under `App\Filament\Staff\Resources`) also registered directly in `AdminPanelProvider` — it is fully panel-agnostic, so an Admin reaches it as a native `/admin/cbt-tests` page rather than being sent over to `/staff`.
- **Logout:** signing out of any panel lands on `/login`; `/sign-out` signs out every guard.
- **Passwords:** email password-reset is **switched off**, and there is **no self-service password change or account deletion** for anyone. Administrators set passwords (Admin panel for staff and students, Lumix panel for everyone).
- Login is throttled (5 attempts/minute per email+IP).

### Other web routes

| Route                                       | Purpose                                                                                                                                 |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `/`                                         | Minimal public landing page — logo, app name, one "Log in"/"Open Lumix" button, no marketing content (`resources/js/pages/welcome.tsx`) |
| `/cbt`, `/cbt/{id}`, `/cbt/attempts/{id}…`  | Student CBT list, instructions, taking screen and its JSON endpoints (guard `student`)                                                  |
| `/choose-panel`, `/sign-out`                | Panel selection and full sign-out                                                                                                       |
| `/settings/profile`, `/settings/appearance` | Inertia account settings for `web` users (profile details and theme only)                                                               |
| `/dashboard`                                | Leftover starter-kit page (see [inconsistencies](#16-known-inconsistencies-in-the-current-code))                                        |

---

## 5. Modules

### 5.1 School management

`School` (name, short name, slug, address, email, phone, logo, `is_active`) is created and edited by the Super Admin in the Lumix panel. The logo is stored on the `public` disk and embedded in generated PDFs.

### 5.2 Academic structure

Faculties (tagged Degree or Diploma), departments (which inherit their faculty's programme automatically — see [2](#2-multi-school-architecture)), levels and academic sessions are managed by the school's Admin, singly or in bulk from a spreadsheet/CSV. Admin/Staff lists use a **drill-down** navigation (Faculty → Department → Level → list) implemented by shared concerns in `app/Filament/Resources/Concerns/DrillDown`.

### 5.3 Staff management

The Admin creates Exam Officer accounts for their own school (`users`, with `school_id`, `staff_id`, `is_active`) — this is the only staff role an Admin can grant; the Super Admin is the only one who can create an Admin, from the Lumix panel. There is no department-level staff role, so `users.department_id` is never set by either form (see [inconsistencies](#16-known-inconsistencies-in-the-current-code)).

### 5.4 Students

Students live in their own table with their own guard: name, email, password, matric number, `school_id`, `faculty_id` (derived from the department), `department_id` and `level` (a level code). The Admin creates and deletes them (single, bulk); the Admin and the Exam Officer can both view and update them; the Staff panel offers a printable **student list PDF** per department and level, and a dedicated **Manage Student Elective** page to assign or swap a student's elective directly.

### 5.5 Course management

- Courses have a code (unique per school), title, credit units, `level_code`, `semester`, `is_elective`, and one of the three [scopes](#hierarchy). A course's Degree/Diploma programme is derived automatically from its department (or its faculty, for a faculty-wide elective) — never picked on the course form.
- There is no lecturer-assignment concept any more — a course has no "who teaches it" record. Any marks entry, sheet generation or CBT for a course is open to the Admin or Exam Officer of its school, not to a specific assigned teacher.

### 5.6 Course registration

A student's list for a session is a `CourseRegistrationSubmission` (`draft → submitted → approved | rejected`) made of `CourseRegistration` rows. As soon as a student is given a level — set for the first time, or changed — their department's core courses for that level are **allocated into their draft** (not approved), for the current session **and its sibling semester** (found via `academic_year`), so both halves of the year are covered without any separate step; this only touches a `draft` or `rejected` list, never one already `submitted` and awaiting review. The list stays editable, so the student can still **add** their own eligible electives before submitting the whole thing — core courses and electives together — for review. Courses below the student's level are **carry-overs** (flagged `is_carryover`; the student's own level never changes). The Admin or Exam Officer reviews a submitted list; approval locks it. The Admin or Exam Officer may also **assign or swap a student's elective directly, at any time**, from a dedicated **Manage Student Elective** page (a sidebar item in both the Admin and Staff panels) — this works even on an already-approved list, since it doesn't go through the student's own submit/review step. Details in [workflows](#61-course-registration).

### 5.7 CBT (computer-based tests)

- **Authoring** (Admin or Exam Officer, Staff panel): a CBT belongs to a course and a session, is a **Test** or an **Exam** (`type`), has a duration, optional open/close window, an optional `max_score` to scale the total to, and taking rules (violation limit — default 3 for tests, 2 for exams —, sync grace seconds, shuffle questions/options).
- **Questions:** multiple choice (`mcq`) and true/false, each with marks and options, exactly one correct option. Entered in the form or **imported from an Excel/CSV template**. (The database has an `essay` value, but a CBT containing one cannot go live.)
- **Lifecycle:** `draft → live → closed` (see [workflow](#62-cbt-lifecycle)) — a draft **publishes straight to live**, with no separate review hand-off between an author and a reviewer; the Admin and the Exam Officer can both do every step. **Any number of CBTs may be live in a school at once** — each course's CBT runs independently; only a single CBT record itself is guarded against a race on publish, close or reopen happening at once (`CbtTest::withLifecycleLock()`). Either role can **reopen** a closed CBT for students who have not attempted it, as long as its temporary data hasn't been cleaned up yet (see Closing, below). Every step is recorded in `cbt_test_events`.
- **Session selection:** the academic session is an explicit, required choice on the creation form (current session or its linked semester sibling) — it is never silently auto-derived, so a CBT can be created for either half of the year.
- **Taking** (Student, React screens under `/cbt`): server-authoritative timer, autosaving answers with per-question revisions, offline queue, one active browser window per attempt (deliberate takeover, up to 3 times, logged), tab-switch detection with warnings then automatic submission, submit with confirmation. Correct answers never reach the browser; students are not shown their score. See [6.3](#63-taking-a-cbt-student-side).
- **Scoring:** on submission the server grades mcq/true-false and stores the score on the attempt — this is always **provisional**, however it was reached (manual submit, time-expiry, a violation auto-submit, or a retake's own re-submission). It never becomes the permanent `AssessmentResult` until the CBT is actually closed; see [6.3](#63-taking-a-cbt-student-side) and [5.8](#58-assessments-and-results).
- **Retakes:** the Admin or Exam Officer can grant a retake on any already-ended attempt (any reason — student submit, time-out, or a violation), as long as the CBT is still live and the student still holds an approved registration for the course/session (re-checked at the moment of granting). It resets the same attempt row in place (new `attempt_number`, answers cleared, fresh deadline) rather than creating a second one, and permanently records who authorized it and why on the CBT's own event history (`cbt_test_events`) — this survives the temporary-data cleanup below, unlike the attempt's own event log.
- **Closing:** besides finalizing in-progress attempts and the Assessment, closing a CBT deletes its temporary data — questions, options, attempts, answers, and the attempt-level activity log. No report of any of it is kept anywhere; only the permanent score (`AssessmentResult`) and the CBT's own event history survive. If the cleanup delete itself fails, the CBT stays closed with its scores safely finalized and a "finish closing" retry action available. Once that cleanup has run, the CBT can no longer be reopened.
- **Deleting:** a draft or a **live** CBT can be deleted outright (not a closed one) — closing is the exact point scores become permanent, so deleting anything before that only ever discards provisional attempt data, letting a mistake (wrong course, wrong questions, published too early) be undone by starting over.
- **Review of attempts:** the CBT's own page has an _Attempts_ tab (status, how it ended, violations, activity log) and actions to reset a student's session lock or grant a retake; it is hidden once the CBT's data has been purged. "View students" on Manage Live CBTs (below) jumps straight to just this, without the CBT's own details/questions above it.
- **Score sheets:** a scores-only PDF/Excel for a closed CBT (Admin or Exam Officer of the school).
- **Finding a CBT:** CBT Tests itself (see [4](#4-panels-and-authentication)) is one flat, searchable table covering every status, including drafts — it's where a CBT is authored (created, written, published). Two further pages skip it entirely for the common day-to-day cases: **Manage Live CBTs** (every live CBT of the school, with Close/Reschedule/"View students") and **Manage Closed CBTs** (every closed CBT, with Reopen/"Finish closing"/score downloads) — both reachable from the sidebar in either the Admin or Staff panel, same as CBT Tests itself.

### 5.8 Assessments and results

- An `Assessment` is one graded item for a course in a session: `type` = `test` or `exam`, `source` = `manual` or `cbt`, `max_score`, `status` = `open`/`finalized`. Title is unique per course and session.
- A **CBT assessment** is created automatically when a CBT goes live, is read-only, and is finalized when the CBT closes.
- A **manual assessment** (CA or exam) is created by the Admin or Exam Officer from the course's _Assessments_ tab — no role distinction between who may record CA marks versus exam marks.
- An `AssessmentResult` is one mark for one approved registration (`recorded` or `absent`); changes are audited in `assessment_result_changes`. For a CBT-sourced assessment, this row is written **only when the CBT closes** — `CbtTest::close()` sweeps every finalized attempt at that point and records each one's current score; an individual submission (manual, time-expiry, violation, or a retake's re-submission) only ever updates the attempt's own provisional score, never this table directly.
- **Marks sheet workflow:** download an Excel marks sheet (signed, hidden metadata), fill it, upload it. `ImportAssessmentMarks` validates the whole file (right course, session and type; same students; all still registered) and imports **all or nothing**, recording an `AssessmentImport`.

### 5.9 Exports and imports

| What                                              | Format          | Who                                          | Class                                                    |
| -------------------------------------------------- | --------------- | ---------------------------------------------- | ----------------------------------------------------------- |
| Student list (department + level)                 | PDF             | Admin or Exam Officer                          | `GenerateStudentListPdf`                                   |
| Approved courses (current session, or a previous one) | PDF          | Student (own)                                  | `GenerateApprovedCoursesPdf`                                |
| Attendance sheet, CA sheet                        | PDF / Excel     | Admin or Exam Officer                          | `GenerateCourseSheetPdf` / `Xlsx`, `BuildCourseSheet`       |
| Marks sheet template / marks upload               | Excel           | Admin or Exam Officer                          | `GenerateMarksSheetXlsx`, `ImportAssessmentMarks`           |
| CBT question template / question import           | Excel / CSV     | Admin or Exam Officer authoring a CBT          | `GenerateCbtQuestionTemplateXlsx`, `ImportCbtQuestions`     |
| CBT score sheet                                   | PDF / Excel     | Admin or Exam Officer, closed CBT              | `GenerateCbtScoreSheet*`, `BuildCbtScoreSheet`              |
| Bulk create faculties/departments/users/students  | spreadsheet/CSV | School Admin                                   | `Filament/Resources/Concerns/ImportsSpreadsheetRows`        |

The approved-courses PDF covers one academic year on a single page: a section per semester (the given session and its `academic_year` sibling, if any), with one blank signature line captioned "Head of Department" (a printed caption for a hand signature — not tied to any system role) and one for the date. A student can also download a **previous** academic year's PDF (not just the current one) from the My Courses page.

PDFs use `barryvdh/laravel-dompdf` with Blade views in `resources/views/pdf`. Excel reading/writing uses **OpenSpout** (see [inconsistencies](#16-known-inconsistencies-in-the-current-code)).

---

## 6. Workflows

### 6.1 Course registration

```text
Student is given a level (new student, or an existing one's level changes)
   ▼  StudentObserver: core courses of their department + level are allocated into their draft
   │  for the current session and its academic_year sibling semester (both halves of the year covered at once)
   │  — only touches a draft/rejected list; a submitted one is left for the reviewer. Not approved: the
   │  list stays editable so the student can still add electives before submitting.
   ▼
Student (Student panel → Course Registration, one section per semester)
   │  adds their own eligible electives (own level or lower ⇒ carry-over) — allocated core courses cannot be removed
   ▼
Submit list                          status: draft → submitted   (list is now locked)
   ▼
Admin or Exam Officer of the school
   ├─ Approve  (or bulk "approve all pending" for a department + level) → status: approved, rows approved
   └─ Reject with a reason          → status: rejected, student may edit and resubmit
   ▼
Approved courses                     student can print them (current session, or download a previous one);
                                     approved registration is required to take a CBT and to receive results
```

Separately, and at any time regardless of the list's status: the Admin or Exam Officer can open the **Manage Student Elective** sidebar page, pick a student, and assign a new elective or swap an existing one — already approved, with no submit/review step, since it is a staff action rather than the student's own. The student picker is never an unfiltered dropdown (some schools have hundreds of students) — it stays empty until a search (name or matric number) or a programme/department/level filter is used, capped at 50 results.

Eligible courses: department courses of the school, plus faculty and school-wide electives open to the student's department, restricted to the session's semester and to the student's level or lower.

### 6.2 CBT lifecycle

```text
Admin or Exam Officer creates CBT (draft) ── explicit academic session (current or its sibling semester)
   │                                          writes or imports questions (mcq / true-false)
   ▼ Publish       readiness checks: ≥1 question, exactly one correct option each,
   │               valid true/false, marks ≥ 1, title unique for course + semester
live      an Assessment is created for the CBT (any number of CBTs may be live in a school at once)
   │      students registered (approved) for the course in that session can take it
   │      (optional, any time while live) Admin/Exam Officer grants a retake on an already-ended attempt
   │      (optional, any time while live) Admin/Exam Officer deletes the CBT outright - a mistake can
   │      still be undone by starting over, since nothing is permanent until it closes
   ▼ Close (Admin or Exam Officer)
closed    1. unfinished attempts are auto-submitted and graded
          2. every finalized attempt's current score is recorded as the official AssessmentResult, and the
             assessment is finalized — this is the one point scores become permanent
          3. questions, options, attempts, answers and the attempt-level activity log are deleted - no
             report of them is kept anywhere; a failed delete leaves the CBT closed with its scores
             safely finalized and a "finish closing" retry action, nothing deleted yet
   ▼ (optional, only before step 3 has run) "Reopen": back to live, no closing time, only for students
     with no attempt — disabled once the temporary data above has been cleaned up
Score sheet (PDF / Excel) - the only downloadable record left once a CBT closes
```

There is no `pending_review` step and no separate author/reviewer role — a draft publishes straight to live.

### 6.3 Taking a CBT (student side)

```text
/cbt  list of CBTs the student may see (live + registered, or already attempted)
   ▼ Start                     one attempt per student per CBT; deadline = min(start + duration, CBT closing time)
Taking screen (/cbt/attempts/{id})
   │  paper built on the server, without correctness flags (seeded shuffle if enabled)
   │  session token: one open window; another window must deliberately "Continue here" (max 3 takeovers)
   │  heartbeat every ~15 s; answers autosave (debounced) with per-question revisions, retried with back-off
   │  tab hidden / page hide → recorded; warning, then automatic submission at the violation limit
   ▼ Submit                    client sends a manifest of what it believes the server has; mismatches are re-sent
   │  after the deadline: a grace window (default 90 s) still accepts answers made before it, then it is finalized
   ▼ Server grades (mcq / true-false), score stored on the attempt — still provisional
   │  (an Admin/Exam Officer may grant a retake any time before the CBT closes; see 5.7/6.2)
   ▼ Only when the CBT closes: AssessmentResult is recorded against the student's approved
     registration (scaled to max_score) — this is what makes the score official
Completion page (answered count only, no score)
```

Attempts that run out of time are finalized lazily when touched and by the scheduled command `cbt:finalize-expired` (every minute — see [scheduler](#scheduler)).

### 6.4 Marks for a manually-recorded assessment

```text
Admin or Exam Officer creates an assessment (open) for a course in the current session
   ▼ download marks sheet (Excel, signed) → fill → upload
   ▼ whole file validated → imported in one transaction (or rejected with row errors)
   ▼ results are `recorded` or `absent`; edits are audited
   ▼ finalize (locks the marks)
```

---

## 7. Database architecture

Only the application's domain tables are shown (migrations are added over time; Laravel's session/cache/jobs tables are omitted).

```text
schools ─┬─< faculties (programme_type) ─< departments (programme_type, inherited from its faculty) ─┬─< students
         │                                                                                             └─< courses (department scope)
         ├─< levels                    (school_id + code; referenced by students.level, courses.level_code)
         ├─< academic_sessions         (one row per semester; is_current; academic_year links two sibling semesters)
         ├─< users (role: Admin | ExamOfficer; department_id column still exists but is unused)
         └─< courses (faculty scope: faculty_id; school scope: neither)   ──< course_department (eligible departments)

students ─< course_registration_submissions   (student + session: draft/submitted/approved/rejected)
students ─< course_registrations >─ courses   (student + course + session: pending/approved/rejected, is_carryover, source)

courses ─< cbt_tests (course + session; type test|exam; status draft|live|closed; data_purged_at once cleanup runs)
cbt_tests ─< cbt_questions ─< cbt_options            (is_correct is server-only; deleted once the CBT's data is purged)
cbt_tests ─< cbt_attempts >─ students                (unique per cbt + student; expires_at, session token, violations, attempt_number for retakes)
cbt_attempts ─< cbt_answers >─ cbt_questions         (unique per attempt + question; revision, flagged)
cbt_attempts ─< cbt_attempt_events                   (tab_hidden, offline, warning_issued, submitted…)
cbt_tests ─< cbt_test_events                         (lifecycle audit: published, closed, reopened…)

courses + academic_sessions ─< assessments           (type test|exam, source manual|cbt, status open|finalized)
cbt_tests ── 1:1 ── assessments                       (created when the CBT goes live)
assessments ─< assessment_results >─ course_registrations   (unique per assessment + student)
assessment_results ─< assessment_result_changes      (audit)
assessment_imports                                   (each marks-sheet upload)
```

There is no `roles`/`permissions` table — authorization is just the `role` enum column on `users` plus policies (see [section 3](#3-roles-and-authorization)).

Key models and what they mean:

| Model                                                | Meaning                                                                          |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `School`                                             | An organization using Lumix; parent of everything school-scoped                   |
| `Faculty`, `Department`                              | Academic units, each tagged Degree or Diploma                                      |
| `Level`                                              | A school's level (`code` such as `200L`, `name`, `sort_order`)                    |
| `User`                                               | Staff account (`role`: Super Admin, Admin, Exam Officer); `FilamentUser`           |
| `Student`                                            | Learner account on the `student` guard; `FilamentUser`                            |
| `AcademicSession`                                    | A semester of a school; `is_current` marks the active one; `academic_year` links two siblings |
| `Course`                                             | A course with a scope (department / faculty / school) and an inherited programme   |
| `CourseRegistrationSubmission`, `CourseRegistration` | A student's list per session and its rows; holds the registration workflow        |
| `CbtTest`, `CbtQuestion`, `CbtOption`                | A test/exam, its questions and options; `CbtTest` holds the lifecycle methods     |
| `CbtAttempt`, `CbtAnswer`, `CbtAttemptEvent`         | A student's attempt, their answers, and an event log for review                   |
| `Assessment`, `AssessmentResult`                     | A graded item for a course/session and one student's mark on it                   |

---

## 8. Technology stack

| Technology                                          | Version (from `composer.json` / `package.json`)                      | Purpose                                                                                                   |
| --------------------------------------------------- | -------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| PHP                                                 | `^8.3` (developed on 8.5)                                            | Runtime                                                                                                   |
| Laravel                                             | `^13.17`                                                             | Application framework                                                                                     |
| Filament                                            | `^5.0`                                                               | The four admin/staff/student panels (Livewire)                                                            |
| Inertia.js (`inertia-laravel` / `@inertiajs/react`) | `^3.0`                                                               | Server-driven React pages (landing, login, settings, CBT screens)                                         |
| React + TypeScript                                  | React `^19.2`, TS `^5.7`                                             | Frontend for the Inertia pages                                                                            |
| Tailwind CSS                                        | `^4`                                                                 | Styling; shadcn/Radix-style components in `resources/js/components/ui`                                    |
| Vite (via Vite+ `vp`) and `laravel-vite-plugin`     | Vite `^8`                                                            | Build and dev server; React Compiler enabled through Babel                                                |
| Laravel Wayfinder                                   | `^0.1.14`                                                            | Typed TypeScript route helpers (`resources/js/routes`, `resources/js/actions`, generated and git-ignored) |
| Laravel Fortify                                     | `^1.37`                                                              | Login pipeline (customized for the shared login)                                                          |
| `barryvdh/laravel-dompdf`                           | `^3.1`                                                               | PDF generation                                                                                            |
| OpenSpout                                           | transitive (via Filament)                                            | Reading/writing `.xlsx` and CSV                                                                           |
| SQLite / MySQL 8.4                                  | SQLite by default (`DB_CONNECTION=sqlite`); MySQL 8.4 for production | Database. PostgreSQL also works.                                                                          |
| Pest 4, Vitest                                      | dev                                                                  | PHP and TypeScript tests                                                                                  |
| Pint, Larastan, Vite+ check                         | dev                                                                  | Formatting, static analysis, lint/format for JS                                                           |
| Laravel Boost                                       | dev                                                                  | AI-assistant tooling (see `CLAUDE.md`)                                                                    |

Sessions, cache and the queue default to the **database** driver; mail is set to `log` and no feature currently sends email.

---

## 9. Project structure

```text
app/
├── Actions/            Single-purpose service classes (exports, imports, CBT taking, panel-access resolution)
│   ├── Auth/           ResolvePanelAccess — which panels may this person enter?
│   ├── Cbt/            Start/Save/Submit attempts, session lock, events, paper builder, expiry sweeper, CloseCbtSession (finalize → cleanup)
│   └── Fortify/        Shared-login pipeline step, password rules
├── Console/Commands/   cbt:finalize-expired, lumix:install
├── Filament/
│   ├── Lumix/Resources/    Lumix panel: Schools, Users (creates Admins)
│   ├── Resources/          Admin panel resources (+ Concerns: drill-down, spreadsheet import, HasStudentElectiveManagement, HasLiveCbtManagement, HasClosedCbtManagement)
│   ├── Pages/              Admin panel: ManageStudentElective, ManageLiveCbts, ManageClosedCbts
│   ├── Widgets/            Admin dashboard stats
│   ├── Staff/              Staff panel: Resources (Courses, Students, CbtTests, registrations), Pages (ManageStudentElective, ManageLiveCbts, ManageClosedCbts)
│   └── Student/            Student panel: Pages (CourseRegistration), Resources (Courses)
├── Http/
│   ├── Controllers/    Auth (panel selection), Settings, Student (CBT screens + JSON endpoints)
│   ├── Middleware/     HandleInertiaRequests (shared props), HandleAppearance, EnsureStudentAccountIsActive
│   ├── Requests/       Form Requests (Settings, Student CBT)
│   └── Responses/      Shared login/logout responses
├── Models/             Eloquent models
├── Observers/          StudentObserver (auto-allocate core courses on level change)
├── Policies/           One policy per protected model
└── Providers/          AppServiceProvider (rate limits, panel theme), FortifyServiceProvider, Filament/*PanelProvider

bootstrap/app.php       Middleware, guest/authenticated redirects
config/                 Standard Laravel config (fortify.php: reset-password feature disabled)
database/
├── migrations/         Schema history
├── factories/          Model factories
└── seeders/            DatabaseSeeder, LumixCollegeSeeder (+ Cbt; refuse to run in production), and older per-domain seeders
resources/
├── js/
│   ├── app.tsx         Inertia bootstrap + layout selection
│   ├── pages/          welcome, auth/*, settings/*, student/cbt/*, dashboard
│   ├── layouts/        app, auth, settings, student-cbt
│   ├── components/     ui/ (primitives), cbt/ (taking-screen components), shared components
│   ├── hooks/          use-appearance, cbt/use-attempt …
│   ├── lib/cbt/        Browser-side CBT engine (AttemptController, SyncEngine, AnswerStore, EventQueue, clock, api) + Vitest tests
│   └── routes/, actions/   GENERATED by Wayfinder (git-ignored)
├── css/app.css         Tailwind theme tokens
└── views/              app.blade.php (Inertia root), pdf/ (PDF templates), filament/ (custom Filament views)
routes/                 web.php, student.php (CBT), settings.php, console.php (scheduler)
tests/                  Feature/ and Unit/ (Pest)
```

---

## 10. Installation and setup

### Prerequisites

- PHP `^8.3` with the extensions Laravel needs, plus `sqlite3` (and optionally `gd`, which the test-school seeder uses to generate a logo; without it the school simply has no logo)
- Composer
- Node.js and npm (the project is developed on Node 24; `package.json` sets no `engines` requirement)
- SQLite (default) or another database supported by Laravel

### Quick setup

```bash
git clone <repository-url> lumix && cd lumix
composer setup        # install PHP deps, create .env, generate key, migrate, npm install, npm run build
```

`composer setup` runs exactly: `composer install`, copy `.env.example` to `.env`, `php artisan key:generate`, `php artisan migrate --force`, `npm install`, `npm run build`.

### Or step by step

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # SQLite is the default DB_CONNECTION
php artisan migrate
php artisan storage:link                 # needed so uploaded school logos are served
npm install
```

### Environment (`.env`)

Defaults from `.env.example` that matter:

| Key                                                   | Default                 | Note                                                                                                           |
| ----------------------------------------------------- | ----------------------- | -------------------------------------------------------------------------------------------------------------- |
| `APP_NAME`                                            | `"Lumix SMS"`           | Shown in titles and the panels; the landing wordmark is "Lumix"                                                |
| `APP_URL`                                             | `http://localhost:8000` |                                                                                                                |
| `DB_CONNECTION`                                       | `sqlite`                | For MySQL/PostgreSQL set `DB_*` as usual                                                                       |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database`              | Run migrations before serving                                                                                  |
| `APP_TIMEZONE`                                        | `UTC`                   | Set `Africa/Lagos` for Nigerian schools (see [deployment](#deploying-to-production-laravel-cloud-or-any-host)) |
| `MAIL_MAILER`                                         | `log`                   | No feature sends email today                                                                                   |

### Initial data

A freshly migrated database has **no Super Admin, so nobody can sign in**. Choose one of:

```bash
# A real installation (also safe in production): the platform Super Admin.
# Creates no school and no test data; asks for the Super Admin's name, email and password,
# or takes --name, --email and --password. Running it again changes nothing.
php artisan lumix:install

# A development machine: the same, plus a ready-made test school (see section 11)
php artisan db:seed
```

> ⚠️ `DatabaseSeeder` creates a well-known Super Admin (`admin@example.com` / `password`) and then runs `LumixCollegeSeeder`, which **deletes every school and its data**. Both seeders **refuse to run when `APP_ENV=production`**, but never run `php artisan db:seed` against data you want to keep on any environment.

### Run

```bash
composer dev        # = php artisan dev: runs `artisan serve`, `queue:listen`, `pail` (logs) and `npm run dev` together
# or run them yourself:
php artisan serve
npm run dev
```

Open `http://localhost:8000`. Build for production with `npm run build`.

### Scheduler

Expired CBT attempts are also closed by a scheduled command (`cbt:finalize-expired`, every minute). Locally run `php artisan schedule:work`; in production add the usual cron entry `* * * * * php /path/to/artisan schedule:run`. Without it, attempts are still finalized lazily whenever someone opens them, but not on their own.

---

### Deploying to production (Laravel Cloud or any host)

The project is ready to deploy. These steps were checked against a clean copy with no dev packages and a fresh database (`composer install --no-dev`, `php artisan optimize`, migrations, `lumix:install`, a from-scratch `npm run build`, and a live smoke test behind forwarded-HTTPS headers).

**Environment values**

| Key                             | Production value                      | Why                                                                                                                                                             |
| ------------------------------- | ------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV` / `APP_DEBUG`         | `production` / `false`                | Turns on the production guards (destructive seeders refuse to run, HTTPS is forced)                                                                             |
| `APP_KEY`                       | `php artisan key:generate --show`     | Required                                                                                                                                                        |
| `APP_URL`                       | `https://your-domain`                 |                                                                                                                                                                 |
| `APP_TIMEZONE`                  | `Africa/Lagos` (for Nigerian schools) | Admins and Exam Officers enter CBT times in this timezone and students see them converted. **Set it before any data exists and never change it later**, or stored times shift. |
| `DB_CONNECTION` and `DB_*`      | `mysql` (MySQL 8.4, tested)           | Use a real database, not SQLite                                                                                                                                 |
| `SESSION_DRIVER`, `CACHE_STORE` | `database`                            | The tables exist after migrating; the per-minute scheduler needs cache locks                                                                                    |
| `QUEUE_CONNECTION`              | `sync`                                | The app defines no queued jobs                                                                                                                                  |
| `SESSION_SECURE_COOKIE`         | `true`                                |                                                                                                                                                                 |
| `LOG_CHANNEL`                   | `stderr`                              | A host with a temporary filesystem loses `storage/logs`; the platform collects stderr                                                                           |

**Build and deploy commands**

```bash
# build
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# every deploy
php artisan migrate --force
php artisan optimize
```

**First deploy only** — run once, from the host's command runner:

```bash
php artisan lumix:install     # the Super Admin (production requires a password of 12+ characters with mixed case, a number and a symbol)
```

Never run `php artisan db:seed` in production (it refuses to). Then sign in at `/login` as the Super Admin, create the school in the Lumix panel, and create its Admin.

**Other things to set up on the host**

- **Scheduler:** run `php artisan schedule:run` every minute. It closes expired CBT attempts (`cbt:finalize-expired`).
- **Instances:** run **one** instance. Uploaded spreadsheets (question, marks and bulk-create imports) are written briefly to the local disk and deleted after processing, so a second instance could receive the second request of an upload.
- **Health check:** `GET /up`.
- **HTTPS and proxies:** the app trusts the load balancer's `X-Forwarded-*` headers and forces `https` URLs in production.
- **Database:** the app is tested on **MySQL 8.4** (8.4.9: all migrations, the full test suite, the demo-school seeder, and a crawl of every panel page as each kind of user), on SQLite (local development and the default test run), and on PostgreSQL (migrations and suite). Keep two MySQL rules in mind when writing new queries and migrations: group by real columns, not correlated subqueries (`ONLY_FULL_GROUP_BY`), and give long unique/foreign-key names an explicit name of at most 64 characters. MariaDB has not been tested.
- **Don't let the app or database sleep** (hibernate) during exams.
- **Backups:** enable the database provider's automatic backups and keep an off-site copy.

**School logos (persistent storage).** School logos are stored on the `public` disk, which must survive deploys. **On Laravel Cloud, the compute instance's local disk does not** — Cloud's own docs: _"Environment filesystems are ephemeral... new deployments or re-deployments will reset the filesystem"_, and each replica has its own, so a logo saved to one replica may not show up on another even before the next deploy. Uploading one without extra setup will appear to work and then quietly disappear.

The fix takes no code and no environment variables: install `composer require league/flysystem-aws-s3-v3`, then in the Laravel Cloud dashboard attach an **Object Storage** bucket to the environment, name its disk `public` (matching `config/filesystems.php`), and mark it **Public** visibility. Laravel Cloud injects that disk's real configuration automatically at boot and overrides the local one — nothing to set by hand. Redeploy afterwards.

On a normal server (VPS) with a persistent disk, the default local disk is fine — just run `php artisan storage:link` once (not as a Cloud deploy command; Cloud discards filesystem changes made by deploy commands).

---

## 11. Test / development environment

`database/seeders/LumixCollegeSeeder.php` builds one complete school so the whole application can be exercised in a browser. **This is development/test data; do not treat it as production data.**

```bash
php artisan db:seed --class=LumixCollegeSeeder    # wipes ALL schools, then rebuilds "Lumix College of Technology"
php artisan db:seed                               # the same, preceded by the Super Admin
```

(There is no separate "reset" command; re-running the seeder is the reset. `php artisan migrate:fresh --seed` also works if you want an empty database first.) The seeder is destructive to schools but keeps the Super Admin, takes about two minutes, and refuses to run when `APP_ENV=production`.

**What it creates:** Lumix College of Technology (short name `LCT`, generated logo); 2 faculties (Science: CSC, MTH, PHY; Engineering: CVE, EEE); levels 100L–400L; 4 academic sessions with **2026/2027 First Semester current**; 1 Admin, 1 Exam Officer; 100 students (5 per department per level); courses per department/level plus faculty-shared and school-wide electives (via `CourseSeeder`); course lists in every state (approved, submitted, rejected, draft, none) including carry-overs, built through the real registration workflow; a few manually-recorded assessments with marks; and CBTs in every state (draft, live, closed) with attempts made through the real actions.

### Sign-in

Every account's password is **`password`**. All sign in at **`/login`** and are sent to their panel.

| Actor        | Email                                                                                             | Lands on   |
| ------------ | --------------------------------------------------------------------------------------------------- | ----------- |
| Super Admin  | `admin@example.com`                                                                               | `/lumix`   |
| School Admin | `admin@lumixcollege.test`                                                                         | `/admin`   |
| Exam Officer | `examofficer@lumixcollege.test`                                                                   | `/staff`   |
| Student      | `<dept>.<level>.<01-05>@students.lumixcollege.test`, e.g. `csc.200.01@students.lumixcollege.test` | `/student` |

Student examples: within each department and level, students 01–03 have approved course lists, 04 is submitted and waiting for the Admin or Exam Officer to review, and 05 varies (draft / rejected / none). Carry-overs appear too (a lower-level course on a higher-level student, whose own level is unchanged).

The old `TestDataSeeder`, `LevelSeeder`, `AcademicSessionSeeder`, `CourseSeeder` and `LecturerSeeder` remain; the last four are reused by `LumixCollegeSeeder` and by tests.

---

## 12. Testing and code quality

```bash
php artisan test --compact                 # Pest (SQLite in memory, RefreshDatabase — never touches your dev database)
php artisan test --compact tests/Feature/CbtTakingTest.php
node_modules/.bin/vitest run resources/js/lib/cbt    # browser-side CBT engine (Vitest ships with Vite+)

composer lint          # Pint (fix)          composer lint:check   # Pint (check only)
composer types:check   # PHPStan / Larastan
npm run types:check    # tsc --noEmit         npm run check   # Vite+ lint/format check
composer test          # config:clear + Pint check + PHPStan + Pest
composer ci:check      # npm check + tsc + composer test
```

Regenerate typed route helpers after changing routes: `php artisan wayfinder:generate --with-form` (Vite does this automatically while `npm run dev` runs).

Tests cover models, policies, the registration workflow, CBT actions and HTTP layer, exports, seeders, the install command, the shared login (including deactivated accounts and schools), the landing page, and school isolation (`tests/Feature/SchoolIsolationTest.php`, see [section 2](#how-school-isolation-is-enforced)).

---

## 13. Development guidelines

- **Respect school isolation.** Any new resource, query or action that touches school data must filter by the signed-in user's `school_id` and be covered by a policy. There is no global scope to fall back on; `tests/Feature/SchoolIsolationTest.php` will catch a new Admin/Staff resource that forgets.
- **Authorize on the server.** Hiding a button is not authorization. Use policies, `->authorize()` on actions, and `canAccessPanel()`; never trust IDs, URLs or values from the browser (the CBT endpoints show the pattern: look records up through the signed-in student, require a session token, recompute times on the server).
- **Keep authorization in policies, not in new role names.** There is no permission layer any more — a policy should just combine `isAdmin()`/`isExamOfficer()`/`isSuperAdmin()` with a school/data-scope check, the way every existing policy does (see [section 3](#3-roles-and-authorization)). Resist adding a new role or a new permission table for a one-off need; so far, role plus policy has always been enough.
- **Reuse before adding.** Use existing models, relationships, drill-down concerns, export actions and UI components (`resources/js/components/ui`, `components/cbt`) instead of duplicating them.
- **Keep domain rules in models/actions**, not in views: `CbtTest` owns its lifecycle, `CourseRegistrationSubmission` owns the registration workflow, `app/Actions/Cbt` owns attempt handling.
- **Keep platform and school branding separate.** Lumix branding (landing, auth screens, favicons, panel names) is the platform's; a school's name/logo appears only in its authenticated context (e.g. PDFs).
- **Follow the existing stack.** Panels are Filament; standalone user-facing screens are Inertia + React; typed routes come from Wayfinder; formatting from Pint and Vite+.
- **Tests:** add Pest tests for behaviour changes; run the narrowest test that covers your change. Do not use `migrate:fresh`/reset commands against a database you care about.
- AI-assistant conventions (Laravel Boost) are in `CLAUDE.md`.

---

## 14. Where to look when changing…

| To change                              | Look in                                                                                                             |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| A model or its relationships           | `app/Models/*`                                                                                                      |
| The schema                             | `database/migrations` (create a new migration; do not edit old ones), `database/factories`                          |
| An Admin/Staff/Student/Lumix screen    | `app/Filament/{Resources,Staff,Student,Lumix}/…` (resource → `Schemas/` forms & infolists, `Tables/`, `Pages/`)     |
| Who may do something                   | `app/Policies/*`; panel entry rules in `User::canAccessPanel()` / `Student::canAccessPanel()`                       |
| Elective self-service vs. staff override | Student self-add: `app/Filament/Student/Pages/CourseRegistration.php`; Admin/Exam Officer direct assign/swap: `app/Filament/Resources/Concerns/HasStudentElectiveManagement.php` (shared by both panels' `ManageStudentElective` pages) |
| Login redirect / panel choice          | `app/Actions/Auth/ResolvePanelAccess.php`, `app/Http/Responses/SharedLoginResponse.php`, `PanelSelectionController` |
| A React/Inertia page                   | `resources/js/pages`, layouts in `resources/js/layouts`, layout choice in `resources/js/app.tsx`                    |
| Server side of the student CBT screens | `app/Http/Controllers/Student`, `app/Actions/Cbt`, `routes/student.php`                                             |
| Browser side of the CBT screen         | `resources/js/lib/cbt`, `resources/js/hooks/cbt`, `resources/js/components/cbt`, `resources/js/pages/student/cbt`   |
| A PDF or Excel export                  | `app/Actions/Generate*`, `resources/views/pdf`                                                                      |
| Seed / demo data                       | `database/seeders/LumixCollegeSeeder.php`, `LumixCollegeCbtSeeder.php`                                              |
| Scheduled work                         | `routes/console.php`, `app/Console/Commands`                                                                        |
| Panel registration and branding        | `app/Providers/Filament/*PanelProvider.php`, `config/app.php`, `public/favicon.*`                                   |

---

## 15. Current implementation status

### Implemented

- Multi-school data model with school-scoped access in all four panels.
- Shared login, panel selection, blocking of deactivated users and deactivated schools; separate staff and student guards; no self-service password change or account deletion.
- `php artisan lumix:install` bootstrap (the platform Super Admin) and production guards on the test-data seeders.
- A simple two-role staff model (Admin, Exam Officer) with policy-based authorization — no separate permission system.
- Academic structure (faculties/departments each tagged Degree or Diploma, levels, sessions linked in sibling-semester pairs), staff and student management (single and bulk).
- Course management with three scopes, programme inherited automatically from department/faculty.
- Course registration: automatic core-course allocation and approval on level change (both semesters at once), self-registration of electives, carry-overs, Admin/Exam Officer review, bulk approval, direct elective assignment/swap via a dedicated page, PDF of approved courses (current or a previous session).
- CBT authoring (form and Excel/CSV import, explicit session choice) with direct publish (no separate review step; any number of CBTs may be live per school at once), retakes (any ended reason, permanently audited), reopen (until cleanup has run), deleting a draft or live CBT outright, attempts review, score sheets, and a closure pipeline that deletes temporary attempt data (no report of it is kept). A flat, searchable CBT Tests table plus standalone Manage Live CBTs / Manage Closed CBTs pages, in both the Admin and Staff panels.
- Student CBT taking screen (server timer, autosave with revisions, offline queue, single active window, violation handling, submission) — scores stay provisional on the attempt and only become the official result when the CBT closes.
- Assessments and results: manual/CBT assessments, marks-sheet download/upload with all-or-nothing validation, audited changes, attendance and CA sheets.
- Result compilation (version 1): grading schemes and result policies versioned by academic year (school default, then Degree/Diploma), GPA/CGPA compiled per semester batch through compiled → submitted → approved → finalized (with discard and reopen, every step logged), score adjustments (fail→pass needs a second person unless the school allows self-approval), course equivalences, opening balances for results from before Lumix (single or Excel import), restatement of later cumulative figures after corrections, broadsheets and summary sheets (PDF), a per-student cumulative record PDF, and promotion rule sets, progression paths and promotion decisions with the promotion list and the failed and outstanding courses list.
- Minimal public landing page (logo, app name, a single login button); light theme by default (dark is opt-in).

### Partially implemented

- **Results:** results are compiled, finalized and reported to staff, but there is **no student-facing results view** (students are deliberately not shown CBT scores or results). What version 1 of the result compiler left out (course-level GPA exclusions, per-student exceptions, department/level policy overrides, ranking and classification lists, and more) is listed in `RESULT_COMPILER_PLAN.md`.
- **Attendance:** only printable attendance/CA sheets exist; attendance is not recorded in the system.
- **CBT offline resilience:** works while the page stays open (answers kept in the browser and retried). A service worker for reopening the page offline was deferred and is not implemented.
- **Anti-cheating:** tab-switch detection and warnings are a deterrent and an audit trail, not a lockdown.
- **Question types:** the schema allows `essay`, but only multiple choice and true/false can go live and be graded.
- **Email password reset / two-factor authentication:** scaffolding from the starter kit is present, but the features are disabled.

### Not found in the codebase

Notifications or email, payments/fees, timetables, parent/guardian accounts, an API for third-party clients, and teaching-staff/lecturer accounts (removed, not pending). **No roadmap is recorded in the repository** beyond the result compiler's deferred list, so nothing here should be read as planned.

---

## 16. Known inconsistencies in the current code

Documented as found; nothing has been changed to hide them.

1. **Leftover columns from the HOD/Lecturer removal:** `users.department_id` still exists and is still fillable, but no policy or access rule reads it any more — every Admin/Exam Officer check is school-scoped only, never department-scoped. `departments.hod_id` was dropped entirely, so this one is clean; `department_id` on `users` was simply left behind.
2. **Isolation relies on convention.** There is no global scope; each resource applies `school_id` itself. `SchoolIsolationTest` now guards the Admin and Staff panels, but a resource added elsewhere, or a query written outside a resource, is only protected by its own scoping, the policies and the composite foreign keys.
3. **Starter-kit leftovers:** the `/dashboard` Inertia page (and the sidebar layout it and the settings pages use) is not integrated with the panels, and Fortify's confirm-password route and page remain although nothing requires them.
4. **`courses.is_cbt`** exists and is displayed for students, but nothing in the CBT logic uses it.
5. **Registration row status `rejected`** is allowed by the schema, but rejection only happens at the whole-list (submission) level.
6. **OpenSpout is used directly** (`app/Actions/*Xlsx`, `ImportsSpreadsheetRows`) but is not a direct `composer.json` dependency; it arrives through Filament.
7. **Queue:** `QUEUE_CONNECTION=database` and `php artisan dev` starts a queue listener, but the application defines no queued jobs.
8. **Profile changes:** a signed-in `web` user can still edit their own name and email at `/settings/profile`; the email is their login, so this bypasses the administrator-managed account details.
