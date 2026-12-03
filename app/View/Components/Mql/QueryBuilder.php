<?php

namespace App\View\Components\Mql;

use App\Traits\Entities\EntityAndAttributeQueries;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class QueryBuilder extends Component
{
    use EntityAndAttributeQueries;

    public $category;
    public $activities;
    public $project;
    public $processAttributes;
    public $sampleAttributes;
    public $processAttributeDetails;
    public $sampleAttributeDetails;

    public function __construct($category, $activities, $project)
    {
        $this->category = $category;
        $this->activities = $activities;
        $this->project = $project;
    }

    public function render(): View|Closure|string
    {
        $this->processAttributes = $this->getProcessAttributes($this->project->id);
        $this->sampleAttributes = $this->getSampleAttributes($this->project->id);
        $this->processAttributeDetails = $this->getProcessAttrDetails($this->project->id);
        $this->sampleAttributeDetails = $this->getSampleAttrDetails($this->project->id);
        return view('components.mql.query-builder');
    }
}
