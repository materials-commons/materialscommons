<?php

namespace App\Services;

use RuntimeException;

class ProjectSummaryModelException extends RuntimeException
{
    public function __construct(public readonly string $category)
    {
        parent::__construct('Project summary model: '.$category);
    }
}