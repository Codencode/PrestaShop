<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Sell\Customer;

use AppKernel;
use Cache;
use Cart;
use Customer;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Guest;
use Hook;
use Module;
use Order;
use OrderInvoice;
use OrderReturn;
use OrderSlip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PrestaShop\PrestaShop\Adapter\Security\Access;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\AddCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShopBundle\Entity\Employee\Employee;
use PrestaShopBundle\Entity\Employee\Profile;
use PrestaShopBundle\Security\Admin\EmployeeProvider;
use PrestaShopBundle\Security\Voter\PageVoter;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Tests\Integration\Utility\LoginTrait;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

final class CustomerMergeControllerTest extends SymfonyIntegrationTestCase
{
    use LoginTrait;

    private const CONFIRMATIONS = [
        'confirm_delete' => '1',
        'confirm_links' => '1',
        'confirm_modules' => '1',
        'confirm_concurrency' => '1',
    ];
    private const CUSTOMER_PASSWORD = 'PrestaShopForever1_!';

    private RouterInterface $router;
    private Connection $connection;
    private string $dbPrefix;
    private int $currentId;
    private int $otherId;
    private ?string $moduleWarmupDir = null;
    /**
     * @var list<string>
     */
    private array $tablesToRestore = ['customer', 'customer_group', 'log'];

    public static function tearDownAfterClass(): void
    {
        // The isolated suite also calls this in the parent process, where setUp() never mocks the context.
        if (null !== static::$contextMocker) {
            parent::tearDownAfterClass();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        self::loginUser($this->client, ShopConstraint::shop(1));
        $container = $this->client->getContainer();
        $this->router = $container->get('router');
        $this->connection = $container->get('doctrine.dbal.default_connection');
        $this->dbPrefix = $container->getParameter('database_prefix');
        $this->currentId = $this->createCustomer('current-merge@example.com');
        $this->otherId = $this->createCustomer('other-merge@example.com');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null !== $this->moduleWarmupDir) {
            (new Filesystem())->remove($this->moduleWarmupDir);
        }
        DatabaseDump::restoreTables($this->tablesToRestore);
    }

    public function testTheCustomerPageOpensTheMergeFlowAndAReversedMergeKeepsTheCurrentCustomer(): void
    {
        $customerPage = $this->router->generate('admin_customers_view', ['customerId' => $this->currentId]);
        $crawler = $this->client->request('GET', $customerPage);
        self::assertResponseIsSuccessful();
        $selectPage = $this->router->generate('admin_customers_merge_select', ['customerId' => $this->currentId]);
        $selectionLink = $crawler->filter('#page-header-desc-configuration-merge');
        self::assertCount(1, $selectionLink);
        self::assertSame(
            parse_url($selectPage, PHP_URL_PATH),
            parse_url((string) $selectionLink->attr('href'), PHP_URL_PATH),
        );

        $this->openPreview();
        $preview = $this->client->getCrawler();
        $reversedPreview = $this->client->submit($preview->selectButton('Reverse merge direction')->form());
        self::assertResponseIsSuccessful();
        $form = $reversedPreview->selectButton('confirm-customer-merge')->form();
        $this->client->request('POST', $form->getUri(), $form->getValues() + self::CONFIRMATIONS + [
            'sourceId' => $this->currentId,
            'targetId' => $this->otherId,
        ]);
        $this->assertRedirectPath($customerPage);
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
        self::assertFalse($this->customerEmail($this->otherId));
    }

    #[DataProvider('requiredConfirmations')]
    public function testAConfirmationIsRequiredOnTheServer(string $missingConfirmation): void
    {
        $form = $this->openPreview();
        $confirmations = self::CONFIRMATIONS;
        unset($confirmations[$missingConfirmation]);
        $this->client->request('POST', $form->getUri(), $form->getValues() + $confirmations);

        $this->assertRedirectPath($this->router->generate('admin_customers_merge_select', [
            'customerId' => $this->currentId,
        ]));
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
    }

