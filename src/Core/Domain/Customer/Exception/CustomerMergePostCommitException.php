<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Exception;

/**
 * The merge is committed; callers must not present this error as a rollback or retry the merge.
 */
final class CustomerMergePostCommitException extends CustomerException
{
}
