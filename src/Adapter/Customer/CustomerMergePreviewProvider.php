<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer;

use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class CustomerMergePreviewProvider
{
    public function __construct(
        private readonly CustomerMergeRepository $repository,
        private readonly CustomerMergeValidator $validator,
    ) {
    }

    public function getCandidate(CustomerId $customerId, ShopConstraint $shopConstraint): array
    {
        $this->validator->assertSingleShop($shopConstraint);
        $shop = $this->repository->getShop($shopConstraint->getShopId()->getValue());
        $this->validator->assertShop($shop);
        $customer = $this->repository->getCustomer($customerId);
        $this->validator->assertCustomer($customer, $shop);

        return $this->getCustomerSummary($customer);
    }

    public function getPreview(GetCustomerMergePreview $query): CustomerMergePreview
    {
        $this->validator->assertSelection($query->getSourceCustomerId(), $query->getTargetCustomerId(), $query->getShopConstraint());

        $source = $this->repository->getCustomer($query->getSourceCustomerId());
        $target = $this->repository->getCustomer($query->getTargetCustomerId());
        $shopId = $query->getShopConstraint()->getShopId()->getValue();
        $shop = $this->repository->getShop($shopId);
        $this->validator->assertCustomers($source, $target, $shop);

        $sourceData = $this->repository->getRelatedData($query->getSourceCustomerId());
        $targetData = $this->repository->getRelatedData($query->getTargetCustomerId());
        $scopeCounts = $this->repository->getOutsideShopCounts(
            [(int) $source['id_customer'], (int) $target['id_customer']],
            $shopId,
            (int) $shop['id_shop_group'],
        );
        $assessment = $this->validator->assessRelations($sourceData, $targetData, $target, $query->getShopConstraint(), $scopeCounts);

        $counts = $this->repository->getTransferCounts($query->getSourceCustomerId());
        foreach ($sourceData['extra_properties'] as $table => $extraData) {
            $counts[$table] = count($extraData['rows']);
        }
        $sessions = $this->repository->countSessions($query->getSourceCustomerId());
        $additionalTables = $this->repository->getAdditionalCustomerTables($query->getSourceCustomerId(), $sourceData['extra_properties']);
        $hookModules = $this->repository->getMergeHookModules($shopId);
        $state = [
            'source' => $source,
            'target' => $target,
            'shop' => $shop,
            'source_relations' => $sourceData,
            'target_relations' => $targetData,
            'scope' => $scopeCounts,
            'counts' => $counts,
            'sessions' => $sessions,
            'additional_tables' => $additionalTables,
            'hook_modules' => $hookModules,
            'native_relations' => $this->repository->getNativeRelationState([(int) $source['id_customer'], (int) $target['id_customer']]),
        ];
        $validationToken = hash('sha256', serialize($this->normalizeState($state)));

        return new CustomerMergePreview(
            $this->getCustomerSummary($source),
            $this->getCustomerSummary($target),
            $counts,
            $sessions,
            $assessment['duplicates'],
            $assessment['conflicts'],
            $additionalTables,
            $hookModules,
            $validationToken,
        );
    }

    /**
     * The expected token must come from the server-held preview, not an untrusted replacement.
     * This detects observed changes; it neither authorizes a merge nor locks concurrent writers.
     */
    public function assertUnchanged(GetCustomerMergePreview $query, string $expectedToken): CustomerMergePreview
    {
        if ('' === $expectedToken) {
            throw new CustomerMergeConstraintException('A previous customer merge preview is required.', CustomerMergeConstraintException::STALE_PREVIEW);
        }

        $preview = $this->getPreview($query);
        if (!hash_equals($expectedToken, $preview->getValidationToken())) {
            throw new CustomerMergeConstraintException('Customer merge data changed. Generate a new preview.', CustomerMergeConstraintException::STALE_PREVIEW);
        }
        if (!$preview->canMerge()) {
            throw new CustomerMergeConstraintException('The customer merge preview contains blocking conflicts.', CustomerMergeConstraintException::BLOCKED_PREVIEW);
        }

        return $preview;
    }

    private function getCustomerSummary(array $customer): array
    {
        return [
            'id_customer' => (int) $customer['id_customer'],
            'id_shop' => (int) $customer['id_shop'],
            'firstname' => $customer['firstname'],
            'lastname' => $customer['lastname'],
            'email' => $customer['email'],
            'is_guest' => (bool) $customer['is_guest'],
            'active' => (bool) $customer['active'],
        ];
    }

    private function normalizeState(mixed $value): array|string|null
    {
        if (!is_array($value)) {
            return null === $value ? null : (is_bool($value) ? (string) (int) $value : (string) $value);
        }

        $normalized = array_map(fn (mixed $item): array|string|null => $this->normalizeState($item), $value);
        if (array_is_list($normalized)) {
            usort($normalized, static fn (mixed $left, mixed $right): int => strcmp(serialize($left), serialize($right)));
        } else {
            ksort($normalized);
        }

        return $normalized;
    }
}
