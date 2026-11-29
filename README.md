# Laravel Automatic CRUD

![PHP](https://img.shields.io/badge/PHP-8.5+-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12%20|%2013-FF2D20?logo=laravel&logoColor=white)
[![Code Style](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/code-style.yml/badge.svg)](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/code-style.yml)
[![Tests](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/tests.yml/badge.svg)](https://github.com/jgrygierek/LaravelAutomaticCrud/actions/workflows/tests.yml)
[![codecov](https://codecov.io/gh/jgrygierek/LaravelAutomaticCrud/branch/master/graph/badge.svg)](https://codecov.io/gh/jgrygierek/LaravelAutomaticCrud)

Automatic CRUD controllers with custom configurations for Laravel 12 and 13.

## Table of Contents

- [Installation](#installation)
- [Controllers](#controllers)
    - [Creating a controller](#creating-a-controller)
    - [Namespace override](#namespace-override)
    - [Model class override](#model-class-override)
    - [Pagination and sorting](#pagination-and-sorting)
    - [Filtering by columns](#filtering-by-columns)
    - [Customizing the query](#customizing-the-query)
    - [Looking up records by a custom key](#looking-up-records-by-a-custom-key)
    - [Skipping global scopes](#skipping-global-scopes)
    - [Customizing persistence](#customizing-persistence)
    - [Filtering with SearchableInterface](#filtering-with-searchableinterface)
- [Actions](#actions)
    - [Upsert](#upsert)
    - [Export](#export)
    - [Autocomplete](#autocomplete)
- [Requests](#requests)
    - [Namespace override](#namespace-override-1)
    - [Request class convention](#request-class-convention)
    - [Force custom requests](#force-custom-requests)
    - [Only validated fields](#only-validated-fields)
    - [Reusing an already-resolved request](#reusing-an-already-resolved-request)
- [Resources](#resources)
    - [Namespace override](#namespace-override-2)
    - [Resource class convention](#resource-class-convention)
    - [Resource class override](#resource-class-override)
- [Events](#events)
    - [Namespace override](#namespace-override-3)
    - [Event class convention](#event-class-convention)
    - [Event class override](#event-class-override)
- [Configuration](#configuration)
    - [Custom configurations](#custom-configurations)
- [Development](#development)
    - [Without Docker](#without-docker)
    - [With Laravel Sail (Docker)](#with-laravel-sail-docker)

## Installation

```bash
composer require jgrygierek/laravel-automatic-crud
```

Laravel auto-discovers the service provider. Optionally publish the config file:

```bash
php artisan vendor:publish --tag=automatic-crud-config
```

## Controllers

### Creating a controller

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

### Namespace override

Override `getModelNamespace()` in the controller to resolve the model from a different namespace without touching the config:

```php
class ItemController extends CrudableController
{
    protected function getModelNamespace(): string
    {
        return 'Domain\Inventory\Models';
    }
}
```

Priority order (highest to lowest):

1. `getModelNamespace()` controller override
2. Custom configuration value
3. Config default (`namespaces.model`)
4. Package default (`App\Models`)

### Model class override

Override `getModelClass()` to bypass both the namespace method and the naming convention entirely:

```php
class ItemController extends CrudableController
{
    protected function getModelClass(): string
    {
        return Item::class;
    }
}
```

### Pagination and sorting

**Pagination** is enabled by default and returns 10 items per page wrapped in `{ data, links, meta }`. Disable it to get a plain `{ data }` array.

**Sorting** is triggered by `?sort_by=<field>` with an optional `?sort_direction=asc|desc` (case-insensitive, `asc` when omitted). Both are validated by the controller, and an
invalid value — a column that isn't sortable, a non-string `sort_by`, or another direction — fails with `422`. Sorting, and its validation, is skipped when the query already
has an `orderBy` (e.g. applied inside `modifyQuery()`); `sort_direction` without `sort_by` is ignored.

The sortable columns are by default the columns of the model's table that it serializes — limited to `$visible` when set, without `$hidden` ones. They are read with one schema
query, only when `sort_by` is present and once per controller instance. Override
`getIndexSortableColumns(): array` to narrow the list or to add a column from outside the table, e.g. an alias selected in `modifyQuery()` (`defaultSortableColumns()` returns the
table-based default):

```php
class ItemController extends CrudableController
{
    protected function getIndexSortableColumns(): array
    {
        return [...$this->defaultSortableColumns(), 'tags_count'];
    }
}
```

`export` and `autocomplete` use `getExportSortableColumns()` and `getAutocompleteSortableColumns()`, which return `getIndexSortableColumns()` unless overridden. Any other action
calling `buildQuery()` uses `get{Action}SortableColumns()` when the controller defines it, and `getIndexSortableColumns()` otherwise.

`SortingRulesHelper` is deprecated and will be removed in 2.0.0 — the controller already validates both parameters. Rules it adds to a form request still apply, before the
controller's validation, so a column must be allowed by both.

Supported query parameters:

| Parameter         | Values          | Default | Description                  |
|-------------------|-----------------|---------|------------------------------|
| `?pagination`     | `true`, `false` | `true`  | Enable or disable pagination |
| `?per_page`       | integer         | `10`    | Items per page (max `100`)   |
| `?sort_by`        | sortable column | —       | Column to sort by            |
| `?sort_direction` | `asc`, `desc`   | `asc`   | Sort direction               |
| `?filter[…]`      | see below       | —       | Filter by columns            |

Override pagination defaults in the controller:

```php
class ItemController extends CrudableController
{
    protected function defaultIsPaginationEnabled(): bool
    {
        return false;
    }

    protected function defaultItemsPerPage(): int
    {
        return 25;
    }

    protected function maxItemsPerPage(): int
    {
        return 50;
    }

    protected function isPaginationOverrideAllowedInQuery(): bool
    {
        return false;
    }

    protected function isPerPageOverrideAllowedInQuery(): bool
    {
        return false;
    }
}
```

Priority order (highest to lowest) for both pagination and per-page:

1. Query parameter (`?pagination=`, `?per_page=`)
2. Controller method override (`defaultIsPaginationEnabled()`, `defaultItemsPerPage()`)
3. Config value (`pagination.paginate`, `pagination.per_page`)

`maxItemsPerPage()` (config `pagination.max_per_page`) caps only `?per_page`. The defaults above are not capped.

A `?pagination` value that isn't a boolean or a `?per_page` value that isn't an integer is ignored, so the defaults apply.

`?pagination=false` returns all items; disable it with `pagination.allow_pagination_override` to enforce the cap.

Pagination reads its query parameters from the resolved `index` request, so values set in its `prepareForValidation()` apply. Pagination links keep that request's
query string and its `filter`, `sort_by`, `sort_direction`, and `per_page`, including prepared ones.

### Filtering by columns

Columns are filtered by `?filter[<column>][<operator>]=<value>`; `?filter[<column>]=<value>` is a shorthand for `eq`. Conditions are combined with `AND`, also several
operators on the same column (`?filter[price][gte]=10&filter[price][lte]=20`).

| Operator | Condition                                                                   |
|----------|-----------------------------------------------------------------------------|
| `eq`     | `=`                                                                         |
| `neq`    | `!=` (rows with `NULL` don't match)                                         |
| `gt`     | `>`                                                                         |
| `gte`    | `>=`                                                                        |
| `lt`     | `<`                                                                         |
| `lte`    | `<=`                                                                        |
| `like`   | contains the value; `%`, `_`, and `!` match literally                       |
| `in`     | one of comma-separated values, trimmed (`?filter[status][in]=draft,active`) |
| `null`   | `IS NULL` for a true value (`1`, `true`), `IS NOT NULL` for a false one     |

No column is filterable by default — `?filter` is ignored until `getIndexFilterableColumns()` returns any. List a column to allow the default operators on it, or map it to
its own operators (`FilterOperator` cases or names, or a single one):

```php
use JG\LaravelAutomaticCrud\Enums\FilterOperator;

class ItemController extends CrudableController
{
    protected function getIndexFilterableColumns(): array
    {
        return [
            'name',
            'price' => [FilterOperator::Gte, FilterOperator::Lte],
        ];
    }
}
```

The default operators are `eq` and `in`; set `filtering.operators` in the config, or override `defaultFilterOperators(): array` in the controller. Both take operator names
or `FilterOperator` cases, and an unsupported name throws an `InvalidArgumentException`:

```php
class ItemController extends CrudableController
{
    protected function defaultFilterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::In, FilterOperator::Null];
    }
}
```

`defaultSortableColumns()` returns the model's serialized table columns, if they should all be filterable. Columns are qualified with the model's table, so add a joined
column with its table name (`categories.name`).

Once a column is filterable, a filter on a column that isn't, an operator that isn't allowed, or a value that isn't a string (a boolean for `null`) fails with `422`. Values
are trimmed, filters with an empty value are ignored, and `in` with no values matches nothing. Existing `where` clauses are grouped before the filters are added, so an ungrouped `orWhere()` in `modifyQuery()` or a `SearchableInterface`
filter can't bypass them.

`export` and `autocomplete` use `getExportFilterableColumns()` and `getAutocompleteFilterableColumns()`, which return `getIndexFilterableColumns()` unless overridden. Any
other action calling `buildQuery()` uses `get{Action}FilterableColumns()` when the controller defines it, and `getIndexFilterableColumns()` otherwise.

### Customizing the query

Override `modifyQuery()` to apply additional constraints before pagination:

```php
class ItemController extends CrudableController
{
    protected function modifyQuery(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
```

`modifyQuery()` is also applied when `show`, `update`, and `destroy` look up a record, so scoping such as multi-tenancy or ownership filters is enforced consistently everywhere, not just on `index`.

### Looking up records by a custom key

`show`, `update`, and `destroy` look up the record by the model's route key (`getRouteKeyName()`, which falls back to the primary key by default). To look up by a different column on a specific route — without changing the model globally — use Laravel's route binding field syntax:

```php
// routes/api.php
Route::get('orders/{order:uid}', [OrderController::class, 'show']);
Route::put('orders/{order:uid}', [OrderController::class, 'update']);
Route::delete('orders/{order:uid}', [OrderController::class, 'destroy']);
```

The controller keeps the usual `show(int|string $id)` signature — the `uid` segment is resolved automatically from the route definition. Routes without an explicit binding field keep using the model's route key.

In nested routes (e.g. `users/{user}/posts/{post}`) the record is identified by the last route parameter, so `$id` passed to `findModel()` is the `{post}` value. Parent parameters are not used to constrain the lookup — scope it in `modifyQuery()` if needed. When overriding an action, forward all arguments with `parent::show(...func_get_args())` — `parent::show($id)` would pass only the parent value.

`findModel()` is `protected`, so it can be overridden entirely if the lookup logic above doesn't fit (e.g. querying across multiple tables).

### Skipping global scopes

`index`, `show`, `update`, and `destroy` all apply any global scopes registered on the model. Override `withoutGlobalScopes()` to exclude specific global scopes across all four:

```php
class OrderController extends CrudableController
{
    protected function withoutGlobalScopes(): array
    {
        return [PublishedScope::class];
    }
}
```

Applies uniformly everywhere the model is queried — there's no per-action opt-out. Defaults to `[]` (no scopes skipped).

### Customizing persistence

`store`, `update`, and `destroy` delegate the actual write to `createModel()`, `updateModel()`, and `deleteModel()`. Override any of them to add side effects around the write, without duplicating the surrounding transaction, event dispatch, or response handling:

```php
class OrderController extends CrudableController
{
    protected function updateModel(Model $model, array $data): Model
    {
        if (array_key_exists('status', $data) && $model->status !== $data['status']) {
            $model->tokens()->delete();
        }

        return parent::updateModel($model, $data);
    }
}
```

If the change goes beyond the persistence step itself (e.g. it also affects which event fires or what's returned), override the whole action (`store()`, `update()`, `destroy()`) instead.

### Filtering with `SearchableInterface`

Implement `SearchableInterface` on a model to enable pipeline-based filtering on the `index` endpoint:

```php
use JG\LaravelAutomaticCrud\Http\Interfaces\SearchableInterface;
use Illuminate\Database\Eloquent\Model;

class Item extends Model implements SearchableInterface
{
    public function searchFilters(): array
    {
        return [
            ActiveFilter::class,
            NameFilter::class,
        ];
    }
}
```

Filter classes receive the query builder through a pipeline:

```php
class ActiveFilter
{
    public function handle(Builder $query, Closure $next): Builder
    {
        return $next($query->where('active', true));
    }
}
```

#### Config-keyed filters

`searchFilters()` can also return a keyed array to provide different filter sets per named configuration. The key matches the controller's `getConfigName()`; `default` is used as a fallback when no matching key is found:

```php
class Item extends Model implements SearchableInterface
{
    public function searchFilters(): array
    {
        return [
            'default' => [NameFilter::class],
            'api'     => [ActiveFilter::class, NameFilter::class],
        ];
    }
}
```

A controller overriding `getConfigName()` to return `'api'` will get `[ActiveFilter::class, NameFilter::class]`, while all others fall back to `[NameFilter::class]`.

## Actions

`CrudableController` provides the actions registered by `Route::apiResource()`. Additional actions are opt-in via traits and need their own routes.

| Action         | Method      | Route                 | Response             | Event               | Source               |
|----------------|-------------|-----------------------|----------------------|---------------------|----------------------|
| `index`        | `GET`       | `/items`              | `200` collection     | —                   | `CrudableController` |
| `store`        | `POST`      | `/items`              | `201` resource       | `Created`           | `CrudableController` |
| `show`         | `GET`       | `/items/{item}`       | `200` resource       | —                   | `CrudableController` |
| `update`       | `PUT/PATCH` | `/items/{item}`       | `200` resource       | `Updated`           | `CrudableController` |
| `destroy`      | `DELETE`    | `/items/{item}`       | `204` no content     | `Deleted`           | `CrudableController` |
| `upsert`       | `PUT`       | `/item`               | `200`/`201` resource | `Updated`/`Created` | `UpsertTrait`        |
| `export`       | `GET`       | `/items/export`       | `200` CSV download   | —                   | `ExportTrait`        |
| `autocomplete` | `GET`       | `/items/autocomplete` | `200` collection     | —                   | `AutocompleteTrait`  |

Every action resolves its form request by convention (see [Request class convention](#request-class-convention)). `store`, `update`, `destroy`, and `upsert` run inside a database transaction on the model's connection.

### Upsert

`upsert()` is not part of `CrudableController` — add it to a specific controller with `UpsertTrait`, then register a route for it manually (it's not part of `Route::apiResource()`). It is meant for singleton (1:1) resources, where the record is identified by its owner instead of its own ID, so the route has no ID parameter:

```php
use JG\LaravelAutomaticCrud\Traits\UpsertTrait;

class ProfileController extends CrudableController
{
    use UpsertTrait;

    protected function getUpsertAttributes(): array
    {
        return ['user_id' => auth()->id()];
    }
}
```

```php
// routes/api.php
Route::put('profile', [ProfileController::class, 'upsert']);
```

`getUpsertAttributes()` returns the attributes that identify the record (for a nested route such as `users/{user}/profile`, use `['user_id' => request()->route('user')]`; return `[]` for a table holding a single record). The record is looked up by them within the controller's query (`modifyQuery()`, `withoutGlobalScopes()`). It responds `200` when it updated an existing record, `201` when it created one, and dispatches the matching `Updated` or `Created` event.

In a 1:N relation, return the parent together with a key that is unique within it, so the attributes still match exactly one record — the parent alone would always update the first matching record:

```php
// Route::put('users/{user}/addresses/{type}', [AddressController::class, 'upsert']);

protected function getUpsertAttributes(): array
{
    return [
        'user_id' => request()->route('user'),
        'type' => request()->route('type'),
    ];
}
```

The identifying attributes are set on the record directly: they don't need to be fillable and they take precedence over request values. If a matching record exists but is hidden from the controller's query (by `modifyQuery()`, a global scope, or soft deletion), upsert responds `404` instead of creating a duplicate. Override `upsertModel(array $attributes, array $data): Model` to customize the write.

### Export

`export()` is not part of `CrudableController` — add it to a specific controller with `ExportTrait`, then register a route for it manually (before `Route::apiResource()`, so `items/export` isn't matched by `show`):

```php
use JG\LaravelAutomaticCrud\Traits\ExportTrait;

class ItemController extends CrudableController
{
    use ExportTrait;
}
```

```php
// routes/api.php
Route::get('items/export', [ItemController::class, 'export']);
```

It streams a CSV download (`items.csv`, UTF-8, `\r\n` line endings per RFC 4180) of every matching record, built from the same query as `index` — `SearchableInterface` filters, `modifyQuery()`, `withoutGlobalScopes()`, `?filter`, and `?sort_by`/`?sort_direction` all apply, but pagination doesn't.

Records are fetched from the database in chunks of `export.chunk_size` (5 000 by default, at least 1) and appended to the same file, so memory usage stays flat regardless of the total. Unsorted queries are chunked by primary key (`WHERE id > ?`, via `lazyById()`), so every chunk is equally fast regardless of table size — existing `where` clauses are grouped first, so an ungrouped `orWhere()` in `modifyQuery()` or a filter can't bypass the key condition; sorted queries (`?sort_by` or an `orderBy` in `modifyQuery()`) are chunked by `OFFSET`, with the primary key appended to the sort order so chunks never skip or repeat records. If `modifyQuery()` joins other tables, select the model's columns explicitly (e.g. `->select('items.*')`) — otherwise a joined table's `id` can overwrite the model's key and break chunking. An unsorted query on a model without a primary key can't be chunked and is read with a single query (`cursor()`), which skips eager loading. Override `getExportChunkSize(): int` in the controller to use a different chunk size for that controller. The first chunk is fetched before the response starts, so a failing query still returns an error status instead of an empty `200` download.

Each row is the model resolved to an array through `{Model}ExportResource` (see [Resource class convention](#resource-class-convention)). Unlike the other resources it has no fallback: the class is checked on every export, even when nothing matches, and if it's missing a `RuntimeException` is thrown before the download starts, rather than silently exporting a shape built for the API. To export without one, override `getResourceExportClass()` (e.g. return `JsonResource::class`). The keys of the first row become the CSV header. Later rows are aligned to that header: missing keys are written as empty cells and keys not in the header are dropped. Booleans are written as `1`/`0`, backed enums as their value, pure enums as their name, and other arrays and non-`Stringable` objects as JSON (invalid UTF-8 is replaced with `U+FFFD` and other unencodable values with `0` or `null`). When nothing matches, the file is empty.

Override `getExportHeader(array $row): array` to set the header yourself. By default it returns the keys of the first row (or `[]` when nothing matches, which leaves the file empty). Return a list of row keys (`['id', 'name']`), or a map of row keys to column labels (`['id' => 'ID', 'name' => 'Name']`). The header defines both the set and the order of exported columns: row values are written in header order, header keys missing from a row become empty cells, and row keys missing from the header are dropped. A non-empty header is written even when nothing matches.

Override `getExportFileName(): string` to change the file name, or `getExportRow(Model $model, Request $request): array` to build rows without a resource. The export resource is still required in that case, so also override `getResourceExportClass()` unless `{Model}ExportResource` exists:

```php
class ItemController extends CrudableController
{
    use ExportTrait;

    protected function getResourceExportClass(): string
    {
        return JsonResource::class;
    }

    protected function getExportRow(Model $model, Request $request): array
    {
        return ['id' => $model->id, 'name' => $model->name];
    }
}
```

### Autocomplete

`autocomplete()` is not part of `CrudableController` — add it to a specific controller with `AutocompleteTrait`, list the columns to search, then register a route for it manually (before `Route::apiResource()`, so `items/autocomplete` isn't matched by `show`):

```php
use JG\LaravelAutomaticCrud\Traits\AutocompleteTrait;

class ItemController extends CrudableController
{
    use AutocompleteTrait;

    protected function getAutocompleteColumns(): array
    {
        return ['name', 'sku'];
    }
}
```

```php
// routes/api.php
Route::get('items/autocomplete', [ItemController::class, 'autocomplete']);
```

`GET /items/autocomplete?q=lap` returns up to `autocomplete.limit` (10 by default, at least 1) records where any of the columns contains the term from `?q` (set `autocomplete.term_parameter` to read another parameter), as `{"data": [...]}` without pagination `links`/`meta` and without a `count` query. Each record is resolved through `{Model}AutocompleteResource` (see [Resource class convention](#resource-class-convention)). Without one, the package's `AutocompleteResource` is used, returning `{"id": <primary key>, "label": <label column>}` — the label column is the first of `getAutocompleteColumns()`; override `getAutocompleteLabelColumn(): string` to use another one (required when the columns are empty). A `{Model}AutocompleteResource` extending `AutocompleteResource` receives the label column too.

The query is built like `index` — `SearchableInterface` filters, `modifyQuery()`, `withoutGlobalScopes()`, `?filter`, and `?sort_by`/`?sort_direction` all apply (limited to `getAutocompleteFilterableColumns()` and `getAutocompleteSortableColumns()`, see [Filtering by columns](#filtering-by-columns) and [Pagination and sorting](#pagination-and-sorting)). Existing `where` clauses are grouped before the term condition is added, so an ungrouped `orWhere()` in `modifyQuery()` or a filter can't bypass it. `%`, `_`, and `!` in the term match literally, and case sensitivity follows the column's collation. Unless the query is already sorted (`?sort_by` or an `orderBy` in `modifyQuery()`), results are ordered by the label column and then the primary key, so the limited list is deterministic; override `applyAutocompleteOrder(Builder $query): Builder` to order them differently. Return `[]` from `getAutocompleteColumns()` to rely on filters only — the term and `min_length` are then ignored.

If the term is missing or shorter than `autocomplete.min_length` (3 by default), an empty list is returned without querying the database. With `min_length` set to `0`, an empty term returns the first records with no column conditions.

Override `getAutocompleteLimit(): int`, `getAutocompleteMinLength(): int`, or `getAutocompleteTermParameter(): string` to change the values for a single controller, `getAutocompleteTerm(Request $request): string` to read the term from elsewhere, or `applyAutocompleteSearch(Builder $query, string $term): Builder` to search differently (e.g. full-text or prefix match).

## Requests

### Namespace override

Override `getRequestNamespace()` in the controller to resolve form requests from a different namespace without touching the config:

```php
class ItemController extends CrudableController
{
    protected function getRequestNamespace(): string
    {
        return 'Domain\Inventory\Requests';
    }
}
```

Priority order (highest to lowest):

1. `getRequestNamespace()` controller override
2. Custom configuration value
3. Config default (`namespaces.request`)
4. Package default (`App\Http\Requests`)

### Request class convention

Given `ItemController`, the package looks for form request classes at:

| Action  | Convention                                           | Example                                      |
|---------|------------------------------------------------------|----------------------------------------------|
| index   | `{request_namespace}\{Models}\Index{Model}Request`   | `App\Http\Requests\Items\IndexItemRequest`   |
| show    | `{request_namespace}\{Models}\Show{Model}Request`    | `App\Http\Requests\Items\ShowItemRequest`    |
| store   | `{request_namespace}\{Models}\Store{Model}Request`   | `App\Http\Requests\Items\StoreItemRequest`   |
| update  | `{request_namespace}\{Models}\Update{Model}Request`  | `App\Http\Requests\Items\UpdateItemRequest`  |
| upsert  | `{request_namespace}\{Models}\Upsert{Model}Request`  | `App\Http\Requests\Items\UpsertItemRequest`  |
| destroy | `{request_namespace}\{Models}\Destroy{Model}Request` | `App\Http\Requests\Items\DestroyItemRequest` |
| export  | `{request_namespace}\{Models}\Export{Model}Request`  | `App\Http\Requests\Items\ExportItemRequest`  |

Form requests are optional by default — if the class does not exist, the standard `request()` is used. An existing class must extend `FormRequest`, otherwise a `RuntimeException` is thrown.

For `show`, `update`, and `destroy`, the record is looked up via `findModel()` before the form request is resolved and validated, so a missing record always returns `404` regardless of the request body or authorization outcome.

### Force custom requests

Set `requests.force_custom` to `true` to throw a `RuntimeException` when a request class is missing instead of silently falling back:

```php
// config/automatic-crud.php
'requests' => [
    'force_custom' => true,
],
```

### Only validated fields

Set `requests.only_validated` to `true` (requires `force_custom` to also be `true`) to pass only `$request->validated()` fields to `create()` / `update()` / `upsert()`:

```php
// config/automatic-crud.php
'requests' => [
    'force_custom'   => true,
    'only_validated' => true,
],
```

### Reusing an already-resolved request

`applyRequest()` memoizes the resolved request for the current HTTP request (a controller instance reused for a later request resolves it again), so calling it more than once — directly and/or via `getAllowedRequestValues()`/`validateRequest()` — always returns the same instance instead of resolving (and re-validating) a new one. This makes it safe to resolve the request yourself for custom logic in a fully overridden action, and still use `getAllowedRequestValues()` afterwards:

```php
class UserController extends CrudableController
{
    public function update(int|string $id): JsonResource
    {
        $request = $this->applyRequest();
        $user = $this->findModel($id);

        $user->update($this->getAllowedRequestValues());

        if ($request->has('role')) {
            $user->syncRoles([$request->validated('role')]);
        }

        return $this->getResource($user);
    }
}
```

## Resources

### Namespace override

Override `getResourceNamespace()` in the controller to resolve resources from a different namespace without touching the config:

```php
class ItemController extends CrudableController
{
    protected function getResourceNamespace(): string
    {
        return 'Domain\Inventory\Resources';
    }
}
```

Priority order (highest to lowest):

1. `getResourceNamespace()` controller override
2. Custom configuration value
3. Config default (`namespaces.resource`)
4. Package default (`App\Http\Resources`)

### Resource class convention

Given `ItemController`, the package looks for resource classes at:

| Type                  | Used by                                 | Convention                                         | Example                                       |
|-----------------------|-----------------------------------------|----------------------------------------------------|-----------------------------------------------|
| Resource              | `show`, `store`, `update`, `upsert`     | `{resource_namespace}\{Model}Resource`             | `App\Http\Resources\ItemResource`             |
| Collection resource   | `index` (applied to each record)        | `{resource_namespace}\{Model}CollectionResource`   | `App\Http\Resources\ItemCollectionResource`   |
| Export resource       | `export` (applied to each record)       | `{resource_namespace}\{Model}ExportResource`       | `App\Http\Resources\ItemExportResource`       |
| Autocomplete resource | `autocomplete` (applied to each record) | `{resource_namespace}\{Model}AutocompleteResource` | `App\Http\Resources\ItemAutocompleteResource` |

If `{Model}Resource` is not found, `JsonResource` is used as a fallback. If `{Model}CollectionResource` is not found, it falls back to `{Model}Resource`, then
`JsonResource`. If `{Model}AutocompleteResource` is not found, the package's `AutocompleteResource` is used. `{Model}ExportResource` has no fallback — a `RuntimeException` is thrown when it's missing.

### Resource class override

Override `getResourceClass()`, `getResourceCollectionClass()`, `getResourceExportClass()`, or `getResourceAutocompleteClass()` to bypass the namespace method and naming convention entirely:

```php
class ItemController extends CrudableController
{
    protected function getResourceClass(): string
    {
        return CustomItemResource::class;
    }

    protected function getResourceCollectionClass(): string
    {
        return CustomItemCollectionResource::class;
    }

    protected function getResourceExportClass(): string
    {
        return CustomItemExportResource::class;
    }

    protected function getResourceAutocompleteClass(): string
    {
        return CustomItemAutocompleteResource::class;
    }
}
```

## Events

### Namespace override

Override `getEventNamespace()` in the controller to resolve events from a different namespace without touching the config:

```php
class ItemController extends CrudableController
{
    protected function getEventNamespace(): string
    {
        return 'Domain\Inventory\Events';
    }
}
```

Priority order (highest to lowest):

1. `getEventNamespace()` controller override
2. Custom configuration value
3. Config default (`namespaces.event`)
4. Package default (`App\Events`)

### Event class convention

Given `ItemController`, the package looks for event classes at:

| Action  | Convention                              | Example                       |
|---------|-----------------------------------------|-------------------------------|
| store   | `{event_namespace}\{Model}CreatedEvent` | `App\Events\ItemCreatedEvent` |
| update  | `{event_namespace}\{Model}UpdatedEvent` | `App\Events\ItemUpdatedEvent` |
| destroy | `{event_namespace}\{Model}DeletedEvent` | `App\Events\ItemDeletedEvent` |

Events are optional — if the class does not exist, nothing is dispatched. When it exists, it's instantiated with the affected model and dispatched through Laravel's event dispatcher, deferred until the surrounding database transaction commits (via `DB::afterCommit()`) — it never fires if the transaction rolls back:

```php
class ItemCreatedEvent
{
    public function __construct(public readonly Model $model) {}
}
```

`index`, `show`, and `export` never dispatch events.

### Event class override

Override `getEvents()` to control exactly which event class is dispatched for specific actions. It defaults to an empty array — any action *not* present as a key still falls back to the naming convention. An action mapped explicitly to `null` is disabled, bypassing the convention entirely:

```php
class ItemController extends CrudableController
{
    protected function getEvents(): array
    {
        return [
            'Created' => CustomItemCreatedEvent::class,
            'Deleted' => null,
        ];
    }
}
```

In the example above, `store` dispatches `CustomItemCreatedEvent` instead of the convention class, `destroy` dispatches nothing, and `update` is untouched — it still resolves `ItemUpdatedEvent` by convention, since `'Updated'` isn't a key in the array.

Unlike the convention (which silently skips a missing class), a class mapped explicitly in `getEvents()` must exist — a typo or a class that was renamed/removed throws a `RuntimeException` instead of silently dispatching nothing.

## Configuration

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

### Custom configurations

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

## Development

### Without Docker

```bash
composer install
./vendor/bin/phpunit
./vendor/bin/pint
```

### With Laravel Sail (Docker)

The Docker image is built from the Laravel Sail PHP 8.5 runtime. Composer must be installed locally first so the Sail runtime files are available as the build
context.

```bash
composer install
```

Build and start the container:

```bash
./vendor/bin/sail build
./vendor/bin/sail up -d
```

Run tests and code style:

```bash
./vendor/bin/sail php vendor/bin/phpunit
./vendor/bin/sail php vendor/bin/pint
```

Open a shell inside the container:

```bash
./vendor/bin/sail shell
```

Stop the container:

```bash
./vendor/bin/sail down
```
