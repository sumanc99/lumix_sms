<x-filament-panels::page>
    <x-filament::section>
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="studentId">
                <option value="">Select a student…</option>
                @foreach ($this->getStudentOptions() as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </x-filament::section>

    @if ($this->studentId)
        @php($student = $this->getSelectedStudent())
        @php($sessions = $this->getSessions())
        @php($electives = $this->getCurrentElectives())

        @if (! $student)
            <x-filament::section>
                That student could not be found.
            </x-filament::section>
        @elseif ($sessions->isEmpty())
            <x-filament::section>
                There is no current academic session yet. Mark one as current first.
            </x-filament::section>
        @else
            <x-filament::section :heading="$student->name">
                <div style="font-size: 0.875rem; opacity: 0.8; margin-bottom: 1rem;">
                    {{ $student->matric_number }} &middot; {{ $sessions->pluck('name')->implode(' · ') }}
                </div>

                @if ($electives->isEmpty())
                    <p>No electives registered for either semester yet.</p>
                @else
                    <div style="display: grid; gap: 0.5rem;">
                        @foreach ($electives as $registration)
                            <x-filament::section compact wire:key="elective-{{ $registration->id }}">
                                {{ $registration->course->code }} — {{ $registration->course->title }}
                                @if ($registration->academicSession->semester)
                                    <span style="opacity: 0.7;">({{ ucfirst($registration->academicSession->semester) }} Semester)</span>
                                @endif
                            </x-filament::section>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
