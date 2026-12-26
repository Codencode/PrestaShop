<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Validate;

use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class CustomerMergeValidator
{
    private const SPECIFIC_PRICE_KEY = [
        'id_product', 'id_product_attribute', 'id_cart', 'from', 'to', 'id_shop',
        'id_shop_group', 'id_currency', 'id_country', 'id_group', 'from_quantity', 'id_specific_price_rule',
    ];

    public function assertSelection(CustomerId $sourceCustomerId, CustomerId $targetCustomerId, ShopConstraint $shopConstraint): void
    {
        if ($sourceCustomerId->getValue() === $targetCustomerId->getValue()) {
            throw new CustomerMergeConstraintException('Cannot merge a customer into itself.', CustomerMergeConstraintException::SAME_CUSTOMER);
        }
        $this->assertSingleShop($shopConstraint);
    }

    public function assertSingleShop(ShopConstraint $shopConstraint): void
    {
        if (!$shopConstraint->isSingleShopContext()) {
            throw new CustomerMergeConstraintException('Customer merging requires a single shop.', CustomerMergeConstraintException::SINGLE_SHOP_REQUIRED);
        }
    }

    public function assertShopContext(ShopConstraint $expected, ShopConstraint $current): void
    {
        if (!$current->isSingleShopContext() || $current->getShopId()->getValue() !== $expected->getShopId()->getValue()) {
            throw new CustomerMergeConstraintException('The current shop must match the customer merge shop.', CustomerMergeConstraintException::SHOP_CONTEXT_MISMATCH);
        }
    }

    public function assertCustomers(array $source, array $target, array $shop): void
    {
        $this->assertShop($shop);
        $this->assertCustomer($source, $shop);
        $this->assertCustomer($target, $shop);
        if (1 !== preg_match('/\A[0-9a-f]{32}\z/i', (string) $target['secure_key'])) {
            throw new CustomerMergeConstraintException('The target customer has no usable secure key.', CustomerMergeConstraintException::INVALID_TARGET_SECURE_KEY);
        }
    }

    public function assertShop(array $shop): void
    {
        if ([] === $shop || (bool) $shop['deleted'] || (bool) $shop['group_deleted']) {
            throw new CustomerMergeConstraintException('The selected shop or shop group was not found.', CustomerMergeConstraintException::SHOP_NOT_FOUND);
        }
        if ((bool) $shop['share_customer']) {
            throw new CustomerMergeConstraintException('Merging shared customers is not supported.', CustomerMergeConstraintException::SHARED_CUSTOMERS);
        }
    }

    public function assertCustomer(array $customer, array $shop): void
    {
        if ((bool) $customer['deleted']) {
            throw new CustomerMergeConstraintException('An eliminated customer cannot be merged.', CustomerMergeConstraintException::DELETED_CUSTOMER);
        }
        if ((int) $customer['id_shop'] !== (int) $shop['id_shop'] || (int) $customer['id_shop_group'] !== (int) $shop['id_shop_group']) {
            throw new CustomerMergeConstraintException('Both customers must belong to the selected shop.', CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH);
        }
    }

    /**
     * @return array{duplicates: array<string, int>, conflicts: array<int, array{code: int, table: string, count: int}>}
     */
    public function assessRelations(array $source, array $target, array $targetCustomer, ShopConstraint $shopConstraint, array $scopeCounts): array
    {
        $conflicts = [];
        $duplicates = ['customer_group' => count(array_intersect($source['groups'], $target['groups']))];

        foreach ($scopeCounts as $category => $counts) {
            $code = 'outside_shop' === $category ? CustomerMergeConstraintException::OUTSIDE_SHOP : CustomerMergeConstraintException::INCONSISTENT_RELATION;
            foreach ($counts as $table => $count) {
                if ($count > 0) {
                    $this->addConflict($conflicts, $code, $table, $count);
                }
            }
        }

        $targetPrices = [];
        foreach ($target['specific_prices'] as $price) {
            $targetPrices[$this->rowKey($price, self::SPECIFIC_PRICE_KEY)] = $price;
        }
        $duplicates['specific_price'] = 0;
        foreach ($source['specific_prices'] as $price) {
            $key = $this->rowKey($price, self::SPECIFIC_PRICE_KEY);
            if (!isset($targetPrices[$key])) {
                continue;
            }
            if ($this->normalizeRow($price, ['id_specific_price', 'id_customer']) === $this->normalizeRow($targetPrices[$key], ['id_specific_price', 'id_customer'])) {
                ++$duplicates['specific_price'];
            } else {
                $this->addConflict($conflicts, CustomerMergeConstraintException::SPECIFIC_PRICE_CONFLICT, 'specific_price');
            }
        }

        $duplicates['customer_b2b'] = 0;
        $duplicates['business_entity_customer_b2b'] = 0;
        if (count($source['b2b_profiles']) > 1 || count($target['b2b_profiles']) > 1) {
            $this->addConflict($conflicts, CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
        } elseif ([] !== $source['b2b_profiles']) {
            if ((bool) $targetCustomer['is_guest']) {
                $this->addConflict($conflicts, CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
            } elseif ([] !== $target['b2b_profiles']) {
                $sameProfiles = $this->normalizeRow($source['b2b_profiles'][0], ['id_customer_b2b', 'id_customer']) === $this->normalizeRow($target['b2b_profiles'][0], ['id_customer_b2b', 'id_customer']);
                $sameAssociations = $this->normalizeRows($source['b2b_associations'], ['id_business_entity_customer_b2b', 'id_customer_b2b']) === $this->normalizeRows($target['b2b_associations'], ['id_business_entity_customer_b2b', 'id_customer_b2b']);
                if ($sameProfiles && $sameAssociations) {
                    $duplicates['customer_b2b'] = 1;
                    $duplicates['business_entity_customer_b2b'] = count($source['b2b_associations']);
                } else {
                    $this->addConflict($conflicts, CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
                }
            }
        }

        foreach ([$source, $target] as $data) {
            foreach ($data['extra_properties'] as $table => $extraData) {
                foreach ($extraData['rows'] as $row) {
                    if (isset($row['id_shop']) && (int) $row['id_shop'] !== $shopConstraint->getShopId()->getValue()) {
                        $this->addConflict($conflicts, CustomerMergeConstraintException::OUTSIDE_SHOP, $table);
                    }
                }
            }
        }
        foreach ($source['extra_properties'] as $table => $extraData) {
            $targetRows = [];
            foreach ($target['extra_properties'][$table]['rows'] ?? [] as $row) {
                $targetRows[$this->rowKey($row, $extraData['dimensions'])] = $row;
            }
            $duplicates[$table] = 0;
            foreach ($extraData['rows'] as $row) {
                $key = $this->rowKey($row, $extraData['dimensions']);
                if (!isset($targetRows[$key])) {
                    continue;
                }
                if ($this->normalizeRow($row) === $this->normalizeRow($targetRows[$key])) {
                    ++$duplicates[$table];
                } else {
                    $this->addConflict($conflicts, CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT, $table);
                }
            }
        }

        return ['duplicates' => $duplicates, 'conflicts' => $conflicts];
    }

    /**
     * Build persistence actions only after the current relations have passed validation.
     */
    public function getTransferPlan(array $source, array $target): array
    {
        $targetPriceKeys = [];
        foreach ($target['specific_prices'] as $price) {
            $targetPriceKeys[$this->rowKey($price, self::SPECIFIC_PRICE_KEY)] = true;
        }
        $priceIds = [];
        foreach ($source['specific_prices'] as $price) {
            if (isset($targetPriceKeys[$this->rowKey($price, self::SPECIFIC_PRICE_KEY)])) {
                $priceIds[] = (int) $price['id_specific_price'];
            }
        }
        $extraTables = [];
        foreach ($source['extra_properties'] as $table => $data) {
            $targetKeys = [];
            foreach ($target['extra_properties'][$table]['rows'] ?? [] as $row) {
                $targetKeys[$this->rowKey($row, $data['dimensions'])] = true;
            }
            $rows = [];
            foreach ($data['rows'] as $row) {
                $rows[] = ['values' => $row, 'target_exists' => isset($targetKeys[$this->rowKey($row, $data['dimensions'])])];
            }
            $extraTables[$table] = ['dimensions' => $data['dimensions'], 'columns' => $data['columns'], 'rows' => $rows];
        }

        return [
            'group_ids' => array_values(array_intersect($source['groups'], $target['groups'])),
            'specific_price_ids' => $priceIds,
            'b2b_ids' => [] !== $target['b2b_profiles'] ? array_map(static fn (array $row): int => (int) $row['id_customer_b2b'], $source['b2b_profiles']) : [],
            'extra_tables' => $extraTables,
        ];
    }

    private function addConflict(array &$conflicts, int $code, string $table, int $count = 1): void
    {
        $conflicts[] = ['code' => $code, 'table' => $table, 'count' => $count];
    }

    private function rowKey(array $row, array $columns): string
    {
        return serialize($this->normalizeRow(array_intersect_key($row, array_flip($columns))));
    }

    private function normalizeRow(array $row, array $ignoredColumns = []): array
    {
        $row = array_diff_key($row, array_flip($ignoredColumns));
        foreach ($row as &$value) {
            $value = null === $value ? null : (string) $value;
        }
        unset($value);
        ksort($row);

        return $row;
    }

    private function normalizeRows(array $rows, array $ignoredColumns): array
    {
        $rows = array_map(fn (array $row): array => $this->normalizeRow($row, $ignoredColumns), $rows);
        sort($rows);

        return $rows;
    }
}
