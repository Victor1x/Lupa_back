<?php

use App\Enums\StatusConexao;
use App\Jobs\SincronizarConexaoJob;
use App\Models\Conexao;
use Illuminate\Console\Scheduling\{Event, Schedule};
use Illuminate\Support\Facades\Queue;

it('enfileira um job por conexão ativa, pedindo sincronização, e pula as que precisam ser refeitas', function () {
    Queue::fake();
    $ativa    = Conexao::factory()->create();
    $desatual = Conexao::factory()->comStatus(StatusConexao::Desatualizada)->create();
    Conexao::factory()->comStatus(StatusConexao::ErroDeLogin)->create();
    Conexao::factory()->comStatus(StatusConexao::AguardandoUsuario)->create();
    Conexao::factory()->create()->delete();

    $this->artisan('pluggy:sincronizar')
        ->expectsOutput('2 conexão(ões) na fila para sincronizar.')
        ->assertSuccessful();

    Queue::assertPushed(SincronizarConexaoJob::class, 2);
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === $ativa->id && $job->pedirSincronizacao);
    Queue::assertPushed(SincronizarConexaoJob::class, fn ($job) => $job->conexaoId === $desatual->id);
});

it('está agendado todo dia às 03:00 de São Paulo', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn (Event $e) => str_contains((string) $e->command, 'pluggy:sincronizar'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 3 * * *')
        ->and($evento->timezone)->toBe('America/Sao_Paulo');
});
