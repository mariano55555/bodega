<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\DocumentDateNotTooOld;
use Illuminate\Support\Facades\Validator;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->user = User::factory()->forCompany($this->company)->create();
    $this->warehouse = Warehouse::factory()->create(['company_id' => $this->company->id, 'is_active' => true]);
    $this->product = Product::factory()->create(['company_id' => $this->company->id, 'is_active' => true]);
    $this->actingAs($this->user);
});

function futureDateValidator(string $date): Illuminate\Contracts\Validation\Validator
{
    return Validator::make(['document_date' => $date], [
        'document_date' => ['required', 'date', new DocumentDateNotTooOld],
    ]);
}

test('the rule rejects a date of a month that has not arrived, even without a configured minimum', function () {
    $validator = futureDateValidator(now()->addMonthNoOverflow()->startOfMonth()->toDateString());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('document_date'))->toBe('La fecha del documento no puede ser futura.');
});

test('the rule rejects tomorrow', function () {
    expect(futureDateValidator(now()->addDay()->toDateString())->fails())->toBeTrue();
});

test('the rule accepts today and past dates of an open period', function () {
    expect(futureDateValidator(now()->toDateString())->passes())->toBeTrue()
        ->and(futureDateValidator(now()->subDay()->toDateString())->passes())->toBeTrue();
});

test('the rule still rejects dates older than the company minimum', function () {
    $this->company->update(['settings' => ['document_date_min_years_back' => 0]]);

    $validator = futureDateValidator(now()->subYears(2)->toDateString());

    expect($validator->errors()->first('document_date'))->toContain('no puede ser anterior');
});

test('the rule rejects future dates for a super admin without company', function () {
    $this->actingAs(User::factory()->create(['company_id' => null]));

    expect(futureDateValidator(now()->addMonths(2)->toDateString())->fails())->toBeTrue();
});

dataset('document screens', [
    'purchase' => ['purchases.create', 'details'],
    'donation' => ['donations.create', 'details'],
    'transfer' => ['inventory.transfers.create', 'products'],
    'dispatch' => ['dispatches.create', 'details'],
    'internal production' => ['internal-productions.create', 'details'],
]);

test('the document screen refuses a date of next month', function (string $component, string $linesProperty) {
    $test = Volt::test($component);

    $lines = $test->get($linesProperty);
    $lines[0]['product_id'] = $this->product->id;

    $test->set($linesProperty, $lines)
        ->set('document_date', now()->addMonthNoOverflow()->startOfMonth()->addDays(14)->toDateString())
        ->call('save')
        ->assertHasErrors(['document_date']);
})->with('document screens');

test('the document screen does not flag today as a future date', function (string $component, string $linesProperty) {
    $test = Volt::test($component);

    $lines = $test->get($linesProperty);
    $lines[0]['product_id'] = $this->product->id;

    $test->set($linesProperty, $lines)
        ->set('document_date', now()->toDateString())
        ->call('save')
        ->assertHasNoErrors(['document_date']);
})->with('document screens');
