# Filtering

## Filtering by columns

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

## Filtering with `SearchableInterface`

Implement `SearchableInterface` on a model to enable pipeline-based filtering on `index`, `export`, and `autocomplete`:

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

### Config-keyed filters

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
