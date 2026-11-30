<?php

namespace App\Http\Controllers;

use App\Services\FuzzyMamdaniService;
use Illuminate\Http\Request;

class AnalisaKualitasController extends InferensiFuzzyController
{
    public function index(Request $request, FuzzyMamdaniService $fuzzy)
    {
        return parent::index($request, $fuzzy);
    }
}
