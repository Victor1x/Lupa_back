<?php

beforeEach(function () {
    config(['cors.allowed_origins' => ['http://localhost:5174']]);
});

it('libera a origem do front nas rotas /v1', function () {
    $this->call('OPTIONS', '/v1/auth/login', server: [
        'HTTP_ORIGIN'                         => 'http://localhost:5174',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD'  => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
    ])->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5174');
});

it('não libera uma origem desconhecida', function () {
    // Com uma origem só, a lib de CORS devolve sempre essa origem fixa; quem
    // bloqueia é o navegador, porque ela não bate com a origem do site.
    $resposta = $this->call('OPTIONS', '/v1/auth/login', server: [
        'HTTP_ORIGIN'                        => 'http://site-malicioso.com',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($resposta->headers->get('Access-Control-Allow-Origin'))->not->toBe('http://site-malicioso.com');
});
