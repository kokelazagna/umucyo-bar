<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Legacy category_controller.php `category_store`/`category_update`:
 * name required, max 80; unique per organization; description cut to 255.
 * Inputs are trimmed and '' becomes null (Laravel middleware = legacy post_text).
 */
class CategoryRequest extends FormRequest
{
    use FindsRouteRecord;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:catalog.manage`; record: CategoryPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('category', Category::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        $name = 'Category name is required (maximum 80 characters).';

        return ['name.required' => $name, 'name.string' => $name, 'name.max' => $name];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('name')) {
                return;
            }
            $id = (int) $this->route('category');
            $exists = Category::query()->where('name', $this->input('name'))->whereKeyNot($id)->exists();
            if ($exists) {
                $validator->errors()->add('name', $id > 0
                    ? 'Another category already uses this name.'
                    : 'A category with this name already exists.');
            }
        }];
    }

    /** @return array{name: string, description: ?string} */
    public function categoryData(): array
    {
        $description = (string) $this->input('description', '');

        return [
            'name' => (string) $this->input('name'),
            'description' => $description !== '' ? mb_substr($description, 0, 255) : null,
        ];
    }
}
