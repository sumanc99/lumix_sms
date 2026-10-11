<x-filament-panels::page>
    @php($submission = $this->getSubmission())
    @php($student = $submission->student)
    @php($registrations = $submission->registrations()->with('course')->get())
    @php($levelNames = \App\Models\Level::optionsForSchool($student->school_id))

    <x-filament::section>
        <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; align-items: center;">
            <div>
                <div style="font-weight: 700;">{{ $student->name }}</div>
                <div style="font-size: 0.875rem; opacity: 0.8;">
                    {{ $student->matric_number }} · {{ $submission->academicSession->name }}
                </div>
            </div>
            <x-filament::badge :color="match ($submission->status) { 'approved' => 'success', 'rejected' => 'danger', 'submitted' => 'warning', default => 'gray' }">
                {{ match ($submission->status) { 'draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Sent back' } }}
            </x-filament::badge>
        </div>

        @if ($submission->status === 'rejected' && $submission->rejection_reason)
            <p style="margin-top: 0.75rem;"><strong>Sent back:</strong> {{ $submission->rejection_reason }}</p>
        @endif
    </x-filament::section>

    <div style="display: grid; gap: 0.5rem;">
        @foreach ($registrations as $registration)
            <x-filament::section compact wire:key="registration-{{ $registration->id }}">
                <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                    <div>
                        <div style="font-weight: 700;">{{ $registration->course->code }}</div>
                        <div>{{ $registration->course->title }}</div>
                    </div>
                    <div style="text-align: right;">
                        <div>
                            {{ $registration->course->credit_units }} {{ \Illuminate\Support\Str::plural('unit', $registration->course->credit_units) }}
                            <x-filament::badge color="gray">{{ ucfirst((string) $registration->course->semester) }}</x-filament::badge>
                        </div>
                        <div style="font-size: 0.875rem; opacity: 0.8;">
                            {{ $registration->is_carryover ? 'Carryover ('.($levelNames[$registration->course_level_code] ?? $registration->course_level_code).')' : ($registration->course->is_elective ? 'Elective' : 'Core') }}
                            @if ($registration->source === 'self') · added by student @endif
                            @if ($registration->status === 'approved' && $submission->status !== 'approved') · <strong>Approved</strong> @endif
                        </div>
                    </div>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    <p style="font-weight: 600;">
        Total: {{ $registrations->sum(fn ($registration) => $registration->course->credit_units) }} units
    </p>
</x-filament-panels::page>
