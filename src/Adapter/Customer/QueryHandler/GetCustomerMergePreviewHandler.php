<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryHandler\GetCustomerMergePreviewHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;

#[AsQueryHandler]
final class GetCustomerMergePreviewHandler implements GetCustomerMergePreviewHandlerInterface
{
    public function __construct(
        private readonly CustomerMergeRepository $repository,
        private readonly CustomerMergeValidator $validator,
    ) {
    }

    public function handle(GetCustomerMergePreview $query): CustomerMergePreview
    {
        $this->validator->assertSelection($query->getSourceCustomerId(), $query->getTargetCustomerId(), $query->getShopConstraint());

        $source = $this->repository->getCustomer($query->getSourceCustomerId());
        $target = $this->repository->getCustomer($query->getTargetCustomerId());
        $shopId = $query->getShopConstraint()->getShopId()->getValue();
        $shop = $this->repository->getShop($shopId);
        $this->validator->assertCustomers($source, $target, $shop);

        $sourceData = $this->repository->getRelatedData($query->getSourceCustomerId());
        $targetData = $this->repository->getRelatedData($query->getTargetCustomerId());
        $assessment = $this->validator->assessRelations(
            $sourceData,
            $targetData,
            $target,
            $query->getShopConstraint(),
            $this->repository->getOutsideShopCounts(
                [$source['id_customer'], $target['id_customer']],
                $shopId,
                (int) $shop['id_shop_group'],
            ),
        );

        $counts = $this->repository->getTransferCounts($query->getSourceCustomerId());
        foreach ($sourceData['extra_properties'] as $table => $extraData) {
            $counts[$table] = count($extraData['rows']);
        }

        return new CustomerMergePreview(
            $this->getCustomerSummary($source),
            $this->getCustomerSummary($target),
            $counts,
            $this->repository->countSessions($query->getSourceCustomerId()),
            $assessment['duplicates'],
            $assessment['conflicts'],
        );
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
}
