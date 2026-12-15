{{-- Recurring actie: the rule and its next dates (the date above is the next one) --}}
@if ($actie->isRecurring())
    <div class="flex items-start text-sm leading-5 text-gray-700">
        @svg('antdesign-sync-o', ['class' => 'shrink-0', 'style' => 'width: 20px; height: 20px'])
        &nbsp;
        <div>
            <span class="font-medium">{{ $actie->recurrence_text }}</span>
            @php($nextDates = $actie->upcomingOccurrences(6)->skip(1))
            @if ($nextDates->isNotEmpty())
                <div class="mt-1 text-gray-500">
                    {{ __('acties.next_dates') }}:
                    {{ $nextDates->map(fn ($occurrence) => \Carbon\Carbon::parse($occurrence->start_date)->translatedFormat('j M'))->join(', ') }}
                </div>
            @endif
        </div>
    </div>
@endif
