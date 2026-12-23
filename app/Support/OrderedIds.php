<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class OrderedIds
{
    public static function rules(): array
    {
        return [
            'ids' => ['bail', 'required', 'array', 'list', 'min:1'],
            'ids.*' => [
                'bail',
                'required',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (!is_int($value) && !is_string($value)) {
                        $fail('The :attribute must be a positive integer ID.');
                    }
                },
                'integer',
                'min:1',
                'distinct',
            ],
        ];
    }

    /**
     * Replace the order of the entire scoped list, never a partial list.
     * Membership is checked under the same transaction as the writes.
     */
    public static function apply(
        Builder $scope,
        array $ids,
        string $column = 'sort_order',
        string $message = 'Изпрати всички елементи от списъка точно веднъж.'
    ): void {
        if (!array_is_list($ids) || $ids === []) {
            throw ValidationException::withMessages(['ids' => $message]);
        }

        $scope->getModel()->getConnection()->transaction(function () use ($scope, $ids, $column, $message): void {
            $current = (clone $scope)
                ->reorder()
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn($id): int => (int) $id)
                ->all();

            $submitted = array_map(static fn($id): int => (int) $id, $ids);
            $sorted = $submitted;
            sort($sorted, SORT_NUMERIC);

            if ($current !== $sorted) {
                throw ValidationException::withMessages(['ids' => $message]);
            }

            foreach ($submitted as $position => $id) {
                (clone $scope)->whereKey($id)->update([$column => $position]);
            }
        });
    }
}
