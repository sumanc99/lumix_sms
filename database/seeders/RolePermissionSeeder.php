<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Gives each role the permissions its work needs. Permissions are only ever
 * added, never taken away, so grants made by hand in the Lumix panel survive.
 *
 * Roles that do not appear here need none:
 *  - Lecturer: access comes from the courses they are assigned to teach.
 *  - Student: has its own panel and its own scope.
 *
 * What each permission unlocks:
 *  - view_courses: an HOD sees their department's courses (and faculty and
 *    school-wide electives open to it); an Exam Officer sees the school's courses.
 *  - assign_courses: an HOD assigns lecturers to their own department's courses.
 *  - manage_students: an HOD (own department) or Exam Officer (own school) may
 *    add, edit and delete student records, on top of viewing them.
 *  - manage_schools: schools are managed by the Super Admin only.
 *
 * The Admin already manages courses and students for their school through the
 * role itself; the two course permissions it holds are kept as they were.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * @var array<string, array<int, string>>
     */
    public const GRANTS = [
        'Super Admin' => ['manage_schools', 'manage_students', 'view_courses', 'assign_courses'],
        'Admin' => ['view_courses', 'assign_courses'],
        'HOD' => ['view_courses', 'assign_courses', 'manage_students'],
        'Exam Officer' => ['view_courses', 'manage_students'],
    ];

    public function run(): void
    {
        // roles that hold no permission still have to exist so they can be assigned
        foreach (['Lecturer', 'Student'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        foreach (self::GRANTS as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName]);

            $role->permissions()->syncWithoutDetaching(
                collect($permissions)->map(fn (string $name): int => Permission::firstOrCreate(['name' => $name])->id)->all(),
            );
        }
    }
}
