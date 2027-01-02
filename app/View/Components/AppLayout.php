<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * Set by resources/views/errors/{404,403,500}.blade.php (the only
     * callers that pass it) so components/header.blade.php can append it to
     * the breadcrumb trail - the route being rendered for is whatever
     * legitimately matched (or the realm-scoped 404 catch-all), so its own
     * breadcrumb has no way to know an error is actually being shown.
     */
    public function __construct(public ?int $errorCode = null) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app', [
            'title' => 'StuMV',
            'errorCode' => $this->errorCode,
        ]);
    }
}
