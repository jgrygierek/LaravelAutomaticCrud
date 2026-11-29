<?php

declare(strict_types=1);

namespace JG\LaravelAutomaticCrud\Tests\Feature\Controllers\Index;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use InvalidArgumentException;
use JG\LaravelAutomaticCrud\Enums\FilterOperator;
use JG\LaravelAutomaticCrud\Tests\Feature\CrudTestCase;
use JG\LaravelAutomaticCrud\Tests\Support\Controllers\ItemController;
use JG\LaravelAutomaticCrud\Tests\Support\Models\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class FilteringTest extends CrudTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Item::factory()->create(['name' => 'Alpha']);
        Item::factory()->create(['name' => 'Beta', 'secret' => 'hidden']);
        Item::factory()->create(['name' => 'Gamma']);
        Item::factory()->create(['name' => 'Al_pha']);
    }

    private function useFilterableColumns(array $columns): void
    {
        $this->app->instance(ItemController::class, new class($columns) extends ItemController
        {
            public function __construct(private readonly array $columns) {}

            protected function getModelClass(): string
            {
                return Item::class;
            }

            protected function getIndexFilterableColumns(): array
            {
                return $this->columns;
            }
        });
    }

    private function getNames(string $query): array
    {
        return collect($this->getJson('/items?' . $query)->assertOk()->json('data'))->pluck('name')->all();
    }

    #[Test]
    #[DataProvider('filteringProvider')]
    public function filters_results(string $query, array $expectedNames): void
    {
        $this->useFilterableColumns([
            'id' => FilterOperator::cases(),
            'name' => FilterOperator::cases(),
            'secret' => FilterOperator::cases(),
        ]);

        $this->assertSame($expectedNames, $this->getNames($query));
    }

    public static function filteringProvider(): iterable
    {
        yield 'equal by shorthand' => ['filter[name]=Beta', ['Beta']];
        yield 'equal' => ['filter[name][eq]=Beta', ['Beta']];
        yield 'not equal' => ['filter[name][neq]=Beta', ['Alpha', 'Gamma', 'Al_pha']];
        yield 'greater than' => ['filter[id][gt]=2', ['Gamma', 'Al_pha']];
        yield 'greater than or equal' => ['filter[id][gte]=2', ['Beta', 'Gamma', 'Al_pha']];
        yield 'less than' => ['filter[id][lt]=2', ['Alpha']];
        yield 'less than or equal' => ['filter[id][lte]=2', ['Alpha', 'Beta']];
        yield 'like' => ['filter[name][like]=ph', ['Alpha', 'Al_pha']];
        yield 'like with wildcard characters matched literally' => ['filter[name][like]=l_p', ['Al_pha']];
        yield 'in' => ['filter[name][in]=Alpha,Gamma', ['Alpha', 'Gamma']];
        yield 'in with whitespace and empty values' => ['filter[name][in]=Alpha, Gamma,', ['Alpha', 'Gamma']];
        yield 'in without values' => ['filter[name][in]=,', []];
        yield 'null' => ['filter[secret][null]=true', ['Alpha', 'Gamma', 'Al_pha']];
        yield 'not null' => ['filter[secret][null]=0', ['Beta']];
        yield 'range on one column' => ['filter[id][gt]=1&filter[id][lt]=4', ['Beta', 'Gamma']];
        yield 'multiple columns' => ['filter[id][gte]=2&filter[secret][null]=1', ['Gamma', 'Al_pha']];
        yield 'empty values ignored' => ['filter[name]=&filter[missing]=&filter[name][between]=&filter[id][lt]=3', ['Alpha', 'Beta']];
        yield 'empty filter ignored' => ['filter=', ['Alpha', 'Beta', 'Gamma', 'Al_pha']];
    }

    #[Test]
    #[DataProvider('columnOperatorsProvider')]
    public function filters_by_operator_allowed_for_column(array $columns): void
    {
        $this->useFilterableColumns($columns);

        $this->assertSame(['Gamma', 'Al_pha'], $this->getNames('filter[id][gt]=2'));
    }

    public static function columnOperatorsProvider(): iterable
    {
        yield 'operator enums' => [['id' => [FilterOperator::Gt]]];
        yield 'operator names' => [['id' => ['gt']]];
        yield 'single operator enum' => [['id' => FilterOperator::Gt]];
        yield 'single operator name' => [['id' => 'gt']];
    }

    #[Test]
    #[DataProvider('configOperatorsProvider')]
    public function filters_by_column_with_operators_from_config(array $operators): void
    {
        config(['automatic-crud.configs.default.filtering.operators' => $operators]);
        $this->useFilterableColumns(['name']);

        $this->assertSame(['Alpha', 'Al_pha'], $this->getNames('filter[name][like]=ph'));
    }

    public static function configOperatorsProvider(): iterable
    {
        yield 'operator names' => [['like']];
        yield 'operator enums' => [[FilterOperator::Like]];
    }

    #[Test]
    #[DataProvider('controllerOperatorsProvider')]
    public function filters_by_column_with_operators_from_controller_override(array $operators): void
    {
        $this->app->instance(ItemController::class, new class($operators) extends ItemController
        {
            public function __construct(private readonly array $operators) {}

            protected function getModelClass(): string
            {
                return Item::class;
            }

            protected function getIndexFilterableColumns(): array
            {
                return ['name'];
            }

            protected function defaultFilterOperators(): array
            {
                return $this->operators;
            }
        });

        $this->assertSame(['Alpha', 'Gamma'], $this->getNames('filter[name][in]=Alpha,Gamma'));
        $this->getJson('/items?filter[name]=Beta')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('filter.name.eq');
    }

    public static function controllerOperatorsProvider(): iterable
    {
        yield 'operator enums' => [[FilterOperator::In]];
        yield 'operator names' => [['in']];
    }

    #[Test]
    public function filters_by_qualified_column(): void
    {
        $this->useFilterableColumns(['items.name']);

        $this->assertSame(['Beta'], $this->getNames('filter[items.name]=Beta'));
    }

    #[Test]
    public function filters_by_in_without_empty_values(): void
    {
        $this->useFilterableColumns(['name']);
        Item::factory()->create(['name' => '']);

        $this->assertSame(['Alpha'], $this->getNames('filter[name][in]=Alpha,'));
    }

    #[Test]
    public function groups_existing_where_clauses_before_applying_filters(): void
    {
        $this->app->instance(ItemController::class, new class extends ItemController
        {
            protected function getModelClass(): string
            {
                return Item::class;
            }

            protected function modifyQuery(Builder $query): Builder
            {
                return $query->where('name', 'Beta')->orWhere('name', 'Gamma');
            }

            protected function getIndexFilterableColumns(): array
            {
                return ['id' => [FilterOperator::Gt]];
            }
        });

        $this->assertSame(['Gamma'], $this->getNames('filter[id][gt]=2'));
    }

    #[Test]
    public function ignores_filters_when_no_columns_are_filterable(): void
    {
        $this->getJson('/items?filter[missing]=value')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    #[Test]
    #[TestWith(['filter[missing]=%20'])]
    #[TestWith(['filter[name][between]=%20'])]
    #[TestWith(['filter[id][lt]=%00'])]
    #[TestWith(['filter[secret][null]=%20'])]
    public function ignores_filters_with_untrimmed_blank_values(string $query): void
    {
        $this->withoutMiddleware([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $this->useFilterableColumns(['id' => [FilterOperator::Gt], 'name', 'secret' => [FilterOperator::Null]]);

        $this->getJson('/items?' . $query)
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    #[Test]
    #[TestWith(['filter[name]=%20Beta%20'])]
    #[TestWith(['filter[name][like]=%20et'])]
    public function trims_filter_values(string $query): void
    {
        $this->withoutMiddleware([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $this->useFilterableColumns(['name' => [FilterOperator::Eq, FilterOperator::Like]]);

        $this->assertSame(['Beta'], $this->getNames($query));
    }

    #[Test]
    public function skips_filterable_columns_when_request_has_no_filter(): void
    {
        $this->app->instance(ItemController::class, new class extends ItemController
        {
            protected function getModelClass(): string
            {
                return Item::class;
            }

            protected function getIndexFilterableColumns(): array
            {
                throw new RuntimeException('Filterable columns resolved without filter.');
            }
        });

        $this->getJson('/items')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    #[Test]
    #[DataProvider('invalidFilteringProvider')]
    public function returns_422_when_filter_is_invalid(string $query, string $invalidField): void
    {
        $this->useFilterableColumns([
            'id' => FilterOperator::cases(),
            'name' => FilterOperator::cases(),
            'secret' => FilterOperator::cases(),
        ]);

        $this->getJson('/items?' . $query)
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors($invalidField);
    }

    public static function invalidFilteringProvider(): iterable
    {
        yield 'filter as string' => ['filter=name', 'filter'];
        yield 'unknown column' => ['filter[missing]=value', 'filter.missing'];
        yield 'wildcard column' => ['filter[*]=value', 'filter.*'];
        yield 'unknown column with dot' => ['filter[items.missing]=value', 'filter.items.missing'];
        yield 'unknown operator with dot' => ['filter[name][eq.like]=value', 'filter.name.eq.like'];
        yield 'unknown operator' => ['filter[name][between]=value', 'filter.name.between'];
        yield 'value as list' => ['filter[name][]=Beta', 'filter.name.0'];
        yield 'operator value as array' => ['filter[name][eq][]=Beta', 'filter.name.eq'];
        yield 'in value as array' => ['filter[name][in][]=Beta', 'filter.name.in'];
        yield 'null value not boolean' => ['filter[secret][null]=maybe', 'filter.secret.null'];
    }

    #[Test]
    public function returns_422_with_all_invalid_filters(): void
    {
        $this->useFilterableColumns(['id', 'name']);

        $this->getJson('/items?filter[missing]=value&filter[name][between]=value&filter[name][eq][]=Beta')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['filter.missing', 'filter.name.between', 'filter.name.eq'])
            ->assertJsonValidationErrors([
                'filter.missing' => 'The filter.missing field is prohibited.',
                'filter.name.between' => 'The filter.name.between field is prohibited.',
            ]);
    }

    #[Test]
    public function returns_422_when_qualified_column_value_is_invalid(): void
    {
        $this->useFilterableColumns(['items.name']);

        $this->getJson('/items?filter[items.name][eq][]=Beta')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('filter.items.name.eq');
    }

    #[Test]
    public function returns_422_when_operator_is_outside_default_operators(): void
    {
        $this->useFilterableColumns(['name']);

        $this->getJson('/items?filter[name][like]=ph')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('filter.name.like');
    }

    #[Test]
    public function returns_422_when_operator_is_outside_operators_from_config(): void
    {
        config(['automatic-crud.configs.default.filtering.operators' => ['like']]);
        $this->useFilterableColumns(['name']);

        $this->getJson('/items?filter[name]=Beta')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('filter.name.eq');
    }

    #[Test]
    public function returns_422_when_operator_is_not_allowed_for_column(): void
    {
        $this->useFilterableColumns(['id' => [FilterOperator::Gt]]);

        $this->getJson('/items?filter[id][lt]=2')
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('filter.id.lt');
    }

    #[Test]
    #[DataProvider('unsupportedOperatorProvider')]
    public function throws_exception_when_configured_operator_is_not_supported(array $config, array $columns, string $message): void
    {
        config(['automatic-crud.configs.default.filtering.operators' => $config]);
        $this->useFilterableColumns($columns);
        $this->withoutExceptionHandling();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->getJson('/items?filter[name]=Beta');
    }

    public static function unsupportedOperatorProvider(): iterable
    {
        yield 'default operator' => [['equals'], ['name'], 'Default filter operator [equals] is not supported.'];
        yield 'column operator' => [['eq'], ['name' => ['equals']], 'Filter operator [equals] of column [name] is not supported.'];
    }
}
