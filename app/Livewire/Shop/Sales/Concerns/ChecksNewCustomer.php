<?php

namespace App\Livewire\Shop\Sales\Concerns;

use App\Models\Customer;
use Illuminate\Validation\ValidationException;

/**
 * The checks behind "+ New" customer at a checkout. Every refusal is shown under
 * its field AND as a toast: the form sits in a scrolling modal, and a Save that
 * does nothing reads as broken.
 */
trait ChecksNewCustomer
{
    protected function checkNewCustomer(array $extraRules = []): void
    {
        $this->resetValidation();
        $this->newCustomerPhone = Customer::normalisePhone($this->newCustomerPhone);

        try {
            $this->validate([
                'newCustomerName'  => 'required|string|min:2|max:100',
                'newCustomerPhone' => ['required', 'string', 'min:10', 'max:20'],
                'newCustomerEmail' => 'nullable|email|max:100',
            ] + $extraRules, [
                'newCustomerName.required'  => 'Enter the customer\'s name.',
                'newCustomerName.min'       => 'The name needs at least 2 letters.',
                'newCustomerPhone.required' => 'Enter the phone number.',
                'newCustomerPhone.min'      => 'Enter a full phone number, like 0788123456.',
                'newCustomerEmail.email'    => 'That email address is not valid.',
            ]);

            // One account per number per shop, deleted records included (the database says so)
            $taken = Customer::withTrashed()->where('shop_id', $this->shopId)->where('phone', $this->newCustomerPhone)->first();
            if ($taken) {
                throw ValidationException::withMessages(['newCustomerPhone' => $taken->trashed()
                    ? "{$taken->phone} belongs to a removed customer record. Ask the owner to restore it or use another number."
                    : "{$taken->phone} is already registered at this shop as {$taken->name}. Search for them instead."]);
            }
        } catch (ValidationException $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->validator->errors()->first()]);

            throw $e;
        }
    }
}