    public static function requiredConfirmations(): iterable
    {
        foreach (array_keys(self::CONFIRMATIONS) as $confirmation) {
            yield $confirmation => [$confirmation];
        }
    }

    public function testTheFinalPostRequiresItsPreviewCsrfToken(): void
    {
        $form = $this->openPreview();
        $this->client->request('POST', $form->getUri(), ['merge_token' => 'invalid'] + self::CONFIRMATIONS);

        $this->assertRedirectPath($this->router->generate('admin_customers_index'), Response::HTTP_FOUND);
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
    }

    public function testChangingTheSourceAfterThePreviewPreventsTheMerge(): void
    {
        $form = $this->openPreview();
        $this->connection->update($this->dbPrefix . 'customer', ['firstname' => 'Updated'], ['id_customer' => $this->currentId]);
        $this->client->request('POST', $form->getUri(), $form->getValues() + self::CONFIRMATIONS);

        $this->assertRedirectPath($this->router->generate('admin_customers_merge_select', [
            'customerId' => $this->currentId,
        ]));
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
    }

    public function testTheMergeRequiresDeletePermissionEvenWithReadAndUpdatePermissions(): void
    {
        array_push($this->tablesToRestore, 'access', 'employee');
        $container = $this->client->getContainer();
        $container->set('prestashop.security.voter.product', new PageVoter(new Access()));
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);
        /** @var EmployeeProvider $employeeProvider */
        $employeeProvider = $container->get(EmployeeProvider::class);
        $employee = $employeeProvider->loadUserByIdentifier('test@prestashop.com');
        self::assertInstanceOf(Employee::class, $employee);
        $profile = $entityManager->find(Profile::class, 2);
        self::assertInstanceOf(Profile::class, $profile);
        foreach (['READ', 'UPDATE'] as $permission) {
            $roleId = $this->connection->createQueryBuilder()
                ->select('id_authorization_role')
                ->from($this->dbPrefix . 'authorization_role')
                ->where('slug = :slug')
                ->setParameter('slug', 'ROLE_MOD_TAB_ADMINCUSTOMERS_' . $permission)
                ->setMaxResults(1)
                ->executeQuery()->fetchOne();
            self::assertNotFalse($roleId);
            $this->connection->insert($this->dbPrefix . 'access', ['id_profile' => $profile->getId(), 'id_authorization_role' => (int) $roleId]);
        }
        $employee->setProfile($profile);
        $entityManager->flush();
        self::loginUser($this->client, ShopConstraint::shop(1));

        $crawler = $this->client->request('GET', $this->router->generate('admin_customers_view', ['customerId' => $this->currentId]));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#page-header-desc-configuration-merge'));
        $this->client->request('GET', $this->router->generate('admin_customers_merge_select', ['customerId' => $this->currentId]));
        $this->assertRedirectPath($this->router->generate('admin_customers_index'), Response::HTTP_FOUND);
        $this->client->xmlHttpRequest('GET', $this->router->generate('admin_customers_merge_search', [
            'customerId' => $this->currentId,
            'customer_search' => 'other-merge@example.com',
        ]));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTheAjaxSearchReturnsSelectableCustomersWithAccountBadges(): void
    {
        $this->connection->update($this->dbPrefix . 'customer', ['is_guest' => 1, 'active' => 0], ['id_customer' => $this->otherId]);
        $deletedId = $this->createCustomer('deleted-merge@example.com');
        $this->connection->update($this->dbPrefix . 'customer', ['deleted' => 1], ['id_customer' => $deletedId]);

        foreach (['Merge Customer', 'other-merge@example.com', (string) $this->otherId] as $query) {
            $crawler = $this->client->xmlHttpRequest('GET', $this->router->generate('admin_customers_merge_search', [
                'customerId' => $this->currentId,
                'customer_search' => $query,
            ]));

            self::assertResponseIsSuccessful();
            $result = $crawler->filter('button[data-customer-id]');
            self::assertCount(1, $result);
            self::assertSame((string) $this->otherId, $result->attr('data-customer-id'));
            self::assertSame(['Guest', 'Disabled'], $result->filter('.badge')->each(static fn (Crawler $badge): string => $badge->text()));
        }
    }

