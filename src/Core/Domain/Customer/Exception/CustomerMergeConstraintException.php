<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Exception;

final class CustomerMergeConstraintException extends CustomerException
{
    public const SAME_CUSTOMER = 1;
    public const SINGLE_SHOP_REQUIRED = 2;
    public const SHOP_NOT_FOUND = 3;
    public const CUSTOMER_SHOP_MISMATCH = 4;
    public const SHARED_CUSTOMERS = 5;
    public const DELETED_CUSTOMER = 6;
    public const INVALID_TARGET_SECURE_KEY = 7;
    public const OUTSIDE_SHOP = 8;
    public const SPECIFIC_PRICE_CONFLICT = 9;
    public const B2B_CONFLICT = 10;
    public const EXTRA_PROPERTY_CONFLICT = 11;
    public const INCONSISTENT_RELATION = 12;
    public const STALE_PREVIEW = 13;
    public const BLOCKED_PREVIEW = 14;
    public const SHOP_CONTEXT_MISMATCH = 15;
}
