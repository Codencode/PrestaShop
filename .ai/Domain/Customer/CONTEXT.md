# Customer Domain

## Purpose

Manages shop customers: registration, profile editing, deletion methods, and group membership. Does NOT handle orders, cart rules, or addresses — those are separate domains.

## Layers

| Layer | Path |
|-------|------|
| Core CQRS | `src/Core/Domain/Customer/` — Commands, Queries, QueryResults, ValueObjects, Exceptions; `Group/` sub-domain |
| Adapter | `src/Adapter/Customer/` — handler implementations, `CustomerDataProvider.php`, `CustomerDataSource.php`, `CustomerConfiguration.php`, `Group/`, `Repository/`, `Validate/` |
| Legacy ObjectModel | `classes/Customer.php` (1570 lines) — do not add logic here |
| Back-office UI | `src/PrestaShopBundle/Controller/Admin/Sell/Customer/CustomerController.php`, `src/Core/Grid/Definition/Factory/CustomerGridDefinitionFactory.php` (+ `CustomerGroupsGridDefinitionFactory`, `CustomerDiscountGridDefinitionFactory`, `CustomerOrderGridDefinitionFactory`) |

## Non-obvious patterns

- The `Group` sub-domain (`Core/Domain/Customer/Group/` and `Adapter/Customer/Group/`) is a first-class sub-domain, not a nested afterthought — customer groups have their own commands, handlers, and repository.
- `CustomerDeleteMethod` is a value object that encodes whether deletion anonymises or fully removes the customer — callers must pass it explicitly.
- `CustomerConfiguration.php` in the adapter exposes shop-level customer settings (e.g. registration mode) consumed by multiple handlers.
- Multiple grid factories exist for the customer detail page (orders, discounts, groups) in addition to the main listing grid.
- Customer merging requires both accounts to belong to the selected shop with customer sharing disabled. The merge preserves the destination account, transfers native relations in a transaction, and runs `actionMergeCustomers` with `sourceCustomerId` and `targetCustomerId` before deleting the source account and its sessions. Use the merge handler for this workflow because the normal customer deletion cascade can remove relations that the merge must preserve.
- When adding a native table or an indirect relation tied to a customer, define what should be transferred, preserved, or removed. Review preview counts, conflict and duplicate rules, shop scope, what must invalidate the preview, and any technical references that need updating. Add MySQL/MariaDB integration coverage for the transfer, destination preservation, and applicable conflicts or shop restrictions.
- `CustomerMergeRepository::TRANSFER_TABLES` lists the direct relations handled by the generic count and transfer loops. Indirect relations and core extra properties have dedicated logic. The scan for an exact `id_customer` column in prefixed tables is diagnostic only. It can miss indirect relations or differently named references, and a match alone cannot determine how the data should be handled. Modules remain responsible for their own data through `actionMergeCustomers`.

## Canonical examples

- `src/Core/Domain/Customer/Command/AddCustomerCommand.php` + `src/Adapter/Customer/CommandHandler/AddCustomerCommandHandler.php`
- [Customer merge integration tests](../../../tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php) cover the preview, the transactional transfer, and module boundaries.

## Related

- [CQRS Component](../../Component/CQRS/CONTEXT.md)
- [Forms Component](../../Component/Forms/CONTEXT.md)
- [Grid Component](../../Component/Grid/CONTEXT.md)
- `tests/Integration/Behaviour/Features/Scenario/Customer/` — Behat behavior scenarios
