<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Query;

use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class GetCustomerMergePreview
{
    private readonly CustomerId $sourceCustomerId;
    private readonly CustomerId $targetCustomerId;

    public function __construct(int $sourceCustomerId, int $targetCustomerId, private readonly ShopConstraint $shopConstraint)
    {
        $this->sourceCustomerId = new CustomerId($sourceCustomerId);
        $this->targetCustomerId = new CustomerId($targetCustomerId);
    }

    public function getSourceCustomerId(): CustomerId
    {
        return $this->sourceCustomerId;
    }

    public function getTargetCustomerId(): CustomerId
    {
        return $this->targetCustomerId;
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }
}
