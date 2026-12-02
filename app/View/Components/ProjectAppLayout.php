<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class ProjectAppLayout extends Component
{
    public function __construct(public bool $mobileNavigation = true) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('layouts.project_app');
    }
}
