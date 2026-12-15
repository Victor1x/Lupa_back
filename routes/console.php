<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Pluggy: pede a sincronização de todas as conexões ativas toda madrugada (horário de São Paulo).
Schedule::command('pluggy:sincronizar')->dailyAt('03:00')->timezone((string) config('app.timezone_negocio'));
