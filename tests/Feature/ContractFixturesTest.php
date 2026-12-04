<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RoundlyConsulting\Addresses\Contracts\CountryResolver;
use RoundlyConsulting\Addresses\DataTransferObjects\AddressData;
use RoundlyConsulting\Addresses\Enums\AddressType;
use RoundlyConsulting\Addresses\Facades\Addresses;
use RoundlyConsulting\Addresses\Http\Resources\AddressResource;
use RoundlyConsulting\Addresses\Tests\Support\StaticCountryResolver;
use RoundlyConsulting\Addresses\Tests\TestModel;

/*
 * The contract fixtures the Rust twin (addresses-for-rust-laravel) copies byte-identical: the
 * package table's SQLite schema and the wire shapes of a fixed scenario (AddressResource,
 * formatting, country names, type labels). Run with ADDRESSES_WRITE_CONTRACT=1 to rewrite them.
 */

function addressesContract(string $name, string $actual): void
{
    $path = __DIR__.'/../Fixtures/contract/'.$name;

    if (getenv('ADDRESSES_WRITE_CONTRACT') === '1') {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $actual);
    }

    expect($actual)->toBe((string) file_get_contents($path), "contract fixture [{$name}]");
}

/** @param array<mixed> $value */
function addressesContractJson(array $value): string
{
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
}

it('matches the schema contract fixture', function (): void {
    // The fixture is the SQLite schema the Rust twin compares against; other engines report it differently.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The schema fixture is the SQLite dump.');
    }

    $indexes = array_map(static fn (array $index): array => [
        'name' => $index['name'],
        'columns' => $index['columns'],
        'unique' => (bool) $index['unique'],
        'primary' => (bool) $index['primary'],
    ], Schema::getIndexes('addresses'));
    usort($indexes, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    $foreignKeys = array_map(static fn (array $key): array => [
        'columns' => $key['columns'],
        'foreign_table' => $key['foreign_table'],
        'foreign_columns' => $key['foreign_columns'],
        'on_update' => strtolower((string) $key['on_update']),
        'on_delete' => strtolower((string) $key['on_delete']),
    ], Schema::getForeignKeys('addresses'));

    addressesContract('schema.sqlite.json', addressesContractJson([
        'addresses' => [
            'columns' => array_map(static fn (array $column): array => [
                'name' => $column['name'],
                'type' => strtolower((string) $column['type']),
                'nullable' => (bool) $column['nullable'],
                'default' => $column['default'],
                'auto_increment' => (bool) $column['auto_increment'],
            ], Schema::getColumns('addresses')),
            'indexes' => $indexes,
            'foreign_keys' => $foreignKeys,
        ],
    ]));
});

it('matches the wire contract fixture', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-02 08:00:00', 'UTC'));
    config()->set('addresses.types', ['default', 'billing', 'head_office', 'level-2', 'postal' => 'Postal address']);
    app()->singleton(CountryResolver::class, StaticCountryResolver::class);

    try {
        $owner = TestModel::query()->create();

        $billing = Addresses::for($owner)->add(AddressData::make(
            city: 'Bratislava',
            street: 'Hlavná 1',
            postalCode: '811 01',
            countryIso: ' sk ',
            name: 'HQ',
            type: AddressType::Billing,
            isPrimary: true,
            meta: collect(['door' => 'B', 'floor' => 3]),
        ));
        $plain = Addresses::for($owner)->add(AddressData::make(
            city: 'Košice',
            street: 'Mlynská 2',
            postalCode: '040 01',
            countryIso: 'svk',
        ));

        /** @return array<string, mixed> */
        $render = static fn ($address): array => json_decode((new AddressResource($address))->toJson(), true, 512, JSON_THROW_ON_ERROR);

        addressesContract('wire.json', addressesContractJson([
            'addresses' => [$render($billing->refresh()), $render($plain->refresh())],
            'formatted_with_separator' => $billing->formatted(' | '),
            'country_names' => [
                'SK' => Addresses::countryName(' sk '),
                'XX' => Addresses::countryName('xx'),
            ],
            'types' => Addresses::types(),
            'labels' => array_combine(Addresses::types(), array_map(Addresses::typeLabel(...), Addresses::types())),
        ]));
    } finally {
        Carbon::setTestNow();
    }
});
