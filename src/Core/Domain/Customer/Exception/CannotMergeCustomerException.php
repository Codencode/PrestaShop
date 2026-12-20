<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Exception;

final class CannotMergeCustomerException extends CustomerException
{
    public const NOT_IMPLEMENTED = 1;
    public const TRANSACTION_ALREADY_STARTED = 2;
    public const TRANSACTION_REQUIRED = 3;
    public const SOURCE_HAS_NATIVE_RELATIONS = 4;
    public const NON_TRANSACTIONAL_TABLE = 5;
}
