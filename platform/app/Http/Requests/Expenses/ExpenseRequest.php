<?php

namespace App\Http\Requests\Expenses;

use App\Support\Expenses\ExpenseInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Legacy expense_controller.php `expense_store`: the form is read and checked by ExpenseInput. */
class ExpenseRequest extends FormRequest
{
    private ?ExpenseInput $expense = null;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:expenses.manage`
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->expenseInput()->errors as $key => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        }];
    }

    public function expenseInput(): ExpenseInput
    {
        return $this->expense ??= (new ExpenseInput)->collect($this->all());
    }
}
