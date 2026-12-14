<?php

arch('controllers da API são invocáveis (um por ação)')
    ->expect('App\Http\Controllers\Api')
    ->toBeInvokable()
    ->toBeFinal()
    ->toHaveSuffix('Controller');

arch('controllers não usam DB diretamente')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('actions não dependem de HTTP')
    ->expect('App\Actions')
    ->not->toUse(['Illuminate\Http\Request', 'Illuminate\Http\Response']);

arch('actions são finais e têm sufixo Action')
    ->expect('App\Actions')
    ->toBeFinal()
    ->toHaveSuffix('Action');

arch('DTOs são readonly')
    ->expect('App\DTOs')
    ->toBeReadonly();

arch('services têm sufixo Service')
    ->expect('App\Services')
    ->toBeFinal()
    ->toHaveSuffix('Service');

arch('exceptions de domínio têm sufixo Exception')
    ->expect('App\Exceptions\Domain')
    ->toBeFinal()
    ->toHaveSuffix('Exception');

arch('resources têm sufixo Resource')
    ->expect('App\Http\Resources')
    ->toHaveSuffix('Resource');

arch('enums são enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('sem dd ou dump no código')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch()->preset()->laravel();

arch('actions de Auth não usam a facade Auth nem Request')
    ->expect('App\Actions\Auth')
    ->not->toUse(['Illuminate\Support\Facades\Auth', 'Illuminate\Http\Request']);

arch('controllers de Auth não usam Hash nem DB')
    ->expect('App\Http\Controllers\Api\V1\Auth')
    ->not->toUse(['Illuminate\Support\Facades\Hash', 'Illuminate\Support\Facades\DB']);
