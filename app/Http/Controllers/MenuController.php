<?php

namespace App\Http\Controllers;

use App\Support\MenuCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MenuController extends Controller
{
    public function __invoke(Request $request, MenuCatalog $catalog): Response
    {
        return Inertia::render('menu', $catalog->forCustomer($request->user()));
    }
}
