<?php

use Illuminate\Support\Facades\{Http, Validator};
use Illuminate\Validation\Rules\Password;

it('fora de produção não consulta o Have I Been Pwned', function () {
    Http::fake();

    Validator::make(['password' => senhaValida()], ['password' => Password::defaults()])->passes();

    Http::assertNothingSent();
});

it('em produção consulta o Have I Been Pwned', function () {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    app()->detectEnvironment(fn () => 'production');

    Validator::make(['password' => senhaValida()], ['password' => Password::defaults()])->passes();

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.pwnedpasswords.com/range/'));
});
