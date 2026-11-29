# Resources

## Namespace override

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

## Resource class convention

Given `ItemController`, the package looks for resource classes at:

| Type                  | Used by                                 | Convention                                         | Example                                       |
|-----------------------|-----------------------------------------|----------------------------------------------------|-----------------------------------------------|
| Resource              | `show`, `store`, `update`, `upsert`     | `{resource_namespace}\{Model}Resource`             | `App\Http\Resources\ItemResource`             |
| Collection resource   | `index` (applied to each record)        | `{resource_namespace}\{Model}CollectionResource`   | `App\Http\Resources\ItemCollectionResource`   |
| Export resource       | `export` (applied to each record)       | `{resource_namespace}\{Model}ExportResource`       | `App\Http\Resources\ItemExportResource`       |
| Autocomplete resource | `autocomplete` (applied to each record) | `{resource_namespace}\{Model}AutocompleteResource` | `App\Http\Resources\ItemAutocompleteResource` |

If `{Model}Resource` is not found, `JsonResource` is used as a fallback. If `{Model}CollectionResource` is not found, it falls back to `{Model}Resource`, then
`JsonResource`. If `{Model}AutocompleteResource` is not found, the package's `AutocompleteResource` is used. `{Model}ExportResource` has no fallback — a `RuntimeException` is thrown when it's missing.

## Resource class override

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
