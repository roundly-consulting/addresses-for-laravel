# Changelog

All notable changes to `addresses-for-laravel` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## Unreleased

## 2.1.1 - 2026-12-16

### Fixed

- Address text longer than its 255-character column (`name`, `city`, `street`, `postal_code`, `country_iso`,
  counted in characters) is refused by `AddressData` with a `ValidationException` (422, under the field's key,
  message `addresses::validation.too_long` in en + sk) before any write, instead of a database error on PostgreSQL
  and MySQL or a silent write on SQLite. Same rule as the Rust twin's `TooLong`.

- `Address::restore()` locks the row and checks it again under the lock: a stale copy of an address another
  restore already brought back, or one deleted for good, restores nothing and returns `false`, so two racing
  restores no longer both report success or dispatch `PrimaryAddressChanged` twice.

## 2.1.0 - 2026-11-11

### Added

- `Addresses::for($owner)->update($address, $data)` and `Addresses::for($owner)->delete($address)`: owner-checked
  writes. They refuse an address that belongs to another owner (compared by morph type and key, read from the stored
  row under a lock, so a forged or stale copy does not get through) with `AddressOwnershipException`, the exception
  `Addresses::for($owner)->setPrimary()` already throws. An update that would move the address to another owner is
  refused too. `Addresses::update()` and `Addresses::delete()` stay unscoped. `Addresses::fake()` records the scoped
  calls for `assertUpdated()` / `assertDeleted()` and refuses the same addresses.
- Configurable address types: the `addresses.types` config key lists the types an application allows. It ships the six
  `AddressType` values, so nothing changes until an app sets it; an app can then store its own types
  (`'types' => ['default', 'billing', 'registered' => 'Registered office', 'postal']`). Every write path takes an
  `AddressType` case or a type key (`AddressData`, `PendingAddress::type()`, `createAddress()`, `$address->type = …`,
  `AddressFactory::ofType()`) and refuses a type that is not configured with `InvalidAddressTypeException`; reads
  (`Addresses::for($owner)->ofType()` / `->primary()`, the `HasAddresses` readers) take a type key too and are not
  checked, so rows of a type removed from the list stay reachable. `addresses.default_type` may name a custom type.
- `$address->typeKey()` / `$address->typeLabel()`, `AddressData::typeKey()`, `Addresses::types()` and
  `Addresses::typeLabel($type)`. A label is the one configured in `addresses.types`, else the new `addresses::types.*`
  translation (English and Slovak), else a headline of the key (`head_office` → `Head Office`).
- `Rules\ValidAddressType`, a validation rule that passes exactly the configured types (message in English and Slovak).
- `DefaultAddressType::type()`, the default type as an `AddressType` case or a custom key.
- `php artisan about` lists the configured types.

### Changed

- `$address->type` reads as the `AddressType` case for the six built-in keys, as before, and as the stored string for
  a custom type (the enum cast would throw on it); `toArray()` and `AddressResource` still render the key.
  `AddressData::$type` is typed `AddressType|string` the same way.
- `AddressType::label()` reads the `addresses::types.*` translation (and a label configured in `addresses.types`), so
  it follows the app locale; English output is unchanged.
- `InvalidAddressTypeException` names the `addresses.types` config key in its message.

### Planned for the next major

- `Address::scopeOfType()` and the `Addressable` contract accept a type key (`AddressType|string`) as well. Today they
  stay enum-only so existing subclasses and implementations keep compiling; query a custom type with
  `Addresses::for($owner)->ofType('registered')` or `->where('type', 'registered')`.
- `DefaultAddressType::resolve()`, which throws for a custom default type, is removed in favour of `type()`.

## 2.0.0 - 2026-11-07

### Changed

- **Breaking:** requires Laravel 13; Laravel 12 is no longer supported. Upgrade the application to Laravel 13 before updating.
- Requires the 2.x releases of the Roundly packages it builds on (their Laravel 13 releases).
- Maintenance: tested on PHP 8.4, 8.5 and 8.6; the test suite runs on Pest 5.

## 1.0.2 - 2026-10-11

### Changed

- Maintenance: requires the latest roundly packages — package-toolkit `^1.3.0`; dev: testing
  `^1.2.1`.

## 1.0.1 - 2026-10-05

### Changed

- Documentation: the README hero image uses an absolute URL, so it renders on Packagist and other
  sites.
- Maintenance: `composer.json` `homepage` and `support.docs` link to the package documentation.

### Fixed

- `AddressCreated`, `AddressUpdated`, `AddressDeleted` and `PrimaryAddressChanged` implement
  `ShouldDispatchAfterCommit`: inside a host transaction they wait for its commit, and a rollback
  discards them. Outside a transaction they still dispatch at once.
