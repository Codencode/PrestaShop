<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Customer\QueryHandler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\DBAL\Schema\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Customer\QueryHandler\GetCustomerMergePreviewHandler;
use PrestaShop\PrestaShop\Adapter\Customer\Repository\CustomerMergeRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Validate\CustomerMergeValidator;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\DependencyInjection\Compiler\CommandAndQueryRegisterPass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class GetCustomerMergePreviewHandlerTest extends TestCase
{
    private Connection $connection;
    private GetCustomerMergePreviewHandler $handler;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('This isolated repository test requires pdo_sqlite.');
        }

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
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

        $this->handler = new GetCustomerMergePreviewHandler(
            new CustomerMergeRepository($this->connection, 'test_'),
            new CustomerMergeValidator(),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    #[DataProvider('accountTypes')]
    public function testGuestAndRegisteredAccountsWithDifferentEmails(bool $sourceGuest, bool $targetGuest): void
    {
        $this->connection->update('test_customer', ['is_guest' => (int) $sourceGuest], ['id_customer' => 10]);
        $this->connection->update('test_customer', ['is_guest' => (int) $targetGuest], ['id_customer' => 20]);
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
        $this->connection->update('test_customer', ['email' => 'same@example.test', 'active' => 0], ['id_customer' => 20]);
        $this->connection->update('test_customer', ['email' => 'same@example.test'], ['id_customer' => 10]);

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
        $this->connection->update('test_customer', $changes, ['id_customer' => $customerId]);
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
            if (!in_array($id, ['service_container', CustomerMergeRepository::class, CustomerMergeValidator::class, GetCustomerMergePreviewHandler::class], true)) {
                $container->removeDefinition($id);
            }
        }

        $container->setParameter('database_prefix', 'test_');
        $container->register('doctrine.dbal.default_connection', Connection::class)->setSynthetic(true)->setPublic(true);
        (new CommandAndQueryRegisterPass())->process($container);
        $container->compile();
        $container->set('doctrine.dbal.default_connection', $this->connection);

        $tags = $container->getDefinition(GetCustomerMergePreviewHandler::class)->getTag('messenger.message_handler');
        self::assertSame(GetCustomerMergePreview::class, $tags[0]['handles']);
        $handler = $container->get(GetCustomerMergePreviewHandler::class);
        self::assertInstanceOf(GetCustomerMergePreviewHandler::class, $handler);
        self::assertTrue($handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)))->canMerge());
    }

    public function testWrongCurrentShop(): void
    {
        $this->expectException(CustomerMergeConstraintException::class);
        $this->expectExceptionCode(CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH);
        $this->handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(2)));
    }

    public function testSharedCustomersAreRejectedEvenWithUnsharedOrdersAndNoOrders(): void
    {
        $this->connection->update('test_shop_group', ['share_customer' => 1, 'share_order' => 0], ['id_shop_group' => 1]);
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

        $queries = new DebugStack();
        $this->connection->getConfiguration()->setSQLLogger($queries);
        $preview = $this->preview();
        $this->connection->getConfiguration()->setSQLLogger(null);

        self::assertTrue($preview->canMerge());
        foreach (['address', 'cart', 'orders', 'customer_thread', 'customer_message', 'guest', 'connections'] as $table) {
            self::assertSame(1, $preview->getTransferCounts()[$table], $table);
        }
        self::assertSame(1, $preview->getSessionsToDelete());
        self::assertArrayNotHasKey('customer_session', $preview->getTransferCounts());
        foreach ($queries->queries as $query) {
            self::assertMatchesRegularExpression('/\ASELECT\b/i', $query['sql']);
        }
        self::assertSame(10, (int) $this->connection->fetchOne('SELECT id_customer FROM test_cart WHERE id_cart = 1'));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test_customer'));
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

        $this->connection->update('test_specific_price', ['price' => '13.50'], ['id_specific_price' => 2]);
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

        $this->connection->update('test_business_entity_customer_b2b', ['id_role' => 2], ['id_customer_b2b' => 2]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
    }

    public function testB2bProfileCannotBeTransferredToGuest(): void
    {
        $this->insert('customer_b2b', ['id_customer_b2b' => 1, 'id_customer' => 10, 'status' => 'active']);
        self::assertTrue($this->preview()->canMerge());

        $this->connection->update('test_customer', ['is_guest' => 1], ['id_customer' => 20]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::B2B_CONFLICT, 'customer_b2b');
    }

    public function testCoreExtraPropertiesPreserveExplicitValuesAndIgnoreModuleValues(): void
    {
        $this->insert('extra_property_definition', ['property_name' => 'core_field', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->insert('extra_property_definition', ['property_name' => 'private', 'module_name' => 'example', 'entity_name' => 'customer', 'table_name' => 'customer', 'scope' => 'common']);
        $this->connection->executeStatement('CREATE TABLE test_customer_extra (id_customer INTEGER PRIMARY KEY, core_field VARCHAR(255), example_private VARCHAR(255))');
        $this->insert('customer_extra', ['id_customer' => 10, 'core_field' => 'source', 'example_private' => 'private-source']);
        $this->insert('customer_extra', ['id_customer' => 20, 'core_field' => '', 'example_private' => 'private-target']);
        $preview = $this->preview();
        $this->assertConflict($preview, CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT, 'customer_extra');
        self::assertSame(1, $preview->getTransferCounts()['customer_extra']);
        self::assertStringNotContainsString('private-source', serialize($preview));

        $this->connection->update('test_customer_extra', ['core_field' => null], ['id_customer' => 20]);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::EXTRA_PROPERTY_CONFLICT, 'customer_extra');

        $this->connection->update('test_customer_extra', ['core_field' => 'source'], ['id_customer' => 20]);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(1, $this->preview()->getDuplicateCounts()['customer_extra']);
        $this->connection->delete('test_customer_extra', ['id_customer' => 20]);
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
        $this->connection->executeStatement('CREATE TABLE test_customer_extra_lang (id_customer INTEGER, id_lang INTEGER, id_shop INTEGER, core_field VARCHAR(255), PRIMARY KEY (id_customer, id_lang, id_shop))');
        $this->insert('customer_extra_lang', ['id_customer' => 10, 'id_lang' => 1, 'id_shop' => 1, 'core_field' => 'source']);
        $this->insert('customer_extra_lang', ['id_customer' => 20, 'id_lang' => 2, 'id_shop' => 1, 'core_field' => 'different language']);
        self::assertTrue($this->preview()->canMerge());
        self::assertSame(0, $this->preview()->getDuplicateCounts()['customer_extra_lang']);

        $this->insert('customer_extra_lang', ['id_customer' => 20, 'id_lang' => 1, 'id_shop' => 2, 'core_field' => 'outside']);
        $this->assertConflict($this->preview(), CustomerMergeConstraintException::OUTSIDE_SHOP, 'customer_extra_lang');
    }

    private function preview(): CustomerMergePreview
    {
        return $this->handler->handle(new GetCustomerMergePreview(10, 20, ShopConstraint::shop(1)));
    }

    private function assertConflict(CustomerMergePreview $preview, int $code, string $table): void
    {
        self::assertFalse($preview->canMerge());
        $matches = array_filter($preview->getConflicts(), static fn (array $conflict): bool => $conflict['code'] === $code && $conflict['table'] === $table);
        self::assertNotEmpty($matches, sprintf('Missing conflict #%d for %s.', $code, $table));
    }

    private function insert(string $table, array $row): void
    {
        $this->connection->insert('test_' . $table, $row);
    }

    private function createSchema(): void
    {
        $tables = [
            'customer' => ['id_customer', 'id_shop', 'id_shop_group', 'firstname', 'lastname', 'email', 'is_guest', 'active', 'deleted', 'secure_key'],
            'shop' => ['id_shop', 'id_shop_group', 'deleted'],
            'shop_group' => ['id_shop_group', 'deleted', 'share_customer', 'share_order'],
            'address' => ['id_address', 'id_customer', 'deleted'],
            'cart' => ['id_cart', 'id_customer', 'id_shop', 'id_address_delivery', 'id_address_invoice'],
            'orders' => ['id_order', 'id_customer', 'id_shop', 'id_cart', 'id_address_delivery', 'id_address_invoice'],
            'cart_rule' => ['id_cart_rule', 'id_customer'],
            'cart_rule_shop' => ['id_cart_rule', 'id_shop'],
            'customer_group' => ['id_customer', 'id_group'],
            'customer_thread' => ['id_customer_thread', 'id_customer', 'id_shop', 'id_order'],
            'customer_message' => ['id_customer_message', 'id_customer_thread'],
            'message' => ['id_message', 'id_customer', 'id_order', 'id_cart'],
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
        ];
        $schema = new Schema();
        foreach ($tables as $tableName => $columns) {
            $table = $schema->createTable('test_' . $tableName);
            foreach ($columns as $column) {
                $integer = str_starts_with($column, 'id_') || in_array($column, ['active', 'deleted', 'share_customer', 'share_order', 'is_guest', 'is_default', 'from_quantity', 'reduction_tax'], true);
                $table->addColumn($column, $integer ? 'integer' : 'string', ['default' => 'module_name' === $column ? null : ($integer ? 0 : ''), 'notnull' => 'module_name' !== $column]);
            }
        }
        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $statement) {
            $this->connection->executeStatement($statement);
        }
    }
}
