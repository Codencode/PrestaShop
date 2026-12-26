<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Customer\QueryHandler;

use Cache;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PrestaShop\PrestaShop\Adapter\CacheManager;
use PrestaShop\PrestaShop\Adapter\Customer\CommandHandler\MergeCustomersHandler;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergeCacheClearer;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerMergePreviewProvider;
use PrestaShop\PrestaShop\Adapter\Customer\QueryHandler\GetCustomerMergePreviewHandler;
use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Adapter\Hook\HookDispatcher;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\MergeCustomersCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\CommandHandler\MergeCustomersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CannotMergeCustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergePostCommitException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException;
use PrestaShop\PrestaShop\Core\Version;
use PrestaShopBundle\DependencyInjection\Compiler\CommandAndQueryRegisterPass;
use PrestaShopBundle\Service\Hook\HookEvent;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bridge\Doctrine\Middleware\Debug\Middleware;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class GetCustomerMergePreviewHandlerTest extends KernelTestCase
{
    private Connection $connection;
    private GetCustomerMergePreviewHandler $handler;
    private MergeCustomersHandler $mergeHandler;
    private CustomerMergePreviewProvider $previewProvider;
    private CustomerMergeRepository $repository;
    private DebugDataHolder $debugDataHolder;
    private HookDispatcher $hookDispatcher;
    private CustomerMergeCacheClearer $cacheClearer;
    /**
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface $logger;
    private ShopContext $shopContext;

    /** @var list<string> */
    private array $createdTables = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        /** @var Connection $projectConnection */
        $projectConnection = self::getContainer()->get('doctrine.dbal.default_connection');
        $configuration = new Configuration();
        $configuration->setSchemaManagerFactory(new DefaultSchemaManagerFactory());
        $this->debugDataHolder = new DebugDataHolder();
        $configuration->setMiddlewares([new Middleware($this->debugDataHolder, null)]);
        $this->connection = DriverManager::getConnection($projectConnection->getParams(), $configuration);
        self::assertInstanceOf(AbstractMySQLPlatform::class, $this->connection->getDatabasePlatform(), 'Customer merge integration tests require the project MySQL/MariaDB test database.');
        $this->createSchema();
        $this->insert('shop_group', ['id_shop_group' => 1]);
        $this->insert('shop', ['id_shop' => 1, 'id_shop_group' => 1]);
        $this->insert('shop', ['id_shop' => 2, 'id_shop_group' => 1]);
        foreach ([10, 20] as $customerId) {
            $this->insert('customer', [
                'id_customer' => $customerId,
                'id_shop' => 1,
                'id_shop_group' => 1,
                'firstname' => 'Customer',
                'lastname' => (string) $customerId,
                'email' => $customerId . '@example.test',
                'secure_key' => str_repeat((string) ($customerId / 10), 32),
                'active' => 1,
            ]);
        }

        $this->repository = new CustomerMergeRepository($this->connection, 'merge_preview_test_');
        $validator = new CustomerMergeValidator();
        $this->previewProvider = new CustomerMergePreviewProvider($this->repository, $validator);
        $this->handler = new GetCustomerMergePreviewHandler($this->previewProvider);
        $this->hookDispatcher = new HookDispatcher(null, []);
        $this->cacheClearer = new CustomerMergeCacheClearer(new CacheManager());
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->shopContext = $this->createMock(ShopContext::class);
        $this->shopContext->method('getShopConstraint')->willReturn(ShopConstraint::shop(1));
        $this->mergeHandler = $this->createMergeHandler();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->connection)) {
                try {
                    foreach (array_reverse($this->createdTables) as $table) {
                        $this->connection->createSchemaManager()->dropTable($this->connection->quoteIdentifier($table));
                    }
                } finally {
                    $this->connection->close();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    #[DataProvider('accountTypes')]
    public function testGuestAndRegisteredAccountsWithDifferentEmails(bool $sourceGuest, bool $targetGuest): void
    {
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $sourceGuest], ['id_customer' => 10]);
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $targetGuest], ['id_customer' => 20]);
        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => $sourceGuest ? 2 : 3]);
        $this->insert('customer_group', ['id_customer' => 20, 'id_group' => $targetGuest ? 2 : 3]);
        $preview = $this->preview();

        self::assertTrue($preview->canMerge());
        self::assertSame($sourceGuest, $preview->getSourceCustomer()['is_guest']);
        self::assertSame($targetGuest, $preview->getTargetCustomer()['is_guest']);
        self::assertSame(10, $preview->getSourceCustomer()['id_customer']);
        self::assertSame(20, $preview->getTargetCustomer()['id_customer']);
        self::assertArrayNotHasKey('secure_key', $preview->getSourceCustomer());
        self::assertArrayNotHasKey('secure_key', $preview->getTargetCustomer());
    }

    public static function accountTypes(): iterable
    {
        yield 'registered to registered' => [false, false];
        yield 'guest to registered' => [true, false];
        yield 'registered to guest' => [false, true];
        yield 'guest to guest' => [true, true];
    }

    public function testSameEmailAndInactiveTargetAreAllowed(): void
    {
        $this->connection->update('merge_preview_test_customer', ['email' => 'same@example.test', 'active' => 0], ['id_customer' => 20]);
        $this->connection->update('merge_preview_test_customer', ['email' => 'same@example.test'], ['id_customer' => 10]);

        self::assertTrue($this->preview()->canMerge());
        self::assertFalse($this->preview()->getTargetCustomer()['active']);
    }

    #[DataProvider('invalidSelections')]
    public function testInvalidSelection(int $sourceId, int $targetId, string $scope, int $expectedCode): void
    {
        $constraint = match ($scope) {
            'group' => ShopConstraint::shopGroup(1),
            'all' => ShopConstraint::allShops(),
            default => ShopConstraint::shop(1),
        };
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        $this->handler->handle(new GetCustomerMergePreview($sourceId, $targetId, $constraint));
    }

    public static function invalidSelections(): iterable
    {
        yield 'same account' => [10, 10, 'shop', CustomerMergeConstraintException::SAME_CUSTOMER];
        yield 'group context' => [10, 20, 'group', CustomerMergeConstraintException::SINGLE_SHOP_REQUIRED];
        yield 'all shops context' => [10, 20, 'all', CustomerMergeConstraintException::SINGLE_SHOP_REQUIRED];
    }

    #[DataProvider('invalidCustomerStates')]
    public function testInvalidCustomerState(int $customerId, array $changes, int $expectedCode): void
    {
        $this->connection->update('merge_preview_test_customer', $changes, ['id_customer' => $customerId]);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        $this->preview();
    }

    public static function invalidCustomerStates(): iterable
    {
        yield 'deleted source' => [10, ['deleted' => 1], CustomerMergeConstraintException::DELETED_CUSTOMER];
        yield 'deleted target' => [20, ['deleted' => 1], CustomerMergeConstraintException::DELETED_CUSTOMER];
        yield 'other source shop' => [10, ['id_shop' => 2], CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH];
        yield 'other target shop' => [20, ['id_shop' => 2], CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH];
        yield 'stale group' => [10, ['id_shop_group' => 2], CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH];
        yield 'missing target key' => [20, ['secure_key' => ''], CustomerMergeConstraintException::INVALID_TARGET_SECURE_KEY];
        yield 'sentinel target key' => [20, ['secure_key' => '-1'], CustomerMergeConstraintException::INVALID_TARGET_SECURE_KEY];
    }

    public function testUnknownCustomer(): void
    {
        $this->expectException(CustomerNotFoundException::class);
        $this->handler->handle(new GetCustomerMergePreview(999, 20, ShopConstraint::shop(1)));
    }

    public function testUnknownTargetCustomer(): void
    {
        $this->expectException(CustomerNotFoundException::class);
        $this->handler->handle(new GetCustomerMergePreview(10, 999, ShopConstraint::shop(1)));
    }

    public function testMissingShop(): void
    {
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::SHOP_NOT_FOUND);
        $this->handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(999)));
    }

    public function testPreviewServiceWiringAndQueryHandlerAutoconfiguration(): void
    {
        $container = new ContainerBuilder();
        $loader = new YamlFileLoader($container, new FileLocator(dirname(__DIR__, 5) . '/src/PrestaShopBundle/Resources/config/services/adapter'));
        $loader->load('customer.yml');
        foreach (array_keys($container->getDefinitions()) as $id) {
            if (!in_array($id, ['service_container', CustomerMergeRepository::class, CustomerMergeValidator::class, CustomerMergePreviewProvider::class, GetCustomerMergePreviewHandler::class, MergeCustomersHandler::class, CustomerMergeCacheClearer::class, CacheManager::class], true)) {
                $container->removeDefinition($id);
            }
        }

        $container->setParameter('database_prefix', 'merge_preview_test_');
        $container->register('doctrine.dbal.default_connection', Connection::class)->setSynthetic(true)->setPublic(true);
        $container->register('prestashop.core.hook.dispatcher', HookDispatcherInterface::class)->setSynthetic(true)->setPublic(true);
        $container->register('prestashop.adapter.legacy.logger', LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        $container->register(ShopContext::class, ShopContext::class)->setSynthetic(true)->setPublic(true);
        (new CommandAndQueryRegisterPass())->process($container);
        $container->compile();
        $container->set('doctrine.dbal.default_connection', $this->connection);
        $container->set('prestashop.core.hook.dispatcher', $this->hookDispatcher);
        $container->set('prestashop.adapter.legacy.logger', $this->logger);
        $container->set(ShopContext::class, $this->shopContext);

        $tags = $container->getDefinition(GetCustomerMergePreviewHandler::class)->getTag('messenger.message_handler');
        self::assertSame(GetCustomerMergePreview::class, $tags[0]['handles']);
        $handler = $container->get(GetCustomerMergePreviewHandler::class);
        self::assertInstanceOf(GetCustomerMergePreviewHandler::class, $handler);
        self::assertTrue($handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)))->canMerge());
        $commandTags = $container->getDefinition(MergeCustomersHandler::class)->getTag('messenger.message_handler');
        self::assertSame(MergeCustomersCommand::class, $commandTags[0]['handles']);
        self::assertSame($container->get(MergeCustomersHandler::class), $container->get(MergeCustomersHandlerInterface::class));
        $container->get(MergeCustomersHandlerInterface::class)->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
        self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
    }

    public function testWrongCurrentShop(): void
    {
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH);
        $this->handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(2)));
    }

    public function testSharedCustomersAreRejectedEvenWithUnsharedOrdersAndNoOrders(): void
    {
        $this->connection->update('merge_preview_test_shop_group', ['share_customer' => 1, 'share_order' => 0], ['id_shop_group' => 1]);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::SHARED_CUSTOMERS);

        $this->preview();
    }

    public function testCountsIncludeHistoryAndIndirectDataWithoutWrites(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10, 'deleted' => 1]);
        $this->insert('cart', ['id_cart' => 1, 'id_customer' => 10, 'id_shop' => 1]);
        $this->insert('orders', ['id_order' => 1, 'id_customer' => 10, 'id_cart' => 1, 'id_shop' => 1]);
        $this->insert('customer_thread', ['id_customer_thread' => 1, 'id_customer' => 10, 'id_shop' => 1]);
        $this->insert('customer_message', ['id_customer_message' => 1, 'id_customer_thread' => 1]);
        $this->insert('guest', ['id_guest' => 1, 'id_customer' => 10]);
        $this->insert('connections', ['id_connections' => 1, 'id_guest' => 1, 'id_shop' => 1]);
        $this->insert('customer_session', ['id_customer_session' => 1, 'id_customer' => 10]);
        $this->insert('address', ['id_address' => 2, 'id_customer' => 20]);

        $this->connection->executeStatement('SET TRANSACTION READ ONLY');
        $this->connection->beginTransaction();
        $this->debugDataHolder->reset();
        try {
            $preview = $this->preview();
            $queries = $this->debugDataHolder->getData()['default'] ?? [];
        } finally {
            $this->connection->rollBack();
        }

        self::assertTrue($preview->canMerge());
        foreach (['address', 'cart', 'orders', 'customer_thread', 'customer_message', 'guest', 'connections'] as $table) {
            self::assertSame(1, $preview->getTransferCounts()[$table], $table);
        }
        self::assertSame(1, $preview->getSessionsToDelete());
        self::assertArrayNotHasKey('customer_session', $preview->getTransferCounts());
        self::assertNotEmpty($queries);
        foreach ($queries as $query) {
            self::assertMatchesRegularExpression('/\A\s*(?:SELECT\b|SHOW\b|DESCRIBE\b)/i', $query['sql']);
        }
        self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_cart WHERE id_cart = 1'));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
    }

    #[DataProvider('outsideShopRelations')]
    public function testOutsideShopRelationsBlockBothCustomers(array $rows, string $table): void
    {
        foreach ($rows as $fixture) {
            $this->insert($fixture[0], $fixture[1]);
        }

        $this->assertConflict($this->preview(), CustomerMergeConstraintException::OUTSIDE_SHOP, $table);
    }

    public static function outsideShopRelations(): iterable
    {
        yield 'source cart' => [[['cart', ['id_cart' => 1, 'id_customer' => 10, 'id_shop' => 2]]], 'cart'];
        yield 'target order' => [[['orders', ['id_order' => 1, 'id_customer' => 20, 'id_shop' => 2]]], 'orders'];
        yield 'thread' => [[['customer_thread', ['id_customer_thread' => 1, 'id_customer' => 10, 'id_shop' => 2]]], 'customer_thread'];
        yield 'thread linked to foreign order' => [[
            ['customer_thread', ['id_customer_thread' => 1, 'id_customer' => 10, 'id_shop' => 1, 'id_order' => 1]],
            ['orders', ['id_order' => 1, 'id_customer' => 99, 'id_shop' => 2]],
        ], 'customer_thread.orders'];
        yield 'historical source address' => [[
            ['address', ['id_address' => 1, 'id_customer' => 10, 'deleted' => 1]],
            ['orders', ['id_order' => 1, 'id_customer' => 99, 'id_shop' => 2, 'id_address_invoice' => 1]],
        ], 'address.orders'];
        yield 'guest connections' => [[
            ['guest', ['id_guest' => 1, 'id_customer' => 20]],
            ['connections', ['id_connections' => 1, 'id_guest' => 1, 'id_shop' => 2]],
        ], 'connections'];
        yield 'rule associations' => [[
            ['cart_rule', ['id_cart_rule' => 1, 'id_customer' => 10]],
            ['cart_rule_shop', ['id_cart_rule' => 1, 'id_shop' => 2]],
        ], 'cart_rule_shop'];
        yield 'return indirect order' => [[
            ['orders', ['id_order' => 1, 'id_customer' => 99, 'id_shop' => 2]],
            ['order_return', ['id_order_return' => 1, 'id_order' => 1, 'id_customer' => 10]],
        ], 'order_return'];
        yield 'credit slip indirect order' => [[
            ['orders', ['id_order' => 1, 'id_customer' => 99, 'id_shop' => 2]],
            ['order_slip', ['id_order_slip' => 1, 'id_order' => 1, 'id_customer' => 20]],
        ], 'order_slip'];
        yield 'message cart' => [[
            ['cart', ['id_cart' => 1, 'id_customer' => 99, 'id_shop' => 2]],
            ['message', ['id_message' => 1, 'id_customer' => 20, 'id_cart' => 1]],
        ], 'message'];
        yield 'B2B company' => [[
            ['customer_b2b', ['id_customer_b2b' => 1, 'id_customer' => 20]],
            ['business_entity', ['id_business_entity' => 1, 'id_shop' => 2]],
            ['business_entity_customer_b2b', ['id_business_entity_customer_b2b' => 1, 'id_customer_b2b' => 1, 'id_business_entity' => 1]],
        ], 'business_entity_customer_b2b'];
    }

    public function testOrderAndCartOwnedByUnrelatedCustomersBlockMerge(): void
    {
        $this->insert('cart', ['id_cart' => 1, 'id_customer' => 99, 'id_shop' => 1]);
        $this->insert('orders', ['id_order' => 1, 'id_customer' => 10, 'id_shop' => 1, 'id_cart' => 1]);

        $this->assertConflict($this->preview(), CustomerMergeConstraintException::INCONSISTENT_RELATION, 'orders');
    }

    public function testGroupDuplicatesDoNotDiscardAdditionalMemberships(): void
    {
        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => 5]);
        $this->insert('customer_group', ['id_customer' => 20, 'id_group' => 5]);
        self::assertSame(1, $this->preview()->getDuplicateCounts()['customer_group']);
        self::assertTrue($this->preview()->canMerge());

        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => 2]);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(2, $this->preview()->getTransferCounts()['customer_group']);
        self::assertSame(1, $this->preview()->getDuplicateCounts()['customer_group']);
    }

    public function testSpecificPricesDistinguishDuplicatesFromEconomicConflicts(): void
    {
        $this->insert('specific_price', ['id_specific_price' => 1, 'id_customer' => 10, 'id_shop' => 1, 'price' => '12.50']);
        $this->insert('specific_price', ['id_specific_price' => 2, 'id_customer' => 20, 'id_shop' => 1, 'price' => '12.50']);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(1, $this->preview()->getDuplicateCounts()['specific_price']);

        $this->connection->update('merge_preview_test_specific_price', ['price' => '13.50'], ['id_specific_price' => 2]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::SPECIFIC_PRICE_CONFLICT, 'specific_price');
    }

    public function testGlobalSpecificPricesAreNotOutsideShop(): void
    {
        $this->insert('specific_price', ['id_specific_price' => 1, 'id_customer' => 10, 'id_shop' => 0, 'id_shop_group' => 0]);

        self::assertTrue($this->preview()->canMerge());
    }

    public function testB2bProfilesAndDependentRolesMustBeIdentical(): void
    {
        $this->insert('business_entity', ['id_business_entity' => 1, 'id_shop' => 1]);
        foreach ([1 => 10, 2 => 20] as $profileId => $customerId) {
            $this->insert('customer_b2b', ['id_customer_b2b' => $profileId, 'id_customer' => $customerId, 'status' => 'active']);
            $this->insert('business_entity_customer_b2b', ['id_business_entity_customer_b2b' => $profileId, 'id_customer_b2b' => $profileId, 'id_business_entity' => 1, 'id_role' => 1]);
        }
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(1, $this->preview()->getDuplicateCounts()['customer_b2b']);
        self::assertSame(1, $this->preview()->getDuplicateCounts()['business_entity_customer_b2b']);

        $this->connection->update('merge_preview_test_business_entity_customer_b2b', ['id_role' => 2], ['id_customer_b2b' => 2]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
    }

    public function testB2bProfileCannotBeTransferredToGuest(): void
    {
        $this->insert('customer_b2b', ['id_customer_b2b' => 1, 'id_customer' => 10, 'status' => 'active']);
        self::assertTrue($this->preview()->canMerge());

        $this->connection->update('merge_preview_test_customer', ['is_guest' => 1], ['id_customer' => 20]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
    }

    public function testCoreExtraPropertiesPreserveExplicitValuesAndIgnoreModuleValues(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->insert('extra_property_definition', ['property_name' => 'private', 'module_name' => 'example', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string', 'example_private' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'source', 'example_private' => 'private-source']);
        $this->insert('customer_extra', ['id_customer' => 20, 'core_field' => '', 'example_private' => 'private-target']);
        $preview = $this->preview();
        $this->assertConflict($preview, CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT, 'customer_extra');
        self::assertSame(1, $preview->getTransferCounts()['customer_extra']);
        self::assertStringNotContainsString('private-source', serialize($preview));

        $this->connection->update('merge_preview_test_customer_extra', ['core_field' => null], ['id_customer' => 20]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT, 'customer_extra');

        $this->connection->update('merge_preview_test_customer_extra', ['core_field' => 'source'], ['id_customer' => 20]);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(1, $this->preview()->getDuplicateCounts()['customer_extra']);
        $this->connection->delete('merge_preview_test_customer_extra', ['id_customer' => 20]);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(0, $this->preview()->getDuplicateCounts()['customer_extra']);
    }

    public function testModuleOwnedExtraStorageIsNotRead(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'private', 'module_name' => 'example', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);

        self::assertTrue($this->preview()->canMerge());
        self::assertArrayNotHasKey('customer_extra', $this->preview()->getTransferCounts());
    }

    public function testUnsupportedCoreExtraPropertyScopeIsRejected(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'unsupported']);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT);

        $this->preview();
    }

    public function testExtraPropertiesAreComparedWithinTheirLanguageAndShop(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'lang']);
        $this->createFixtureTable('merge_preview_test_customer_extra_lang', ['id_customer' => 'integer', 'id_lang' => 'integer', 'id_shop' => 'integer', 'core_field' => 'string'], ['id_customer', 'id_lang', 'id_shop']);
        $this->insert('customer_extra_lang', ['id_customer' => 10, 'id_lang' => 1, 'id_shop' => 1, 'core_field' => 'source']);
        $this->insert('customer_extra_lang', ['id_customer' => 20, 'id_lang' => 2, 'id_shop' => 1, 'core_field' => 'different language']);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(0, $this->preview()->getDuplicateCounts()['customer_extra_lang']);

        $this->insert('customer_extra_lang', ['id_customer' => 20, 'id_lang' => 1, 'id_shop' => 2, 'core_field' => 'outside']);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::OUTSIDE_SHOP, 'customer_extra_lang');
    }

    public function testAdditionalTablesAreDiagnosticAndLimitedToThisInstallation(): void
    {
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer', 'private_note' => 'string']);
        $this->createFixtureTable('merge_preview_test_empty', ['id_customer' => 'integer']);
        $this->createFixtureTable('merge_preview_foreign_addon', ['id_customer' => 'integer']);
        $this->createFixtureTable('merge_preview_test_unrelated', ['customer_id' => 'integer']);
        $this->insert('addon', ['id_customer' => 10, 'private_note' => 'module-secret']);
        $this->insert('addon', ['id_customer' => 20, 'private_note' => 'target-secret']);
        $this->insert('addon', ['id_customer' => 99, 'private_note' => 'other-secret']);
        $preview = $this->preview();

        self::assertTrue($preview->canMerge());
        self::assertSame([
            ['table' => 'merge_preview_test_addon', 'source_count' => 1, 'partially_managed' => false],
            ['table' => 'merge_preview_test_empty', 'source_count' => 0, 'partially_managed' => false],
        ], $preview->getAdditionalTables());
        self::assertStringNotContainsString('module-secret', serialize($preview));
        self::assertSame(3, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_addon'));
    }

    public function testAdditionalTableIdentifiersAreQuoted(): void
    {
        $this->createFixtureTable('merge_preview_test_vendor-order', ['id_customer' => 'integer']);
        $this->connection->insert($this->connection->quoteIdentifier('merge_preview_test_vendor-order'), ['id_customer' => 10]);

        self::assertSame([
            ['table' => 'merge_preview_test_vendor-order', 'source_count' => 1, 'partially_managed' => false],
        ], $this->preview()->getAdditionalTables());
    }

    public function testFullyManagedExtraTablesAreExcludedButMixedTablesRemainVisible(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'core-value']);
        self::assertSame([], $this->preview()->getAdditionalTables());

        $this->connection->executeStatement('ALTER TABLE merge_preview_test_customer_extra ADD COLUMN addon_private VARCHAR(255)');
        $this->connection->update('merge_preview_test_customer_extra', ['addon_private' => 'private-extra-value'], ['id_customer' => 10]);
        $preview = $this->preview();
        self::assertSame([
            ['table' => 'merge_preview_test_customer_extra', 'source_count' => 1, 'partially_managed' => true],
        ], $preview->getAdditionalTables());
        self::assertSame(1, $preview->getTransferCounts()['customer_extra']);
        self::assertStringNotContainsString('private-extra-value', serialize($preview));
    }

    public function testModuleOwnedExtraTablesRemainDiagnostic(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'private', 'module_name' => 'example', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'example_private' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'example_private' => 'module-only-secret']);
        $preview = $this->preview();

        self::assertSame([
            ['table' => 'merge_preview_test_customer_extra', 'source_count' => 1, 'partially_managed' => false],
        ], $preview->getAdditionalTables());
        self::assertArrayNotHasKey('customer_extra', $preview->getTransferCounts());
        self::assertStringNotContainsString('module-only-secret', serialize($preview));
    }

    public function testHookModulesAreShopScopedAndEnablementIsExplicit(): void
    {
        $this->insert('hook', ['id_hook' => 1, 'name' => 'actionMergeCustomers']);
        $this->insert('hook', ['id_hook' => 2, 'name' => 'actionOther']);
        foreach ([1 => 'active_module', 2 => 'inactive_module', 3 => 'disabled_in_shop', 4 => 'other_shop', 5 => 'other_hook'] as $moduleId => $name) {
            $this->insert('module', ['id_module' => $moduleId, 'name' => $name, 'active' => 2 === $moduleId ? 0 : 1]);
            $this->insert('hook_module', ['id_hook' => 5 === $moduleId ? 2 : 1, 'id_module' => $moduleId, 'id_shop' => 4 === $moduleId ? 2 : 1, 'position' => $moduleId]);
            if (3 !== $moduleId) {
                $this->insert('module_shop', ['id_module' => $moduleId, 'id_shop' => 4 === $moduleId ? 2 : 1]);
            }
        }

        self::assertSame([
            ['id_module' => 1, 'name' => 'active_module', 'active' => true, 'enabled_in_shop' => true, 'position' => 1],
            ['id_module' => 2, 'name' => 'inactive_module', 'active' => false, 'enabled_in_shop' => true, 'position' => 2],
            ['id_module' => 3, 'name' => 'disabled_in_shop', 'active' => true, 'enabled_in_shop' => false, 'position' => 3],
        ], $this->preview()->getHookModules());
    }

    public function testMissingHookRegistrationDoesNotWriteOrBlockPreview(): void
    {
        self::assertTrue($this->preview()->canMerge());
        self::assertSame([], $this->preview()->getHookModules());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_hook'));
    }

    public function testAnUnchangedPreviewCanBeValidated(): void
    {
        $token = $this->preview()->getValidationToken();
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $token);
        $preview = $this->previewProvider->assertUnchanged(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)), $token);

        self::assertSame($token, $preview->getValidationToken());
        self::assertTrue($preview->canMerge());
    }

    public function testChangingRelationIdentityInvalidatesPreviewEvenWithTheSameCount(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_address', ['id_address' => 2], ['id_address' => 1]);
        $this->assertStalePreview($token);
    }

    public function testChangingTargetRelationsInvalidatesPreview(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->insert('address', ['id_address' => 1, 'id_customer' => 20]);
        $this->assertStalePreview($token);
    }

    public function testChangingNativePriceValuesInvalidatesPreview(): void
    {
        $this->insert('specific_price', ['id_specific_price' => 1, 'id_customer' => 10, 'id_shop' => 1, 'price' => '12.50']);
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_specific_price', ['price' => '13.50'], ['id_specific_price' => 1]);
        $this->assertStalePreview($token);
    }

    public function testChangingTargetSecureKeyInvalidatesPreview(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_customer', ['secure_key' => str_repeat('3', 32)], ['id_customer' => 20]);
        $this->assertStalePreview($token);
    }

    public function testChangingAdditionalTableCountsInvalidatesPreview(): void
    {
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer']);
        $token = $this->preview()->getValidationToken();
        $this->insert('addon', ['id_customer' => 10]);
        $this->assertStalePreview($token);
    }

    public function testChangingModuleEnablementInvalidatesPreview(): void
    {
        $this->insert('hook', ['id_hook' => 1, 'name' => 'actionMergeCustomers']);
        $this->insert('module', ['id_module' => 1, 'name' => 'example', 'active' => 1]);
        $this->insert('hook_module', ['id_hook' => 1, 'id_module' => 1, 'id_shop' => 1, 'position' => 1]);
        $this->insert('module_shop', ['id_module' => 1, 'id_shop' => 1]);
        $token = $this->preview()->getValidationToken();
        $this->connection->delete('merge_preview_test_module_shop', ['id_module' => 1, 'id_shop' => 1]);
        $this->assertStalePreview($token);
    }

    public function testModuleContentsAreNotCertifiedByPreviewValidation(): void
    {
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer', 'private_note' => 'string']);
        $this->insert('addon', ['id_customer' => 10, 'private_note' => 'before-secret']);
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_addon', ['private_note' => 'after-secret'], ['id_customer' => 10]);

        $preview = $this->previewProvider->assertUnchanged(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)), $token);
        self::assertSame($token, $preview->getValidationToken());
        self::assertStringNotContainsString('after-secret', serialize($preview));
    }

    public function testDatabaseRowOrderDoesNotInvalidateAnUnchangedPlan(): void
    {
        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => 5]);
        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => 4]);
        $token = $this->preview()->getValidationToken();
        $this->connection->delete('merge_preview_test_customer_group', ['id_customer' => 10, 'id_group' => 5]);
        $this->insert('customer_group', ['id_customer' => 10, 'id_group' => 5]);

        self::assertSame($token, $this->preview()->getValidationToken());
    }

    public function testReversingCustomersInvalidatesThePreviousToken(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::STALE_PREVIEW);

        $this->previewProvider->assertUnchanged(new GetCustomerMergePreview(20, 10, ShopConstraint::shop(1)), $token);
    }

    public function testMissingTokenIsRejected(): void
    {
        $this->assertStalePreview('');
    }

    public function testBlockedPreviewCannotBeValidatedForExecution(): void
    {
        $this->insert('cart', ['id_cart' => 1, 'id_customer' => 10, 'id_shop' => 2]);
        $token = $this->preview()->getValidationToken();
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::BLOCKED_PREVIEW);

        $this->previewProvider->assertUnchanged(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)), $token);
    }

    #[DataProvider('accountTypesAndEmails')]
    public function testMergeCommandCommitsTheNativeTransfer(bool $sourceGuest, bool $targetGuest, bool $sameEmail): void
    {
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $sourceGuest], ['id_customer' => 10]);
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $targetGuest], ['id_customer' => 20]);
        if ($sameEmail) {
            $this->connection->update('merge_preview_test_customer', ['email' => 'same@example.test'], ['id_customer' => 10]);
            $this->connection->update('merge_preview_test_customer', ['email' => 'same@example.test'], ['id_customer' => 20]);
        }
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->insert('customer_session', ['id_customer_session' => 1, 'id_customer' => 10]);
        $token = $this->preview()->getValidationToken();

        $target = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_customer WHERE id_customer = 20');
        $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame($target, $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_customer WHERE id_customer = 20'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
        self::assertSame(20, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address WHERE id_address = 1'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer_session'));
    }

    public static function accountTypesAndEmails(): iterable
    {
        foreach (self::accountTypes() as $name => [$sourceGuest, $targetGuest]) {
            yield $name . ' with different emails' => [$sourceGuest, $targetGuest, false];
            yield $name . ' with the same email' => [$sourceGuest, $targetGuest, true];
        }
    }

    #[DataProvider('invalidSelections')]
    public function testMergeRejectsInvalidSelections(int $sourceId, int $targetId, string $scope, int $expectedCode): void
    {
        $constraint = match ($scope) {
            'group' => ShopConstraint::shopGroup(1),
            'all' => ShopConstraint::allShops(),
            default => ShopConstraint::shop(1),
        };
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode($expectedCode);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand($sourceId, $targetId, $constraint, 'unused', 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testMergeRejectsAStalePreviewAndEndsItsTransaction(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::STALE_PREVIEW);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address WHERE id_address = 1'));
        }
    }

    public function testMergeRejectsABlockedPreviewAndEndsItsTransaction(): void
    {
        $this->insert('cart', ['id_cart' => 1, 'id_customer' => 10, 'id_shop' => 2]);
        $token = $this->preview()->getValidationToken();
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::BLOCKED_PREVIEW);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testMergeRequiresAPreviousPreview(): void
    {
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::STALE_PREVIEW);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), '', 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    #[DataProvider('invalidCustomerStates')]
    public function testMergeRechecksCustomerState(int $customerId, array $changes, int $expectedCode): void
    {
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_customer', $changes, ['id_customer' => $customerId]);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode($expectedCode);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testMergeRechecksCustomerSharing(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->connection->update('merge_preview_test_shop_group', ['share_customer' => 1], ['id_shop_group' => 1]);
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::SHARED_CUSTOMERS);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testMergeDoesNotTakeOverAnExistingTransaction(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->connection->beginTransaction();
        try {
            $this->connection->update('merge_preview_test_customer', ['active' => 0], ['id_customer' => 10]);
            try {
                $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
                self::fail('A merge must not run inside another transaction.');
            } catch (CannotMergeCustomerException $exception) {
                self::assertSame(CannotMergeCustomerException::TRANSACTION_ALREADY_STARTED, $exception->getCode());
            }
            self::assertSame(1, $this->connection->getTransactionNestingLevel());
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT active FROM merge_preview_test_customer WHERE id_customer = 10'));
        } finally {
            $this->connection->rollBack();
        }
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT active FROM merge_preview_test_customer WHERE id_customer = 10'));
    }

    public function testMergeRollsBackWhenTheSecondCustomerDisappears(): void
    {
        $token = $this->preview()->getValidationToken();
        $this->connection->delete('merge_preview_test_customer', ['id_customer' => 20]);
        $this->expectException(CustomerNotFoundException::class);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testMergeLocksCustomersInIdOrderBeforeRevalidation(): void
    {
        $token = $this->previewProvider->getPreview(new GetCustomerMergePreview(20, 10, ShopConstraint::shop(1)))->getValidationToken();
        $this->debugDataHolder->reset();
        $this->mergeHandler->handle(new MergeCustomersCommand(20, 10, ShopConstraint::shop(1), $token, 1));

        $queries = $this->debugDataHolder->getData()['default'] ?? [];
        $selects = array_values(array_filter($queries, static fn (array $query): bool => str_starts_with($query['sql'], 'SELECT')));
        self::assertGreaterThan(2, count($selects));
        self::assertStringContainsString('FOR UPDATE', $selects[0]['sql']);
        self::assertStringContainsString('FOR UPDATE', $selects[1]['sql']);
        self::assertSame([10], array_values($selects[0]['params']));
        self::assertSame([20], array_values($selects[1]['params']));
        self::assertStringNotContainsString('FOR UPDATE', $selects[2]['sql']);
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testCustomerLocksRequireATransaction(): void
    {
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::TRANSACTION_REQUIRED);
        $this->repository->lockCustomers(new CustomerId(10), new CustomerId(20));
    }

    public function testCustomerLocksExcludeAnotherConnectionAndAreReleasedOnRollback(): void
    {
        $this->insert('customer', ['id_customer' => 30, 'id_shop' => 1, 'id_shop_group' => 1]);
        $otherConnection = DriverManager::getConnection($this->connection->getParams(), clone $this->connection->getConfiguration());
        try {
            $otherConnection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $this->connection->beginTransaction();
            try {
                $this->repository->lockCustomers(new CustomerId(20), new CustomerId(10));
                self::assertSame(1, $otherConnection->update('merge_preview_test_customer', ['active' => 1], ['id_customer' => 30]));
                foreach ([10, 20] as $customerId) {
                    $otherConnection->beginTransaction();
                    try {
                        $otherConnection->update('merge_preview_test_customer', ['active' => 0], ['id_customer' => $customerId]);
                        self::fail('Both customers must be locked by the merge transaction.');
                    } catch (LockWaitTimeoutException) {
                        self::assertTrue($this->connection->isTransactionActive());
                    } finally {
                        $otherConnection->rollBack();
                    }
                }
            } finally {
                $this->connection->rollBack();
            }
            foreach ([10, 20] as $customerId) {
                self::assertSame(1, $otherConnection->update('merge_preview_test_customer', ['active' => 0], ['id_customer' => $customerId]));
            }
        } finally {
            $otherConnection->close();
        }
    }

    #[DataProvider('accountTypes')]
    public function testNativeTransferDeletesOnlyTheSourceAccountAndSessions(bool $sourceGuest, bool $targetGuest): void
    {
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $sourceGuest, 'passwd' => 'source-password', 'newsletter' => 1, 'note' => 'source-note'], ['id_customer' => 10]);
        $this->connection->update('merge_preview_test_customer', ['is_guest' => (int) $targetGuest, 'passwd' => 'target-password', 'note' => 'target-note'], ['id_customer' => 20]);
        $target = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_customer WHERE id_customer = 20');
        $this->insert('customer_session', ['id_customer_session' => 1, 'id_customer' => 10]);
        $this->insert('customer_session', ['id_customer_session' => 2, 'id_customer' => 20]);
        $this->mergeNativeData();

        self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
        self::assertSame($target, $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_customer WHERE id_customer = 20'));
        self::assertSame([20], array_map('intval', $this->connection->fetchFirstColumn('SELECT id_customer FROM merge_preview_test_customer_session')));
    }

    public function testNativeTransferPreservesRecordsAndIndirectRelations(): void
    {
        $tables = [
            'address' => ['id_address', ['alias' => 'Historical address', 'deleted' => 1]],
            'cart' => ['id_cart', ['id_shop' => 1, 'id_address_delivery' => 1, 'secure_key' => 'old-cart-key']],
            'orders' => ['id_order', ['id_shop' => 1, 'id_cart' => 1, 'id_address_delivery' => 1, 'secure_key' => 'old-order-key', 'total_paid' => '123.45', 'current_state' => 5]],
            'cart_rule' => ['id_cart_rule', ['code' => 'PERSONAL', 'quantity' => 7, 'quantity_per_user' => 2]],
            'customer_thread' => ['id_customer_thread', ['id_shop' => 1, 'id_order' => 1, 'email' => 'historical@example.test']],
            'guest' => ['id_guest', []],
            'message' => ['id_message', ['id_order' => 1, 'id_cart' => 1, 'message' => 'Original message']],
            'order_return' => ['id_order_return', ['id_order' => 1]],
            'order_slip' => ['id_order_slip', ['id_order' => 1]],
        ];
        $original = [];
        $targetRows = [];
        foreach ($tables as $table => [$idColumn, $values]) {
            $this->insert($table, array_merge($values, [$idColumn => 1, 'id_customer' => 10]));
            $targetValues = array_merge($values, [$idColumn => 2, 'id_customer' => 20]);
            foreach (['id_cart', 'id_order', 'id_address_delivery'] as $reference) {
                if (isset($targetValues[$reference])) {
                    $targetValues[$reference] = 2;
                }
            }
            $this->insert($table, $targetValues);
            $original[$table] = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_' . $table . ' WHERE ' . $idColumn . ' = 1');
            $targetRows[$table] = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_' . $table . ' WHERE ' . $idColumn . ' = 2');
        }
        $this->insert('customer_message', ['id_customer_message' => 1, 'id_customer_thread' => 1, 'message' => 'Original reply']);
        $this->insert('connections', ['id_connections' => 1, 'id_guest' => 1, 'id_shop' => 1]);
        $messages = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_message');
        $connections = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_connections');
        $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));

        foreach ($tables as $table => [$idColumn]) {
            $expected = $original[$table];
            $expected['id_customer'] = $targetRows[$table]['id_customer'];
            if (in_array($table, ['cart', 'orders'], true)) {
                $expected['secure_key'] = str_repeat('2', 32);
            }
            self::assertSame($expected, $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_' . $table . ' WHERE ' . $idColumn . ' = 1'), $table);
            self::assertSame($targetRows[$table], $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_' . $table . ' WHERE ' . $idColumn . ' = 2'), $table . ' target');
        }
        self::assertSame($messages, $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_message'));
        self::assertSame($connections, $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_connections'));
    }

    public function testNativeTransferUnionsGroupsAndDeduplicatesOnlyIdenticalPrices(): void
    {
        foreach ([[10, 3], [10, 4], [20, 3], [20, 5]] as [$customerId, $groupId]) {
            $this->insert('customer_group', ['id_customer' => $customerId, 'id_group' => $groupId]);
        }
        $this->insert('specific_price', ['id_specific_price' => 1, 'id_customer' => 10, 'id_shop' => 1, 'price' => '12.50']);
        $this->insert('specific_price', ['id_specific_price' => 2, 'id_customer' => 20, 'id_shop' => 1, 'price' => '12.50']);
        $this->insert('specific_price', ['id_specific_price' => 3, 'id_customer' => 10, 'id_shop' => 1, 'id_product' => 42, 'price' => '8.25']);
        $this->mergeNativeData();

        self::assertSame([3, 4, 5], array_map('intval', $this->connection->fetchFirstColumn('SELECT id_group FROM merge_preview_test_customer_group WHERE id_customer = 20 ORDER BY id_group')));
        self::assertSame([2, 3], array_map('intval', $this->connection->fetchFirstColumn('SELECT id_specific_price FROM merge_preview_test_specific_price WHERE id_customer = 20 ORDER BY id_specific_price')));
    }

    public function testNativeTransferPreservesASourceOnlyB2bProfile(): void
    {
        $this->insert('business_entity', ['id_business_entity' => 1, 'id_shop' => 1]);
        $this->insert('customer_b2b', ['id_customer_b2b' => 8, 'id_customer' => 10, 'status' => 'active', 'external_ref' => 'external']);
        $this->insert('business_entity_customer_b2b', ['id_business_entity_customer_b2b' => 9, 'id_customer_b2b' => 8, 'id_business_entity' => 1, 'id_role' => 2]);
        $association = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_business_entity_customer_b2b');
        $this->mergeNativeData();

        self::assertSame(20, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer_b2b WHERE id_customer_b2b = 8'));
        self::assertSame($association, $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_business_entity_customer_b2b'));
    }

    public function testNativeTransferDeduplicatesIdenticalB2bProfilesAndRoles(): void
    {
        $this->insert('business_entity', ['id_business_entity' => 1, 'id_shop' => 1]);
        foreach ([1 => 10, 2 => 20] as $profileId => $customerId) {
            $this->insert('customer_b2b', ['id_customer_b2b' => $profileId, 'id_customer' => $customerId, 'status' => 'active']);
            $this->insert('business_entity_customer_b2b', ['id_business_entity_customer_b2b' => $profileId, 'id_customer_b2b' => $profileId, 'id_business_entity' => 1, 'id_role' => 1]);
        }
        $target = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_customer_b2b WHERE id_customer = 20');
        $targetAssociation = $this->connection->fetchAssociative('SELECT * FROM merge_preview_test_business_entity_customer_b2b WHERE id_customer_b2b = 2');
        $this->mergeNativeData();

        self::assertSame([$target], $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_b2b'));
        self::assertSame([$targetAssociation], $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_business_entity_customer_b2b'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_business_entity'));
    }

    public function testNativeExtraPropertiesTransferAndDeduplicateByDimensions(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'lang']);
        $this->createFixtureTable('merge_preview_test_customer_extra_lang', ['id_customer' => 'integer', 'id_lang' => 'integer', 'core_field' => 'string'], ['id_customer', 'id_lang']);
        $this->insert('customer_extra_lang', ['id_customer' => 10, 'id_lang' => 1, 'core_field' => 'identical']);
        $this->insert('customer_extra_lang', ['id_customer' => 20, 'id_lang' => 1, 'core_field' => 'identical']);
        $this->insert('customer_extra_lang', ['id_customer' => 10, 'id_lang' => 2, 'core_field' => null]);
        $this->mergeNativeData();

        $rows = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_extra_lang ORDER BY id_lang');
        self::assertCount(2, $rows);
        self::assertSame([20, 20], array_map('intval', array_column($rows, 'id_customer')));
        self::assertSame(['identical', null], array_column($rows, 'core_field'));
    }

    public function testMixedExtraPropertiesLeaveModuleColumnsAndSourceRowForTheHook(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string', 'module_private' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'native', 'module_private' => 'module-secret']);
        $this->mergeNativeData(false);

        self::assertSame('module-secret', $this->connection->fetchOne('SELECT module_private FROM merge_preview_test_customer_extra WHERE id_customer = 10'));
        self::assertSame('native', $this->connection->fetchOne('SELECT core_field FROM merge_preview_test_customer_extra WHERE id_customer = 20'));
        self::assertNull($this->connection->fetchOne('SELECT module_private FROM merge_preview_test_customer_extra WHERE id_customer = 20'));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
    }

    public function testModuleOwnedTablesAreNotTransferredByNativeCode(): void
    {
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer', 'private_note' => 'string']);
        $this->insert('addon', ['id_customer' => 10, 'private_note' => 'module-data']);
        $this->mergeNativeData(false);
        self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_addon'));
    }

    public function testMixedExtraPropertiesPreserveExistingTargetModuleValues(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string', 'module_private' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'same', 'module_private' => 'source-private']);
        $this->insert('customer_extra', ['id_customer' => 20, 'core_field' => 'same', 'module_private' => 'target-private']);
        $original = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_extra ORDER BY id_customer');
        $this->mergeNativeData(false);
        self::assertSame($original, $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_extra ORDER BY id_customer'));
    }

    public function testNativeTransferRejectsNonTransactionalTablesBeforeWriting(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->connection->executeStatement('ALTER TABLE merge_preview_test_address ENGINE = MyISAM');
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::NON_TRANSACTIONAL_TABLE);
        try {
            $this->mergeNativeData();
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address'));
            self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
        }
    }

    public function testNativeTransferAndSourceDeletionRollBackTogether(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->insert('customer_session', ['id_customer_session' => 1, 'id_customer' => 10]);
        $token = $this->preview()->getValidationToken();
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionMessage('Simulated failure after deletion.');
        try {
            $this->connection->transactional(function (): void {
                $this->transferNativeDataInTransaction();
                $this->repository->deleteSourceCustomer(new CustomerId(10));
                throw new CannotMergeCustomerException('Simulated failure after deletion.');
            });
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame($token, $this->preview()->getValidationToken());
        }
    }

    public function testSourceDeletionRejectsRemainingNativeRelations(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::SOURCE_HAS_NATIVE_RELATIONS);
        $this->connection->transactional(fn () => $this->repository->deleteSourceCustomer(new CustomerId(10)));
    }

    public function testSourceDeletionRejectsRemainingNativeExtraProperties(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'native']);
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::SOURCE_HAS_NATIVE_RELATIONS);
        $this->connection->transactional(fn () => $this->repository->deleteSourceCustomer(new CustomerId(10)));
    }

    public function testNativeTransferRequiresATransaction(): void
    {
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::TRANSACTION_REQUIRED);
        $this->repository->transferNativeData(new CustomerId(10), new CustomerId(20), str_repeat('2', 32), []);
    }

    public function testSourceDeletionRequiresATransaction(): void
    {
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::TRANSACTION_REQUIRED);
        $this->repository->deleteSourceCustomer(new CustomerId(10));
    }

    public function testHookRunsAfterTransferBeforeDeletionAndLoggerRunsAfterCommit(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer', 'private_note' => 'string']);
        $this->insert('addon', ['id_customer' => 10, 'private_note' => 'source-data']);
        $this->insert('addon', ['id_customer' => 20, 'private_note' => 'target-data']);
        $calls = 0;
        $this->hookDispatcher->addListener('actionmergecustomers', function (HookEvent $event) use (&$calls): string {
            ++$calls;
            self::assertSame(['_ps_version' => Version::VERSION, 'sourceCustomerId' => 10, 'targetCustomerId' => 20], $event->getHookParameters());
            self::assertTrue($this->connection->isTransactionActive());
            self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
            self::assertSame(20, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address'));
            $this->connection->update('merge_preview_test_addon', ['id_customer' => 20], ['id_customer' => 10]);

            return 'This return value must not be required or interpreted.';
        });
        $this->logger->expects(self::once())->method('info')->willReturnCallback(function (string $message, array $context) use (&$calls): void {
            self::assertSame(1, $calls);
            self::assertFalse($this->connection->isTransactionActive());
            self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
            self::assertSame('Merged customer #10 into customer #20 in shop #1.', $message);
            self::assertSame(['object_type' => 'Customer', 'object_id' => 20, 'id_employee' => 9, 'allow_duplicate' => true], $context);
        });
        $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 9));
        self::assertSame(1, $calls);
        self::assertSame([20, 20], array_map('intval', $this->connection->fetchFirstColumn('SELECT id_customer FROM merge_preview_test_addon')));
        self::assertSame(['source-data', 'target-data'], $this->connection->fetchFirstColumn('SELECT private_note FROM merge_preview_test_addon ORDER BY private_note'));
    }

    public function testARepeatedCommandDoesNotTransferInvokeTheHookOrLogAgain(): void
    {
        $calls = 0;
        $this->hookDispatcher->addListener('actionmergecustomers', static function () use (&$calls): void { ++$calls; });
        $this->logger->expects(self::once())->method('info');
        $command = new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1);
        $this->mergeHandler->handle($command);
        $this->expectException(CustomerNotFoundException::class);
        try {
            $this->mergeHandler->handle($command);
        } finally {
            self::assertSame(1, $calls);
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    public function testPropagatedHookErrorRollsBackNativeAndSameConnectionModuleWrites(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer']);
        $this->insert('addon', ['id_customer' => 10]);
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::once())->method('dispatchWithParameters')
            ->with('actionMergeCustomers', ['sourceCustomerId' => 10, 'targetCustomerId' => 20])
            ->willReturnCallback(function (): void {
                $this->connection->update('merge_preview_test_addon', ['id_customer' => 20], ['id_customer' => 10]);
                Cache::store('objectmodel_Customer_10_1_1', 'intermediate-data');
                throw new ModuleErrorException('Simulated module error.');
            });
        $this->logger->expects(self::never())->method('info');
        $token = $this->preview()->getValidationToken();
        try {
            $this->createMergeHandler($dispatcher)->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
            self::fail('The propagated module error must not be ignored.');
        } catch (ModuleErrorException $exception) {
            self::assertSame('Simulated module error.', $exception->getMessage());
        }
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame($token, $this->preview()->getValidationToken());
        self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_addon'));
        self::assertFalse(Cache::isStored('objectmodel_Customer_10_1_1'));
    }

    public function testTheMergeCannotRollBackModuleWritesCommittedOnAnotherConnection(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $this->createFixtureTable('merge_preview_test_addon', ['id_customer' => 'integer']);
        $this->insert('addon', ['id_customer' => 10]);
        $otherConnection = DriverManager::getConnection($this->connection->getParams(), clone $this->connection->getConfiguration());
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::once())->method('dispatchWithParameters')->willReturnCallback(static function () use ($otherConnection): void {
            $otherConnection->update('merge_preview_test_addon', ['id_customer' => 20], ['id_customer' => 10]);
            throw new ModuleErrorException('Failure after an independent write.');
        });
        $this->logger->expects(self::never())->method('info');
        $this->expectException(ModuleErrorException::class);
        $this->expectExceptionMessage('Failure after an independent write.');

        try {
            $this->createMergeHandler($dispatcher)->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
        } finally {
            $otherConnection->close();
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
            self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address'));
            self::assertSame(20, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_addon'));
        }
    }

    public function testMergePreservesThousandsOfSourceRowsAndExistingDestinationRows(): void
    {
        $sourceCount = 2000;
        $targetCount = 250;
        $this->connection->transactional(function () use ($sourceCount, $targetCount): void {
            for ($id = 1; $id <= $sourceCount + $targetCount; ++$id) {
                $this->insert('cart', ['id_cart' => $id, 'id_shop' => 1, 'id_customer' => $id <= $sourceCount ? 10 : 20]);
            }
        });

        $preview = $this->preview();
        self::assertSame($sourceCount, $preview->getTransferCounts()['cart']);
        $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $preview->getValidationToken(), 1));

        $rows = $this->connection->fetchAllAssociative('SELECT id_cart, id_customer, secure_key FROM merge_preview_test_cart ORDER BY id_cart');
        self::assertSame(range(1, $sourceCount + $targetCount), array_map('intval', array_column($rows, 'id_cart')));
        self::assertSame([20], array_values(array_unique(array_map('intval', array_column($rows, 'id_customer')))));
        self::assertSame([str_repeat('2', 32)], array_values(array_unique(array_column(array_slice($rows, 0, $sourceCount), 'secure_key'))));
        self::assertSame([''], array_values(array_unique(array_column(array_slice($rows, $sourceCount), 'secure_key'))));
    }

    public function testANativeRelationAddedByTheHookPreventsDeletionAndRollsBack(): void
    {
        $this->hookDispatcher->addListener('actionmergecustomers', function (): void {
            $this->insert('address', ['id_address' => 99, 'id_customer' => 10]);
        });
        $this->logger->expects(self::never())->method('info');
        $token = $this->preview()->getValidationToken();
        $this->expectException(CannotMergeCustomerException::class);
        $this->expectExceptionCode(CannotMergeCustomerException::SOURCE_HAS_NATIVE_RELATIONS);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame($token, $this->preview()->getValidationToken());
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_address'));
        }
    }

    #[DataProvider('invalidCurrentShops')]
    public function testCurrentShopMustMatchTheExplicitCommandShop(ShopConstraint $current): void
    {
        $context = $this->createMock(ShopContext::class);
        $context->method('getShopConstraint')->willReturn($current);
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::never())->method('dispatchWithParameters');
        $this->logger->expects(self::never())->method('info');
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::SHOP_CONTEXT_MISMATCH);
        $this->createMergeHandler($dispatcher, shopContext: $context)->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), 'unused', 1));
    }

    public static function invalidCurrentShops(): iterable
    {
        yield 'all shops' => [ShopConstraint::allShops()];
        yield 'shop group' => [ShopConstraint::shopGroup(1)];
        yield 'another shop' => [ShopConstraint::shop(2)];
    }

    public function testCachesAreInvalidatedBeforeTheHookAndAfterCommit(): void
    {
        Cache::store('objectmodel_Customer_10_1_1', 'source-cache');
        Cache::store('objectmodel_Customer_20_1_1', 'target-cache');
        Cache::store('objectmodel_Address_1_1_1', 'address-cache');
        Cache::store('Address::initialize_1', 'initialized-address');
        Cache::store('Customer::checkPassword10-old-key', true);
        Cache::store('unrelated_customer_merge_test', 'unrelated');
        $this->hookDispatcher->addListener('actionmergecustomers', static function (): void {
            self::assertFalse(Cache::isStored('objectmodel_Customer_10_1_1'));
            self::assertFalse(Cache::isStored('objectmodel_Customer_20_1_1'));
            self::assertFalse(Cache::isStored('objectmodel_Address_1_1_1'));
            self::assertFalse(Cache::isStored('Address::initialize_1'));
            self::assertFalse(Cache::isStored('Customer::checkPassword10-old-key'));
            Cache::store('objectmodel_Customer_20_1_1', 'hook-cache');
        });
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
            self::assertFalse(Cache::isStored('objectmodel_Customer_20_1_1'));
            self::assertSame('unrelated', Cache::retrieve('unrelated_customer_merge_test'));
        } finally {
            Cache::clean('unrelated_customer_merge_test');
        }
    }

    public function testLogFailureAfterCommitDoesNotPretendTheMergeWasRolledBack(): void
    {
        $this->logger->expects(self::once())->method('info')->willThrowException(new RuntimeException('Logger unavailable.'));
        $this->expectException(CustomerMergePostCommitException::class);
        try {
            $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
            self::assertSame(20, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 20'));
        }
    }

    public function testCacheFailureAfterCommitStillAttemptsLoggingAndReportsCommittedState(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('clean')->willReturnCallback(function (): void {
            if (!$this->connection->isTransactionActive()) {
                throw new RuntimeException('Post-commit cache failure.');
            }
        });
        $this->logger->expects(self::once())->method('info');
        $this->expectException(CustomerMergePostCommitException::class);
        try {
            $this->createMergeHandler(cacheClearer: new CustomerMergeCacheClearer($cacheManager))->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
        } finally {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
        }
    }

    public function testCacheFailureBeforeTheHookRollsBackAndPreservesTheOriginalError(): void
    {
        $this->insert('address', ['id_address' => 1, 'id_customer' => 10]);
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheException = new RuntimeException('Cache unavailable.');
        $cacheManager->method('clean')->willThrowException($cacheException);
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::never())->method('dispatchWithParameters');
        $this->logger->expects(self::never())->method('info');
        try {
            $this->createMergeHandler($dispatcher, new CustomerMergeCacheClearer($cacheManager))->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
            self::fail('A cache error before the hook must prevent commit.');
        } catch (RuntimeException $exception) {
            self::assertSame('Cache unavailable.', $exception->getMessage());
            self::assertSame($cacheException, $exception);
        }
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM merge_preview_test_customer'));
        self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_address'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testTheHookReconcilesMixedExtraRowsBeforeSourceDeletion(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->createFixtureTable('merge_preview_test_customer_extra', ['id_customer' => 'integer', 'core_field' => 'string', 'module_private' => 'string'], ['id_customer']);
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'native', 'module_private' => 'module-value']);
        $this->hookDispatcher->addListener('actionmergecustomers', function (): void {
            $value = $this->connection->fetchOne('SELECT module_private FROM merge_preview_test_customer_extra WHERE id_customer = 10');
            $this->connection->update('merge_preview_test_customer_extra', ['module_private' => $value], ['id_customer' => 20]);
            $this->connection->delete('merge_preview_test_customer_extra', ['id_customer' => 10]);
        });
        $this->mergeHandler->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $this->preview()->getValidationToken(), 1));
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM merge_preview_test_customer_extra');
        self::assertCount(1, $rows);
        self::assertSame(20, (int) $rows[0]['id_customer']);
        self::assertSame('native', $rows[0]['core_field']);
        self::assertSame('module-value', $rows[0]['module_private']);
        self::assertFalse($this->connection->fetchOne('SELECT id_customer FROM merge_preview_test_customer WHERE id_customer = 10'));
    }

    public function testEconomicConflictsPreventTheHookAndAllWrites(): void
    {
        $this->insert('specific_price', ['id_specific_price' => 1, 'id_customer' => 10, 'id_shop' => 1, 'price' => '12.50']);
        $this->insert('specific_price', ['id_specific_price' => 2, 'id_customer' => 20, 'id_shop' => 1, 'price' => '13.50']);
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::never())->method('dispatchWithParameters');
        $this->logger->expects(self::never())->method('info');
        $token = $this->preview()->getValidationToken();
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::BLOCKED_PREVIEW);
        try {
            $this->createMergeHandler($dispatcher)->handle(new MergeCustomersCommand(10, 20, ShopConstraint::shop(1), $token, 1));
        } finally {
            self::assertSame($token, $this->preview()->getValidationToken());
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    private function createMergeHandler(?HookDispatcherInterface $hookDispatcher = null, ?CustomerMergeCacheClearer $cacheClearer = null, ?ShopContext $shopContext = null): MergeCustomersHandler
    {
        return new MergeCustomersHandler(
            $this->connection,
            $this->repository,
            $this->previewProvider,
            new CustomerMergeValidator(),
            $hookDispatcher ?? $this->hookDispatcher,
            $cacheClearer ?? $this->cacheClearer,
            $this->logger,
            $shopContext ?? $this->shopContext,
        );
    }

    private function mergeNativeData(bool $deleteSource = true): void
    {
        $this->connection->transactional(function () use ($deleteSource): void {
            $this->transferNativeDataInTransaction();
            if ($deleteSource) {
                $this->repository->deleteSourceCustomer(new CustomerId(10));
            }
        });
    }

    private function transferNativeDataInTransaction(): void
    {
        $sourceId = new CustomerId(10);
        $targetId = new CustomerId(20);
        $this->repository->lockCustomers($sourceId, $targetId);
        $query = new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1));
        $preview = $this->previewProvider->getPreview($query);
        $this->previewProvider->assertUnchanged($query, $preview->getValidationToken());
        $plan = (new CustomerMergeValidator())->getTransferPlan($this->repository->getRelatedData($sourceId), $this->repository->getRelatedData($targetId));
        $target = $this->repository->getCustomer($targetId);
        $this->repository->transferNativeData($sourceId, $targetId, (string) $target['secure_key'], $plan);
    }

    private function preview(): CustomerMergePreview
    {
        return $this->handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)));
    }

    private function assertStalePreview(string $token): void
    {
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::STALE_PREVIEW);

        $this->previewProvider->assertUnchanged(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)), $token);
    }

    private function assertConflict(CustomerMergePreview $preview, int $code, string $table): void
    {
        self::assertFalse($preview->canMerge());
        $matches = array_filter($preview->getConflicts(), static fn (array $conflict): bool => $conflict['code'] === $code && $conflict['table'] === $table);
        self::assertNotEmpty($matches, sprintf('Missing conflict #%d for %s.', $code, $table));
    }

    private function insert(string $table, array $row): void
    {
        $this->connection->insert('merge_preview_test_' . $table, $row);
    }

    private function createSchema(): void
    {
        $tables = [
            'customer' => ['id_customer', 'id_shop', 'id_shop_group', 'firstname', 'lastname', 'email', 'is_guest', 'active', 'deleted', 'secure_key', 'passwd', 'newsletter', 'optin', 'note', 'id_default_group'],
            'shop' => ['id_shop', 'id_shop_group', 'deleted'],
            'shop_group' => ['id_shop_group', 'deleted', 'share_customer', 'share_order'],
            'address' => ['id_address', 'id_customer', 'deleted', 'alias'],
            'cart' => ['id_cart', 'id_customer', 'id_shop', 'id_address_delivery', 'id_address_invoice', 'secure_key'],
            'orders' => ['id_order', 'id_customer', 'id_shop', 'id_cart', 'id_address_delivery', 'id_address_invoice', 'secure_key', 'total_paid', 'current_state'],
            'cart_rule' => ['id_cart_rule', 'id_customer', 'code', 'quantity', 'quantity_per_user'],
            'cart_rule_shop' => ['id_cart_rule', 'id_shop'],
            'customer_group' => ['id_customer', 'id_group'],
            'customer_thread' => ['id_customer_thread', 'id_customer', 'id_shop', 'id_order', 'email'],
            'customer_message' => ['id_customer_message', 'id_customer_thread', 'message'],
            'message' => ['id_message', 'id_customer', 'id_order', 'id_cart', 'message'],
            'guest' => ['id_guest', 'id_customer'],
            'connections' => ['id_connections', 'id_guest', 'id_shop'],
            'customer_session' => ['id_customer_session', 'id_customer'],
            'order_return' => ['id_order_return', 'id_customer', 'id_order'],
            'order_slip' => ['id_order_slip', 'id_customer', 'id_order'],
            'specific_price' => ['id_specific_price', 'id_customer', 'id_product', 'id_product_attribute', 'id_cart', 'from', 'to', 'id_shop', 'id_shop_group', 'id_currency', 'id_country', 'id_group', 'from_quantity', 'id_specific_price_rule', 'price', 'reduction', 'reduction_tax', 'reduction_type'],
            'customer_b2b' => ['id_customer_b2b', 'id_customer', 'status', 'external_ref', 'created_at', 'updated_at'],
            'business_entity_customer_b2b' => ['id_business_entity_customer_b2b', 'id_customer_b2b', 'id_business_entity', 'id_role', 'is_default', 'created_at', 'updated_at'],
            'business_entity' => ['id_business_entity', 'id_shop'],
            'business_entity_address' => ['id_business_entity', 'id_address'],
            'extra_property_definition' => ['id_extra_property_definition', 'entity_name', 'table_name', 'module_name', 'property_name', 'scope'],
            'hook' => ['id_hook', 'name'],
            'hook_module' => ['id_hook', 'id_module', 'id_shop', 'position'],
            'module' => ['id_module', 'name', 'active'],
            'module_shop' => ['id_module', 'id_shop'],
        ];
        $schema = new Schema();
        foreach ($tables as $tableName => $columns) {
            $table = $schema->createTable('merge_preview_test_' . $tableName);
            $table->addOption('engine', 'InnoDB');
            foreach ($columns as $column) {
                $integer = str_starts_with($column, 'id_') || in_array($column, ['active', 'deleted', 'share_customer', 'share_order', 'is_guest', 'is_default', 'from_quantity', 'position', 'reduction_tax'], true);
                $options = ['default' => 'module_name' === $column ? null : ($integer ? 0 : ''), 'notnull' => 'module_name' !== $column];
                if (!$integer) {
                    $options['length'] = 255;
                }
                $table->addColumn($column, $integer ? 'integer' : 'string', $options);
            }
            if ('customer' === $tableName) {
                $table->setPrimaryKey(['id_customer']);
            }
            if ('customer_group' === $tableName) {
                $table->setPrimaryKey(['id_customer', 'id_group']);
            }
            if ('customer_b2b' === $tableName) {
                $table->setPrimaryKey(['id_customer_b2b']);
                $table->addUniqueIndex(['id_customer']);
            }
            if ('business_entity_customer_b2b' === $tableName) {
                $table->setPrimaryKey(['id_business_entity_customer_b2b']);
                $table->addUniqueIndex(['id_business_entity', 'id_customer_b2b']);
            }
            if ('specific_price' === $tableName) {
                $table->setPrimaryKey(['id_specific_price']);
                $table->addUniqueIndex(['id_product', 'id_product_attribute', 'id_customer', 'id_cart', 'from', 'to', 'id_shop', 'id_shop_group', 'id_currency', 'id_country', 'id_group', 'from_quantity', 'id_specific_price_rule']);
            }
        }
        $schemaManager = $this->connection->createSchemaManager();
        foreach ($schema->getTables() as $table) {
            self::assertFalse($schemaManager->tablesExist([$table->getName()]), 'A customer merge fixture table already exists; it must not be overwritten.');
            $schemaManager->createTable($table);
            $this->createdTables[] = $table->getName();
        }
    }

    /**
     * @param array<string, string> $columns
     * @param list<string> $primaryKey
     */
    private function createFixtureTable(string $name, array $columns, array $primaryKey = []): void
    {
        $schemaManager = $this->connection->createSchemaManager();
        self::assertFalse($schemaManager->tablesExist([$name]), 'A customer merge fixture table already exists; it must not be overwritten.');
        $table = (new Schema())->createTable($this->connection->quoteIdentifier($name));
        $table->addOption('engine', 'InnoDB');
        foreach ($columns as $column => $type) {
            $options = ['notnull' => in_array($column, $primaryKey, true)];
            if ('string' === $type) {
                $options['length'] = 255;
            }
            $table->addColumn($column, $type, $options);
        }
        if ([] !== $primaryKey) {
            $table->setPrimaryKey($primaryKey);
        }
        $schemaManager->createTable($table);
        $this->createdTables[] = $name;
    }
}
