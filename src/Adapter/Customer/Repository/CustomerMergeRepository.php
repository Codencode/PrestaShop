<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CannotMergeCustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;

/**
 * Persists native relations directly so a merge can preserve record IDs and avoid legacy deletion cascades.
 */
final class CustomerMergeRepository
{
    private const TRANSFER_TABLES = [
        'address',
        'cart',
        'cart_rule',
        'customer_b2b',
        'customer_group',
        'customer_thread',
        'guest',
        'message',
        'order_return',
        'order_slip',
        'orders',
        'specific_price',
    ];

    public function __construct(private readonly Connection $connection, private readonly string $dbPrefix)
    {
    }

    public function getCustomer(CustomerId $customerId): array
    {
        $customer = $this->connection->createQueryBuilder()
            ->select('c.id_customer', 'c.id_shop', 'c.id_shop_group', 'c.firstname', 'c.lastname', 'c.email', 'c.is_guest', 'c.active', 'c.deleted', 'c.secure_key')
            ->from($this->dbPrefix . 'customer', 'c')
            ->where('c.id_customer = :customerId')
            ->setParameter('customerId', $customerId->getValue())
            ->setMaxResults(1)
            ->executeQuery()->fetchAssociative();

        if (false === $customer) {
            throw new CustomerNotFoundException(sprintf('Customer #%d was not found.', $customerId->getValue()));
        }

        return $customer;
    }

