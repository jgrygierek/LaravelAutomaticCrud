# Actions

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

Every action resolves its form request by convention (see [Request class convention](requests.md#request-class-convention)). `store`, `update`, `destroy`, and `upsert` run inside a database transaction on the model's connection.

## Upsert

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

## Export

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

Each row is the model resolved to an array through `{Model}ExportResource` (see [Resource class convention](resources.md#resource-class-convention)). Unlike the other resources it has no fallback: the class is checked on every export, even when nothing matches, and if it's missing a `RuntimeException` is thrown before the download starts, rather than silently exporting a shape built for the API. To export without one, override `getResourceExportClass()` (e.g. return `JsonResource::class`). The keys of the first row become the CSV header. Later rows are aligned to that header: missing keys are written as empty cells and keys not in the header are dropped. Booleans are written as `1`/`0`, backed enums as their value, pure enums as their name, and other arrays and non-`Stringable` objects as JSON (invalid UTF-8 is replaced with `U+FFFD` and other unencodable values with `0` or `null`). When nothing matches, the file is empty.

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

## Autocomplete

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

`GET /items/autocomplete?q=lap` returns up to `autocomplete.limit` (10 by default, at least 1) records where any of the columns contains the term from `?q` (set `autocomplete.term_parameter` to read another parameter), as `{"data": [...]}` without pagination `links`/`meta` and without a `count` query. Each record is resolved through `{Model}AutocompleteResource` (see [Resource class convention](resources.md#resource-class-convention)). Without one, the package's `AutocompleteResource` is used, returning `{"id": <primary key>, "label": <label column>}` — the label column is the first of `getAutocompleteColumns()`; override `getAutocompleteLabelColumn(): string` to use another one (required when the columns are empty). A `{Model}AutocompleteResource` extending `AutocompleteResource` receives the label column too.

The query is built like `index` — `SearchableInterface` filters, `modifyQuery()`, `withoutGlobalScopes()`, `?filter`, and `?sort_by`/`?sort_direction` all apply (limited to `getAutocompleteFilterableColumns()` and `getAutocompleteSortableColumns()`, see [Filtering by columns](filtering.md#filtering-by-columns) and [Pagination and sorting](pagination-and-sorting.md)). Existing `where` clauses are grouped before the term condition is added, so an ungrouped `orWhere()` in `modifyQuery()` or a filter can't bypass it. `%`, `_`, and `!` in the term match literally, and case sensitivity follows the column's collation. Unless the query is already sorted (`?sort_by` or an `orderBy` in `modifyQuery()`), results are ordered by the label column and then the primary key, so the limited list is deterministic; override `applyAutocompleteOrder(Builder $query): Builder` to order them differently. Return `[]` from `getAutocompleteColumns()` to rely on filters only — the term and `min_length` are then ignored.

If the term is missing or shorter than `autocomplete.min_length` (3 by default), an empty list is returned without querying the database. With `min_length` set to `0`, an empty term returns the first records with no column conditions.

Override `getAutocompleteLimit(): int`, `getAutocompleteMinLength(): int`, or `getAutocompleteTermParameter(): string` to change the values for a single controller, `getAutocompleteTerm(Request $request): string` to read the term from elsewhere, or `applyAutocompleteSearch(Builder $query, string $term): Builder` to search differently (e.g. full-text or prefix match).
