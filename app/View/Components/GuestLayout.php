<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class GuestLayout extends Component
{
    /** $brand false: the page shows the logo itself (the landing page centres it with the login box). */
    public function __construct(public bool $brand = true) {}

    public function render(): View
    {
        return view('layouts.guest');
    }
}
