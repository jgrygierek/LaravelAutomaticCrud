# Changelog

## 1.7.0

### Added

- `?filter[<column>][<operator>]=<value>` filters `index`, `export`, and `autocomplete` by the columns returned from `get{Action}FilterableColumns()` (none by default), with the operators from `filtering.operators` unless a column lists its own.

### Changed

- Requires Laravel 12.71+ or 13.40+, excluding framework versions with known security advisories.
- `SearchTrait` requires `getConfig()` (from `ConfigTrait`), and `ExportTrait` and `AutocompleteTrait` require `getIndexFilterableColumns()` (from `SearchTrait`); `CrudableController` provides both.

### Fixed

- Pagination links keep the request's parameters instead of dropping `?sort_by` and other values.

## 1.6.0

### Added

- `AutocompleteTrait` adds an optional `autocomplete()` action returning a limited list of records matching the search term in the configured columns.

### Changed

- `getResourceExportClass()` moved from `ResourceTrait` to `ExportTrait`.
- `?sort_by` accepts only sortable columns — by default the table's columns limited to `$visible` and without `$hidden` ones — and `?sort_direction` only `asc` or `desc`; other values return `422` instead of being ignored. Override `get{Action}SortableColumns()` to change the columns.
- `getCollectionResource()` is `protected` instead of `private`, so it can be overridden.
- `getModelClass()` memoizes the resolved model class per controller instance.
- Missing config keys fall back to the package's bundled config file instead of a separate hardcoded list.

### Deprecated

- `SortingRulesHelper`, to be removed in 2.0.0; the controller validates the sorting parameters.

### Fixed

- A convention request class that doesn't extend `FormRequest` throws a `RuntimeException` instead of resolving to an empty request.
- `export.chunk_size` below `1` is raised to `1` instead of failing the export.

## 1.5.0

### Changed

- Package renamed to `jgrygierek/laravel-automatic-crud`; the `JG\LaravelAutomaticCrud` namespace is unchanged.

## 1.4.0

### Changed

- `upsert()` no longer takes an ID from the route; it targets singleton (1:1) resources identified by the new `getUpsertAttributes()`, and `upsertModel()` now receives those attributes instead of `$id`.
- `?per_page` is capped at `pagination.max_per_page` (`100` by default); override `maxItemsPerPage()` to change it.

### Fixed

- `show`, `update`, and `destroy` qualify the route key column with the model's table, so a join in `modifyQuery()` no longer fails with an ambiguous column error.
- Model resolution removes only the trailing `Controller` from the controller class name (`ControllerLogController` resolves to `ControllerLog`).
- Pagination reads `?pagination`, `?per_page`, and `?page` from the resolved `index` request, so values set in its `prepareForValidation()` apply.
- `export` no longer breaks off mid-download when an array or object value can't be encoded as JSON.
- `export` no longer fails with `500` for an unsorted query on a model without a primary key.
- `store`, `update`, `destroy`, and `upsert` open their transaction on the model's connection instead of the default one.
- A non-boolean `?pagination` no longer disables pagination and a non-integer `?per_page` no longer returns one item per page; both fall back to the defaults.

## 1.3.0

### Added

- `SortingRulesHelper::rules()` returns validation rules restricting `sort_by` and `sort_direction`.

### Fixed

- `show`, `update`, `destroy`, and `upsert` in nested routes now look up the record by the last route parameter instead of the first one.
- `applyRequest()` no longer returns a request memoized during an earlier request when the controller instance is reused.
- An invalid `sort_direction` falls back to `asc` and a non-string `sort_by` is ignored, instead of failing with `500`.

## 1.2.0

### Added

- `ExportTrait` adds an optional `export()` action streaming a CSV download.

## 1.1.0

### Added

- `UpsertTrait` adds an optional `upsert()` action.

### Fixed

- Convention-based events are now dispatched after the enclosing transaction commits, instead of possibly before an outer transaction finishes.

## 1.0.0 (2026-08-25)

### Added

- Route binding field support for `show`, `update`, and `destroy`.
- Convention-based event dispatching for `store`, `update`, and `destroy`, with `getEventNamespace()`/`getEvents()` overrides.
- `withoutGlobalScopes()` hook.
- `createModel()`, `updateModel()`, and `deleteModel()` persistence hooks.

### Changed

- `findModel()` now applies `modifyQuery()`, so `show`, `update`, and `destroy` respect the same query scoping as `index`.
- `findModel()` is now `protected` instead of `private`.
- `store()` and `update()` now build the resource response after the database transaction commits.
- `applyRequest()` now memoizes the resolved request, so resolving it more than once no longer re-validates it.
- `store()` now resolves and validates the request before opening the database transaction.
- Named configuration selection is now controlled via `getConfigName()` instead of the `$configName` property.

### Fixed

- `AutomaticCrudServiceProvider` is now registered under `extra.laravel.providers` in `composer.json`, so Laravel's package auto-discovery picks it up.
- `dispatchEvent()` now throws when a class explicitly mapped in `getEvents()` doesn't exist, instead of silently skipping it.
