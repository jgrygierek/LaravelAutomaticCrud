# Controllers

## Namespace override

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

## Model class override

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

## Customizing the query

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

`modifyQuery()` is also applied when `show`, `update`, `destroy`, and `upsert` look up a record, so scoping such as multi-tenancy or ownership filters is enforced consistently everywhere, not just on `index`.

## Looking up records by a custom key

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

## Skipping global scopes

All actions apply any global scopes registered on the model. Override `withoutGlobalScopes()` to exclude specific global scopes across all of them:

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

## Customizing persistence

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
