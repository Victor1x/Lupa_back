<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\RealizarLoginAction;
use App\DTOs\Auth\CredenciaisData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\TokenResource;

final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, RealizarLoginAction $action): TokenResource
    {
        return new TokenResource($action->execute(CredenciaisData::fromRequest($request)));
    }
}
