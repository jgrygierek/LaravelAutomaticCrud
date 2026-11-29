# Events

## Namespace override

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

## Event class convention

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

`upsert` dispatches the `Created` or `Updated` event, depending on whether it created or updated the record. `index`, `show`, `export`, and `autocomplete` never dispatch events.

## Event class override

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
