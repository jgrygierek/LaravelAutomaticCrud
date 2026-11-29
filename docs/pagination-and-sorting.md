# Pagination and sorting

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

| Parameter         | Values                                             | Default | Description                  |
|-------------------|----------------------------------------------------|---------|------------------------------|
| `?pagination`     | `true`, `false`                                    | `true`  | Enable or disable pagination |
| `?per_page`       | integer                                            | `10`    | Items per page (max `100`)   |
| `?sort_by`        | sortable column                                    | —       | Column to sort by            |
| `?sort_direction` | `asc`, `desc`                                      | `asc`   | Sort direction               |
| `?filter[…]`      | see [Filtering](filtering.md#filtering-by-columns) | —       | Filter by columns            |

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
