<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use PrestaShop\Module\CustomerMergeTest\Controller\RecordController;
use PrestaShop\Module\CustomerMergeTest\RecordRepository;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;
use Symfony\Component\DependencyInjection\ContainerInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/RecordRepository.php';

class CustomerMergeTest extends Module
{
    public function __construct()
    {
        $this->name = 'customermergetest';
        $this->version = '1.0.0';
        $this->author = 'PrestaShop';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '9.3.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = 'Customer merge test';
        $this->description = 'Adds sample records to the customer page to test the customer merge hook.';
    }

    public function install(): bool
    {
        if (!Hook::getIdByName('actionMergeCustomers') || !parent::install()) {
            return false;
        }

        try {
            $this->getRecords()->createTable();
        } catch (Throwable $exception) {
            parent::uninstall();

            throw $exception;
        }

        if (!$this->registerHook(['displayAdminCustomers', 'actionMergeCustomers'])) {
            $this->uninstall();

            return false;
        }

        return true;
    }

    public function uninstall(): bool
    {
        if (!parent::uninstall()) {
            return false;
        }

        $this->getRecords()->dropTable();

        return true;
    }

    public function hookDisplayAdminCustomers(array $params): string
    {
        /** @var RecordController $controller */
        $controller = $this->getAdminContainer()->get(RecordController::class);
        $panel = $controller->getPanel((int) $params['id_customer']);
        if (null === $panel) {
            return '';
        }

        $this->context->smarty->assign('customerMergeTest', $panel);

        return $this->fetch('module:customermergetest/views/templates/admin/records.tpl');
    }

    /**
     * @param array{sourceCustomerId: int, targetCustomerId: int} $params
     */
    public function hookActionMergeCustomers(array $params): void
    {
        $this->getRecords()->transfer($params['sourceCustomerId'], $params['targetCustomerId']);
    }

    private function getRecords(): RecordRepository
    {
        /** @var ManagerRegistry $doctrine */
        $doctrine = $this->getAdminContainer()->get('doctrine');
        // Use the default DBAL connection to participate in the core merge transaction.
        /** @var Connection $connection */
        $connection = $doctrine->getConnection();

        return new RecordRepository($connection, _DB_PREFIX_);
    }

    private function getAdminContainer(): ContainerInterface
    {
        return SymfonyContainer::getInstance() ?? throw new LogicException('Customer merge test requires the Symfony Back Office container.');
    }
}