    public function testTheTestInstallationRegistersTheMergeHook(): void
    {
        self::assertGreaterThan(0, (int) Hook::getIdByName('actionMergeCustomers'));
    }

    /**
     * The legacy AdminController tests define PS_INSTALLATION_IN_PROGRESS, which disables hook execution for the rest of the process.
     */
    #[DataProvider('moduleStates')]
    #[Group('isolatedProcess')]
    public function testTheInstalledModuleHandlesItsOwnRecordsDuringTheMerge(bool $enabled): void
    {
        $moduleName = 'customermergetest';
        $table = $this->dbPrefix . 'customermergetest_record';
        $this->client->request('GET', $this->router->generate('admin_customers_view', ['customerId' => $this->currentId]));
        self::assertResponseIsSuccessful();
        /** @var ModuleManager $moduleManager */
        $moduleManager = $this->client->getContainer()->get(ModuleManager::class);
        self::assertFalse($moduleManager->isInstalled($moduleName));
        self::assertFalse($this->connection->createSchemaManager()->tablesExist([$table]));
        self::assertTrue($moduleManager->install($moduleName));

        try {
            // The first customer page can cache the hook registrations before the module exists.
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
            if ($enabled) {
                $this->rebootWithInstalledModules();
                /** @var ModuleManager $moduleManager */
                $moduleManager = $this->client->getContainer()->get(ModuleManager::class);
                $this->addModuleRecord($this->currentId, 'Source record');
                $this->addModuleRecord($this->otherId, 'Target record');
            } else {
                $this->connection->insert($table, ['id_customer' => $this->currentId, 'test_value' => 'Source record']);
                $this->connection->insert($table, ['id_customer' => $this->otherId, 'test_value' => 'Target record']);
                self::assertTrue($moduleManager->disable($moduleName));
                Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
            }
            $beforeMerge = $this->getModuleRecords($table);
            self::assertSame(
                [['id_customer' => $this->currentId, 'test_value' => 'Source record'], ['id_customer' => $this->otherId, 'test_value' => 'Target record']],
                array_map(static fn (array $row): array => ['id_customer' => (int) $row['id_customer'], 'test_value' => $row['test_value']], $beforeMerge),
            );

            $form = $this->openPreview();
            $preview = $this->client->getCrawler();
            $tableLabel = $preview->filter('code')->reduce(static fn (Crawler $entry): bool => $entry->text() === $table);
            self::assertCount(1, $tableLabel);
            self::assertStringContainsString('1 source records', $tableLabel->ancestors()->filter('li')->first()->text());
            $moduleLabel = $preview->filter('code')->reduce(static fn (Crawler $entry): bool => $entry->text() === $moduleName);
            self::assertCount(1, $moduleLabel);
            self::assertStringContainsString($enabled ? 'Enabled in this shop' : 'Inactive', $moduleLabel->ancestors()->filter('li')->first()->text());
            self::assertSame($beforeMerge, $this->getModuleRecords($table));

            $this->client->request('POST', $form->getUri(), $form->getValues() + self::CONFIRMATIONS);
            $this->assertRedirectPath($this->router->generate('admin_customers_view', ['customerId' => $this->otherId]));
            self::assertFalse($this->customerEmail($this->currentId));
            $expected = $beforeMerge;
            if ($enabled) {
                $expected[0]['id_customer'] = $beforeMerge[1]['id_customer'];
            }
            self::assertSame($expected, $this->getModuleRecords($table));

            if ($enabled) {
                $customerPage = $this->client->followRedirect();
                self::assertResponseIsSuccessful();
                $rows = $customerPage->filter('#customermergetest-records tbody tr');
                self::assertCount(2, $rows);
                self::assertStringContainsString('Source record', $rows->eq(0)->text());
                self::assertStringContainsString('Target record', $rows->eq(1)->text());
            }
        } finally {
            self::assertTrue($moduleManager->uninstall($moduleName));
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
            self::assertFalse($this->connection->createSchemaManager()->tablesExist([$table]));
        }
    }

