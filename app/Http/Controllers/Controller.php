<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;

abstract class Controller
{
    // Nécessaire : plusieurs contrôleurs appellent $this->authorize()
    use AuthorizesRequests, ValidatesRequests;
}
