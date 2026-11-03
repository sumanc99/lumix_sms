<?php

namespace App\Actions;

use App\Models\Level;
use App\Models\LevelProgrammeTypeChange;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Sets a level's programme type from the admin screens. Filling in an empty
 * type is always allowed; replacing one is refused while the level is in use
 * (only the console command can do that, with --force). Every change is
 * written to level_programme_type_changes and the log.
 */
class ChangeLevelProgrammeType
{
    /**
     * @throws InvalidArgumentException when the programme type is unknown
     * @throws DomainException when the level is in use and already has another type
     */
    public function handle(Level $level, string $programmeType, User $user): void
    {
        if (! array_key_exists($programmeType, Level::PROGRAMME_TYPES)) {
            throw new InvalidArgumentException("Unknown programme type: {$programmeType}.");
        }

        DB::transaction(function () use ($level, $programmeType, $user): void {
            Level::query()->whereKey($level->id)->lockForUpdate()->first();
            $level->refresh();

            $old = $level->programme_type;

            if ($old === $programmeType) {
                return;
            }

            if (! $level->canChangeProgrammeTypeTo($programmeType)) {
                throw new DomainException(Level::PROGRAMME_TYPE_IN_USE_MESSAGE);
            }

            $level->programme_type = $programmeType;
            $level->save();

            LevelProgrammeTypeChange::create([
                'school_id' => $level->school_id,
                'level_id' => $level->id,
                'level_code' => $level->code,
                'old_programme_type' => $old,
                'new_programme_type' => $programmeType,
                'source' => LevelProgrammeTypeChange::SOURCE_ADMIN,
                'changed_by' => $user->name,
                'user_id' => $user->id,
                'changed_at' => now(),
            ]);

            Log::info('Level programme type changed', [
                'school_id' => $level->school_id,
                'level_id' => $level->id,
                'level_code' => $level->code,
                'old' => $old,
                'new' => $programmeType,
                'changed_by' => $user->name,
                'user_id' => $user->id,
                'source' => LevelProgrammeTypeChange::SOURCE_ADMIN,
            ]);
        });
    }
}
