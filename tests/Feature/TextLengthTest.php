<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use RoundlyConsulting\Addresses\Address;
use RoundlyConsulting\Addresses\DataTransferObjects\AddressData;
use RoundlyConsulting\Addresses\Tests\TestModel;

dataset('text fields', [
    'name' => ['name'],
    'city' => ['city'],
    'street' => ['street'],
    'postal_code' => ['postal_code'],
    'country_iso' => ['country_iso'],
]);

function addressDataWith(string $field, string $value): AddressData
{
    $fields = ['city' => 'Bratislava', 'street' => 'Main 1', 'postalCode' => '81101', 'countryIso' => 'SK', 'name' => 'HQ'];
    $fields[match ($field) {
        'postal_code' => 'postalCode',
        'country_iso' => 'countryIso',
        default => $field,
    }] = $value;

    return new AddressData(...$fields);
}

it('refuses text longer than its column with a 422', function (string $field): void {
    try {
        addressDataWith($field, str_repeat('a', 256));
        $this->fail('An over-long field was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)
            ->and($exception->errors())->toBe([
                $field => ["The address field [{$field}] may not be longer than 255 characters."],
            ]);
    }
})->with('text fields');

it('accepts 255 characters counted as characters, not bytes', function (string $field): void {
    $data = addressDataWith($field, str_repeat('ž', 255));

    expect($data->toAttributes()[$field])->toBe(str_repeat('ž', 255));
})->with('text fields');

it('checks the trimmed value', function (): void {
    $data = AddressData::make(city: '  '.str_repeat('a', 255).'  ', street: 'Main 1', postalCode: '81101', countryIso: 'SK');

    expect(mb_strlen($data->city))->toBe(255);
});

it('writes nothing when a field is too long', function (): void {
    /** @var TestModel $owner */
    $owner = TestModel::create();

    expect(fn () => $owner->createAddress(
        city: str_repeat('a', 256),
        street: 'Main 1',
        postalCode: '81101',
        countryIsoCode: 'SK',
    ))->toThrow(ValidationException::class);

    expect(Address::query()->count())->toBe(0);
});

it('translates the message', function (): void {
    app()->setLocale('sk');

    expect(fn () => addressDataWith('street', str_repeat('a', 256)))
        ->toThrow(ValidationException::class, 'Pole adresy [street] nesmie mať viac ako 255 znakov.');
});
