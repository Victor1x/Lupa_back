<?php

/*
|--------------------------------------------------------------------------
| Pluggy: classificação das transações (12.3)
|--------------------------------------------------------------------------
|
| Nomes das categorias da Pluggy (campo `category`, em inglês, em qualquer nível da árvore)
| comparados sem diferença de maiúsculas. Ver docs.pluggy.ai, "Transaction Categorization".
|
*/

return [

    // Conectores cujos itens se atualizam sozinhos e não aceitam sincronização manual
    // (`PATCH /items/{id}`): o MeuPluggy (uso pessoal) atualiza a cada 24 h (12.7).
    'conectores_que_atualizam_sozinhos' => [200],

    // Conectores que não dizem o banco (o MeuPluggy é sempre "MeuPluggy", qualquer que seja o
    // banco): o banco do Lupa sai do nome da conta corrente ou poupança (12.7, item d).
    'conectores_sem_banco' => [200],

    // Janela lida a cada sincronização: 12 meses na primeira, 60 dias nas seguintes.
    'meses_na_primeira_importacao' => 12,
    'dias_relidos'                 => 60,

    // Categorias da Pluggy que mudam a natureza do lançamento.
    'naturezas' => [
        'entre_contas'     => ['Same person transfer', 'Same person transfer - Cash', 'Same person transfer - PIX', 'Same person transfer - TED'],
        'investimentos'    => ['Investments', 'Automatic investment', 'Fixed income', 'Mutual funds', 'Variable income', 'Margin', 'Proceeds interests and dividends', 'Pension'],
        'pagamento_fatura' => ['Credit card payment'],
    ],

    // De-para: categoria da Pluggy → slug da categoria do Lupa. O que não está aqui (e não é
    // nulo) vira "outros"; sem categoria da Pluggy, o lançamento fica "Sem categoria".
    'categorias' => [
        'mercado'      => ['Groceries'],
        'restaurantes' => ['Food and drinks', 'Eating out', 'Food delivery'],
        'transporte'   => [
            'Transportation', 'Taxi and ride-hailing', 'Public transportation', 'Car rental', 'Bicycle',
            'Automotive', 'Gas stations', 'Parking', 'Tolls and in-vehicle payment',
            'Vehicle ownership taxes and fees', 'Vehicle maintenance', 'Traffic tickets', 'Vehicle insurance',
        ],
        'saude' => [
            'Healthcare', 'Dentist', 'Pharmacy', 'Optometry', 'Hospital clinics and labs',
            'Wellness and fitness', 'Gyms and fitness centers', 'Sports practice', 'Wellness', 'Health insurance',
        ],
        'compras' => [
            'Shopping', 'Online shopping', 'Electronics', 'Pet supplies and vet', 'Clothing',
            'Kids and toys', 'Bookstore', 'Sports goods', 'Office Supplies',
        ],
        'moradia' => ['Housing', 'Rent', 'Houseware', 'Urban land and building tax', 'Utilities', 'Water', 'Electricity', 'Gas', 'Home Insurance'],
        'lazer'   => [
            'Leisure', 'Tickets', 'Stadiums and arenas', 'Landmarks and museums', 'Cinema, theater and concerts',
            'Travel', 'Airport and airlines', 'Accommodation', 'Mileage programs', 'Bus tickets',
            'Gambling', 'Lottery', 'Online bet',
        ],
        'educacao'    => ['Education', 'Online Courses', 'University', 'School', 'Kindergarten'],
        'assinaturas' => ['Digital services', 'Gaming', 'Video streaming', 'Music streaming', 'Telecommunications', 'Internet', 'Mobile', 'TV'],
    ],

    'categoria_padrao' => 'outros',

];
