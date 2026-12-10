@php use Carbon\Carbon; @endphp
<div class="card border-0 shadow-sm mb-3" wire:poll.3s="refreshSummary">
    <div class="card-body p-3 background-white">
        <h6 class="card-title text-muted"><i class="fas fa-magic me-1"></i>AI Project Summary</h6>
        <p class="small text-muted">Generated from selected project metadata, not file contents. At most eight recent
            records per section and 500 characters per field are included. AI summaries may be incomplete or inaccurate;
            verify important details.</p>

        @if(!$enabled)
            <p class="text-muted mb-0">AI project summaries are currently disabled.</p>
        @else
            <button type="button" class="btn btn-sm btn-outline-primary" wire:click="generate"
                    wire:loading.attr="disabled" wire:target="generate" @disabled($active)>
                {{ $summary || $error ? 'Generate again' : 'Generate summary' }}
            </button>
            <span wire:loading wire:target="generate" role="status" class="text-muted ms-2">Requesting summary...</span>
        @endif

        <div aria-live="polite">
            @if($active)
                <p class="text-muted mt-3 mb-0" role="status">
                    @switch($stage)
                        @case('queued') Summary queued. @break
                        @case('building') Gathering project metadata... @break
                        @case('generating') Generating summary... @break
                    @endswitch
                </p>
                @if($stageStartedAt)
                    <p class="small text-muted mb-0">Current stage started
                        <time
                            datetime="{{ $stageStartedAt }}">{{ Carbon::parse($stageStartedAt)->diffForHumans() }}</time>
                        .
                    </p>
                @endif
                @if($stage === 'generating')
                    @if($progressAt)
                        <p class="small text-muted mb-0">Model output received: {{ number_format($progressBytes) }}
                            bytes. Last output
                            <time datetime="{{ $progressAt }}">{{ Carbon::parse($progressAt)->diffForHumans() }}</time>
                            .
                        </p>
                    @else
                        <p class="small text-muted mb-0">Waiting for the first model output; loading the model and
                            processing metadata may take time.</p>
                    @endif
                @endif
                <p class="small text-muted mb-0">No recent update does not necessarily mean the job has stopped. If it
                    is stuck, retrying starts a new request; the old work may still be running.</p>
                @if($enabled)
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" wire:click="retry"
                            wire:confirm="Start a new request? The current job may still be running."
                            wire:loading.attr="disabled" wire:target="retry">Retry request
                    </button>
                @endif
            @elseif($stage === 'failed')
                <p class="text-danger mt-3 mb-0">
                    @switch($error)
                        @case('empty') No project description or research metadata is available to summarize. @break
                        @case('timeout') The summary request timed out. Please try again. @break
                        @case('invalid') The summary could not be generated from the available data or the model
                        response. Please try again. @break
                        @case('unauthorized') The summary request no longer has access to this project. @break
                        @default The summary service is unavailable. Please try again.
                    @endswitch
                </p>
            @endif

            @if($summary)
                @if($active || $stage === 'failed')
                    <p class="small text-muted mt-3 mb-0">Showing the last successful summary.</p>
                @endif
                <div class="mt-3" style="white-space: pre-wrap;">{{ $summary }}</div>
                @if($truncated)
                    <p class="small text-muted mt-2">Some source records or text were omitted or shortened due to size
                        limits.</p>
                @endif
                <div class="small mt-3">Explore project sections:
                    @foreach($navigation as $label => $url)
                        <a class="me-2" href="{{ $url }}">{{ ucfirst($label) }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
