<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\Concerns\HasApiResponses;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests, HasApiResponses;
}
