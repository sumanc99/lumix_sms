# Lumix SMS — Technical Documentation

This is a developer reference and codebase map for the Lumix School Management System. It exists so that when you need to **fix a bug, modify a feature, or add something new**, you can find the relevant code fast and understand what else it touches before you change it.

Lumix is a multi-tenant (multi-school) system for Nigerian tertiary institutions: it manages faculties/departments/courses/students, course registration approvals, CBT (computer-based test) exams, and results — across four separate Filament admin panels plus a small React/Inertia surface for students taking CBTs and for shared login.

**Stack**: Laravel (PHP 8.5) + Filament v5 (four panels) + Livewire (Filament's engine) + Inertia/React (login, CBT-taking, settings) + Laravel Fortify (auth) + Laravel Wayfinder (typed frontend routes/actions) + MySQL in production / SQLite locally.

---

## 1. Project structure at a glance

```
app/
  Actions/            Framework-agnostic business logic (PDF/Excel generation, imports, CBT taking, Fortify)
  Concerns/            Small shared traits (e.g. password validation rules)
  Console/              (Artisan commands, if any beyond routes/console.php closures)
  Filament/
    Resources/          Admin panel (per-school school-admin screens)
    Staff/               Staff panel (Admin/Exam Officer teaching-side screens — no HOD/Lecturer role any more)
    Student/              Student panel (course view, course registration, change password)
    Lumix/                 Lumix panel (Super Admin: schools, users — creates each school's one Admin)
  Http/
    Controllers/         A handful of plain controllers (shared login, settings, student CBT API)
    Middleware/           HandleInertiaRequests, HandleAppearance, EnsureStudentAccountIsActive, etc.
    Responses/            SharedLoginResponse (Fortify's post-login redirect logic)
  Models/                Eloquent models (see §4)
  Policies/               One policy per authorizable model (see §5)
  Providers/
    Filament/             One PanelProvider per panel (Admin/Staff/Student/Lumix)
    FortifyServiceProvider.php   Wires the shared-login auth pipeline
    AppServiceProvider.php        Rate limits, panel theme, production defaults (no Gate/permission registration — see §5)
resources/
  js/                    React/Inertia frontend (see §10)
  views/                  Blade views: Filament's `filament.drilldown.cards` shared view, bulk-create pages, PDF templates
database/
  migrations/             Schema history (see §4.2)
  seeders/                Demo/test data generators (see §9)
  factories/              Model factories (used by seeders and Pest tests)
routes/
  web.php, settings.php, student.php, console.php    (see §11)
tests/
  Feature/                Pest feature tests (this project has no broad Filament/Livewire UI test suite by convention, bar two small exceptions — see §12)
```

---

## 2. The four Filament panels

Every panel's own `/{panel}/login` route redirects to one shared login page (`RedirectToSharedLogin` → `route('login')`) — see §3 for the full shared-login flow. None of the panels declare navigation groups; sidebar ordering is per-resource via `$navigationSort`.

| Panel       | Provider                                          | `id()` / `path()`                  | Guard                                | Resources discovered from        | Who gets in                           |
| ----------- | ------------------------------------------------- | ---------------------------------- | ------------------------------------ | -------------------------------- | ------------------------------------- |
| **Admin**   | `app/Providers/Filament/AdminPanelProvider.php`   | `admin` / `/admin` (default panel) | `web`                                | `app/Filament/Resources` (+ `CbtTestResource`, registered explicitly from the Staff namespace) | `User::isAdmin()`                     |
| **Staff**   | `app/Providers/Filament/StaffPanelProvider.php`   | `staff` / `/staff`                 | `web`                                | `app/Filament/Staff/Resources`   | Admin or Exam Officer                 |
| **Student** | `app/Providers/Filament/StudentPanelProvider.php` | `student` / `/student`             | `student` (`->authGuard('student')`) | `app/Filament/Student/Resources` | `Student` with an active account      |
| **Lumix**   | `app/Providers/Filament/LumixPanelProvider.php`   | `lumix` / `/lumix`                 | `web`                                | `app/Filament/Lumix/Resources`   | `User::isSuperAdmin()` only           |

Notes:

- `CbtTestResource` is registered directly in both `AdminPanelProvider` and `StaffPanelProvider` (see §3 point 3 below) - an Admin reaches CBT Tests as a native page in either panel, not via a cross-panel link.
- The Student panel's `->profile()` page is `app/Filament/Student/Pages/ChangePassword.php`, and it adds a manual nav item to `student.cbt.index` (the **React/Inertia** CBT screens, not a Filament resource — the student panel is deliberately just a shell around "My Courses" + a link out to the CBT-taking SPA).
- The Lumix panel has no Dashboard; the Schools list is the landing page.
- **Filament's global search (the topbar search bar) is explicitly disabled in every panel** — each `*PanelProvider.php` calls `->globalSearch(false)`. It was a deliberate removal, not an oversight; don't re-enable it without checking why it was turned off first.

---

## 3. Authentication: one login, multiple account types, multiple panels

This app has **two separate authenticatable models** on **two separate guards** (`web` → `User`, `student` → `Student`, configured in `config/auth.php`), but a single shared `/login` form. The whole flow:

1. **`app/Actions/Fortify/AttemptToAuthenticateAnyAccount.php`** (registered via `Fortify::authenticateThrough()` in `app/Providers/FortifyServiceProvider.php`) tries `Auth::guard('web')->attempt()` then `Auth::guard('student')->attempt()` with the same credentials, in that order. Whichever guard _didn't_ succeed is explicitly signed out, so a browser is never simultaneously "logged in" as staff and as a student. A failure on both guards raises the same generic Fortify `auth.failed` error (no hint about which guard almost matched — no account-type enumeration).
2. **Where to land after login** — Fortify's `LoginResponse` contract is bound to **`app/Http/Responses/SharedLoginResponse.php`**. It asks `app/Actions/Auth/ResolvePanelAccess.php::accessiblePanels()` which panels this identity may enter, then: uses the session's remembered "intended" URL if still allowed, else the single "preferred" panel, else redirects to the `panel.choose` picker screen.
3. **`ResolvePanelAccess`** is pure orchestration with **no role names in it** — it just calls `$user->canAccessPanel($panel)` for every registered panel × whichever guard is authenticated. `preferredPanel()`: Admin panel always wins if accessible, so is never asked to choose; otherwise, if exactly one panel is accessible, that one; otherwise `null` (real choice needed). `CbtTestResource` itself (namespaced under `App\Filament\Staff\Resources`, fully panel-agnostic) is registered directly in both `AdminPanelProvider` and `StaffPanelProvider`, so an Admin reaches CBT Tests as a native `/admin/cbt-tests` page rather than a link out to `/staff`.
4. **The actual role→panel mapping lives on the models**, not in a config file:
    - `User::canAccessPanel()` (`app/Models/User.php`): `lumix` → `isSuperAdmin()`; `admin` → `isAdmin()`; `staff` → Admin or Exam Officer. Always `false` if `!hasActiveAccount()` (deactivated user, or their school is deactivated).
    - `Student::canAccessPanel()` (`app/Models/Student.php`): `student` panel only, and only with an active account.
5. **`app/Http/Controllers/Auth/PanelSelectionController.php`** — the `auth/choose-panel` Inertia page (routes: `GET/POST /choose-panel` → `panel.choose`/`panel.select`, `POST /sign-out` → `panel.logout`). Re-validates the posted panel choice server-side against a freshly recomputed `accessiblePanels()` — never trusts the client. Logout signs out of **both** guards.
6. **`app/Http/Controllers/Auth/RedirectToSharedLogin.php`** — wired as every panel's `login()` component, so bookmarked deep links like `/admin/login` still work; they just bounce to the one real login page, and Laravel's normal "intended URL" capture means you still land back on `/admin/...` after authenticating.

**If you need to change who can access which panel**: edit `canAccessPanel()` on `User`/`Student` — do not add panel logic to `ResolvePanelAccess`, `SharedLoginResponse`, or `PanelSelectionController`, which are all meant to stay role-agnostic.

---

## 4. Data layer

### 4.1 Models (`app/Models/*.php`)

Multi-tenancy: **every row belongs to one `School`** except `User` when it's a Super Admin (`school_id` nullable only for that role).

| Model | Table | Key relationships / notes |
| --- | --- | --- |
| `School` | `schools` | Tenant root: `faculties`, `departments`, `users`, `students`, `levels`, `courses`, `academicSessions` (all HasMany). `is_active` gates every user/student under it. `logoDataUri()` returns a base64 data URI (used in PDFs, which can't reach the network/disk at render time in some contexts). Deleting a school manually cascades students first (MySQL enforces FKs row-by-row), wrapped in a DB transaction. |
| `Faculty` | `faculties` | belongs to `School`; has many `Department`; `students`/`courses` via `HasManyThrough` (through Department). **`programme_type`** (`'degree'`\|`'diploma'`, nullable) — see §6. `labelWithProgramme()`, `PROGRAMME_TYPES` const. |
| `Department` | `departments` | belongs to `School`, `Faculty`; has many `Student`, `Course`, `User` (staff, via `department_id` — see the note below). **No `hod` relation any more** — `hod_id` was dropped from the table entirely when the HOD role was removed. `programme_type` **mirrors its `Faculty`'s** automatically, never picked on the form — see §6. `labelWithProgramme()`, `PROGRAMME_TYPES` const, `scopeNameUniqueRule()` (Filament unique-validation helper), `studentCountsByLevel()`. |
| `Level` | `levels` | A **per-school lookup, not a fixed enum** — each school defines its own level codes/names/order (`Level::optionsForSchool($schoolId)`). |
| `Student` | `students` | `extends Authenticatable implements FilamentUser`; belongs to `School`, `Department`, `Faculty` (faculty is _derived_ from department on save, never accepted directly from input). `level` is a plain string matching a `Level.code` for the same school. Matric number unique per **(school, faculty, department)**, not globally (`scopeMatricNumberRule()`). |
| `User` | `users` | Staff account — `role` column cast to the `UserRole` enum (`SuperAdmin`, `Admin`, `ExamOfficer`; **HOD and Lecturer were removed**, along with the Role/Permission system — see §5). Role helpers: `isSuperAdmin()`, `isAdmin()`, `isExamOfficer()`. `department_id` is still a fillable column and relation, but **no policy or access rule reads it any more** — it is a leftover from before the role collapse (see §13). |
| `Course` | `courses` | Three "kinds" told apart by which FK is set: **department course** (`department_id` set, `faculty_id` auto-derived from it), **faculty elective** (`faculty_id` only), **school-wide elective** (neither). `is_elective` is forced `true` whenever there's no `department_id`. `eligibleDepartments()` (BelongsToMany via `course_department` pivot) controls which departments may see a shared elective. `programme_type` is derived automatically — from its department if it has one, else from its faculty — see §6. **There is no lecturer-assignment concept any more**: `course_user` and `Course::assignLecturers()` were removed along with the Lecturer role. |
| `AcademicSession` | `academic_sessions` | One semester. `is_current` is exclusive per school — saving one as current un-sets every other session of that school. `currentFor($schoolId)` static lookup used everywhere "the current semester" is needed. `academic_year` (nullable string) links two sessions that are the two halves of one academic year; `siblingSemester()` finds the other one by that value — used to allocate core courses for both semesters at once and to print both on one PDF (see §8). |
| `CourseRegistration` | `course_registrations` | A single approved/pending/rejected course-on-a-list row. Deliberately dumb (no business logic) — everything lives on `CourseRegistrationSubmission`. |
| `CourseRegistrationSubmission` | `course_registration_submissions` | The workflow engine — see §8. |
| `CbtTest`, `CbtQuestion`, `CbtOption`, `CbtAttempt`, `CbtAnswer`, `CbtTestEvent`, `CbtAttemptEvent` | `cbt_*` | The CBT system — see §10. |
| `Assessment`, `AssessmentResult`, `AssessmentResultChange`, `AssessmentImport` | `assessment*` | Results/marks — see §9. |

**There is no `Role`/`Permission` model and no `roles`/`permissions` table.** The whole permission-based authorization system (Role/Permission many-to-many, `HasRolesAndPermissions` trait, `hasPermissionTo()`, Gate-ability auto-registration) was removed in favor of the plain `role` enum column on `users` — see §5.

### 4.2 Database schema — key tables and constraints

Migrations live in `database/migrations/`, one concern per file, often revisiting the same table multiple times as features were added — read chronologically for a table's full history if you need to know _why_ a column exists.

**Core academic structure**:

- `schools(id, name, short_name?, slug UNIQUE, address?, email?, phone?, logo_path?, is_active)`
- `faculties(id, school_id FK, name, programme_type?)` — unique `(school_id, name)`
- `departments(id, school_id FK, faculty_id FK, name, code?, programme_type?)` — unique `(school_id, name, programme_type)` (see §6 for the MySQL migration gotcha behind this), plus `(id, faculty_id)` and `(id, school_id)` as composite-FK targets. **No `hod_id`** — dropped when the HOD role was removed (`2026_10_10_090300_drop_hod_id_from_departments_table.php`).
- `levels(id, school_id FK, code, name, sort_order)` — unique `(school_id, code)` and `(school_id, name)` — **per-school, not global**
- `courses(id, school_id FK, faculty_id?, department_id?, level_code?, semester?, code, title, credit_units, is_elective, is_cbt, programme_type?)` — unique `(school_id, code)`; composite FKs enforce a course's faculty/department/level all belong to the same school, and that a department-owned course's faculty always matches its department's faculty
- `course_department` — pivot for elective eligibility, unique `(course_id, department_id)`
- `students(id, school_id FK, department_id FK, faculty_id, matric_number, name, email UNIQUE, password, level?)` — unique `(school_id, faculty_id, department_id, matric_number)`; composite FK ties `department_id`+`faculty_id` together (cascades if a department's faculty changes) and `(school_id, level)` → `levels(school_id, code)`
- `users(id, name, email UNIQUE, password, school_id? FK, department_id? FK, staff_id? UNIQUE, gender?, is_active, role)` — `school_id` nullable only for Super Admin. `role` is the `UserRole` enum column (`SuperAdmin`/`Admin`/`ExamOfficer`). `department_id` still exists but is no longer read by any policy or access rule — a leftover from before the HOD role was removed (see §13).

**Course registration**: `academic_sessions` (`academic_year?` nullable string, links two sibling semesters — see §8), `course_registrations` (unique per student+course+session), `course_registration_submissions` (unique per student+session).

**No `course_user` table.** The lecturer-assignment pivot (course↔user, per academic session) was dropped along with the Lecturer role (`2026_10_10_090400_drop_course_user_table.php`) — a course has no "who teaches it" record any more.

**CBT system**: `cbt_tests` (status enum draft/live/closed — **no `pending_review`**, a draft publishes straight to live, see §10.1; `data_purged_at` tracks whether temporary data has been cleaned up), `cbt_questions`, `cbt_options`, `cbt_attempts` (**unique `(cbt_test_id, student_id)`** — one attempt per student per test, enforced at the DB level, not just in app code; `attempt_number` increments on a retake), `cbt_answers` (unique `(cbt_attempt_id, cbt_question_id)` — every answer sync is an upsert against this, so retries can never duplicate), `cbt_test_events` (permanent CBT-level audit — survives cleanup), `cbt_attempt_events` (unique `(cbt_attempt_id, client_event_id)` for idempotent event reporting from the browser — **temporary**, deleted along with the rest of the CBT's operational data once it closes and cleanup runs).

No new tables were needed for the closure/retake/cleanup behavior below: `cbt_options`/`cbt_answers`/`cbt_attempt_events` already `cascadeOnDelete` from their parent, and `assessment_results.cbt_attempt_id`/`assessment_result_changes.cbt_attempt_id` already `nullOnDelete` — so deleting a CBT's attempts and questions after closure is just two `delete()` calls, safe by construction.

**Results**: `assessments` (unique `(course_id, academic_session_id, title)`; `source` enum is `manual`/`cbt` — **not** `lecturer`/`cbt`; a CBT-linked assessment's `cbt_test_id` is composite-FK'd to match the CBT's own course/session/type — an assessment can never drift out of sync with its CBT), `assessment_results` (unique per assessment+student; composite FKs ensure the linked registration matches the same student/course/session), `assessment_result_changes` (append-only audit trail), `assessment_imports`.

**Non-obvious patterns worth knowing before writing a new migration**:

- Heavy use of **composite foreign keys** (`(id, school_id)`, `(id, faculty_id)`, `(id, course_id, academic_session_id)`, etc.) to enforce cross-table tenant/parent consistency _at the database level_, not only in application code.
- **MySQL vs SQLite have bitten this project twice** — dev runs SQLite, production runs MySQL:
    1. SQLite silently drops CHECK/enum constraints whenever it has to rebuild a table to add a foreign key — a later migration had to explicitly re-apply the status enum after an FK-adding migration on `cbt_attempts`, and again after adding the `role` column to `users` (which has a `gender` CHECK constraint).
    2. MySQL requires every foreign-key column to have a _covering_ index. A migration that dropped `departments`' `(school_id, name)` unique index and replaced it with `(school_id, name, programme_type)` worked fine locally (SQLite) but failed on Cloud's MySQL with error 1553, because that old index was the only one covering `school_id`, and InnoDB needs it for the `departments.school_id → schools.id` FK. The same issue resurfaced when `hod_id` was dropped and the departments table was rebuilt again. **Rule going forward: when replacing a composite unique index, always create the new one _before_ dropping the old one**, if they share a leading column that a foreign key depends on.

---

## 5. Roles and authorization

**There is no permission system any more.** `app/Models/Role.php`, `app/Models/Permission.php`, the `HasRolesAndPermissions` trait, and the `roles`/`permissions`/`role_user`/`permission_user`/`role_student`/`permission_student`/`permission_role` tables were all **removed** (`2026_10_10_090000`–`090200` migrations), along with the HOD and Lecturer roles. They are replaced by a single `role` column on `users`, cast to the `UserRole` enum.

**Roles**: `UserRole::SuperAdmin`, `UserRole::Admin`, `UserRole::ExamOfficer` — plus `Student`, on its own guard/table, which was never part of this role system to begin with.

**What each one can do** — straight from the policies, no permission table in between:

- **Super Admin** — platform-only; creates Schools and each school's one Admin (Lumix panel).
- **Admin** — everything school-scoped: academic structure (faculties/departments/levels/sessions), staff (create/delete Exam Officers) and students (create/delete, on top of view/update), courses (create/delete), course registration review, CBTs (author/publish/close/reopen), marks/sheets.
- **Exam Officer** — everything the Admin can do **except** academic-structure management and creating/deleting staff or students. Full parity with the Admin on course registration review, CBT authoring/publishing, and marks/sheets — there is no author/reviewer split between two roles for any of this any more.

**Checking access**, two layers now, not three:

1. **Panel access** — `User`/`Student::canAccessPanel()` (§3). Coarse, role-based.
2. **Model policies** (`app/Policies/*.php`, one per authorizable model) — the real, final authorization boundary for `view`/`update`/`delete`/custom abilities (e.g. `CbtTestPolicy::publish`, `CourseRegistrationSubmissionPolicy::bulkApprove`). Every policy just calls `$user->isAdmin()`/`isExamOfficer()`/`isSuperAdmin()` directly, combined with a school/data-scope check — **no Gate-ability-per-permission layer exists any more**; `AppServiceProvider` registers no Gate abilities. Filament resources also add `getEloquentQuery()` scoping as a _UX_ filter — **the policy, not the query scope, is the actual security boundary** for anyone hitting a URL directly. Keep both in sync when changing access rules.

**Multi-tenancy is enforced manually, not by a global scope** — no `GlobalScope`/`addGlobalScope` exists in this codebase. Every Filament resource's `getEloquentQuery()` adds its own `->where('school_id', ...)`, and every policy independently compares `$record->school_id === $user->school_id`. When adding a new resource/model, you must add both yourself — nothing does it for you automatically. The DB-level composite foreign keys (§4.2) are the last line of defense if either layer is missed.

---

## 6. Cross-cutting feature: Programme (Degree vs Diploma)

Programme is a **three-level cascade**, each level deriving it from the one above rather than it being picked independently:

- A `Faculty` is tagged Degree or Diploma directly — `Faculty::PROGRAMME_TYPES = ['degree' => 'Degree', 'diploma' => 'Diploma']`, column `faculties.programme_type` (nullable — legacy/untagged faculties exist). This is the only level where it's picked by hand, on the Faculty form.
- A `Department` **inherits its faculty's programme automatically** — the Department create/edit form (`app/Filament/Resources/Departments/Schemas/DepartmentForm.php`) has no `programme_type` field at all; picking a `faculty_id` sets it implicitly (`Department::PROGRAMME_TYPES`, column `departments.programme_type`). **A school may have two departments with the same name, one Degree and one Diploma** (this was the actual real-world case that drove the feature) — enforced by the unique index `(school_id, name, programme_type)`, not `(school_id, name)`.
- A `Course` likewise **inherits automatically, never picked on the course form** — from its `department_id` if it has one, else from its `faculty_id` (for a faculty-wide elective), computed in a model `creating`/`saving` hook in `app/Models/Course.php`. A school-wide elective (neither FK set) has no programme.

A student's programme is **not stored on `Student`** — it's derived via `$student->department->programme_type`, since a department is always entirely one programme. Do not add a redundant `programme_type` to `Student` unless a department could someday serve both programmes at once (confirmed with the product owner that it currently never does).

Everywhere this shows up (all touch points, if extending the feature further):

- `Faculty::labelWithProgramme()` / `Department::labelWithProgramme()` → `"Computer Science (Degree)"` — used in every faculty/department `<Select>` that could otherwise show two identically-named options: `app/Filament/Resources/Departments/Schemas/DepartmentForm.php` (the faculty picker), `app/Filament/Resources/Students/Schemas/StudentForm.php`, `app/Filament/Resources/Courses/Schemas/CourseForm.php` (both the single `department_id` select and the `eligible_departments` multi-select), and every `BulkCreate*.php` page's faculty/department dropdown (Departments, Students, Courses, Users bulk-create).
- Bulk-import spreadsheets that reference a department by name (Departments/Students/Courses bulk-create) require an explicit **"Programme"** column to disambiguate — the matching key is always `Str::lower(name).'|'.Str::lower(programme_type)`.
- Card/list display of "which department is which": the Admin Students landing page (`app/Filament/Resources/Students/Pages/SelectDepartment.php` + `resources/views/filament/resources/students/pages/select-department.blade.php`) groups department cards into **Degree / Diploma / No programme set** sections; the shared drill-down (`app/Filament/Resources/Concerns/DrillDown/DepartmentStepPage.php`, used by Courses and Course Registration Submissions in both Admin and Staff panels) shows it as a card subtitle instead. CBT Tests no longer has a drill-down at all (see §10.1) - it's a flat, searchable table now, so this doesn't apply there.
- `Course::scopeAvailableToDepartment()` (used by `CourseRegistrationSubmission::eligibleCourses()`) filters by `programme_type` first — a student can never see, let alone register, a course of the other programme, even a school-wide elective.
- Duplicate-department-name uniqueness validation on the single create/edit form (`Department::scopeNameUniqueRule()`) is scoped by programme too, not just school.

---

## 7. Academic structure resources (Admin panel)

Hierarchy: **School → Faculty → Department → Course / Student**, with **Level** as a per-school lookup independent of that tree.

`app/Filament/Resources/{Departments,Students,Courses,Levels,Faculties,AcademicSessions,Users}/` each follow this shape:

- `Schemas/*Form.php` — create/edit form.
- `Tables/*Table.php` — list table, filters, row/bulk actions.
- `Pages/{List,Create,Edit}*.php` (+ custom pages per resource, see below).
- `Pages/BulkCreate*.php` (Departments, Students, Courses, Levels, Faculties, Users — **not** AcademicSessions) — interactive repeater form **and** a spreadsheet upload/download, using the shared trait `app/Filament/Resources/Concerns/ImportsSpreadsheetRows.php` to parse CSV/XLSX and `app/Actions/GenerateSpreadsheetTemplateXlsx.php` to build the downloadable blank template. Each has a `create*()`-style method collecting `$created`/`$failed` row messages shown as one summary Filament notification.

**Convention — bulk-import duplicate/match checks must be explicitly case-insensitive.** Use `Str::lower()` for in-memory comparisons and `whereRaw('LOWER(col) = ?', [Str::lower($value)])` for DB existence checks — never a bare `where('name', $value)` on user-typed text. Local dev runs SQLite (`=` is case-sensitive there) while production runs MySQL (case-insensitive collation by default); relying on the database's default behavior gives different, silently-wrong results in each environment. This bit the Departments/Students/Courses/Faculties/Levels/Users bulk-create pages once already — all six were fixed the same way.

### Departments (`app/Filament/Resources/Departments/`)

Row actions on `Tables/DepartmentsTable.php` worth knowing:

- **"Students by level"** — read-only modal, per-level headcounts (`Department::studentCountsByLevel()`).
- **"Allocate & approve courses"** — a one-click bulk course-registration action (Admin or Exam Officer), calls `CourseRegistrationSubmission::allocateAndApproveForDepartment()` (§8 below has the full behavior and its history — it's safe to click again after adding a new core course, and after `StudentObserver` already auto-allocates on level change, this is mainly for a new core course added to an existing department). On the Admin panel it's a Departments-table row action; the Staff panel has no Departments screen, so the equivalent button lives on the drill-down's Level step instead (`app/Filament/Staff/Resources/CourseRegistrationSubmissions/Pages/SelectLevel.php`).

### Students (`app/Filament/Resources/Students/`)

Landing page is a **drill-down**, not a flat table: `Pages/SelectDepartment.php` (department cards, grouped by programme — §6) → `Pages/SelectLevel.php` (level cards within one department) → `ListStudents` (the actual table, filtered to that department+level). This is a **hand-rolled drill-down specific to Students**, not built on the shared `Concerns/DrillDown` framework below (Students only has two steps: department → level; the shared framework is for the three-step faculty → department → level flows).

### Courses / Course Registration Submissions — the shared drill-down framework

`app/Filament/Resources/Concerns/DrillDown/` is genuinely shared infrastructure used by **Courses** and **Course Registration Submissions** in **both** the Admin and Staff panels (four resources total): `FacultyStepPage` → `DepartmentStepPage` → `LevelStepPage` → a resource-specific leaf page (`ListCourses` / `ReviewCourseRegistration`). Supporting pieces: `DrillDownSource` (abstract query-building base), `CourseDrillDownSource` / `RegistrationDrillDownSource` (per-resource subclasses), `HasDrillDownContext`, `ProvidesDrillDown`, `IsDrillDownLeaf`, `HasSharedElectives` / `IsSharedElectiveList` (Courses-specific, for faculty/school-wide electives). All of it renders through **one shared Blade view**, `resources/views/filament/drilldown/cards.blade.php` (a card grid: title/subtitle/count/badge/url). **`DepartmentStepPage::getCards()` is the single place that controls the Degree/Diploma subtitle for every one of these four resources** — edit it once, all four update.

**CBT Tests used to have its own separate, parallel drill-down implementation** (`CbtDrillDown.php`, `CbtStepPage.php`, its own `SelectDepartment`/`SelectLevel`/`SelectCourse`) that looked like the same thing but didn't extend `Concerns/DrillDown` at all. It's gone now - CBT Tests was flattened into one searchable table (see §10.1) once Manage Live CBTs and Manage Closed CBTs (two further standalone pages, also §10.1) took over the day-to-day "find a specific live or closed CBT" job the drill-down used to do. The shared `Concerns/DrillDown` framework itself is unaffected - it's still exactly what Courses and Course Registration Submissions use.

### Levels (`app/Filament/Resources/Levels/`)

Plain CRUD + bulk-create. Remember: levels are **per-school**, not a fixed set — `Level::optionsForSchool()` is how every other part of the app gets "the list of levels" for dropdowns/labels.

### Faculties, Academic Sessions, Users (Admin panel) — see the "Filament panels" research notes folded into §4.1/§7 above; in short:

- **Faculties**: `name` + `programme_type` (Degree/Diploma), unique per school, has bulk-create.
- **Academic Sessions**: `name`/`semester`/date range/`is_current` (exclusive per school)/`academic_year` (links two sibling semesters — see §8); delete is blocked if the session has any course registrations. **No "Copy lecturers from…" action any more** — it was removed along with `course_user`/lecturer assignment.
- **Users** (labeled "Staffs"): the Admin's Users resource only ever creates Exam Officer accounts (`UserRole::ExamOfficer` is hardcoded in `CreateUser::mutateFormDataBeforeCreate()` — no role picker on the form). The Lumix panel's own Users resource is the mirror image: it only ever creates Admins. Has bulk-create.

---

## 8. Course Registration workflow

Model: `app/Models/CourseRegistrationSubmission.php` — one row per (student, academic session): the student's whole course list for that semester, moving `draft → submitted → approved`, or `rejected` back to the student. `isEditable()` is true only for `draft`/`rejected`.

**Automatic allocation on level change** (`app/Observers/StudentObserver.php`, registered on `Student::saved()`): as soon as a student is given a level — set for the first time, or changed — their department's core courses for that level are added to their **draft** (via `allocateCoreCourses()`, not the approve-immediately variant), for the current session **and its `academic_year` sibling semester** (`AcademicSession::siblingSemester()`), so both halves of the year are covered in one save. This only allocates — it does not approve, so the submission stays editable and the student still adds their own electives and submits the whole list for review, same as always. It only touches a `draft`/`rejected` submission (a `submitted` one is left for the reviewer), and does nothing without a signed-in `web`-guard user present (so a seeder/factory creating students directly doesn't trigger it).

Key methods on `CourseRegistrationSubmission` and who calls them:

- `allocateCoreCourses()` — copies the department's core (non-elective) courses at the student's level into their **draft**. Used by the student's own "Load my core courses" button (`app/Filament/Student/Pages/CourseRegistration.php`), by `StudentObserver` above, and per-student by `allocateForDepartment()` below.
- `allocateForDepartment(Department, AcademicSession, ?levelCode)` (static) — loops every student of a department (optionally one level) and calls `allocateCoreCourses()` on each one's submission, skipping any that aren't editable. Backs the Staff panel's bulk "Allocate" action (`app/Filament/Staff/Resources/Students/StudentResource.php`'s `makeAllocateAction()` — drafts only, does **not** auto-approve).
- `allocateAndApproveEligibleCourses()` — same, but immediately marks each course (and the whole submission) `approved`, no separate review. Can revisit an already-`approved` submission (only refuses a `submitted` one, awaiting review) — this was a deliberate fix so an Admin/Exam Officer can re-run it safely after adding a new core course.
- `allocateAndApproveForDepartment(Department, AcademicSession, User $approver, ?levelCode)` (static) — the one-click bulk version: an Admin-panel Departments-table row action, and a Staff-panel action on the drill-down's Level step (§7). **Only skips a `submitted` list** — re-running after a new course is added still reaches already-`approved` students and adds just the new course, leaving everything else untouched.
- `addApprovedElective(course, approver)` / `removeApprovedElective(registration)` — attach or remove one elective, already approved, without disturbing the rest of an already-approved list and with no submit/review step. This is what backs the **Manage Student Elective** sidebar page (`app/Filament/Resources/Concerns/HasStudentElectiveManagement.php`, shared by `app/Filament/Pages/ManageStudentElective.php` and `app/Filament/Staff/Pages/ManageStudentElective.php`) — an Admin or Exam Officer picks a student and assigns/swaps an elective directly, at any time, regardless of the list's status. The student picker is never an unfiltered dropdown of the whole school (some schools have hundreds) - it stays empty until a debounced text search (name or matric number) or at least one of three filters (programme type, department, level - the department options narrow to the chosen programme type) is used, and even then caps results at 50.
- `eligibleCourses()` — courses a student may still self-add: own department, or a faculty/school elective open to their department, at their own level or lower (lower = carryover), restricted to the same `programme_type` (§6), not already on the list.
- `submit()` / `approve()` / `reject()` — the actual review workflow for a **student-initiated** list (as opposed to the bulk shortcuts above).
- `pendingRegistrationsFor()` + `bulkApprove()` (static) — bulk-approve of _pending_ (student-submitted, awaiting review) individual registrations for a department + level, in one DB transaction.

**Resources**: `app/Filament/Resources/CourseRegistrationSubmissions/` (Admin — sees the whole school) and `app/Filament/Staff/Resources/CourseRegistrationSubmissions/` (Staff — Admin or Exam Officer, also whole-school; there is no department-scoped reviewer any more). Both reuse the same drill-down framework (§7) and the same shared trait `app/Filament/Resources/Concerns/ReviewsCourseRegistration.php` for the actual Approve/Reject review page, and the same `Tables/CourseRegistrationSubmissionsTable.php` class (defined once under the Staff namespace, parameterized so links point at the right panel).

**Policy**: `app/Policies/CourseRegistrationSubmissionPolicy.php` — `canReview()` backs view/approve/reject (Admin or Exam Officer of the student's own school); `bulkApprove(User, Department)` is the separate check behind the "Allocate & approve courses" action (same: Admin or Exam Officer of that department's school).

**Student side**: `app/Filament/Student/Pages/CourseRegistration.php` (a custom Filament page, not a Resource) — one section per semester (the current session, and its `academic_year` sibling if any): "Load my core courses" / "Add courses" (electives only, own level, own department/faculty) / "Submit for approval" while editable; a single header "Print approved courses" action (→ `app/Actions/GenerateApprovedCoursesPdf.php`) covering both semesters in one PDF, once at least one is approved. The separate **My Courses** list (`app/Filament/Student/Resources/Courses/`) shows the current year's approved courses grouped by semester, plus a "Download a previous session" header action for any earlier academic year with an approved list.

---

## 9. Results & Assessments

- `app/Models/Assessment.php` — one CA/exam record per course+session+title, `source` is `manual` or `cbt` (auto-derived: any assessment linked to a `cbt_test_id` is forced `source=cbt` and mirrors the CBT's type). A CBT going `live` (`CbtTest::publish()`) auto-creates its linked Assessment.
- `app/Models/AssessmentResult.php` — one score per assessment+student. `record()` (single) / `recordMany()` (bulk upsert) both require the student's registration to be `approved` and matching the assessment's course/session, and both only write an `AssessmentResultChange` audit row when the score actually changes. Neither method itself checks whether the parent `Assessment` is finalized — that gate lives entirely in the caller. For CBT-sourced results the only caller is `CbtTest::close()`'s private `recordFinalResults()` (see §10.1): there used to be a `CbtAttemptObserver` that called `record()` the instant any single attempt finalized (so the first student to submit already had an "official" result while the exam was still running); it has been removed, and a submission now only ever updates the attempt's own provisional `score` column.
- **Course sheets** (`app/Filament/Staff/Resources/Courses/CourseSheetActions.php`, backed by `app/Actions/{BuildCourseSheet,GenerateCourseSheetPdf,GenerateCourseSheetXlsx}.php`) — attendance/CA sheets for a course's **approved, current-session** registrations only. Visible per `Gate::authorize('generateSheets', $course)` — the Admin or Exam Officer of the course's own school; there is no assigned-teacher concept any more.
- **Marks import/export** (`app/Actions/{GenerateMarksSheetXlsx,ImportAssessmentMarks,InvalidMarksSheet}.php`) — the exported `.xlsx` is **hidden-signed** (a token embedded in the file) so a re-uploaded file is checked against that signature (right course/session/assessment-type) before any row is trusted; every row must still reference the exact student it was generated for and that student must still be registered, or the **whole file** is rejected via `InvalidMarksSheet` (nothing partially imports). Visible per `Gate::authorize('recordResults', [$course, $type])` — the Admin or Exam Officer of the course's own school, for either type; there is no CA-vs-exam role split.
- **CBT score sheets** (`app/Actions/{BuildCbtScoreSheet,GenerateCbtScoreSheetPdf,GenerateCbtScoreSheetXlsx}.php`, wired in `app/Filament/Staff/Resources/CbtTests/CbtTestActions.php`) — official (never recalculated) scores for students who actually attempted a CBT; requires the CBT to have a linked Assessment.

---

## 10. CBT (Computer-Based Test) system

### 10.1 Lifecycle (`app/Models/CbtTest.php`)

```
draft --publish()--> live --close()--> closed --reopen()--> live
```

There is **no `pending_review` status and no separate author/reviewer step any more** — a draft publishes straight to live, and the Admin and the Exam Officer can both do every step (`CbtTestPolicy`: `isAdmin() || isExamOfficer()` throughout, school-scoped).

- `publish()` (Admin or Exam Officer, draft only) — validates via `readinessProblems()` (every question well-formed: MCQ ≥2 options with exactly one correct, true/false exactly 2 options, every question ≥1 mark; plus a title unique for the course+session, shared with `Assessment` titles), then creates the linked `Assessment`, wrapped in a cache lock (`withLifecycleLock()`, keyed `cbt-lifecycle:{id}`) so two simultaneous publishes of the same CBT can't race. The same lock now also wraps `close()` and `reopen()`.
- `close()` — finalizes any in-progress attempts (`finalize(auto: true, reason: 'cbt_closed')`), then runs a private `recordFinalResults()` step that sweeps **every** finalized attempt of the CBT (not just the ones it just force-finalized) and writes each one's current score into `AssessmentResult` via `AssessmentResult::record()` — this is the one point a CBT's scores become permanent; a submission alone never does this (see §9). Only then is the Assessment itself flipped to finalized. `close()` stays finalize-only on purpose (many tests call it directly expecting just this); the full closure pipeline — finalize, then delete the CBT's temporary data (questions/options/attempts/answers/attempt-level events) — lives one layer up, in `app/Actions/Cbt/CloseCbtSession.php`, which is what the Filament "Close" action actually calls. **No report of the deleted data is kept anywhere** - this was deliberately removed (it generated a PDF per CBT that often cost more disk space than the rows it replaced); once cleanup runs, only the permanent `AssessmentResult` score survives. A cleanup failure leaves the CBT `closed` with its scores already safely finalized and a retry ("finish closing") available; nothing temporary is deleted until the delete transaction actually commits.
- `reopen()` (closed→live, clears `ends_at`, requires the session still be current) — also refuses once the CBT's temporary data has been purged (`data_purged_at` is not null): there's nothing left to reopen into, and a new CBT should be created instead. `reschedule()` (Admin or Exam Officer, not while still `draft` — changes `starts_at`/`ends_at` on a CBT that already left draft, most useful right after a reopen) — see `app/Policies/CbtTestPolicy.php` for exactly who/when.
- **Delete** (`CbtTestPolicy::delete()`) — allowed on a draft **or a live** CBT, refused only once it's `closed`. This is deliberately broader than `update()` (still draft-only): closing is the exact moment `AssessmentResult` rows become permanent, so deleting anything before that only ever discards provisional attempt data, never an official score - letting a mistake (wrong course, wrong questions, published too early) be undone by starting over rather than left live or stuck as an abandoned draft.
- **Retakes** (`CbtAttempt::allowRetake()`) — the Admin or Exam Officer can reset any already-ended attempt (any finalized reason, not just a violation) back to `in_progress`, as long as the CBT is still `LIVE` and the student still has an **approved** registration for the course/session (re-checked at the moment of granting, not assumed from when the attempt first started). It's the same attempt row reused, not a second one: answers are cleared, `attempt_number` increments, and a fresh deadline is issued. Who authorized it and why is written twice — once to the attempt's own (temporary) `cbt_attempt_events`, and once, permanently, to the CBT's own `cbt_test_events` — so the audit trail survives the attempt itself being deleted at cleanup.
- Scheduling fields: `starts_at`/`ends_at` — **12-hour AM/PM picker** in the form (`app/Filament/Staff/Resources/CbtTests/Schemas/CbtTestForm.php`; deliberately not 24-hour, after admins mistyped PM times as AM with no way to notice). `sync_grace_seconds` (default 90) — how long after `ends_at` an offline-queued answer is still accepted.
- **Timezone**: `config('app.timezone')` is `Africa/Lagos` (every school is Nigerian) — this affects every `now()`/date comparison in the app, not just CBTs; see §13.

**Navigation** (`app/Filament/Staff/Resources/CbtTests/`) is a single flat, searchable table now (`Pages/ListCbtTests.php`, the resource's own `index` page) - no more Department → Level → Course drill-down; a status filter (draft/live/closed) covers what the drill-down used to narrow by location. Two further standalone pages shortcut the two day-to-day operational cases without needing CBT Tests at all:

- **Manage Live CBTs** (`app/Filament/Resources/Concerns/HasLiveCbtManagement.php`, two thin per-panel `Page` classes `App\Filament\Pages\ManageLiveCbts` / `App\Filament\Staff\Pages\ManageLiveCbts`, auto-discovered like `ManageStudentElective`) — every `live` CBT of the school in one table (course, department, type, session, open/close times, question count, in-progress/submitted attempt counts), with just View, "View students" (→ `ViewCbtAttempts` below), Close and Reschedule as actions, plus a "New CBT" header action. Default sort: soonest-closing first.
- **Manage Closed CBTs** (`app/Filament/Resources/Concerns/HasClosedCbtManagement.php`, same two-panel pattern) — every `closed` CBT, with View, Reopen, "Finish closing" (retry cleanup) and score downloads.
- **`ViewCbtAttempts`** (`app/Filament/Staff/Resources/CbtTests/Pages/ViewCbtAttempts.php`, registered as the resource's `attempts` page) — just the Attempts relation manager, none of the CBT's own info/questions above it; the destination for "View students". Overrides `content()` to render only `getRelationManagersContentComponent()`, and its breadcrumb always leads back to Manage Live CBTs (the only page that links here), resolved per-panel via `Filament::getCurrentPanel()->getId()` since the two `ManageLiveCbts` classes are separate per panel.

CBT Tests itself is still where a CBT is authored (create, write/import questions, edit, publish) and the only place a draft is visible at all - both Manage pages are status-filtered and never show drafts.

### 10.2 Taking an attempt — backend (`app/Actions/Cbt/*`)

- `StartCbtAttempt.php` — the only place an attempt is created. Enforces eligibility (`CbtTest::scopeAvailableTo()`: live + student's school + an approved registration for the course), the `starts_at`/`ends_at` window, and computes the server-side `expires_at` deadline (never later than the CBT's own `ends_at`). The `starts_at`/`ends_at` check is a hard server-side gate, not just a disabled button — it cannot be bypassed from the browser.
- `BuildCbtPaper.php` — builds the question/answer payload sent to the browser field by field, so correct-answer flags can never leak; if the CBT shuffles, the order is derived from the attempt's own seed, so a refresh shows the same order.
- `CbtAttemptGuard.php` — decides whether a request is inside the normal open window or the short post-deadline sync grace.
- `SaveCbtAnswers.php` — batched answer upserts (unique DB constraint means retries never duplicate).
- `RecordCbtAttemptEvents.php` — records what the browser reports (tab-hidden, page-hide, window-blur, offline/online, sync-failed) and works out the violation count from stored events (never trusts the browser's own count); auto-submits the attempt once the CBT's violation limit is reached.
- `SubmitCbtAttempt.php` — finalizes an attempt (student- or system-initiated).
- `FinalizeExpiredCbtAttempts.php` — backs the scheduled command `cbt:finalize-expired`, registered `everyMinute()->withoutOverlapping()` in `routes/console.php`, so an attempt whose time ran out gets auto-submitted even if the student never comes back to the tab.
- `ManageAttemptSession.php` — single-writer-per-attempt enforcement via `session_token` + `last_heartbeat_at` on `cbt_attempts`; a second tab/device trying to take over is detected via a stale-heartbeat check.
- `CloseCbtSession.php` — the closure orchestration action described in §10.1 (finalize → delete temporary data, no report step); also the retry entry point for a CBT that's `closed` but not yet cleaned up, since calling it again just resumes the delete. The still-existing `GenerateCbtScoreSheetPdf`/`GenerateCbtScoreSheetXlsx` (a scores-only summary, built from the permanent `AssessmentResult` rows, so it stays valid after cleanup) are unrelated and unaffected - only the full per-question/per-answer report was removed.

### 10.3 Taking an attempt — frontend

`resources/js/pages/student/cbt/{index,show,take,complete}.tsx`, driven by `resources/js/lib/cbt/attempt-controller.ts`, talking to `app/Http/Controllers/Student/{CbtController,CbtAttemptController}.php` via `routes/student.php` (prefix `/cbt`, name prefix `student.cbt.*`).

- The countdown is **server-driven**, never the device clock — a heartbeat (`heartbeatMs`, default 15s) periodically re-fetches remaining time and detects takeover/expiry (one lightweight single-row `UPDATE` per active student, cheap and keyed by primary key).
- Answers save to `localStorage` instantly (survives a refresh), then sync to the server via `resources/js/lib/cbt/sync-engine.ts`: changes are **debounced 400ms** and batched into one request (not one per click); on failure it backs off exponentially (2s→4s→8s→16s→30s) rather than hammering the server, surfacing `offline`/`syncing`/`error`/`synced` status via `SyncIndicator`. Every answer carries a revision number so retries are always safe.
- `event-queue.ts` batches violation events (tab-switch warnings) the same way, flushed alongside answers.

---

## 11. Frontend (React/Inertia) outside CBT-taking

### 11.1 Pages (`resources/js/pages/**`)

| Page                        | Rendered by                                              | Purpose                                                                                                                             |
| --------------------------- | -------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `welcome.tsx`               | `routes/web.php` (`/`)                                   | Minimal public landing page: logo, app name, and one "Log in" (or "Open Lumix" if already signed in) button — no marketing content. |
| `dashboard.tsx`             | `routes/web.php` (`/dashboard`, `auth,verified`)         | Generic placeholder for `web`-guard users landing outside a Filament panel.                                                         |
| `auth/login.tsx`            | Fortify's `loginView` closure (`FortifyServiceProvider`) | The one shared login form for every account type (§3).                                                                              |
| `auth/confirm-password.tsx` | Fortify's `confirmPasswordView` closure                  | Password re-confirmation before sensitive actions.                                                                                  |
| `auth/choose-panel.tsx`     | `PanelSelectionController::show`                         | Panel picker when more than one is accessible (§3).                                                                                 |
| `settings/profile.tsx`      | `Settings\ProfileController::edit`                       | Staff (User) name/email edit — students don't have this.                                                                            |
| `settings/appearance.tsx`   | `routes/settings.php`                                    | Light/dark theme toggle (cookie-based, not a DB preference).                                                                        |

### 11.2 Layouts, shared components, global Inertia data

- `resources/js/app.tsx` — the Inertia bootstrap; a `layout(name)` switch maps page-name prefixes to layouts (`welcome`/`student/cbt/take` → no layout at all; `student/cbt/*` → `StudentCbtLayout`; `auth/*` → `AuthLayout`; `settings/*` → `[AppLayout, SettingsLayout]`; everything else → `AppLayout`). Also wraps every page in a `TooltipProvider` and a global sonner `Toaster`.
- `resources/js/layouts/{app-layout,auth-layout,settings/layout,student-cbt-layout}.tsx` — the layout shells referenced above.
- `resources/js/components/*` (excluding `cbt/` and `ui/`) — standard app-shell scaffolding (sidebar, header, nav, breadcrumbs) from the Laravel React starter kit, largely generic.
- `resources/js/components/ui/*` — shadcn/ui primitives.
- **Global Inertia props** (`app/Http/Middleware/HandleInertiaRequests.php`): every page gets `name` (app name), `auth.user` (the `web`-guard User or null), `auth.student` (a small `{id, name, matric_number, home_url}` shape, `home_url` resolved via Filament's student-panel URL), and `sidebarOpen` (from a cookie).

### 11.3 Wayfinder — typed routes/actions instead of hardcoded URLs

Two generated trees under `resources/js/`:

- **`resources/js/routes/`** — one export per named Laravel route (e.g. `routes/panel`, `routes/login`, `routes/profile`) returning that route's URL.
- **`resources/js/actions/`** — mirrors `App\Http\Controllers\**`; each generated method exposes a `.form()` helper returning `{action, method}` (with `_method` spoofing for PATCH/PUT) ready to spread onto a `<form>`.

Example (`resources/js/pages/settings/profile.tsx`):

```tsx
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { edit } from '@/routes/profile';

<Form {...ProfileController.update.form()}>   // {action, method} for PATCH /settings/profile
<Link href={edit()}>                          // GET /settings/profile
```

**No page hardcodes a URL string.** If you rename a route or change a controller method's signature, regenerate Wayfinder's output (its Vite plugin / artisan command) or the frontend will reference a stale shape.

### 11.4 Controllers (`app/Http/Controllers/**`)

| Controller                          | Purpose                                                               |
| ----------------------------------- | --------------------------------------------------------------------- |
| `Auth/PanelSelectionController.php` | Panel picker + universal logout (§3).                                 |
| `Auth/RedirectToSharedLogin.php`    | Every panel's `/login` → the one real login route.                    |
| `Settings/ProfileController.php`    | Staff profile edit/update.                                            |
| `Student/CbtController.php`         | Student-facing CBT list/detail/start pages (Inertia).                 |
| `Student/CbtAttemptController.php`  | Student-facing CBT-taking JSON API (heartbeat/answers/events/submit). |

There is no `Api/` directory and no resource controllers — all admin-side CRUD (Departments/Students/Courses/etc.) is handled entirely inside Filament, never through these controllers.

---

## 12. Testing conventions

- Pest feature tests live in `tests/Feature/**`, run against an **in-memory SQLite** database (`phpunit.xml` forces `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) — isolated from your real local dev database (which is a file-based SQLite at `database/database.sqlite`) and from production (MySQL).
- **This project deliberately does not maintain a broad suite of Filament/Livewire UI tests** — the project owner verifies Filament pages/forms manually in the browser. Model/Action/business-logic tests (Pest, `tests/Feature/*.php`) are the norm; don't add new Livewire-page test files as part of routine feature work unless explicitly asked. Two small exceptions already exist — `tests/Feature/Filament/Lumix/{SchoolResourceTest,UserResourceTest}.php` — covering the Lumix panel's School/User resources with `Livewire::test()`.
- Because dev is SQLite and production is MySQL, a migration or query that only "happens to work" on SQLite's looser rules (case-insensitive-by-default indexes are the opposite actually — see §13, and the FK/index-drop-order issue in §4.2) can pass every local/CI check and still fail on first deploy. When touching indexes, unique constraints, or text-equality comparisons, think about both engines, not just the one you're testing against locally.

---

## 13. Known environment gotchas / troubleshooting

- **`SESSION_DRIVER` must be `database` in production**, not `cookie`. With `cookie`, the entire session payload (including Filament's flashed notifications) is serialized into the session cookie; once it exceeds the browser's ~4096-byte single-cookie limit, the browser silently drops the `Set-Cookie` header, so a Filament action can fully succeed server-side while its confirmation toast simply never appears. This is a **Laravel Cloud environment variable**, not a code setting — `.env`/`.env.example` are never deployed; Cloud manages its own env vars, and a "locked" base variable can be overridden per-environment via Cloud's "inject" mechanism.
- **`APP_TIMEZONE` must be `Africa/Lagos`** everywhere (local `.env`, Cloud's environment variables, and `config/app.php`'s fallback default) — every school is Nigerian, and CBT open/close windows, academic session dates, and general timestamps must agree with the admin's own wall-clock time. This was previously `UTC`, causing a 1-hour drift between what an admin typed and when the system actually enforced it.
- **Bulk-create duplicate detection must use explicit `LOWER()`/`Str::lower()` comparisons** (§7) — never rely on the database's default collation, since it differs between SQLite (dev) and MySQL (prod).
- **A migration that replaces a composite unique index must create the new index before dropping the old one**, if a foreign key on that table depends on the old index's leading column — MySQL will refuse the drop (error 1553) otherwise; SQLite won't catch this at all, so it can look fine in every local/CI run and only fail on first production deploy (§4.2).
- **CBT scheduling picker is 12-hour AM/PM**, not 24-hour — if you ever see "a CBT started at the wrong time" reported, check first whether the stored `starts_at`/`ends_at` actually matches what the admin intended (AM/PM confusion), before assuming the timezone or the `StartCbtAttempt` guard logic is wrong.

---

## 14. "Where do I look?" — task-oriented index

| I need to...                                                                                                  | Start here                                                                                                                                                                                                    |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Change what a Department/Student/Course/Level looks like or validates                                         | `app/Filament/Resources/{Departments,Students,Courses,Levels}/Schemas/*Form.php` (form) and `Tables/*Table.php` (list)                                                                                        |
| Fix/extend bulk CSV/XLSX import for any resource                                                              | The resource's `Pages/BulkCreate*.php`, using `app/Filament/Resources/Concerns/ImportsSpreadsheetRows.php` + `app/Actions/GenerateSpreadsheetTemplateXlsx.php`                                                |
| Change how department "cards" or drill-down navigation look/behave (Courses, Course Registration Submissions) | `app/Filament/Resources/Concerns/DrillDown/*` + `resources/views/filament/drilldown/cards.blade.php`                                                                                                          |
| Change the CBT Tests table, or the Manage Live/Closed CBTs pages                                              | `app/Filament/Staff/Resources/CbtTests/Pages/ListCbtTests.php` (the flat table) / `app/Filament/Resources/Concerns/{HasLiveCbtManagement,HasClosedCbtManagement}.php` (shared by both panels' thin `Page` classes) |
| Change who can approve/close/reopen/delete a CBT, or add a new CBT status transition                          | `app/Models/CbtTest.php` + `app/Policies/CbtTestPolicy.php` + `app/Filament/Staff/Resources/CbtTests/CbtTestActions.php`                                                                                      |
| Debug why a student can/can't start a CBT                                                                     | `app/Actions/Cbt/StartCbtAttempt.php` (server-side gate) and `app/Http/Controllers/Student/CbtController.php::card()` (frontend `status`/`can_start`)                                                         |
| Debug the CBT answer-sync/offline behavior                                                                    | `resources/js/lib/cbt/{sync-engine,attempt-controller,event-queue}.ts` + `app/Actions/Cbt/{SaveCbtAnswers,ManageAttemptSession}.php`                                                                          |
| Change course-registration allocation/approval rules                                                          | `app/Models/CourseRegistrationSubmission.php` (this is where nearly all the logic lives)                                                                                                                      |
| Change who can review/approve course registrations, or assign/swap a student's elective directly | `app/Policies/CourseRegistrationSubmissionPolicy.php` + the two `CourseRegistrationSubmissionResource.php` (Admin and Staff); for direct elective assignment, `app/Filament/Resources/Concerns/HasStudentElectiveManagement.php` |
| Change a marks/attendance sheet's PDF or Excel layout                                                         | `app/Actions/{BuildCourseSheet,GenerateCourseSheet*,BuildCbtScoreSheet,GenerateCbtScoreSheet*,GenerateApprovedCoursesPdf,GenerateStudentListPdf}.php` and the corresponding `resources/views/pdf/*.blade.php` |
| Change who's allowed into which panel, or add a new role                                                      | `User`/`Student::canAccessPanel()`, the `UserRole` enum — **not** `ResolvePanelAccess`/`SharedLoginResponse`, and there is no permission table any more (§5)                                                 |
| Change the login flow itself (not who can log in)                                                             | `app/Actions/Fortify/AttemptToAuthenticateAnyAccount.php`, `app/Http/Responses/SharedLoginResponse.php`, `app/Providers/FortifyServiceProvider.php`                                                           |
| Add a brand-new Filament resource                                                                             | Remember to (1) add `getEloquentQuery()` school-scoping, (2) write a Policy, (3) add it to the right panel's `discoverResources()` path — none of this is automatic                                           |
| Add a new React/Inertia page outside CBT                                                                      | Add the `.tsx` under `resources/js/pages/`, a matching `Inertia::render()` call in a controller, and check `app.tsx`'s `layout()` switch picks the right layout                                               |
| Diagnose "it works but no notification/toast shows" in production                                             | Check `SESSION_DRIVER` on the Cloud environment first (§13) before assuming the action itself is broken                                                                                                       |
| Diagnose a migration that passed locally but failed on deploy                                                 | Check for MySQL-vs-SQLite divergence: dropped/added indexes needed by a foreign key, or enum/check constraints (§4.2, §13)                                                                                    |
