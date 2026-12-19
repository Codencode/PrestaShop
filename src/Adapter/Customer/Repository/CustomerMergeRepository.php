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
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;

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
     * Counts both customers' relations without hiding data outside the requested shop.
     *
     * @param int[] $customerIds
     */
    public function getOutsideShopCounts(array $customerIds, int $shopId, int $shopGroupId): array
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
     * Read only core-owned values; module-owned columns belong to the merge hook.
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
