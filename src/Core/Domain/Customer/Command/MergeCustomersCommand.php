<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Command;

use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Employee\ValueObject\EmployeeId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Requests an ordered merge using a token from a server-held preview and the authenticated employee ID.
 */
final class MergeCustomersCommand
{
    private readonly CustomerId $sourceCustomerId;
    private readonly CustomerId $targetCustomerId;
    private readonly EmployeeId $employeeId;

    public function __construct(
        int $sourceCustomerId,
        int $targetCustomerId,
        private readonly ShopConstraint $shopConstraint,
        private readonly string $expectedPreviewToken,
        int $employeeId,
    ) {
        $this->sourceCustomerId = new CustomerId($sourceCustomerId);
        $this->targetCustomerId = new CustomerId($targetCustomerId);
        $this->employeeId = new EmployeeId($employeeId);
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

    public function getExpectedPreviewToken(): string
    {
        return $this->expectedPreviewToken;
    }

    public function getEmployeeId(): EmployeeId
    {
        return $this->employeeId;
    }
}
