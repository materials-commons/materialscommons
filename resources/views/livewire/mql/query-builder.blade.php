<div x-on:mql-query-saved.window="window.Modal.getInstance(document.getElementById('mql-save-query-dialog'))?.hide()">
    @if(!$showBuilder)
        <button type="button" class="btn btn-link p-0" wire:click="$set('showBuilder', true)">Open Query Builder</button>
        <p>Query for matching samples by process type and attributes.</p>
    @else
        <h4>Query Builder <button type="button" class="btn btn-link" wire:click="$set('showBuilder', false)">close</button></h4>
        <label for="mql-builder-preview" class="form-label">Current Query</label>
        <textarea id="mql-builder-preview" class="form-control mb-3" rows="4" readonly>{{ $query }}</textarea>
        <div class="mb-3">
            <button type="button" class="btn btn-link p-0" wire:click="$toggle('showSavedQueries')">Saved Queries</button>
            <a class="btn btn-danger" href="{{ route('projects.entities.index', ['project' => $project->id, 'category' => $category]) }}">Reset</a>
            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#mql-save-query-dialog">Save</button>
            <button type="submit" form="mql-selection" class="btn btn-success">Run</button>
        </div>
        @if($showSavedQueries)
            <table class="table table-hover">
                <thead><tr><th>Name</th><th>Description</th><th>Query</th><th></th></tr></thead>
                <tbody>
                @foreach($queries as $savedQuery)
                    <tr><td>{{ $savedQuery->name }}</td><td>{{ $savedQuery->description }}</td><td>{{ $savedQuery->queryText() }}</td>
                        <td><a class="btn btn-success" href="{{ route('projects.mql.run', [$project, $savedQuery]) }}">Run</a></td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
        <form id="mql-selection" action="{{ route('projects.entities.mql.run', [$project]) }}" method="POST" onsubmit="if (!this.querySelector('.mql-process-name, .mql-criterion-name')) { alert('Add at least one criterion before running.'); return false; } if (this.querySelectorAll('.mql-process-name').length !== this.querySelectorAll('.mql-process-match').length || this.querySelectorAll('.mql-criterion-name').length !== this.querySelectorAll('.mql-criterion-operator').length) { alert('Complete every criterion before running.'); return false; }">
            @csrf
            <input type="hidden" name="category" value="{{ $category }}">
            <h4>Processes</h4>
            @foreach($activitySelections as $index => $entry)
                <div class="row g-2 mb-2" wire:key="activity-{{ $index }}" x-data="{ name: @js($entry['name'] ?? ''), choice: @js($entry['choice'] ?? '') }">
                    <div class="col-md-5"><select class="form-select mql-process-name" aria-label="Process name" required wire:model.live="activitySelections.{{ $index }}.name" x-model="name">
                        <option value="">Select process</option>
                        @foreach($activityNames as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach
                    </select></div>
                    @if(!empty($entry['name']))
                        <div class="col-md-3"><select class="form-select mql-process-match" aria-label="Process match" required wire:model.live="activitySelections.{{ $index }}.choice" x-model="choice">
                            <option value="">Select match</option><option value="yes">Yes</option><option value="no">No</option>
                        </select></div>
                    @endif
                    <input type="hidden" name="activities[]" :value="choice === 'no' ? '!' + name : name">
                    <div class="col-md-2"><button type="button" class="btn btn-outline-danger" wire:click="removeActivity({{ $index }})">Remove</button></div>
                </div>
            @endforeach
            <button type="button" class="btn btn-outline-primary" wire:click="addActivity">Add process</button>
            @foreach(['process' => ['Process Attributes', $processNames, 'processAttrs', 'process_attrs', $processDetails], 'sample' => ['Sample Attributes', $sampleNames, 'sampleAttrs', 'sample_attrs', $sampleDetails]] as $type => [$title, $names, $property, $formName, $details])
                <h4 class="mt-3">{{ $title }}</h4>
                @foreach($$property as $index => $entry)
                    <div class="row g-2 mb-2" wire:key="{{ $type }}-criterion-{{ $index }}">
                        <div class="col-md-4"><select class="form-select mql-criterion-name" required aria-label="{{ $title }} name" name="{{ $formName }}[{{ $index }}][name]" wire:model.live="{{ $property }}.{{ $index }}.name">
                            <option value="">Select attribute</option>
                            @if(($entry['name'] ?? '') && !in_array($entry['name'], $names))<option value="{{ $entry['name'] }}">{{ $entry['name'] }}</option>@endif
                            @foreach($names as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach
                        </select></div>
                        @if(!empty($entry['name']))
                        <div class="col-md-2"><select class="form-select mql-criterion-operator" required aria-label="Operator" name="{{ $formName }}[{{ $index }}][operator]" wire:model.live="{{ $property }}.{{ $index }}.operator">
                            <option value="">Select operator</option>
                            @foreach(['=', '>', '>=', '<', '<=', '<>'] as $operator)<option value="{{ $operator }}">{{ $operator }}</option>@endforeach
                        </select></div>
                        <div class="col-md-4"><input class="form-control" required pattern=".*\S.*" title="Enter a non-blank value" aria-label="Value" placeholder="Value..." name="{{ $formName }}[{{ $index }}][value]" wire:model.live.debounce.300ms="{{ $property }}.{{ $index }}.value"></div>
                        <div class="col-12"><button type="button" class="btn btn-link p-0" wire:click="toggleDetails('{{ $property }}', {{ $index }})" aria-expanded="{{ ($openDetails[$property][$index] ?? null) === $entry['name'] ? 'true' : 'false' }}" aria-controls="mql-details-{{ $type }}-{{ $index }}">Attribute details</button>
                            @if(isset($details[$entry['name']]))
                                — {{ $details[$entry['name']]['count'] }} unique values
                                @if($details[$entry['name']]['min'] != 0 || $details[$entry['name']]['max'] != 0)
                                    (range: {{ $details[$entry['name']]['min'] }}–{{ $details[$entry['name']]['max'] }})
                                @endif
                            @endif
                            @if(($openDetails[$property][$index] ?? null) === $entry['name'])
                                <div id="mql-details-{{ $type }}-{{ $index }}">
                                    <button type="button" class="btn btn-link p-0" wire:click="toggleDetails('{{ $property }}', {{ $index }})">Close details</button>
                                    @include('partials.attributes._show-details', array_merge($this->attributeDetails($property, $entry['name']), [
                                        'name' => $entry['name'],
                                        'inline' => true,
                                    ]))
                                </div>
                            @endif
                        </div>
                        @endif
                        <div class="col-md-2"><button type="button" class="btn btn-outline-danger" wire:click="removeCriterion('{{ $property }}', {{ $index }})">Remove</button></div>
                    </div>
                @endforeach
                <button type="button" class="btn btn-outline-primary" wire:click="addCriterion('{{ $property }}')">Add {{ $type }} criterion</button>
            @endforeach
        </form>
        <hr>
        <h4>Available data</h4>
        <p>{{ count($activityNames) }} process types, {{ count($processNames) }} process attributes, {{ count($sampleNames) }} sample attributes</p>
        <p>Select a process or attribute above to see its options and details.</p>
        <div class="modal fade" tabindex="-1" id="mql-save-query-dialog" wire:ignore.self>
            <div class="modal-dialog"><div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Save Query</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <form wire:submit="saveQuery">
                    <div class="modal-body">
                        <label class="form-label">Query</label><textarea class="form-control" rows="4" readonly>{{ $query }}</textarea>
                        <label for="mql-save-name" class="form-label">Name</label><input id="mql-save-name" class="form-control" wire:model="saveName" required maxlength="32">
                        @error('saveName') <div class="text-danger">{{ $message }}</div> @enderror
                        <label for="mql-save-description" class="form-label">Description</label><textarea id="mql-save-description" class="form-control" wire:model="saveDescription" maxlength="2048"></textarea>
                        @if($errors->has('activitySelections.*') || $errors->has('processAttrs.*') || $errors->has('sampleAttrs.*'))<div class="text-danger">Complete every criterion before saving.</div>@endif
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
                </form>
            </div></div>
        </div>
    @endif
</div>
