<?php

namespace App\Http\Controllers;

use App\Models\Borrowing;
use App\Models\FinePayment;
use App\Models\LibrarySetting;
use App\Services\FineLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FineController extends Controller
{
    public function index(Request $request, FineLedger $ledger): Response
    {
        $member = $request->user();
        $defaultRate = FineLedger::cents(LibrarySetting::values()['daily_fine_rate']);
        $loans = $ledger->chargeableLoans($member)->withPaidFines()->with(['book:id,title,isbn', 'finePayments:id,borrowing_id,amount_cents'])
            ->latest('due_date')->latest('id')->paginate(15)->through(fn (Borrowing $loan) => [
                ...$loan->only('id', 'due_date', 'status', 'book'),
                'fine_payments' => $loan->finePayments,
                ...$ledger->amounts($loan, $defaultRate),
            ]);

        return Inertia::render('Fines', ['loans' => $loans, 'balance' => $ledger->balance($member, $defaultRate)]);
    }

    public function store(Request $request, Borrowing $borrowing, FineLedger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,999999.99'],
            'method' => ['required', Rule::in(FinePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'submission_key' => ['required', 'uuid'],
        ]);
        try {
            $payment = $ledger->recordPayment($borrowing, $request->user(), $data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['amount' => 'This payment was just submitted. Check the member record for its receipt.']);
        }

        return redirect()->route('fine-receipts.show', $payment)->with('success', 'Fine payment recorded.');
    }

    public function receipt(Request $request, FinePayment $payment): Response
    {
        $payment->load(['borrowing.book:id,title', 'borrowing.user:id,name', 'operator:id,name']);
        $admin = $request->user()->role === 'admin';
        abort_unless($admin || $request->user()->id === $payment->borrowing->user_id, 404);

        return Inertia::render('FineReceipt', [
            'receipt' => $payment->only('id', 'created_at', 'amount_cents', 'balance_after_cents', 'method', 'reference'),
            'title' => $payment->borrowing->book->title,
            'member' => $payment->borrowing->user->only('id', 'name'),
            'recordedBy' => $payment->operator->name,
            'admin' => $admin,
        ]);
    }
}
