<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\Module\CustomerMergeTest;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Table;

final class RecordRepository
{
    public const MAX_VALUE_LENGTH = 255;
    private const TABLE = 'customermergetest_record';

    public function __construct(private readonly Connection $connection, private readonly string $prefix)
    {
    }

    public function createTable(): void
    {
        $table = new Table($this->prefix . self::TABLE);
        $table->addOption('engine', 'InnoDB');
        $table->addColumn('id_customermergetest_record', 'integer', ['unsigned' => true, 'autoincrement' => true]);
        $table->addColumn('id_customer', 'integer', ['unsigned' => true]);
        $table->addColumn('test_value', 'string', ['length' => self::MAX_VALUE_LENGTH]);
        $table->setPrimaryKey(['id_customermergetest_record']);
        $table->addIndex(['id_customer']);
        $this->connection->createSchemaManager()->createTable($table);
    }

    public function dropTable(): void
    {
        $this->connection->createSchemaManager()->dropTable($this->prefix . self::TABLE);
    }

    public function customerExistsInShop(int $customerId, int $shopId): bool
    {
        return false !== $this->connection->createQueryBuilder()
            ->select('id_customer')
            ->from($this->prefix . 'customer')
            ->where('id_customer = :customerId')
            ->andWhere('id_shop = :shopId')
            ->andWhere('deleted = 0')
            ->setParameter('customerId', $customerId)
            ->setParameter('shopId', $shopId)
            ->setMaxResults(1)
            ->executeQuery()->fetchOne();
    }

    public function findByCustomer(int $customerId): array
    {
        return $this->connection->createQueryBuilder()
            ->select('id_customermergetest_record', 'id_customer', 'test_value')
            ->from($this->prefix . self::TABLE)
            ->where('id_customer = :customerId')
            ->setParameter('customerId', $customerId)
            ->orderBy('id_customermergetest_record')
            ->executeQuery()->fetchAllAssociative();
    }

    public function add(int $customerId, string $value): void
    {
        $this->connection->createQueryBuilder()
            ->insert($this->prefix . self::TABLE)
            ->values(['id_customer' => ':customerId', 'test_value' => ':value'])
            ->setParameter('customerId', $customerId)
            ->setParameter('value', $value)
            ->executeStatement();
    }

    public function transfer(int $sourceCustomerId, int $targetCustomerId): void
    {
        $this->connection->createQueryBuilder()
            ->update($this->prefix . self::TABLE)
            ->set('id_customer', ':targetId')
            ->where('id_customer = :sourceId')
            ->setParameter('sourceId', $sourceCustomerId)
            ->setParameter('targetId', $targetCustomerId)
            ->executeStatement();
    }
}
