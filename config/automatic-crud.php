<?php

declare(strict_types=1);

return [
    'configs' => [
        'default' => [
            'namespaces' => [
                'request' => 'App\Http\Requests',
                'model' => 'App\Models',
                'resource' => 'App\Http\Resources',
                'event' => 'App\Events',
            ],
            'pagination' => [
                'paginate' => true,
                'per_page' => 10,
                'max_per_page' => 100,
                'allow_pagination_override' => true,
                'allow_per_page_override' => true,
            ],
            'filtering' => [
                'operators' => ['eq', 'in'],
            ],
            'requests' => [
                'force_custom' => false,
                'only_validated' => false,
            ],
            'export' => [
                'chunk_size' => 5000,
            ],
            'autocomplete' => [
                'limit' => 10,
                'min_length' => 3,
                'term_parameter' => 'q',
            ],
        ],
    ],
];
