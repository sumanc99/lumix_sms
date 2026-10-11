<x-filament-panels::page>
    @php($sessions = $this->getSessions())

    @if ($sessions->isEmpty())
        <x-filament::section>
            There is no open academic session yet. Check back once your school opens registration.
        </x-filament::section>
    @else
        @php($levelNames = $this->getLevelNames())

        <div style="display: grid; gap: 1.5rem;">
            @foreach ($sessions as $session)
                @php($submission = $this->getSubmissionFor($session))
                @php($registrations = $submission->registrations()->with('course')->get())
                @php($arguments = ['sessionId' => $session->id])

                <div>
                    <x-filament::section>
                        <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; align-items: center;">
                            <div>
                                <div style="font-weight: 700; font-size: 1.05rem;">{{ $session->semester ? ucfirst($session->semester).' Semester' : $session->name }}</div>
                                <div style="font-size: 0.875rem; opacity: 0.8;">
                                    {{ $session->name }} &middot; Your level: {{ $levelNames[$this->getStudent()->level] ?? 'not set' }}
                                </div>
                            </div>
                            <x-filament::badge :color="match ($submission->status) { 'approved' => 'success', 'rejected' => 'danger', 'submitted' => 'warning', default => 'gray' }">
                                {{ match ($submission->status) { 'draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Sent back' } }}
                            </x-filament::badge>
                        </div>

                        @if ($submission->status === 'rejected' && $submission->rejection_reason)
                            <p style="margin-top: 0.75rem;"><strong>The school said:</strong> {{ $submission->rejection_reason }}</p>
                        @endif

                        @if ($submission->isEditable())
                            <div style="margin-top: 1rem; display: flex; gap: 0.5rem; flex-wrap: wrap;">
                                <x-filament::button color="gray" size="sm" wire:click="mountAction('loadCoreCourses', {{ \Illuminate\Support\Js::from($arguments) }})">
                                    Load my core courses
                                </x-filament::button>
                                <x-filament::button color="gray" size="sm" wire:click="mountAction('addCourses', {{ \Illuminate\Support\Js::from($arguments) }})">
                                    Add courses
                                </x-filament::button>
                                @if ($registrations->isNotEmpty())
                                    <x-filament::button size="sm" wire:click="mountAction('submitList', {{ \Illuminate\Support\Js::from($arguments) }})">
                                        Submit for approval
                                    </x-filament::button>
                                @endif
                            </div>
                        @endif
                    </x-filament::section>

                    @if ($registrations->isEmpty())
                        <x-filament::section>
                            This semester's list is empty. Use "Load my core courses" to add the compulsory courses for your level, then add any others you need.
                        </x-filament::section>
                    @else
                        <div style="display: grid; gap: 0.5rem; margin-top: 0.5rem;">
                            @foreach ($registrations as $registration)
                                <x-filament::section compact wire:key="registration-{{ $registration->id }}">
                                    <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; align-items: center;">
                                        <div>
                                            <div style="font-weight: 700;">{{ $registration->course->code }}</div>
                                            <div>{{ $registration->course->title }}</div>
                                        </div>
                                        <div style="display: flex; gap: 0.75rem; align-items: center;">
                                            <div style="text-align: right;">
                                                <div>{{ $registration->course->credit_units }} {{ \Illuminate\Support\Str::plural('unit', $registration->course->credit_units) }}</div>
                                                <div style="font-size: 0.875rem; opacity: 0.8;">
                                                    {{ $registration->is_carryover ? 'Carryover ('.($levelNames[$registration->course_level_code] ?? $registration->course_level_code).')' : ($registration->course->is_elective ? 'Elective' : 'Core') }}
                                                    @if ($registration->status === 'approved' && $submission->status !== 'approved') · <strong>Approved</strong> @endif
                                                </div>
                                            </div>
                                            @if ($submission->isEditable() && $registration->source === 'self')
                                                <x-filament::button
                                                    color="danger"
                                                    size="sm"
                                                    outlined
                                                    wire:click="removeRegistration({{ $registration->id }})"
                                                    wire:confirm="Remove this course from your list?"
                                                >
                                                    Remove
                                                </x-filament::button>
                                            @endif
                                        </div>
                                    </div>
                                </x-filament::section>
                            @endforeach
                        </div>

                        <p style="font-weight: 600; margin-top: 0.5rem;">
                            Total: {{ $registrations->sum(fn ($registration) => $registration->course->credit_units) }} units
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