    /**
     * Lock both customers in ID order, including when two requests name the pair in opposite directions.
     */
    public function lockCustomers(CustomerId $sourceCustomerId, CustomerId $targetCustomerId): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new CannotMergeCustomerException('Customer locks require an active transaction.', CannotMergeCustomerException::TRANSACTION_REQUIRED);
        }

        $customerIds = [$sourceCustomerId->getValue(), $targetCustomerId->getValue()];
        sort($customerIds, SORT_NUMERIC);
        foreach (array_unique($customerIds) as $customerId) {
            $lockedId = $this->connection->createQueryBuilder()
                ->select('c.id_customer')
                ->from($this->dbPrefix . 'customer', 'c')
                ->where('c.id_customer = :customerId')
                ->setParameter('customerId', $customerId)
                ->setMaxResults(1)
                ->forUpdate()
                ->executeQuery()->fetchOne();
            if (false === $lockedId) {
                throw new CustomerNotFoundException(sprintf('Customer #%d was not found.', $customerId));
            }
        }
    }

    /**
     * Apply the validated transfer plan under the caller's customer locks, before the module hook runs.
     */
    public function transferNativeData(CustomerId $sourceCustomerId, CustomerId $targetCustomerId, string $targetSecureKey, array $plan): void
    {
        $this->assertTransactionActive();
        $this->assertTransactionalTables(array_merge(self::TRANSFER_TABLES, ['customer', 'customer_session', 'business_entity_customer_b2b'], array_keys($plan['extra_tables'])));
        $this->deleteDuplicateRelations($sourceCustomerId, $plan);
        $this->transferExtraProperties($sourceCustomerId, $targetCustomerId, $plan['extra_tables']);

        foreach (self::TRANSFER_TABLES as $table) {
            $update = $this->connection->createQueryBuilder()
                ->update($this->dbPrefix . $table)
                ->set('id_customer', ':targetId')
                ->where('id_customer = :sourceId')
                ->setParameter('targetId', $targetCustomerId->getValue())
                ->setParameter('sourceId', $sourceCustomerId->getValue());
            if (in_array($table, ['cart', 'orders'], true)) {
                $update->set('secure_key', ':secureKey')->setParameter('secureKey', $targetSecureKey);
            }
            $update->executeStatement();
        }
    }

    private function deleteDuplicateRelations(CustomerId $sourceCustomerId, array $plan): void
    {
        // Remove the dependent roles before removing their duplicate B2B profiles.
        foreach ([
            ['customer_group', 'id_group', $plan['group_ids']],
            ['specific_price', 'id_specific_price', $plan['specific_price_ids']],
            ['business_entity_customer_b2b', 'id_customer_b2b', $plan['b2b_ids']],
            ['customer_b2b', 'id_customer_b2b', $plan['b2b_ids']],
        ] as [$table, $column, $ids]) {
            if ([] === $ids) {
                continue;
            }
            $delete = $this->connection->createQueryBuilder()
                ->delete($this->dbPrefix . $table)
                ->where($column . ' IN (:ids)')->setParameter('ids', $ids, ArrayParameterType::INTEGER);
            if ('business_entity_customer_b2b' !== $table) {
                $delete->andWhere('id_customer = :sourceId')->setParameter('sourceId', $sourceCustomerId->getValue());
            }
            $delete->executeStatement();
        }
    }

    private function transferExtraProperties(CustomerId $sourceCustomerId, CustomerId $targetCustomerId, array $extraTables): void
    {
        foreach ($extraTables as $table => $data) {
            $physicalTable = $this->connection->quoteIdentifier($this->dbPrefix . $table);
            $mixed = $this->hasUnmanagedExtraColumns($table, $data);
            foreach ($data['rows'] as $row) {
                if ($mixed) {
                    if (!$row['target_exists']) {
                        $values = array_merge(['id_customer' => $targetCustomerId->getValue()], $row['values']);
                        $insert = $this->connection->createQueryBuilder()->insert($physicalTable);
                        foreach ($values as $column => $value) {
                            $insert->setValue($this->connection->quoteIdentifier($column), ':' . $column)->setParameter($column, $value);
                        }
                        $insert->executeStatement();
                    }
                    // The module must reconcile its own columns and the remaining source row in the hook.
                    continue;
                }
                $criteria = ['id_customer' => $sourceCustomerId->getValue()];
                foreach ($data['dimensions'] as $dimension) {
                    $criteria[$dimension] = $row['values'][$dimension];
                }
                $query = $this->connection->createQueryBuilder();
                if ($row['target_exists']) {
                    $query->delete($physicalTable);
                } else {
                    $query->update($physicalTable)->set('id_customer', ':targetId')->setParameter('targetId', $targetCustomerId->getValue());
                }
                foreach ($criteria as $column => $value) {
                    $query->andWhere($this->connection->quoteIdentifier($column) . ' = :' . $column)->setParameter($column, $value);
                }
                $query->executeStatement();
            }
        }
    }

    /**
     * Must run after the module hook; never use the legacy customer deletion cascade.
     */
    public function deleteSourceCustomer(CustomerId $sourceCustomerId): void
    {
        $this->assertTransactionActive();
        foreach (self::TRANSFER_TABLES as $table) {
            if (0 !== (int) $this->customerQuery($table, [$sourceCustomerId->getValue()])->select('COUNT(*)')->executeQuery()->fetchOne()) {
                throw new CannotMergeCustomerException('The source customer still has native relations.', CannotMergeCustomerException::SOURCE_HAS_NATIVE_RELATIONS);
            }
        }
        foreach ($this->getCoreExtraProperties($sourceCustomerId) as $table => $data) {
            if ([] !== $data['rows'] && !$this->hasUnmanagedExtraColumns($table, $data)) {
                throw new CannotMergeCustomerException('The source customer still has native extra properties.', CannotMergeCustomerException::SOURCE_HAS_NATIVE_RELATIONS);
            }
        }
        $this->assertTransactionalTables(['customer', 'customer_session']);
        $this->connection->createQueryBuilder()->delete($this->dbPrefix . 'customer_session')
            ->where('id_customer = :sourceId')->setParameter('sourceId', $sourceCustomerId->getValue())->executeStatement();
        $deleted = $this->connection->createQueryBuilder()->delete($this->dbPrefix . 'customer')
            ->where('id_customer = :sourceId')->setParameter('sourceId', $sourceCustomerId->getValue())->executeStatement();
        if (1 !== $deleted) {
            throw new CustomerNotFoundException(sprintf('Customer #%d was not found.', $sourceCustomerId->getValue()));
        }
    }

    private function assertTransactionActive(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new CannotMergeCustomerException('Customer merging requires an active transaction.', CannotMergeCustomerException::TRANSACTION_REQUIRED);
        }
    }

    private function assertTransactionalTables(array $tables): void
    {
        $schemaManager = $this->connection->createSchemaManager();
        foreach (array_unique($tables) as $table) {
            $schema = $schemaManager->introspectTable($this->dbPrefix . $table);
            if ('innodb' !== strtolower((string) $schema->getOption('engine'))) {
                throw new CannotMergeCustomerException('Customer merging requires InnoDB tables.', CannotMergeCustomerException::NON_TRANSACTIONAL_TABLE);
            }
        }
    }

    private function hasUnmanagedExtraColumns(string $table, array $data): bool
    {
        $columnNames = [];
        foreach ($this->connection->createSchemaManager()->listTableColumns($this->dbPrefix . $table) as $column) {
            $columnNames[] = $column->getName();
        }

        return !$this->isFullyManagedExtraTable($columnNames, $data);
    }

    private function isFullyManagedExtraTable(array $columnNames, array $data): bool
    {
        $managedColumns = array_merge(['id_customer'], $data['dimensions'], $data['columns']);

        return [] === array_diff($columnNames, $managedColumns);
    }

    public function getShop(int $shopId): array
    {
        $shop = $this->connection->createQueryBuilder()
            ->select('s.id_shop', 's.id_shop_group', 's.deleted', 'g.share_customer', 'g.deleted AS group_deleted')
            ->from($this->dbPrefix . 'shop', 's')
            ->innerJoin('s', $this->dbPrefix . 'shop_group', 'g', 'g.id_shop_group = s.id_shop_group')
            ->where('s.id_shop = :shopId')
            ->setParameter('shopId', $shopId)
            ->setMaxResults(1)
            ->executeQuery()->fetchAssociative();

        return false === $shop ? [] : $shop;
    }

    public function getTransferCounts(CustomerId $customerId): array
    {
        $counts = [];
        foreach (self::TRANSFER_TABLES as $table) {
            $counts[$table] = (int) $this->customerQuery($table, [$customerId->getValue()])
                ->select('COUNT(*)')->executeQuery()->fetchOne();
        }

        $counts['customer_message'] = $this->countThroughCustomer('customer_message', 'id_customer_thread', 'customer_thread', 'id_customer_thread', $customerId);
        $counts['connections'] = $this->countThroughCustomer('connections', 'id_guest', 'guest', 'id_guest', $customerId);
        $counts['business_entity_customer_b2b'] = $this->countThroughCustomer('business_entity_customer_b2b', 'id_customer_b2b', 'customer_b2b', 'id_customer_b2b', $customerId);

        return $counts;
    }

    public function countSessions(CustomerId $customerId): int
    {
        return (int) $this->customerQuery('customer_session', [$customerId->getValue()])
            ->select('COUNT(*)')->executeQuery()->fetchOne();
    }

    /**
     * @param array<string, array{dimensions: string[], columns: string[], rows: array}> $coreExtraProperties
     *
     * @return array<int, array{table: string, source_count: int, partially_managed: bool}>
     */
    public function getAdditionalCustomerTables(CustomerId $sourceCustomerId, array $coreExtraProperties): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $nativeTables = array_merge(self::TRANSFER_TABLES, ['customer', 'customer_session']);
        $tables = $schemaManager->listTableNames();
        sort($tables);
        $additionalTables = [];

        foreach ($tables as $table) {
            if (!str_starts_with($table, $this->dbPrefix)) {
                continue;
            }
            $unprefixedTable = substr($table, strlen($this->dbPrefix));
            if (in_array($unprefixedTable, $nativeTables, true)) {
                continue;
            }

            $columnNames = [];
            foreach ($schemaManager->listTableColumns($table) as $column) {
                $columnNames[] = $column->getName();
            }
            if (!in_array('id_customer', $columnNames, true)) {
                continue;
            }

            $partiallyManaged = isset($coreExtraProperties[$unprefixedTable]);
            if ($partiallyManaged && $this->isFullyManagedExtraTable($columnNames, $coreExtraProperties[$unprefixedTable])) {
                continue;
            }

            $count = (int) $this->connection->createQueryBuilder()
                ->select('COUNT(*)')
                ->from($this->connection->quoteIdentifier($table), 'r')
                ->where('r.id_customer = :customerId')
                ->setParameter('customerId', $sourceCustomerId->getValue())
                ->executeQuery()->fetchOne();
            $additionalTables[] = ['table' => $table, 'source_count' => $count, 'partially_managed' => $partiallyManaged];
        }

        return $additionalTables;
    }

    /**
     * Registration and enablement are informative, not proof of data coverage or successful execution.
     *
     * @return array<int, array{id_module: int, name: string, active: bool, enabled_in_shop: bool, position: int}>
     */
    public function getMergeHookModules(int $shopId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('m.id_module', 'm.name', 'm.active', 'ms.id_module AS enabled_module_id', 'hm.position')
            ->from($this->dbPrefix . 'hook_module', 'hm')
            ->innerJoin('hm', $this->dbPrefix . 'hook', 'h', 'h.id_hook = hm.id_hook')
            ->innerJoin('hm', $this->dbPrefix . 'module', 'm', 'm.id_module = hm.id_module')
            ->leftJoin('m', $this->dbPrefix . 'module_shop', 'ms', 'ms.id_module = m.id_module AND ms.id_shop = :shopId')
            ->where('hm.id_shop = :shopId')
            ->andWhere('LOWER(h.name) = :hookName')
            ->setParameter('shopId', $shopId)
            ->setParameter('hookName', 'actionmergecustomers')
            ->orderBy('hm.position')->addOrderBy('m.id_module')
            ->executeQuery()->fetchAllAssociative();

        $modules = [];
        foreach ($rows as $row) {
            $moduleId = (int) $row['id_module'];
            if (!isset($modules[$moduleId])) {
                $modules[$moduleId] = [
                    'id_module' => $moduleId,
                    'name' => (string) $row['name'],
                    'active' => (bool) $row['active'],
                    'enabled_in_shop' => null !== $row['enabled_module_id'],
                    'position' => (int) $row['position'],
                ];
            }
        }

        return array_values($modules);
    }

    /**
     * Track relation identities and technical state without reading message bodies or module tables.
     *
     * @param int[] $customerIds
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getNativeRelationState(array $customerIds): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $queries = [];
        foreach (array_merge(self::TRANSFER_TABLES, ['customer_session']) as $table) {
            $queries[$table] = $this->customerQuery($table, $customerIds);
        }
        foreach ([
            'customer_message' => ['customer_thread', 'id_customer_thread'],
            'connections' => ['guest', 'id_guest'],
            'business_entity_customer_b2b' => ['customer_b2b', 'id_customer_b2b'],
        ] as $table => [$parentTable, $parentColumn]) {
            $queries[$table] = $this->connection->createQueryBuilder()
                ->from($this->dbPrefix . $table, 'r')
                ->innerJoin('r', $this->dbPrefix . $parentTable, 'p', 'p.' . $parentColumn . ' = r.' . $parentColumn)
                ->where('p.id_customer IN (:customerIds)')
                ->setParameter('customerIds', $customerIds, ArrayParameterType::INTEGER);
        }
        $state = [];
        foreach ($queries as $table => $query) {
            $columns = [];
            foreach ($schemaManager->listTableColumns($this->dbPrefix . $table) as $column) {
                $name = $column->getName();
                if (str_starts_with($name, 'id_') || in_array($name, ['date_add', 'date_upd', 'secure_key', 'active', 'deleted', 'current_state', 'quantity', 'quantity_per_user', 'date_from', 'date_to'], true)) {
                    $columns[] = 'r.' . $this->connection->quoteIdentifier($name);
                }
            }
            $state[$table] = $query->select(...$columns)->executeQuery()->fetchAllAssociative();
        }

        return $state;
    }

    public function getRelatedData(CustomerId $customerId): array
    {
        return [
            'groups' => array_map('intval', $this->customerQuery('customer_group', [$customerId->getValue()])
                ->select('r.id_group')->orderBy('r.id_group')->executeQuery()->fetchFirstColumn()),
            'specific_prices' => $this->customerQuery('specific_price', [$customerId->getValue()])
                ->select('r.*')->orderBy('r.id_specific_price')->executeQuery()->fetchAllAssociative(),
            'b2b_profiles' => $this->customerQuery('customer_b2b', [$customerId->getValue()])
                ->select('r.*')->orderBy('r.id_customer_b2b')->executeQuery()->fetchAllAssociative(),
            'b2b_associations' => $this->connection->createQueryBuilder()
                ->select('a.*')->from($this->dbPrefix . 'business_entity_customer_b2b', 'a')
                ->innerJoin('a', $this->dbPrefix . 'customer_b2b', 'b', 'b.id_customer_b2b = a.id_customer_b2b')
                ->where('b.id_customer = :customerId')->setParameter('customerId', $customerId->getValue())
                ->orderBy('a.id_business_entity')->executeQuery()->fetchAllAssociative(),
            'extra_properties' => $this->getCoreExtraProperties($customerId),
        ];
    }

    /**
     * Counts rows outside the selected shop and order/cart ownership conflicts in the customer pair.
     *
     * @param int[] $customerIds
     */
    public function getRelationScopeCounts(array $customerIds, int $shopId, int $shopGroupId): array
    {
        $outside = [];
        foreach (['cart', 'customer_thread', 'orders'] as $table) {
            $outside[$table] = $this->countOutside($this->customerQuery($table, $customerIds), 'r.id_shop <> :shopId', $shopId);
        }

        $prices = $this->customerQuery('specific_price', $customerIds)
            ->setParameter('shopGroupId', $shopGroupId);
        $outside['specific_price'] = $this->countOutside($prices, '(r.id_shop <> 0 AND r.id_shop <> :shopId) OR (r.id_shop_group <> 0 AND r.id_shop_group <> :shopGroupId)', $shopId);

        $rules = $this->customerQuery('cart_rule', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'cart_rule_shop', 's', 's.id_cart_rule = r.id_cart_rule');
        $outside['cart_rule_shop'] = $this->countOutside($rules, 's.id_shop <> :shopId', $shopId);

        foreach (['order_return', 'order_slip'] as $table) {
            $query = $this->customerQuery($table, $customerIds)
                ->innerJoin('r', $this->dbPrefix . 'orders', 'o', 'o.id_order = r.id_order');
            $outside[$table] = $this->countOutside($query, 'o.id_shop <> :shopId', $shopId);
        }

        $threadOrders = $this->customerQuery('customer_thread', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'orders', 'o', 'o.id_order = r.id_order');
        $outside['customer_thread.orders'] = $this->countOutside($threadOrders, 'o.id_shop <> :shopId', $shopId);

        $messages = $this->customerQuery('message', $customerIds)
            ->leftJoin('r', $this->dbPrefix . 'orders', 'o', 'o.id_order = r.id_order')
            ->leftJoin('r', $this->dbPrefix . 'cart', 'c', 'c.id_cart = r.id_cart');
        $outside['message'] = $this->countOutside($messages, 'o.id_shop <> :shopId OR c.id_shop <> :shopId', $shopId);

        $visits = $this->customerQuery('guest', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'connections', 'c', 'c.id_guest = r.id_guest');
        $outside['connections'] = $this->countOutside($visits, 'c.id_shop <> :shopId', $shopId);

        foreach (['cart', 'orders'] as $table) {
            $addresses = $this->customerQuery('address', $customerIds)
                ->innerJoin('r', $this->dbPrefix . $table, 'o', 'o.id_address_delivery = r.id_address OR o.id_address_invoice = r.id_address');
            $outside['address.' . $table] = $this->countOutside($addresses, 'o.id_shop <> :shopId', $shopId);
        }

        $companies = $this->customerQuery('customer_b2b', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'business_entity_customer_b2b', 'a', 'a.id_customer_b2b = r.id_customer_b2b')
            ->innerJoin('a', $this->dbPrefix . 'business_entity', 'b', 'b.id_business_entity = a.id_business_entity');
        $outside['business_entity_customer_b2b'] = $this->countOutside($companies, 'b.id_shop <> :shopId', $shopId);

        $companyAddresses = $this->customerQuery('address', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'business_entity_address', 'a', 'a.id_address = r.id_address')
            ->innerJoin('a', $this->dbPrefix . 'business_entity', 'b', 'b.id_business_entity = a.id_business_entity');
        $outside['business_entity_address'] = $this->countOutside($companyAddresses, 'b.id_shop <> :shopId', $shopId);

        $priceCarts = $this->customerQuery('specific_price', $customerIds)
            ->innerJoin('r', $this->dbPrefix . 'cart', 'c', 'c.id_cart = r.id_cart');
        $outside['specific_price.cart'] = $this->countOutside($priceCarts, 'c.id_shop <> :shopId', $shopId);

        $inconsistent = [];
        foreach (['orders' => 'cart', 'cart' => 'orders'] as $table => $relatedTable) {
            $query = $this->customerQuery($table, $customerIds)
                ->innerJoin('r', $this->dbPrefix . $relatedTable, 'a', 'a.id_cart = r.id_cart')
                ->andWhere('a.id_customer NOT IN (:customerIds)');
            $inconsistent[$table] = (int) $query->select('COUNT(*)')->executeQuery()->fetchOne();
        }

        return ['outside_shop' => $outside, 'inconsistent_relations' => $inconsistent];
    }

    private function customerQuery(string $table, array $customerIds): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->from($this->dbPrefix . $table, 'r')
            ->where('r.id_customer IN (:customerIds)')
            ->setParameter('customerIds', $customerIds, ArrayParameterType::INTEGER);
    }

    private function countOutside(QueryBuilder $query, string $condition, int $shopId): int
    {
        return (int) $query->select('COUNT(*)')->andWhere('(' . $condition . ')')
            ->setParameter('shopId', $shopId)->executeQuery()->fetchOne();
    }

    private function countThroughCustomer(string $table, string $column, string $parentTable, string $parentColumn, CustomerId $customerId): int
    {
        return (int) $this->connection->createQueryBuilder()
            ->select('COUNT(*)')->from($this->dbPrefix . $table, 'r')
            ->innerJoin('r', $this->dbPrefix . $parentTable, 'p', 'p.' . $parentColumn . ' = r.' . $column)
            ->where('p.id_customer = :customerId')->setParameter('customerId', $customerId->getValue())
            ->executeQuery()->fetchOne();
    }

    /**
     * Load only core fields. The storage table's primary key defines the dimensions used to match rows.
     *
     * @return array<string, array{dimensions: string[], columns: string[], rows: array}>
     */
    private function getCoreExtraProperties(CustomerId $customerId): array
    {
        $definitions = $this->connection->createQueryBuilder()
            ->select('d.property_name', 'd.scope')->from($this->dbPrefix . 'extra_property_definition', 'd')
            ->where('d.module_name IS NULL')
            ->andWhere('d.table_name = :table OR (d.table_name IS NULL AND d.entity_name = :table)')
            ->setParameter('table', 'customer')->orderBy('d.property_name')->executeQuery()->fetchAllAssociative();

        $columnsByTable = [];
        foreach ($definitions as $definition) {
            $suffix = match ($definition['scope']) {
                'common' => 'extra',
                'lang' => 'extra_lang',
                'shop' => 'extra_shop',
                default => throw new CustomerMergeConstraintException('Unsupported customer extra property scope.', CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT),
            };
            $columnsByTable['customer_' . $suffix][] = $definition['property_name'];
        }

        $result = [];
        foreach ($columnsByTable as $table => $columns) {
            $schema = $this->connection->createSchemaManager()->introspectTable($this->dbPrefix . $table);
            $dimensions = array_values(array_diff($schema->getPrimaryKey()->getColumns(), ['id_customer']));
            $selectedColumns = array_map(fn (string $column): string => 'r.' . $this->connection->quoteIdentifier($column), array_merge($dimensions, $columns));
            $rows = $this->customerQuery($table, [$customerId->getValue()])
                ->select(...$selectedColumns)->executeQuery()->fetchAllAssociative();
            $result[$table] = ['dimensions' => $dimensions, 'columns' => $columns, 'rows' => $rows];
        }

        return $result;
    }
}