- `Addresses::update()` writes against the stored row, not the caller's possibly stale copy: it
  demotes a primary promoted elsewhere, overwrites columns changed behind the copy, and decides a
  type change from the stored type. The caller's own unsaved changes are still written.
- A promotion no longer throws `ModelNotFoundException` when a concurrent write moves the row to
  another type between its read and the group lock: it re-reads the row under a lock and promotes
  it in its current group, and refuses it if it now belongs to another owner. `restore()` gets the
  same re-read, so it cannot bring an address back as a second live primary on MySQL.
- `restore()` dispatches `PrimaryAddressChanged` when the address comes back as the primary. It
  does not when the address comes back plain, and `restoreQuietly()` stays silent.
- `AddressFactory` builds the model configured in `addresses.model`, so a host subclass's
  `factory()` creates rows as that subclass.
- `php artisan about` shows `INVALID` for an invalid `addresses.model` or
  `addresses.normalise_country` instead of throwing.
- `Addresses::fake()`: `update()` updates and returns the passed address, like the real manager,
  instead of a clone, so a second update or a delete through the same variable shows in the
  fake's reads. `setPrimary()` and a promoting `update()` read the owner, type and trash state
  from the stored row, like the real manager.

## 1.0.0 - 2026-10-03

Initial public release.

### Added

- `HasAddresses` trait: attach any number of billing, shipping or other addresses to any
  Eloquent model through a polymorphic relation.
- `AddressType` enum (`Default`, `Billing`, `Shipping`, `Home`, `Work`, `Office`) with a `label()`
  for UIs.
- One public API in three layers: the `Addresses` facade, the injectable `AddressManager` behind
  it, and an action per use case. `Addresses::for($owner)` returns an `AddressBook` —
  `new()` (fluent `PendingAddress`), `add(AddressData)`, `primary(?AddressType)`,
  `ofType(AddressType)`, `all()` and an ownership-checked `setPrimary(Address)` that also refuses
  a soft-deleted address (`TrashedAddressException`); flat `Addresses::update()`,
  `Addresses::delete()` and `Addresses::countryName()`.
- At most one primary address per owner and type. Every promotion (`setPrimary()`, adding or
  updating with `isPrimary: true`) runs in one transaction under a lock on the owner's type
  group, reads ownership and trash state from the stored row, and on PostgreSQL and SQLite a
  partial unique index makes a second live primary impossible. A deleted primary keeps its flag,
  so `restore()` undoes the delete — as a plain address when another primary holds the slot.
- Model shortcuts on `HasAddresses` (`newAddress()`, `addAddress()`, `createAddress()`,
  `primaryAddress()`, `getPrimaryAddressOfType()`, `setPrimaryAddress()`, `addressBook()`, …)
  that delegate to the address book.
- `Addresses::fake()`: an `AddressManager` subtype that also takes over dependency injection,
  writes nothing, answers reads with its adds, updates, deletes and primary changes applied (so
  `primary()` matches the real manager), and records every add, update, delete and primary
  change — including through the trait — with `assertAdded/Updated/Deleted/PrimarySet()` and an
  `assertNothing*()` for each.
- Country-code normalisation (trim, upper-case, two/three-letter shape check — no country list is
  bundled), and a pluggable `CountryResolver` for country names and coordinates.
- Query scopes `primary()`, `ofType()` and `inCountry()`, and `formatted()` one-line addresses.
- `AddressCreated`, `AddressUpdated`, `AddressDeleted` and `PrimaryAddressChanged` events;
  `PrimaryAddressChanged` fires on every path that makes an address primary.
- `AddressResource` API resource with a stable JSON shape.
- Swappable address model via the `addresses.model` config key; `addresses.key_type`
  (`ADDRESSES_KEY_TYPE`) for UUID/ULID owners; `addresses.default_type` for addresses created
  without a type; a config-only facade alias (`addresses.facade_alias`, `null` skips it).
- `InteractsWithAddresses` test assertions (`assertHasAddress()`, `assertPrimaryAddress()`).

### Changed

- `Addresses::for($owner)` returns an `AddressBook` instead of a `PendingAddress`: start the
  builder with `Addresses::for($owner)->new()`.
- `Addresses::primaryFor($owner, $type)` → `Addresses::for($owner)->primary($type)`;
  `Addresses::ofType($owner, $type)` → `Addresses::for($owner)->ofType($type)`.
- `PendingAddress` is built by the address book (constructor now takes an `AddressBook` and is
  internal); `Address::markAsPrimary()` is removed — promote with
  `Addresses::for($owner)->setPrimary($address)`.
- The address factory builds plain addresses by default; use its `primary()` state for a primary.
- `AddressManager` is no longer `final` (the fake extends it) and is autowired.
