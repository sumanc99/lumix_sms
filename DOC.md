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
    Staff/               Staff panel (HOD/Lecturer/Exam Officer/Admin teaching-side screens)
    Student/              Student panel (course view, course registration, change password)
    Lumix/                 Lumix panel (Super Admin: schools, roles, permissions, cross-school admin users)
  Http/
    Controllers/         A handful of plain controllers (shared login, settings, student CBT API)
    Middleware/           HandleInertiaRequests, HandleAppearance, EnsureStudentAccountIsActive, etc.
    Responses/            SharedLoginResponse (Fortify's post-login redirect logic)
  Models/                Eloquent models (see §4)
  Policies/               One policy per authorizable model (see §5)
  Providers/
    Filament/             One PanelProvider per panel (Admin/Staff/Student/Lumix)
    FortifyServiceProvider.php   Wires the shared-login auth pipeline
    AppServiceProvider.php        Registers every Permission as a Laravel Gate ability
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
| **Admin**   | `app/Providers/Filament/AdminPanelProvider.php`   | `admin` / `/admin` (default panel) | `web`                                | `app/Filament/Resources`         | `User::isAdmin()`                     |
| **Staff**   | `app/Providers/Filament/StaffPanelProvider.php`   | `staff` / `/staff`                 | `web`                                | `app/Filament/Staff/Resources`   | Admin, HOD, Lecturer, or Exam Officer |
| **Student** | `app/Providers/Filament/StudentPanelProvider.php` | `student` / `/student`             | `student` (`->authGuard('student')`) | `app/Filament/Student/Resources` | `Student` with an active account      |
| **Lumix**   | `app/Providers/Filament/LumixPanelProvider.php`   | `lumix` / `/lumix`                 | `web`                                | `app/Filament/Lumix/Resources`   | `User::isSuperAdmin()` only           |

Notes:

- The Admin panel adds a manual `NavigationItem` linking straight to the Staff panel's CBT Tests list, so an Admin (who can access both panels) never has to switch panels to manage CBTs.
- The Student panel's `->profile()` page is `app/Filament/Student/Pages/ChangePassword.php`, and it adds a manual nav item to `student.cbt.index` (the **React/Inertia** CBT screens, not a Filament resource — the student panel is deliberately just a shell around "My Courses" + a link out to the CBT-taking SPA).
- The Lumix panel has no Dashboard; the Schools list is the landing page.

---

## 3. Authentication: one login, multiple account types, multiple panels

This app has **two separate authenticatable models** on **two separate guards** (`web` → `User`, `student` → `Student`, configured in `config/auth.php`), but a single shared `/login` form. The whole flow:

1. **`app/Actions/Fortify/AttemptToAuthenticateAnyAccount.php`** (registered via `Fortify::authenticateThrough()` in `app/Providers/FortifyServiceProvider.php`) tries `Auth::guard('web')->attempt()` then `Auth::guard('student')->attempt()` with the same credentials, in that order. Whichever guard _didn't_ succeed is explicitly signed out, so a browser is never simultaneously "logged in" as staff and as a student. A failure on both guards raises the same generic Fortify `auth.failed` error (no hint about which guard almost matched — no account-type enumeration).
2. **Where to land after login** — Fortify's `LoginResponse` contract is bound to **`app/Http/Responses/SharedLoginResponse.php`**. It asks `app/Actions/Auth/ResolvePanelAccess.php::accessiblePanels()` which panels this identity may enter, then: uses the session's remembered "intended" URL if still allowed, else the single "preferred" panel, else redirects to the `panel.choose` picker screen.
3. **`ResolvePanelAccess`** is pure orchestration with **no role names in it** — it just calls `$user->canAccessPanel($panel)` for every registered panel × whichever guard is authenticated. `preferredPanel()`: Admin panel always wins if accessible (an Admin who's also HOD/Lecturer isn't asked to choose); otherwise, if exactly one panel is accessible, that one; otherwise `null` (real choice needed).
4. **The actual role→panel mapping lives on the models**, not in a config file:
    - `User::canAccessPanel()` (`app/Models/User.php`): `lumix` → `isSuperAdmin()`; `admin` → `isAdmin()`; `staff` → Admin, HOD, Lecturer, or Exam Officer. Always `false` if `!hasActiveAccount()` (deactivated user, or their school is deactivated).
    - `Student::canAccessPanel()` (`app/Models/Student.php`): `student` panel only, and only with an active account.
5. **`app/Http/Controllers/Auth/PanelSelectionController.php`** — the `auth/choose-panel` Inertia page (routes: `GET/POST /choose-panel` → `panel.choose`/`panel.select`, `POST /sign-out` → `panel.logout`). Re-validates the posted panel choice server-side against a freshly recomputed `accessiblePanels()` — never trusts the client. Logout signs out of **both** guards.
6. **`app/Http/Controllers/Auth/RedirectToSharedLogin.php`** — wired as every panel's `login()` component, so bookmarked deep links like `/admin/login` still work; they just bounce to the one real login page, and Laravel's normal "intended URL" capture means you still land back on `/admin/...` after authenticating.

**If you need to change who can access which panel**: edit `canAccessPanel()` on `User`/`Student` — do not add panel logic to `ResolvePanelAccess`, `SharedLoginResponse`, or `PanelSelectionController`, which are all meant to stay role-agnostic.

---

## 4. Data layer

### 4.1 Models (`app/Models/*.php`)

Multi-tenancy: **every row belongs to one `School`** except `Role`/`Permission` (global, shared platform-wide) and `User` when it's a Super Admin (`school_id` nullable only for that role).

| Model                                                                                                                                                                                        | Table                             | Key relationships / notes                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `School`                                                                                                                                                                                     | `schools`                         | Tenant root: `faculties`, `departments`, `users`, `students`, `levels`, `courses`, `academicSessions` (all HasMany). `is_active` gates every user/student under it. `logoDataUri()` returns a base64 data URI (used in PDFs, which can't reach the network/disk at render time in some contexts). Deleting a school manually cascades students first (MySQL enforces FKs row-by-row), wrapped in a DB transaction.                                                                                                                                   |
| `Faculty`                                                                                                                                                                                    | `faculties`                       | belongs to `School`; has many `Department`; `students`/`courses`/`staff` via `HasManyThrough` (through Department).                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| `Department`                                                                                                                                                                                 | `departments`                     | belongs to `School`, `Faculty`; `hod` (BelongsTo → User); has many `Student`, `Course`, `User` (staff). **`programme_type`** (`'degree'                                                                                                                                                                                                                                                                                                                                                                                                              | 'diploma'`, nullable) — see §6. `labelWithProgramme()`, `PROGRAMME_TYPES`const,`scopeNameUniqueRule()`(Filament unique-validation helper),`studentCountsByLevel()`. |
| `Faculty`/`Department` are the org chart; `Level` is a **per-school lookup, not a fixed enum** — each school defines its own level codes/names/order (`Level::optionsForSchool($schoolId)`). |
| `Student`                                                                                                                                                                                    | `students`                        | `extends Authenticatable implements FilamentUser`; belongs to `School`, `Department`, `Faculty` (faculty is _derived_ from department on save, never accepted directly from input). `level` is a plain string matching a `Level.code` for the same school. Matric number unique per **(school, faculty, department)**, not globally (`scopeMatricNumberRule()`).                                                                                                                                                                                     |
| `User`                                                                                                                                                                                       | `users`                           | Staff of every kind (Admin/HOD/Lecturer/Exam Officer/Super Admin) — role, not a separate table per type. Role helpers: `isSuperAdmin()`, `isAdmin()`, `isHod()`, `isLecturer()`, `isExamOfficer()`. `getSingleDepartmentId()` returns a department only for a "pure" HOD (not also teaching/examining).                                                                                                                                                                                                                                              |
| `Course`                                                                                                                                                                                     | `courses`                         | Three "kinds" told apart by which FK is set: **department course** (`department_id` set, `faculty_id` auto-derived from it), **faculty elective** (`faculty_id` only), **school-wide elective** (neither). `is_elective` is forced `true` whenever there's no `department_id`. `eligibleDepartments()` (BelongsToMany via `course_department` pivot) controls which departments may see a shared elective — only meaningful for electives. `assignLecturers()` only accepts users with the `Lecturer` role, scoped to the current `AcademicSession`. |
| `AcademicSession`                                                                                                                                                                            | `academic_sessions`               | One semester. `is_current` is exclusive per school — saving one as current un-sets every other session of that school. `currentFor($schoolId)` static lookup used everywhere "the current semester" is needed.                                                                                                                                                                                                                                                                                                                                       |
| `CourseRegistration`                                                                                                                                                                         | `course_registrations`            | A single approved/pending/rejected course-on-a-list row. Deliberately dumb (no business logic) — everything lives on `CourseRegistrationSubmission`.                                                                                                                                                                                                                                                                                                                                                                                                 |
| `CourseRegistrationSubmission`                                                                                                                                                               | `course_registration_submissions` | The workflow engine — see §7.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| `CbtTest`, `CbtQuestion`, `CbtOption`, `CbtAttempt`, `CbtAnswer`, `CbtTestEvent`, `CbtAttemptEvent`                                                                                          | `cbt_*`                           | The CBT system — see §8.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| `Assessment`, `AssessmentResult`, `AssessmentResultChange`, `AssessmentImport`                                                                                                               | `assessment*`                     | Results/marks — see §9.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| `Role`, `Permission`                                                                                                                                                                         | `roles`, `permissions`            | Global (not school-scoped) — see §5.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |

**Shared trait**: `app/Models/Concerns/HasRolesAndPermissions.php` is used by **both** `User` and `Student` — `roles()`/`permissions()` BelongsToMany, `hasRole($name)`, `hasPermissionTo($name)` (true if granted directly or via any role). This is why both models can be checked the same way even though they're on different guards/tables.

### 4.2 Database schema — key tables and constraints

Migrations live in `database/migrations/`, one concern per file, often revisiting the same table multiple times as features were added — read chronologically for a table's full history if you need to know _why_ a column exists.

**Core academic structure**:

- `schools(id, name, short_name?, slug UNIQUE, address?, email?, phone?, logo_path?, is_active)`
- `faculties(id, school_id FK, name)` — unique `(school_id, name)`
- `departments(id, school_id FK, faculty_id FK, name, code?, programme_type?, hod_id? FK→users)` — unique `(school_id, name, programme_type)` (see §6 for the MySQL migration gotcha behind this), plus `(id, faculty_id)` and `(id, school_id)` as composite-FK targets
- `levels(id, school_id FK, code, name, sort_order)` — unique `(school_id, code)` and `(school_id, name)` — **per-school, not global**
- `courses(id, school_id FK, faculty_id? , department_id?, level_code?, semester?, code, title, credit_units, is_elective, is_cbt)` — unique `(school_id, code)`; composite FKs enforce a course's faculty/department/level all belong to the same school, and that a department-owned course's faculty always matches its department's faculty
- `course_department` — pivot for elective eligibility, unique `(course_id, department_id)`
- `students(id, school_id FK, department_id FK, faculty_id, matric_number, name, email UNIQUE, password, level?)` — unique `(school_id, faculty_id, department_id, matric_number)`; composite FK ties `department_id`+`faculty_id` together (cascades if a department's faculty changes) and `(school_id, level)` → `levels(school_id, code)`
- `users(id, name, email UNIQUE, password, school_id? FK, department_id? FK, staff_id? UNIQUE, gender?, is_active)` — `school_id` nullable only for Super Admin

**Course registration**: `academic_sessions`, `course_registrations` (unique per student+course+session), `course_registration_submissions` (unique per student+session), `course_user` (lecturer↔course pivot, unique per course+user+**session** — assignments are per-semester, not permanent).

**Roles/permissions** (fully custom, **not** spatie/laravel-permission — see §5): `roles`, `permissions`, and pivots `role_user`, `permission_user`, `role_student`, `permission_student`, `permission_role`.

**CBT system**: `cbt_tests` (status enum draft/pending_review/live/closed), `cbt_questions`, `cbt_options`, `cbt_attempts` (**unique `(cbt_test_id, student_id)`** — one attempt per student per test, enforced at the DB level, not just in app code), `cbt_answers` (unique `(cbt_attempt_id, cbt_question_id)` — every answer sync is an upsert against this, so retries can never duplicate), `cbt_test_events`, `cbt_attempt_events` (unique `(cbt_attempt_id, client_event_id)` for idempotent event reporting from the browser).

**Results**: `assessments` (unique `(course_id, academic_session_id, title)`; a CBT-linked assessment's `cbt_test_id` is composite-FK'd to match the CBT's own course/session/type — an assessment can never drift out of sync with its CBT), `assessment_results` (unique per assessment+student; composite FKs ensure the linked registration matches the same student/course/session), `assessment_result_changes` (append-only audit trail), `assessment_imports`.

**Non-obvious patterns worth knowing before writing a new migration**:

- Heavy use of **composite foreign keys** (`(id, school_id)`, `(id, faculty_id)`, `(id, course_id, academic_session_id)`, etc.) to enforce cross-table tenant/parent consistency _at the database level_, not only in application code.
- **MySQL vs SQLite have bitten this project twice** — dev runs SQLite, production runs MySQL:
    1. SQLite silently drops CHECK/enum constraints whenever it has to rebuild a table to add a foreign key — a later migration had to explicitly re-apply the status enum after an FK-adding migration on `cbt_attempts`.
    2. MySQL requires every foreign-key column to have a _covering_ index. A migration that dropped `departments`' `(school_id, name)` unique index and replaced it with `(school_id, name, programme_type)` worked fine locally (SQLite) but failed on Cloud's MySQL with error 1553, because that old index was the only one covering `school_id`, and InnoDB needs it for the `departments.school_id → schools.id` FK. **Rule going forward: when replacing a composite unique index, always create the new one _before_ dropping the old one**, if they share a leading column that a foreign key depends on.

---

## 5. Roles, permissions, and authorization

**Not spatie/laravel-permission** — a small hand-rolled system: `app/Models/Role.php`, `app/Models/Permission.php`, `app/Models/Concerns/HasRolesAndPermissions.php`.

**Roles**: `Super Admin`, `Admin`, `HOD`, `Exam Officer`, `Lecturer`, `Student`.
**Permissions**: `manage_schools`, `manage_students`, `view_courses`, `assign_courses`.

**Grants** (`database/seeders/RolePermissionSeeder.php` — additive-only, re-running it never revokes a manually-added grant):

| Role               | Permissions                                                                                   |
| ------------------ | --------------------------------------------------------------------------------------------- |
| Super Admin        | manage_schools, manage_students, view_courses, assign_courses                                 |
| Admin              | view_courses, assign_courses                                                                  |
| HOD                | view_courses, assign_courses, manage_students                                                 |
| Exam Officer       | view_courses, manage_students                                                                 |
| Lecturer / Student | none — their access is scoped by _data_ (courses taught / own records), not a permission flag |

**Checking access**, three layers, from coarsest to finest:

1. **Panel access** — `User`/`Student::canAccessPanel()` (§3). Coarse, role-based, no permissions involved.
2. **Gate/permission checks** — every row in the `permissions` table is auto-registered as a Laravel Gate ability at boot (`app/Providers/AppServiceProvider.php::configureAuthorization()`), so `$user->can('view_courses')` and `$user->hasPermissionTo('view_courses')` are equivalent. Used directly inside `CoursePolicy`, `StudentPolicy`, and for Staff-panel Courses resource nav visibility.
3. **Model policies** (`app/Policies/*.php`, one per authorizable model) — the real, final authorization boundary for `view`/`update`/`delete`/custom abilities (e.g. `CbtTestPolicy::approve`, `CourseRegistrationSubmissionPolicy::bulkApprove`). Filament resources also add `getEloquentQuery()` scoping as a _UX_ filter (so a Lecturer's table just doesn't list what they can't see) — **the policy, not the query scope, is the actual security boundary** for anyone hitting a URL directly. Keep both in sync when changing access rules.

**Multi-tenancy is enforced manually, not by a global scope** — no `GlobalScope`/`addGlobalScope` exists in this codebase. Every Filament resource's `getEloquentQuery()` adds its own `->where('school_id', ...)`, and every policy independently compares `$record->school_id === $user->school_id`. When adding a new resource/model, you must add both yourself — nothing does it for you automatically. The DB-level composite foreign keys (§4.2) are the last line of defense if either layer is missed.

---

## 6. Cross-cutting feature: Programme (Degree vs Diploma)

A `Department` teaches exactly one programme — `Department::PROGRAMME_TYPES = ['degree' => 'Degree', 'diploma' => 'Diploma']`, column `departments.programme_type` (nullable — existing/legacy departments may be untagged). **A school may have two departments with the same name, one Degree and one Diploma** (this was the actual real-world case that drove the feature) — enforced by the unique index `(school_id, name, programme_type)`, not `(school_id, name)`.

A student's programme is **not stored on `Student`** — it's derived via `$student->department->programme_type`, since a department is always entirely one programme. Do not add a redundant `programme_type` to `Student` unless a department could someday serve both programmes at once (confirmed with the product owner that it currently never does).

Everywhere this shows up (all touch points, if extending the feature further):

- `Department::labelWithProgramme()` → `"Computer Science (Degree)"` — used in every department `<Select>` that could otherwise show two identically-named options: `app/Filament/Resources/Students/Schemas/StudentForm.php`, `app/Filament/Resources/Courses/Schemas/CourseForm.php` (both the single `department_id` select and the `eligible_departments` multi-select), and every `BulkCreate*.php` page's department dropdown (Departments, Students, Courses, Users bulk-create).
- Bulk-import spreadsheets that reference a department by name (Departments/Students/Courses bulk-create) require an explicit **"Programme"** column to disambiguate — the matching key is always `Str::lower(name).'|'.Str::lower(programme_type)`.
- Card/list display of "which department is which": the Admin Students landing page (`app/Filament/Resources/Students/Pages/SelectDepartment.php` + `resources/views/filament/resources/students/pages/select-department.blade.php`) groups department cards into **Degree / Diploma / No programme set** sections; the shared drill-down (`app/Filament/Resources/Concerns/DrillDown/DepartmentStepPage.php`, used by Courses and Course Registration Submissions in both Admin and Staff panels) and the CBT drill-down's own `app/Filament/Staff/Resources/CbtTests/Pages/SelectDepartment.php` (a separate, parallel implementation — see §7.1) both show it as a card subtitle instead.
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
- **"Allocate & approve courses"** — the Admin's one-click bulk course-registration action, calls `CourseRegistrationSubmission::allocateAndApproveForDepartment()` (§8 below has the full behavior and its history — it's safe to click again after adding a new core course).

### Students (`app/Filament/Resources/Students/`)

Landing page is a **drill-down**, not a flat table: `Pages/SelectDepartment.php` (department cards, grouped by programme — §6) → `Pages/SelectLevel.php` (level cards within one department) → `ListStudents` (the actual table, filtered to that department+level). This is a **hand-rolled drill-down specific to Students**, not built on the shared `Concerns/DrillDown` framework below (Students only has two steps: department → level; the shared framework is for the three-step faculty → department → level flows).

### Courses / Course Registration Submissions — the shared drill-down framework

`app/Filament/Resources/Concerns/DrillDown/` is genuinely shared infrastructure used by **Courses** and **Course Registration Submissions** in **both** the Admin and Staff panels (four resources total): `FacultyStepPage` → `DepartmentStepPage` → `LevelStepPage` → a resource-specific leaf page (`ListCourses` / `ReviewCourseRegistration`). Supporting pieces: `DrillDownSource` (abstract query-building base), `CourseDrillDownSource` / `RegistrationDrillDownSource` (per-resource subclasses), `HasDrillDownContext`, `ProvidesDrillDown`, `IsDrillDownLeaf`, `HasSharedElectives` / `IsSharedElectiveList` (Courses-specific, for faculty/school-wide electives). All of it renders through **one shared Blade view**, `resources/views/filament/drilldown/cards.blade.php` (a card grid: title/subtitle/count/badge/url). **`DepartmentStepPage::getCards()` is the single place that controls the Degree/Diploma subtitle for every one of these four resources** — edit it once, all four update.

**Important**: the Staff panel's **CBT** drill-down (`app/Filament/Staff/Resources/CbtTests/{CbtDrillDown.php, Pages/CbtStepPage.php, Pages/SelectDepartment.php, ...}`) _looks_ like the same thing (same shared blade view, same card shape) but is a **separate, parallel implementation** — it does not extend anything in `Concerns/DrillDown`. A fix to one does not automatically apply to the other; both had to be updated independently to add the Degree/Diploma subtitle.

### Levels (`app/Filament/Resources/Levels/`)

Plain CRUD + bulk-create. Remember: levels are **per-school**, not a fixed set — `Level::optionsForSchool()` is how every other part of the app gets "the list of levels" for dropdowns/labels.

### Faculties, Academic Sessions, Users (Admin panel) — see the "Filament panels" research notes folded into §4.1/§7 above; in short:

- **Faculties**: single `name` field, unique per school, has bulk-create.
- **Academic Sessions**: `name`/`semester`/date range/`is_current` (exclusive per school); a **"Copy lecturers from…"** row action carries lecturer assignments forward to a new session (`AcademicSession::copyLecturersFrom()`); delete is blocked if the session has any course registrations.
- **Users** (labeled "Staffs"): drill-down by department (like Students), form restricts assignable roles to `HOD`/`Lecturer`/`Exam Officer` only (Admin/Super Admin are never grantable here), has bulk-create.

---

## 8. Course Registration workflow

Model: `app/Models/CourseRegistrationSubmission.php` — one row per (student, academic session): the student's whole course list for that semester, moving `draft → submitted → approved`, or `rejected` back to the student. `isEditable()` is true only for `draft`/`rejected`.

Key methods and who calls them:

- `allocateCoreCourses()` — copies the department's core (non-elective) courses at the student's level into their **draft**. Used directly by the student's own "Load my core courses" button (`app/Filament/Student/Pages/CourseRegistration.php`), and per-student by `allocateForDepartment()` below.
- `allocateForDepartment(Department, AcademicSession, ?levelCode)` (static) — loops every student of a department (optionally one level) and calls `allocateCoreCourses()` on each one's submission, skipping any that aren't editable. Backs the HOD's bulk "Allocate" action in the Staff panel (`app/Filament/Staff/Resources/Students/StudentResource.php`'s `makeAllocateAction()` — drafts only, does **not** auto-approve).
- `allocateAndApproveEligibleCourses()` — same, but immediately marks each course (and the whole submission) `approved`, no separate review. Can revisit an already-`approved` submission (only refuses a `submitted` one, awaiting HOD review) — this was a deliberate fix so admins can re-run it safely after adding a new core course.
- `allocateAndApproveForDepartment(Department, AcademicSession, User $approver, ?levelCode)` (static) — the Admin's one-click bulk version, wired to the Departments table's "Allocate & approve courses" action (§7). **Only skips a `submitted` list** — re-running after a new course is added still reaches already-`approved` students and adds just the new course, leaving everything else untouched.
- `addApprovedElective(course, approver)` — attaches one elective, already approved, without disturbing the rest of an already-approved list (used after the initial allocate-and-approve, e.g. from the HOD/Admin side on request).
- `eligibleCourses()` — courses a student may still self-add: own department, or a faculty/school elective open to their department, at their own level or lower (lower = carryover), not already on the list.
- `submit()` / `approve()` / `reject()` — the actual HOD review workflow for a **student-initiated** list (as opposed to the Admin/HOD bulk shortcuts above).
- `pendingRegistrationsFor()` + `bulkApprove()` (static) — the HOD's own bulk-approve of _pending_ (student-submitted, awaiting review) individual registrations, in one DB transaction.

**Resources**: `app/Filament/Resources/CourseRegistrationSubmissions/` (Admin — sees the whole school) and `app/Filament/Staff/Resources/CourseRegistrationSubmissions/` (Staff/HOD — scoped to the HOD's own department only). Both reuse the same drill-down framework (§7) and the same shared trait `app/Filament/Resources/Concerns/ReviewsCourseRegistration.php` for the actual Approve/Reject review page, and the same `Tables/CourseRegistrationSubmissionsTable.php` class (defined once under the Staff namespace, parameterized so links point at the right panel).

**Policy**: `app/Policies/CourseRegistrationSubmissionPolicy.php` — `canReview()` backs view/approve/reject (Admin: own school; HOD: only their own department's students); `bulkApprove(User, Department)` is the separate check behind the Admin Departments-table action (Admin of that school, or the HOD of that exact department).

**Student side**: `app/Filament/Student/Pages/CourseRegistration.php` (a custom Filament page, not a Resource) — "Load my core courses" / "Add courses" / "Submit for approval" while editable; "Print approved courses" (→ `app/Actions/GenerateApprovedCoursesPdf.php`) once approved.

---

## 9. Results & Assessments

- `app/Models/Assessment.php` — one CA/exam record per course+session+title, `source` is `lecturer` or `cbt` (auto-derived: any assessment linked to a `cbt_test_id` is forced `source=cbt` and mirrors the CBT's type). A CBT going `live` (`CbtTest::approve()`) auto-creates its linked Assessment.
- `app/Models/AssessmentResult.php` — one score per assessment+student. `record()` (single) / `recordMany()` (bulk upsert) both require the student's registration to be `approved` and matching the assessment's course/session, and both only write an `AssessmentResultChange` audit row when the score actually changes.
- **Course sheets** (`app/Filament/Staff/Resources/Courses/CourseSheetActions.php`, backed by `app/Actions/{BuildCourseSheet,GenerateCourseSheetPdf,GenerateCourseSheetXlsx}.php`) — attendance/CA sheets for a course's **approved, current-session** registrations only. Visible per `Gate::authorize('generateSheets', $course)` (the assigned Lecturer).
- **Marks import/export** (`app/Actions/{GenerateMarksSheetXlsx,ImportAssessmentMarks,InvalidMarksSheet}.php`) — the exported `.xlsx` is **hidden-signed** (a token embedded in the file) so a re-uploaded file is checked against that signature (right course/session/assessment-type) before any row is trusted; every row must still reference the exact student it was generated for and that student must still be registered, or the **whole file** is rejected via `InvalidMarksSheet` (nothing partially imports). Visible per `Gate::authorize('recordResults', [$course, $type])` — CA is the teaching Lecturer, Exam is the Exam Officer or the course's HOD.
- **CBT score sheets** (`app/Actions/{BuildCbtScoreSheet,GenerateCbtScoreSheetPdf,GenerateCbtScoreSheetXlsx}.php`, wired in `app/Filament/Staff/Resources/CbtTests/CbtTestActions.php`) — official (never recalculated) scores for students who actually attempted a CBT; requires the CBT to have a linked Assessment.

---

## 10. CBT (Computer-Based Test) system

### 10.1 Lifecycle (`app/Models/CbtTest.php`)

```
draft --submitForReview()--> pending_review --approve()--> live --close()--> closed --reopen()--> live
  \_______________________submitAndApprove() (Admin only)_______________/
```

- `submitForReview()` (Lecturer or Admin, draft only) — validates via `readinessProblems()` (every question well-formed: MCQ ≥2 options with exactly one correct, true/false exactly 2 options, every question ≥1 mark; plus a title unique for the course+session, shared with `Assessment` titles).
- `approve()` (Exam Officer or Admin, pending_review only) — creates the linked `Assessment`, wrapped in a cache lock (`whileGoingLive()`) so two simultaneous approvals of the same CBT can't race.
- `submitAndApprove()` (**Admin only**, draft only) — a one-click shortcut added to reduce Admin clicks: just calls `submitForReview()` then `approve()` back to back, so the event history (`CbtTestEvent` rows: `submitted` → `approved` → `live`) is identical to the two-step path. Gated by `CbtTestPolicy::submitAndApprove()`. Wired next to the normal "Submit for review" button on both `Tables/CbtTestsTable.php` and `Pages/ViewCbtTest.php`.
- `returnToLecturer()`, `close()` (finalizes in-progress attempts + the Assessment), `reopen()` (closed→live, clears `ends_at`, requires the session still be current) — see `app/Policies/CbtTestPolicy.php` for exactly who/when.
- Scheduling fields: `starts_at`/`ends_at` — **12-hour AM/PM picker** in the form (`app/Filament/Staff/Resources/CbtTests/Schemas/CbtTestForm.php`; deliberately not 24-hour, after admins mistyped PM times as AM with no way to notice). `sync_grace_seconds` (default 90) — how long after `ends_at` an offline-queued answer is still accepted.
- **Timezone**: `config('app.timezone')` is `Africa/Lagos` (every school is Nigerian) — this affects every `now()`/date comparison in the app, not just CBTs; see §13.

### 10.2 Taking an attempt — backend (`app/Actions/Cbt/*`)

- `StartCbtAttempt.php` — the only place an attempt is created. Enforces eligibility (`CbtTest::scopeAvailableTo()`: live + student's school + an approved registration for the course), the `starts_at`/`ends_at` window, and computes the server-side `expires_at` deadline (never later than the CBT's own `ends_at`). The `starts_at`/`ends_at` check is a hard server-side gate, not just a disabled button — it cannot be bypassed from the browser.
- `BuildCbtPaper.php` — builds the question/answer payload sent to the browser field by field, so correct-answer flags can never leak; if the CBT shuffles, the order is derived from the attempt's own seed, so a refresh shows the same order.
- `CbtAttemptGuard.php` — decides whether a request is inside the normal open window or the short post-deadline sync grace.
- `SaveCbtAnswers.php` — batched answer upserts (unique DB constraint means retries never duplicate).
- `RecordCbtAttemptEvents.php` — records what the browser reports (tab-hidden, page-hide, window-blur, offline/online, sync-failed) and works out the violation count from stored events (never trusts the browser's own count); auto-submits the attempt once the CBT's violation limit is reached.
- `SubmitCbtAttempt.php` — finalizes an attempt (student- or system-initiated).
- `FinalizeExpiredCbtAttempts.php` — backs the scheduled command `cbt:finalize-expired`, registered `everyMinute()->withoutOverlapping()` in `routes/console.php`, so an attempt whose time ran out gets auto-submitted even if the student never comes back to the tab.
- `ManageAttemptSession.php` — single-writer-per-attempt enforcement via `session_token` + `last_heartbeat_at` on `cbt_attempts`; a second tab/device trying to take over is detected via a stale-heartbeat check.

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
| Change the CBT drill-down (Staff panel) specifically                                                          | `app/Filament/Staff/Resources/CbtTests/{CbtDrillDown.php,Pages/*}.php` — **separate** from the above, do not assume a shared fix                                                                              |
| Change who can approve/close/reopen a CBT, or add a new CBT status transition                                 | `app/Models/CbtTest.php` + `app/Policies/CbtTestPolicy.php` + `app/Filament/Staff/Resources/CbtTests/CbtTestActions.php`                                                                                      |
| Debug why a student can/can't start a CBT                                                                     | `app/Actions/Cbt/StartCbtAttempt.php` (server-side gate) and `app/Http/Controllers/Student/CbtController.php::card()` (frontend `status`/`can_start`)                                                         |
| Debug the CBT answer-sync/offline behavior                                                                    | `resources/js/lib/cbt/{sync-engine,attempt-controller,event-queue}.ts` + `app/Actions/Cbt/{SaveCbtAnswers,ManageAttemptSession}.php`                                                                          |
| Change course-registration allocation/approval rules                                                          | `app/Models/CourseRegistrationSubmission.php` (this is where nearly all the logic lives)                                                                                                                      |
| Change who can review/approve a department's or HOD's course registrations                                    | `app/Policies/CourseRegistrationSubmissionPolicy.php` + the two `CourseRegistrationSubmissionResource.php` (Admin and Staff)                                                                                  |
| Change a marks/attendance sheet's PDF or Excel layout                                                         | `app/Actions/{BuildCourseSheet,GenerateCourseSheet*,BuildCbtScoreSheet,GenerateCbtScoreSheet*,GenerateApprovedCoursesPdf,GenerateStudentListPdf}.php` and the corresponding `resources/views/pdf/*.blade.php` |
| Change who's allowed into which panel, or add a new role                                                      | `User`/`Student::canAccessPanel()` (roles), `database/seeders/RolePermissionSeeder.php` (permission grants) — **not** `ResolvePanelAccess`/`SharedLoginResponse`                                              |
| Change the login flow itself (not who can log in)                                                             | `app/Actions/Fortify/AttemptToAuthenticateAnyAccount.php`, `app/Http/Responses/SharedLoginResponse.php`, `app/Providers/FortifyServiceProvider.php`                                                           |
| Add a brand-new Filament resource                                                                             | Remember to (1) add `getEloquentQuery()` school-scoping, (2) write a Policy, (3) add it to the right panel's `discoverResources()` path — none of this is automatic                                           |
| Add a new React/Inertia page outside CBT                                                                      | Add the `.tsx` under `resources/js/pages/`, a matching `Inertia::render()` call in a controller, and check `app.tsx`'s `layout()` switch picks the right layout                                               |
| Diagnose "it works but no notification/toast shows" in production                                             | Check `SESSION_DRIVER` on the Cloud environment first (§13) before assuming the action itself is broken                                                                                                       |
| Diagnose a migration that passed locally but failed on deploy                                                 | Check for MySQL-vs-SQLite divergence: dropped/added indexes needed by a foreign key, or enum/check constraints (§4.2, §13)                                                                                    |
