<x-filament-panels::page>
    @php($live = $this->getLiveCbts())
    @php($pending = $this->getPendingCbts())

    @if ($live->isNotEmpty() && $pending->isNotEmpty())
        <x-filament::section>
            <strong>Only one CBT can be live at a time.</strong>
            {{ $live->count() === 1 ? 'A CBT is live now' : $live->count().' CBTs are live now' }}:
            @foreach ($live as $liveCbt)
                <a href="{{ $this->urlFor($liveCbt) }}" style="font-weight: 600; text-decoration: underline;">{{ $liveCbt->title }} ({{ $liveCbt->course->code }})</a>@if (! $loop->last), @endif
            @endforeach.
            Close it before approving any of the pending CBTs below.
        </x-filament::section>
    @endif

    @foreach ([
        ['heading' => 'Pending CBTs', 'note' => 'Submitted by lecturers and waiting for your approval.', 'cbts' => $pending, 'pending' => true, 'empty' => 'Nothing is waiting for review.'],
        ['heading' => 'Live CBTs', 'note' => 'Open now. Open one to close it.', 'cbts' => $live, 'pending' => false, 'empty' => 'No CBT is live right now.'],
    ] as $section)
        <x-filament::section :heading="$section['heading'].' ('.$section['cbts']->count().')'" :description="$section['note']">
            @if ($section['cbts']->isEmpty())
                <p style="opacity: 0.7;">{{ $section['empty'] }}</p>
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr)); gap: 1rem;">
                    @foreach ($section['cbts'] as $cbt)
                        <a href="{{ $this->urlFor($cbt) }}" style="display: block; text-decoration: none; color: inherit;">
                            <x-filament::section compact>
                                <div style="display: flex; justify-content: space-between; gap: 0.5rem; align-items: start;">
                                    <div style="font-weight: 700;">{{ $cbt->title }}</div>
                                    <x-filament::badge :color="$cbt->type === 'exam' ? 'danger' : 'info'">
                                        {{ $cbt->type === 'exam' ? 'Exam' : 'Test / CA' }}
                                    </x-filament::badge>
                                </div>

                                <div style="margin-top: 0.25rem;">{{ $cbt->course->code }} — {{ $cbt->course->title }}</div>
                                <div style="font-size: 0.875rem; opacity: 0.8;">
                                    {{ $cbt->course->department?->name ?? 'Shared elective' }} · {{ $this->levelName($cbt->course->level_code) }}
                                </div>

                                <div style="margin-top: 0.5rem; font-size: 0.875rem;">
                                    @if ($cbt->starts_at || $cbt->ends_at)
                                        @if ($cbt->starts_at) Opens: {{ $cbt->starts_at->format('j M Y, H:i') }} @endif
                                        @if ($cbt->starts_at && $cbt->ends_at) <br> @endif
                                        @if ($cbt->ends_at) Closes: {{ $cbt->ends_at->format('j M Y, H:i') }} @endif
                                    @else
                                        No fixed opening or closing time
                                    @endif
                                    <br>{{ $cbt->duration_minutes }} min · {{ $cbt->questions_count }} {{ \Illuminate\Support\Str::plural('question', $cbt->questions_count) }}
                                </div>

                                <div style="margin-top: 0.5rem; display: flex; justify-content: space-between; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                                    <span style="font-size: 0.875rem;">
                                        @if ($section['pending'])
                                            Submitted by <strong>{{ $cbt->createdBy?->name ?? 'a lecturer' }}</strong>, {{ $cbt->updated_at->diffForHumans() }}
                                        @else
                                            Approved {{ $cbt->validated_at?->diffForHumans() ?? '' }}
                                        @endif
                                    </span>
                                    <x-filament::badge :color="$section['pending'] ? 'warning' : 'success'">
                                        {{ $section['pending'] ? 'Waiting for review' : 'Live' }}
                                    </x-filament::badge>
                                </div>

                                <div style="margin-top: 0.5rem; font-size: 0.875rem; font-weight: 600;">
                                    {{ $section['pending'] ? 'Open to review, approve or return →' : 'Open to view or close →' }}
                                </div>
                            </x-filament::section>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
