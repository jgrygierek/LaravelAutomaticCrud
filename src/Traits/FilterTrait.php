<?php

declare(strict_types=1);

namespace JG\LaravelAutomaticCrud\Traits;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use JG\LaravelAutomaticCrud\Enums\FilterOperator;
use JG\LaravelAutomaticCrud\Helpers\QueryHelper;

trait FilterTrait
{
    abstract protected function getConfig(string $key): mixed;

    /**
     * @return array<int|string, mixed>
     */
    abstract private function resolveActionColumns(string $type): array;

    /**
     * @return array<int|string, string|FilterOperator|list<FilterOperator|string>>
     */
    protected function getIndexFilterableColumns(): array
    {
        return [];
    }

    /**
     * @return array<int, FilterOperator|string>
     */
    protected function defaultFilterOperators(): array
    {
        return Arr::wrap($this->getConfig('filtering.operators'));
    }

    protected function applyFiltering(Builder $query, Request $request): Builder
    {
        if (!$request->filled('filter')) {
            return $query;
        }

        $columns = $this->resolveFilterableColumns();

        if ($columns === []) {
            return $query;
        }

        $filters = $this->validateFiltering($request->input('filter'), $columns);
        QueryHelper::groupWheres($query);

        foreach ($filters as $column => $conditions) {
            foreach ($conditions as $operator => $value) {
                $this->applyFilter($query, $query->qualifyColumn((string) $column), FilterOperator::from((string) $operator), $value);
            }
        }

        return $query;
    }

    /**
     * @param  array<string, array<int, FilterOperator>>  $columns
     * @return array<int|string, array<int|string, mixed>>
     */
    private function validateFiltering(mixed $filters, array $columns): array
    {
        Validator::make(['filter' => $filters], ['filter' => ['array']])->validate();

        $filters = array_filter(array_map(
            static fn (mixed $conditions): array => array_filter(
                array_map(
                    static fn (mixed $value): mixed => is_string($value) ? trim($value) : $value,
                    is_array($conditions) ? $conditions : [FilterOperator::Eq->value => $conditions],
                ),
                static fn (mixed $value): bool => $value !== null && $value !== '',
            ),
            $filters,
        ));
        $rules = [];

        foreach ($filters as $column => $conditions) {
            $field = 'filter.' . str_replace('.', '\.', (string) $column);

            if (!isset($columns[$column])) {
                $rules[$field] = ['missing'];

                continue;
            }

            foreach (array_keys($conditions) as $operator) {
                $filterOperator = FilterOperator::tryFrom((string) $operator);

                $rules[$field . '.' . str_replace('.', '\.', (string) $operator)] = in_array($filterOperator, $columns[$column], true)
                    ? $this->getFilterValueRules($filterOperator)
                    : ['missing'];
            }
        }

        Validator::make(['filter' => $filters], $rules, ['missing' => __('validation.prohibited')])->validate();

        return $filters;
    }

    /**
     * @return list<mixed>
     */
    private function getFilterValueRules(FilterOperator $operator): array
    {
        return $operator === FilterOperator::Null
            ? [
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null) {
                        $fail('validation.boolean')->translate();
                    }
                },
            ]
            : ['string'];
    }

    private function applyFilter(Builder $query, string $column, FilterOperator $operator, mixed $value): void
    {
        match ($operator) {
            FilterOperator::Eq => $query->where($column, $value),
            FilterOperator::Neq => $query->where($column, '!=', $value),
            FilterOperator::Gt => $query->where($column, '>', $value),
            FilterOperator::Gte => $query->where($column, '>=', $value),
            FilterOperator::Lt => $query->where($column, '<', $value),
            FilterOperator::Lte => $query->where($column, '<=', $value),
            FilterOperator::Like => QueryHelper::whereContains($query, $column, $value),
            FilterOperator::In => $query->whereIn($column, array_filter(
                array_map(trim(...), explode(',', $value)),
                static fn (string $item): bool => $item !== '',
            )),
            FilterOperator::Null => $query->whereNull($column, not: !filter_var($value, FILTER_VALIDATE_BOOLEAN)),
        };
    }

    /**
     * @return array<string, array<int, FilterOperator>>
     */
    private function resolveFilterableColumns(): array
    {
        $columns = [];
        $defaultOperators = $this->normalizeFilterOperators($this->defaultFilterOperators());

        foreach ($this->resolveActionColumns('Filterable') as $key => $value) {
            if (is_int($key)) {
                $columns[$value] = $defaultOperators;
            } else {
                $columns[$key] = $this->normalizeFilterOperators($value, $key);
            }
        }

        return $columns;
    }

    /**
     * @param  FilterOperator|string|array<int, FilterOperator|string>  $operators
     * @return array<int, FilterOperator>
     */
    private function normalizeFilterOperators(FilterOperator|string|array $operators, ?string $column = null): array
    {
        return array_map(
            static fn (FilterOperator|string $operator): FilterOperator => $operator instanceof FilterOperator
                ? $operator
                : (FilterOperator::tryFrom($operator) ?? throw new InvalidArgumentException($column === null
                    ? sprintf('Default filter operator [%s] is not supported.', $operator)
                    : sprintf('Filter operator [%s] of column [%s] is not supported.', $operator, $column))),
            Arr::wrap($operators),
        );
    }
}