    public static function moduleStates(): iterable
    {
        yield 'enabled' => [true];
        yield 'disabled' => [false];
    }

    #[DataProvider('destinationAccountTypes')]
    public function testFrontOfficeReadsTheTransferredHistoryFromTheDestination(bool $guest): void
    {
        array_push($this->tablesToRestore, 'cart', 'guest', 'orders', 'order_invoice', 'order_return', 'order_slip');
        $order = $this->connection->createQueryBuilder()
            ->select('id_order', 'id_cart')
            ->from($this->dbPrefix . 'orders')
            ->where('id_shop = 1')
            ->orderBy('id_order')
            ->setMaxResults(1)
            ->executeQuery()->fetchAssociative();
        self::assertIsArray($order);
        $orderId = (int) $order['id_order'];
        $cartId = (int) $order['id_cart'];
        $source = new Customer($this->otherId);
        $destination = new Customer($this->currentId);
        self::assertNotSame($source->secure_key, $destination->secure_key);
        if ($guest) {
            foreach ([$this->currentId, $this->otherId] as $id) {
                $this->connection->update($this->dbPrefix . 'customer', ['is_guest' => 1], ['id_customer' => $id]);
            }
        }
        $this->connection->insert($this->dbPrefix . 'guest', ['id_customer' => $this->otherId]);
        $guestId = (int) $this->connection->lastInsertId();
        $this->connection->update($this->dbPrefix . 'cart', [
            'id_customer' => $this->otherId,
            'id_guest' => $guestId,
            'secure_key' => $source->secure_key,
        ], ['id_cart' => $cartId]);
        $this->connection->update($this->dbPrefix . 'orders', [
            'reference' => 'MERGETEST',
            'id_customer' => $this->otherId,
            'secure_key' => $source->secure_key,
        ], ['id_order' => $orderId]);
        $date = '2024-01-01 10:00:00';
        $this->connection->insert($this->dbPrefix . 'order_invoice', [
            'id_order' => $orderId, 'number' => 123, 'delivery_number' => 0,
            'shipping_tax_computation_method' => 0, 'date_add' => $date,
        ]);
        $invoiceId = (int) $this->connection->lastInsertId();
        $ownedRecord = ['id_order' => $orderId, 'id_customer' => $this->otherId, 'date_add' => $date, 'date_upd' => $date];
        $this->connection->insert($this->dbPrefix . 'order_return', $ownedRecord + ['question' => 'Return request']);
        $returnId = (int) $this->connection->lastInsertId();
        $this->connection->insert($this->dbPrefix . 'order_slip', $ownedRecord + ['partial' => 0]);
        $slipId = (int) $this->connection->lastInsertId();

        $form = $this->openPreview('into_current');
        $this->client->request('POST', $form->getUri(), $form->getValues() + self::CONFIRMATIONS);
        $this->assertRedirectPath($this->router->generate('admin_customers_view', ['customerId' => $this->currentId]));

        $customer = new Customer();
        self::assertFalse($customer->getByEmail($source->email, self::CUSTOMER_PASSWORD, false));
        self::assertSame(!$guest, (bool) $customer->getByEmail($destination->email, self::CUSTOMER_PASSWORD));
        self::assertSame($orderId, (int) Order::getByReferenceAndEmail('MERGETEST', $destination->email)->id);
        self::assertEmpty(Order::getByReferenceAndEmail('MERGETEST', $source->email)->id);
        $transferredOrder = new Order($orderId);
        self::assertSame($guest, $transferredOrder->isAssociatedAtGuest($destination->email));
        self::assertFalse($transferredOrder->isAssociatedAtGuest($source->email));
        self::assertContains($orderId, array_map('intval', array_column(Order::getCustomerOrders($this->currentId), 'id_order')));
        self::assertContains($cartId, array_map('intval', array_column(Cart::getCustomerCarts($this->currentId), 'id_cart')));
        self::assertSame($guestId, (int) Guest::getFromCustomer($this->currentId));
        self::assertSame($invoiceId, (int) (new OrderInvoice($invoiceId))->id);
        self::assertSame($orderId, (int) (new OrderInvoice($invoiceId))->id_order);
        self::assertContains($returnId, array_map('intval', array_column(OrderReturn::getOrdersReturn($this->currentId, $orderId), 'id_order_return')));
        self::assertContains($slipId, array_map('intval', array_column(OrderSlip::getOrdersSlip($this->currentId, $orderId), 'id_order_slip')));
        self::assertSame($destination->secure_key, $transferredOrder->secure_key);
        self::assertSame($destination->secure_key, (new Cart($cartId))->secure_key);
    }

