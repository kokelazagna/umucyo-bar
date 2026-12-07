<?php

namespace App\Http\Requests\Tables;

use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\BarTable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy settings_table_store / settings_table_update (settings_controller.php:83-131)
 * and validate_table_form (settings_validator.php:14). The code is upper-cased.
 * An update answers the legacy generic message for any invalid field. A table
 * of another organization in the URL is a 404 (U6; legacy said "saved").
 */
class TableRequest extends FormRequest
{
    use LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:settings.manage`
    }

    protected function prepareForValidation(): void
    {
        $id = $this->route('table');
        if ($id !== null && ! BarTable::query()->whereKey((int) $id)->whereHas('area')->exists()) {
            abort(404);
        }
    }

    protected function checks(): array
    {
        $data = $this->tableData();
        $error = match (true) {
            $data['code'] === '' || mb_strlen($data['code']) > 20 => ['code', 'Enter a table code such as T07.'],
            $data['area_id'] <= 0 => ['area_id', 'Choose a service area for the table.'],
            $data['capacity'] < 1 || $data['capacity'] > 100 => ['capacity', 'Capacity must be from 1 to 100 seats.'],
            default => null,
        };
        if ($error === null) {
            return [];
        }

        return [$error[0] => $this->route('table') !== null ? 'Check the table code, area and capacity.' : $error[1]];
    }

    /** @return array{code: string, area_id: int, capacity: int, floor_position: string, active: bool} */
    public function tableData(): array
    {
        $int = fn (string $key): int => is_scalar($this->input($key)) ? (int) $this->input($key) : 0;

        return [
            'code' => strtoupper($this->text('code')), // legacy strtoupper (ASCII only)
            'area_id' => $int('area_id'),
            'capacity' => $int('capacity'),
            'floor_position' => mb_substr($this->text('floor_position'), 0, 40),
            'active' => ! empty($this->input('active')),
        ];
    }
}
