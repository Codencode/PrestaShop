<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Customer\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\MergeCustomersCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\InvalidEmployeeIdException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class MergeCustomersCommandTest extends TestCase
{
    #[DataProvider('invalidIds')]
    public function testInvalidCustomerIdsAreRejected(int $sourceId, int $targetId): void
    {
        $this->expectException(CustomerConstraintException::class);
        $this->expectExceptionCode(CustomerConstraintException::INVALID_ID);

        new MergeCustomersCommand($sourceId, $targetId, ShopConstraint::shop(1), 'preview', 1);
    }

    public static function invalidIds(): iterable
    {
        yield 'zero source' => [0, 1];
        yield 'negative source' => [-1, 1];
        yield 'zero target' => [1, 0];
        yield 'negative target' => [1, -1];
    }

    public function testDirectionShopAndExpectedPreviewArePreserved(): void
    {
        $constraint = ShopConstraint::shop(3);
        $command = new MergeCustomersCommand(42, 17, $constraint, 'server-held-preview', 9);

        self::assertSame(42, $command->getSourceCustomerId()->getValue());
        self::assertSame(17, $command->getTargetCustomerId()->getValue());
        self::assertSame($constraint, $command->getShopConstraint());
        self::assertSame('server-held-preview', $command->getExpectedPreviewToken());
        self::assertSame(9, $command->getEmployeeId()->getValue());
    }

    public function testInvalidEmployeeIdsAreRejected(): void
    {
        $this->expectException(InvalidEmployeeIdException::class);
        new MergeCustomersCommand(42, 17, ShopConstraint::shop(1), 'preview', -1);
    }
}
