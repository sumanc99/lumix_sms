<?php

namespace App\Actions\Results;

use App\Models\SchoolResultSetting;
use App\Models\SchoolResultSettingChange;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves a school's results workflow settings and records every setting that
 * changed. The Admin can always finalize and reopen, so a school is never
 * left with nobody able to; only the Exam Officer can be taken off.
 */
class UpdateSchoolResultSettings
{
    /**
     * @param  array{finalize_roles?: array<int, string>, reopen_roles?: array<int, string>, warn_same_person?: bool, allow_self_approved_fail_to_pass?: bool}  $data
     *
     * @throws InvalidArgumentException when a role list leaves out the Admin or names an unknown role
     */
    public function handle(int $schoolId, array $data, User $user): SchoolResultSetting
    {
        $allowed = [UserRole::Admin->value, UserRole::ExamOfficer->value];
        $values = [];

        foreach (['finalize_roles' => 'finalize', 'reopen_roles' => 'reopen'] as $key => $step) {
            $roles = array_values(array_unique(array_map('strval', $data[$key] ?? [])));

            if (array_diff($roles, $allowed) !== []) {
                throw new InvalidArgumentException("Only the Admin and the Exam Officer can be allowed to {$step} results.");
            }

            if (! in_array(UserRole::Admin->value, $roles, true)) {
                throw new InvalidArgumentException("The Admin must always be able to {$step} results.");
            }

            // stored in a fixed order, so the same choice is never recorded as a change
            $values[$key] = array_values(array_intersect($allowed, $roles));
        }

        $values['warn_same_person'] = (bool) ($data['warn_same_person'] ?? false);
        $values['allow_self_approved_fail_to_pass'] = (bool) ($data['allow_self_approved_fail_to_pass'] ?? false);

        return DB::transaction(function () use ($schoolId, $values, $user): SchoolResultSetting {
            $settings = SchoolResultSetting::query()->where('school_id', $schoolId)->lockForUpdate()->first()
                ?? new SchoolResultSetting(['school_id' => $schoolId, ...SchoolResultSetting::DEFAULTS]);
            $now = now();

            foreach ($values as $setting => $value) {
                $old = $settings->exists ? $settings->getAttribute($setting) : null;

                if ($settings->exists && $old === $value) {
                    continue;
                }

                if (! $settings->exists && $value === SchoolResultSetting::DEFAULTS[$setting]) {
                    continue;
                }

                SchoolResultSettingChange::create([
                    'school_id' => $schoolId,
                    'setting' => $setting,
                    'old_value' => $settings->exists ? $old : SchoolResultSetting::DEFAULTS[$setting],
                    'new_value' => $value,
                    'changed_by' => $user->name,
                    'user_id' => $user->id,
                    'changed_at' => $now,
                ]);
            }

            $settings->fill($values)->save();

            return $settings;
        });
    }
}
