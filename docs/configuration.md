# Configuration

```php
// config/automatic-crud.php
return [
    'configs' => [
        'default' => [
            'namespaces' => [
                'model'    => 'App\Models',
                'resource' => 'App\Http\Resources',
                'request'  => 'App\Http\Requests',
                'event'    => 'App\Events',
            ],
            'pagination' => [
                'paginate'                  => true,
                'per_page'                  => 10,
                'max_per_page'              => 100,
                'allow_pagination_override' => true,
                'allow_per_page_override'   => true,
            ],
            'filtering' => [
                'operators' => ['eq', 'in'],
            ],
            'requests' => [
                'force_custom'   => false,
                'only_validated' => false,
            ],
            'export' => [
                'chunk_size' => 5000,
            ],
            'autocomplete' => [
                'limit'          => 10,
                'min_length'     => 3,
                'term_parameter' => 'q',
            ],
        ],
        'api' => [
            'pagination' => [
                'per_page'                  => 25,
                'allow_pagination_override' => false,
            ],
        ],
    ],
];
```

## Custom configurations

A controller can select a named configuration to override default values:

```php
class ItemController extends CrudableController
{
    protected function getConfigName(): string
    {
        return 'api';
    }
}
```

Config resolution order: named configuration value → `default` configuration value → package default from the bundled `config/automatic-crud.php`.
