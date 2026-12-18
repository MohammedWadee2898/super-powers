<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveBankRequest;
use App\Models\Bank;
use Illuminate\Http\RedirectResponse;

class BankController extends Controller
{
    public function store(SaveBankRequest $request): RedirectResponse
    {
        return $this->save($request, new Bank);
    }

    public function update(SaveBankRequest $request, Bank $bank): RedirectResponse
    {
        return $this->save($request, $bank);
    }

    private function save(SaveBankRequest $request, Bank $bank): RedirectResponse
    {
        $bank->fill($request->validated())->save();

        return redirect()->route('settings.payments.index')->with('status', 'تم حفظ بيانات البنك.');
    }
}
