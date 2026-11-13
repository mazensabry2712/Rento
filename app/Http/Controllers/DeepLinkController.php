<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DeepLinkController extends Controller
{
    public function property(int $id): View
    {
        return view('deep-link.property', ['id' => $id]);
    }
}
