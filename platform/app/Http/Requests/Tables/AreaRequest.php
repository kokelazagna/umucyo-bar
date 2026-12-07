<?php

namespace App\Http\Requests\Tables;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\BarArea;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy settings_area_store / settings_area_update (settings_controller.php:45-81)
 * and validate_area (settings_validator.php:6). A foreign area in the URL is a 404.
 */
class AreaRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:settings.manage`
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('area', BarArea::class);
    }

    protected function checks(): array
    {
        $name = $this->text('name');

        return ['name' => mb_strlen($name) >= 2 && mb_strlen($name) <= 80 ? null : 'Enter an area name (2 to 80 characters).'];
    }

    /** @return array{name: string, sort_order: int, active: bool} */
    public function areaData(): array
    {
        $sort = $this->input('sort_order');

        return ['name' => $this->text('name'), 'sort_order' => is_scalar($sort) ? (int) $sort : 0, 'active' => ! empty($this->input('active'))];
    }
}
