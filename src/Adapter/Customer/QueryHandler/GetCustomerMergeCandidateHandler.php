<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergePreviewProvider;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergeCandidate;

#[AsQueryHandler]
final class GetCustomerMergeCandidateHandler
{
    public function __construct(private readonly CustomerMergePreviewProvider $previewProvider)
    {
    }

    public function handle(GetCustomerMergeCandidate $query): array
    {
        return $this->previewProvider->getCandidate($query->getCustomerId(), $query->getShopConstraint());
    }
}
