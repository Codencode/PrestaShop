<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\CommandHandler;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergeCacheClearer;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergePreviewProvider;
use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\MergeCustomersCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\CommandHandler\MergeCustomersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CannotMergeCustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergePostCommitException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

#[AsCommandHandler]
final class MergeCustomersHandler implements MergeCustomersHandlerInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly CustomerMergeRepository $repository,
        private readonly CustomerMergePreviewProvider $previewProvider,
        private readonly CustomerMergeValidator $validator,
        private readonly HookDispatcherInterface $hookDispatcher,
        private readonly CustomerMergeCacheClearer $cacheClearer,
        private readonly LoggerInterface $logger,
        private readonly ShopContext $shopContext,
    ) {
    }

    public function handle(MergeCustomersCommand $command): void
    {
        $sourceId = $command->getSourceCustomerId();
        $targetId = $command->getTargetCustomerId();
        $shopConstraint = $command->getShopConstraint();
        $this->validator->assertSelection($sourceId, $targetId, $shopConstraint);
        $this->validator->assertShopContext($shopConstraint, $this->shopContext->getShopConstraint());

        // A pre-existing transaction may already have a stale read snapshot or outlive this operation.
        if ($this->connection->isTransactionActive()) {
            throw new CannotMergeCustomerException('Customer merging requires its own transaction.', CannotMergeCustomerException::TRANSACTION_ALREADY_STARTED);
        }

        $query = new GetCustomerMergePreview($sourceId->getValue(), $targetId->getValue(), $shopConstraint);

        try {
            $this->connection->transactional(function () use ($command, $query, $sourceId, $targetId): void {
                $this->repository->lockCustomers($sourceId, $targetId);
                $this->previewProvider->assertUnchanged($query, $command->getExpectedPreviewToken());
                $plan = $this->validator->getTransferPlan(
                    $this->repository->getRelatedData($sourceId),
                    $this->repository->getRelatedData($targetId),
                );
                $target = $this->repository->getCustomer($targetId);
                $this->repository->transferNativeData($sourceId, $targetId, (string) $target['secure_key'], $plan);

                // Modules can read the moved relations and still access the source account during the hook.
                $this->cacheClearer->clear($sourceId, $targetId);
                $this->hookDispatcher->dispatchWithParameters('actionMergeCustomers', [
                    'sourceCustomerId' => $sourceId->getValue(),
                    'targetCustomerId' => $targetId->getValue(),
                ]);
                $this->repository->deleteSourceCustomer($sourceId);
            });
        } catch (Throwable $exception) {
            try {
                $this->cacheClearer->clear($sourceId, $targetId);
            } catch (Throwable) {
                // Preserve the transaction error if cache cleanup also fails after rollback.
            }
            throw $exception;
        }

        try {
            try {
                $this->cacheClearer->clear($sourceId, $targetId);
            } finally {
                $this->logger->info(sprintf(
                    'Merged customer #%d into customer #%d in shop #%d.',
                    $sourceId->getValue(),
                    $targetId->getValue(),
                    $shopConstraint->getShopId()->getValue(),
                ), [
                    'object_type' => 'Customer',
                    'object_id' => $targetId->getValue(),
                    'id_employee' => $command->getEmployeeId()->getValue(),
                    'allow_duplicate' => true,
                ]);
            }
        } catch (Throwable $exception) {
            throw new CustomerMergePostCommitException('The customers were merged, but cache cleanup or logging failed after commit.', 0, $exception);
        }
    }
}
