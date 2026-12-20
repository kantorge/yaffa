<?php

namespace App\Http\Requests;

use Closure;

class DashboardLayoutRequest extends FormRequest
{
    /**
     * The available widgets are known only by the frontend, which ignores unknown types.
     */
    public function rules(): array
    {
        return [
            'layout' => ['present', 'nullable', 'list', 'max:50'],
            'layout.*' => [
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_numeric($value['x'] ?? null) && is_numeric($value['w'] ?? null) && $value['x'] + $value['w'] > 12) {
                        $fail(__('The widget does not fit in the 12 columns of the dashboard.'));
                    }
                },
            ],
            'layout.*.type' => ['required', 'string', 'distinct', 'alpha_dash:ascii', 'max:50'],
            'layout.*.x' => ['required', 'integer', 'between:0,11'],
            'layout.*.w' => ['required', 'integer', 'between:1,12'],
            'restore_onboarding' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The layout to store, with nothing but the known keys. Null means the default layout.
     *
     * @return list<array{type: string, x: int, w: int}>|null
     */
    public function layout(): ?array
    {
        $layout = $this->validated('layout');

        return $layout === null ? null : array_map(fn (array $widget): array => [
            'type' => $widget['type'],
            'x' => (int) $widget['x'],
            'w' => (int) $widget['w'],
        ], array_values($layout));
    }
}
