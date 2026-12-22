<?php

namespace App\Actions\Expenses;

use App\Enums\CashTransactionType;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Catalog\LegacyCodes;
use App\Support\Expenses\ExpenseInput;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * W22: record an operating expense (legacy expense_service.php
 * create_expense). Owner withdrawals are NOT expenses (cash management).
 *
 * ONE transaction: (a category typed on the form, audit
 * `expense_category_create`), the open session FOR UPDATE (P-023 M2);
 * cash needs that session and enough cash in it; the expenses row
 * (EXP-#### global sequence, cash_session_id = the open session for ANY
 * method, like legacy, P-024); cash → `expense`/out with the description;
 * audit `expense_create` "{n} RWF: {description}". Up to 3 attempts when two
 * saves compute the same code.
 */
class CreateExpense
{
    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    public function __invoke(ExpenseInput $input, int $userId): Expense
    {
        if ($input->failed()) {
            throw new LogicException('CreateExpense needs a valid ExpenseInput.');
        }
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Expense => $this->save($input, $userId));
            } catch (QueryException $e) {
                if (! DatabaseErrors::isDuplicate($e, 'expense_code') || $attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    private function save(ExpenseInput $input, int $userId): Expense
    {
        $d = $input->data;
        $categoryId = $d['category_id'];
        if ($input->newCategory !== null) {
            $category = ExpenseCategory::create(['name' => $input->newCategory, 'status' => 'active']);
            $categoryId = (int) $category->id;
            $this->audit->record('expense_category_create', $userId, 'expense_category', $category->id,
                $input->newCategory.' (added from the expense form)');
        }

        $session = $this->ledger->lockOpenSession();
        if ($d['payment_method'] === 'cash') {
            if ($session === null) {
                throw ValidationException::withMessages(['payment_method' => 'Open a cash session first: cash expenses are paid from the till.']);
            }
            $this->ledger->assertCashAvailable($session, $d['amount']);
        }

        $expense = LegacyCodes::issueExpense(fn (string $code): Expense => Expense::create([
            'expense_code' => $code,
            'expense_category_id' => $categoryId,
            'cash_session_id' => $session?->id,
            'description' => $d['description'],
            'amount' => $d['amount'],
            'payment_method' => $d['payment_method'],
            'expense_date' => $d['expense_date'],
            'recorded_by' => $userId,
        ]));
        if ($d['payment_method'] === 'cash') {
            $this->ledger->record($session, CashTransactionType::Expense, $d['amount'], 'expense', $expense->id, $d['description'], $userId);
        }
        $this->audit->record('expense_create', $userId, 'expense', $expense->id, CashLedger::rwf0($d['amount']).' RWF: '.$d['description']);

        return $expense;
    }
}
