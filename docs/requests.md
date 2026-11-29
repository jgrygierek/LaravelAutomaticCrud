# Requests

## Namespace override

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

## Request class convention

Given `ItemController`, the package looks for form request classes at:

| Action       | Convention                                                | Example                                           |
|--------------|-----------------------------------------------------------|---------------------------------------------------|
| index        | `{request_namespace}\{Models}\Index{Model}Request`        | `App\Http\Requests\Items\IndexItemRequest`        |
| show         | `{request_namespace}\{Models}\Show{Model}Request`         | `App\Http\Requests\Items\ShowItemRequest`         |
| store        | `{request_namespace}\{Models}\Store{Model}Request`        | `App\Http\Requests\Items\StoreItemRequest`        |
| update       | `{request_namespace}\{Models}\Update{Model}Request`       | `App\Http\Requests\Items\UpdateItemRequest`       |
| upsert       | `{request_namespace}\{Models}\Upsert{Model}Request`       | `App\Http\Requests\Items\UpsertItemRequest`       |
| destroy      | `{request_namespace}\{Models}\Destroy{Model}Request`      | `App\Http\Requests\Items\DestroyItemRequest`      |
| export       | `{request_namespace}\{Models}\Export{Model}Request`       | `App\Http\Requests\Items\ExportItemRequest`       |
| autocomplete | `{request_namespace}\{Models}\Autocomplete{Model}Request` | `App\Http\Requests\Items\AutocompleteItemRequest` |

Form requests are optional by default — if the class does not exist, the standard `request()` is used. An existing class must extend `FormRequest`, otherwise a `RuntimeException` is thrown.

For `show`, `update`, and `destroy`, the record is looked up via `findModel()` before the form request is resolved and validated, so a missing record always returns `404` regardless of the request body or authorization outcome.

## Force custom requests

Set `requests.force_custom` to `true` to throw a `RuntimeException` when a request class is missing instead of silently falling back:

```php
// config/automatic-crud.php
'requests' => [
    'force_custom' => true,
],
```

## Only validated fields

Set `requests.only_validated` to `true` (requires `force_custom` to also be `true`) to pass only `$request->validated()` fields to `create()` / `update()` / `upsert()`:

```php
// config/automatic-crud.php
'requests' => [
    'force_custom'   => true,
    'only_validated' => true,
],
```

## Reusing an already-resolved request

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
