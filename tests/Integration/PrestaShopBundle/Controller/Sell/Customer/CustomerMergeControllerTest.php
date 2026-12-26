<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Sell\Customer;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\AddCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Symfony\Component\DomCrawler\Form;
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

    private RouterInterface $router;
    private Connection $connection;
    private string $dbPrefix;
    private int $currentId;
    private int $otherId;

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
        DatabaseDump::restoreTables(['customer', 'customer_group', 'log']);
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

        $form = $this->openPreview('into_current');
        $this->client->request('POST', $form->getUri(), $form->getValues() + self::CONFIRMATIONS + [
            'sourceId' => $this->currentId,
            'targetId' => $this->otherId,
        ]);
        $this->assertRedirectPath($customerPage);
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
        self::assertFalse($this->customerEmail($this->otherId));
    }

    public function testAConfirmationIsRequiredOnTheServer(): void
    {
        $form = $this->openPreview();
        $confirmations = self::CONFIRMATIONS;
        unset($confirmations['confirm_modules']);
        $this->client->request('POST', $form->getUri(), $form->getValues() + $confirmations);

        $this->assertRedirectPath($this->router->generate('admin_customers_merge_select', [
            'customerId' => $this->currentId,
        ]));
        self::assertSame('current-merge@example.com', $this->customerEmail($this->currentId));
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

    private function openPreview(string $direction = 'into_other'): Form
    {
        $crawler = $this->client->request('GET', $this->router->generate('admin_customers_merge_select', [
            'customerId' => $this->currentId,
            'customer_search' => 'other-merge@example.com',
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->selectButton('preview-customer-merge')->form([
            'other_customer_id' => (string) $this->otherId,
            'direction' => $direction,
        ]));
        self::assertResponseIsSuccessful();

        return $crawler->selectButton('confirm-customer-merge')->form();
    }

    private function createCustomer(string $email): int
    {
        /** @var CommandBusInterface $commandBus */
        $commandBus = $this->client->getContainer()->get(CommandBusInterface::class);
        /** @var CustomerId $customerId */
        $customerId = $commandBus->handle(new AddCustomerCommand('Merge', 'Customer', $email, 'PrestaShopForever1_!', 3, [3], 1));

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
