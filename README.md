# Laravel Automatic CRUD

![PHP](https://img.shields.io/badge/PHP-8.5+-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12%20|%2013-FF2D20?logo=laravel&logoColor=white)
[![Code Style](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/code-style.yml/badge.svg)](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/code-style.yml)
[![Tests](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/tests.yml/badge.svg)](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/tests.yml)
[![codecov](https://codecov.io/gh/jgrygierek/LaravelAutomaticCrud/branch/master/graph/badge.svg)](https://codecov.io/gh/jgrygierek/LaravelAutomaticCrud)

Automatic CRUD controllers with custom configurations for Laravel 12 and 13.

## Installation

```bash
composer require jgrygierek/laravel-automatic-crud
```

Laravel auto-discovers the service provider. Optionally publish the config file:

```bash
php artisan vendor:publish --tag=automatic-crud-config
```

## Quick start

Extend `CrudableController` and define a route resource. The controller resolves the model, form request, and resource classes by convention.

```php
use JG\LaravelAutomaticCrud\Http\Controllers\CrudableController;

class ItemController extends CrudableController
{
    //
}
```

```php
// routes/api.php
Route::apiResource('items', ItemController::class);
```

## Documentation

- [Controllers](docs/controllers.md) — namespace and model overrides, query customization, record lookup, global scopes, persistence
- [Pagination and sorting](docs/pagination-and-sorting.md)
- [Filtering](docs/filtering.md) — filtering by columns, `SearchableInterface`
- [Actions](docs/actions.md) — `upsert`, `export`, `autocomplete`
- [Requests](docs/requests.md)
- [Resources](docs/resources.md)
- [Events](docs/events.md)
- [Configuration](docs/configuration.md) — config file, named configurations
