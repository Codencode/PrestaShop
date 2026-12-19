<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Customer\Query;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class GetCustomerMergePreviewTest extends TestCase
{
    #[DataProvider('invalidIds')]
    public function testInvalidCustomerIdsAreRejected(int $sourceId, int $targetId): void
    {
        $this->expectException(CustomerConstraintException::class);
        $this->expectExceptionCode(CustomerConstraintException::INVALID_ID);

        new GetCustomerMergePreview($sourceId, $targetId, ShopConstraint::shop(1));
    }

    public static function invalidIds(): iterable
    {
        yield 'zero source' => [0, 1];
        yield 'negative source' => [-1, 1];
        yield 'zero target' => [1, 0];
        yield 'negative target' => [1, -1];
    }

    public function testDirectionAndShopArePreserved(): void
    {
        $constraint = ShopConstraint::shop(3);
        $query = new GetCustomerMergePreview(42, 17, $constraint);

        self::assertSame(42, $query->getSourceCustomerId()->getValue());
        self::assertSame(17, $query->getTargetCustomerId()->getValue());
        self::assertSame($constraint, $query->getShopConstraint());
    }
}
