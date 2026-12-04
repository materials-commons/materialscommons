@if(count($activitySelections) + count($processAttrs) + count($sampleAttrs) === 0)
    <p class="text-muted mb-0">No criteria selected yet.</p>
@else
    @if(count($activitySelections))
        <h6>Processes</h6>
        <ul>
            @foreach($activitySelections as $entry)
                <li>{{ ($entry['name'] ?? '') ?: 'Select a process' }} — {{ ($entry['choice'] ?? '') === 'yes' ? 'included' : (($entry['choice'] ?? '') === 'no' ? 'excluded' : 'select a match') }}</li>
            @endforeach
        </ul>
    @endif
    @foreach(['Process attributes' => $processAttrs, 'Sample attributes' => $sampleAttrs] as $title => $entries)
        @if(count($entries))
            <h6>{{ $title }}</h6>
            <ul>
                @foreach($entries as $entry)
                    <li>{{ ($entry['name'] ?? '') ?: 'Select an attribute' }} {{ ($entry['operator'] ?? '') ?: '(select operator)' }} {{ filled($entry['value'] ?? null) ? $entry['value'] : '(enter value)' }}</li>
                @endforeach
            </ul>
        @endif
    @endforeach
@endif