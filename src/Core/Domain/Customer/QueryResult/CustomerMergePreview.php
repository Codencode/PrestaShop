<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult;

final class CustomerMergePreview
{
    /**
     * @param array<string, int|string|bool> $sourceCustomer
     * @param array<string, int|string|bool> $targetCustomer
     * @param array<string, int> $transferCounts Source rows before deduplication
     * @param array<string, int> $duplicateCounts Identical rows that need not be transferred
     * @param array<int, array{code: int, table: string, count: int}> $conflicts
     */
    public function __construct(
        private readonly array $sourceCustomer,
        private readonly array $targetCustomer,
        private readonly array $transferCounts,
        private readonly int $sessionsToDelete,
        private readonly array $duplicateCounts,
        private readonly array $conflicts,
    ) {
    }

    public function getSourceCustomer(): array
    {
        return $this->sourceCustomer;
    }

    public function getTargetCustomer(): array
    {
        return $this->targetCustomer;
    }

    public function getTransferCounts(): array
    {
        return $this->transferCounts;
    }

    public function getSessionsToDelete(): int
    {
        return $this->sessionsToDelete;
    }

    public function getDuplicateCounts(): array
    {
        return $this->duplicateCounts;
    }

    public function getConflicts(): array
    {
        return $this->conflicts;
    }

    public function canMerge(): bool
    {
        return [] === $this->conflicts;
    }
}