    public static function destinationAccountTypes(): iterable
    {
        yield 'registered destination' => [false];
        yield 'guest destination' => [true];
    }

    private function openPreview(string $direction = 'into_other'): Form
    {
        $crawler = $this->client->request('GET', $this->router->generate('admin_customers_merge_select', [
            'customerId' => $this->currentId,
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->selectButton('preview-customer-merge')->form([
            'other_customer_id' => (string) $this->otherId,
            'direction' => $direction,
        ]));
        self::assertResponseIsSuccessful();

        return $crawler->selectButton('confirm-customer-merge')->form();
    }

    private function rebootWithInstalledModules(): void
    {
        self::assertInstanceOf(AppKernel::class, self::$kernel);
        // Module installation normally rebuilds the container at shutdown, after the HTTP response.
        $this->moduleWarmupDir = self::$kernel->getCacheDir() . '_customermergetest_' . bin2hex(random_bytes(6));
        self::$kernel->reboot($this->moduleWarmupDir);
        Module::resetStaticCache();
        $this->client->catchExceptions(false);
        self::assertContains('customermergetest', $this->client->getContainer()->getParameter('prestashop.installed_modules'));
        self::loginUser($this->client, ShopConstraint::shop(1));
        $this->router = $this->client->getContainer()->get('router');
        $this->connection = $this->client->getContainer()->get('doctrine.dbal.default_connection');
    }

    private function addModuleRecord(int $customerId, string $testValue): void
    {
        $customerPage = $this->router->generate('admin_customers_view', ['customerId' => $customerId]);
        $crawler = $this->client->request('GET', $customerPage);
        self::assertResponseIsSuccessful();
        $addButton = $crawler->selectButton('customermergetest-add');
        self::assertCount(1, $addButton, sprintf('The customer merge test form is missing for customer #%d.', $customerId));
        $this->client->submit($addButton->form(['test_value' => $testValue]));
        $this->assertRedirectPath($customerPage);
    }

    private function getModuleRecords(string $table): array
    {
        return $this->connection->createQueryBuilder()
            ->select('id_customermergetest_record', 'id_customer', 'test_value')
            ->from($table)
            ->orderBy('id_customermergetest_record')
            ->executeQuery()->fetchAllAssociative();
    }

    private function createCustomer(string $email): int
    {
        /** @var CommandBusInterface $commandBus */
        $commandBus = $this->client->getContainer()->get(CommandBusInterface::class);
        /** @var CustomerId $customerId */
        $customerId = $commandBus->handle(new AddCustomerCommand('Merge', 'Customer', $email, self::CUSTOMER_PASSWORD, 3, [3], 1));

        return $customerId->getValue();
    }

    private function assertRedirectPath(string $url, int $status = Response::HTTP_SEE_OTHER): void
    {
        self::assertResponseRedirects(null, $status);
        self::assertSame(
            parse_url($url, PHP_URL_PATH),
            parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH),
        );
    }

    private function customerEmail(int $customerId): string|false
    {
        $email = $this->connection->createQueryBuilder()
            ->select('email')
            ->from($this->dbPrefix . 'customer')
            ->where('id_customer = :id')
            ->setParameter('id', $customerId)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_string($email) ? $email : false;
    }
}
