<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\CommandHandler;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergePreviewProvider;
use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\MergeCustomersCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\CommandHandler\MergeCustomersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CannotMergeCustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;

#[AsCommandHandler]
final class MergeCustomersHandler implements MergeCustomersHandlerInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly CustomerMergeRepository $repository,
        private readonly CustomerMergePreviewProvider $previewProvider,
        private readonly CustomerMergeValidator $validator,
    ) {
    }

    public function handle(MergeCustomersCommand $command): void
    {
        $this->validator->assertSelection($command->getSourceCustomerId(), $command->getTargetCustomerId(), $command->getShopConstraint());

        // A pre-existing transaction may already have a stale read snapshot or outlive this operation.
        if ($this->connection->isTransactionActive()) {
            throw new CannotMergeCustomerException('Customer merging requires its own transaction.', CannotMergeCustomerException::TRANSACTION_ALREADY_STARTED);
        }

        $query = new GetCustomerMergePreview(
            $command->getSourceCustomerId()->getValue(),
            $command->getTargetCustomerId()->getValue(),
            $command->getShopConstraint(),
        );

        $this->connection->transactional(function () use ($command, $query): void {
            $this->repository->lockCustomers($command->getSourceCustomerId(), $command->getTargetCustomerId());
            $this->previewProvider->assertUnchanged($query, $command->getExpectedPreviewToken());
            $plan = $this->validator->getTransferPlan(
                $this->repository->getRelatedData($command->getSourceCustomerId()),
                $this->repository->getRelatedData($command->getTargetCustomerId()),
            );
            $target = $this->repository->getCustomer($command->getTargetCustomerId());
            $this->repository->transferNativeData($command->getSourceCustomerId(), $command->getTargetCustomerId(), (string) $target['secure_key'], $plan);

            // The hook must be integrated here before source deletion and a successful commit are enabled.
            throw new CannotMergeCustomerException('Customer merging is not available until the module hook is integrated.', CannotMergeCustomerException::NOT_IMPLEMENTED);
        });
    }
}
