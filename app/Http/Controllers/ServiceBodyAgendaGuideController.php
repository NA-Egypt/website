<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ServiceBodyAgendaGuideController extends Controller
{
    /**
     * Display the Service Body (Areas & Forums) Agendas Guide.
     */
    public function index(Request $request)
    {
        return view('guides.service-body-agendas');
    }
}
