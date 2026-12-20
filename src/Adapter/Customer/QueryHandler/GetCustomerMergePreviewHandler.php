<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergePreviewProvider;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryHandler\GetCustomerMergePreviewHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;

#[AsQueryHandler]
final class GetCustomerMergePreviewHandler implements GetCustomerMergePreviewHandlerInterface
{
    public function __construct(private readonly CustomerMergePreviewProvider $previewProvider)
    {
    }

    public function handle(GetCustomerMergePreview $query): CustomerMergePreview
    {
        return $this->previewProvider->getPreview($query);
    }
}
