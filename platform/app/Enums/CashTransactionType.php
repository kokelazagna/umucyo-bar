<?php

namespace App\Enums;

/** Mirrors the enum column(s) cash_transactions.txn_type exactly. */
enum CashTransactionType: string
{
    case Sale = 'sale';
    case DebtPayment = 'debt_payment';
    case Deposit = 'deposit';
    case SupplierPayment = 'supplier_payment';
    case Expense = 'expense';
    case OwnerWithdrawal = 'owner_withdrawal';
    case Refund = 'refund';
}
