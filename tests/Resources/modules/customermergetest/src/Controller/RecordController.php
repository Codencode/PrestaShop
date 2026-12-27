<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\Module\CustomerMergeTest\Controller;

use PrestaShop\Module\CustomerMergeTest\RecordRepository;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class RecordController extends PrestaShopAdminController
{
    public function __construct(
        private readonly RecordRepository $records,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly ModuleManager $moduleManager,
    ) {
    }

    public function getPanel(int $customerId): ?array
    {
        $shopId = $this->getShopContext()->getShopConstraint()->getShopId()?->getValue();
        if (null === $shopId || !$this->isGranted(Permission::READ, 'AdminCustomers') || !$this->records->customerExistsInShop($customerId, $shopId)) {
            return null;
        }

        $canAdd = $this->isGranted(Permission::UPDATE, 'AdminCustomers') && !$this->isDemoModeEnabled();

        return [
            'records' => $this->records->findByCustomer($customerId),
            'action' => $canAdd ? $this->generateUrl('customermergetest_add_record', ['customerId' => $customerId]) : null,
            'token' => $canAdd ? $this->csrfTokens->getToken('customermergetest-add-' . $customerId)->getValue() : null,
            'maxLength' => RecordRepository::MAX_VALUE_LENGTH,
        ];
    }

    #[AdminSecurity("is_granted('read', 'AdminCustomers') && is_granted('update', 'AdminCustomers')", redirectRoute: 'admin_customers_index')]
    #[DemoRestricted(redirectRoute: 'admin_customers_index')]
    public function addAction(int $customerId, Request $request): RedirectResponse
    {
        $shopId = $this->getShopContext()->getShopConstraint()->getShopId()?->getValue();
        if (null === $shopId || !$this->moduleManager->isEnabled('customermergetest')
            || !$this->records->customerExistsInShop($customerId, $shopId)
            || !$this->isCsrfTokenValid('customermergetest-add-' . $customerId, $request->request->getString('record_token'))
        ) {
            throw $this->createAccessDeniedException();
        }

        $value = trim($request->request->getString('test_value'));
        if ('' === $value || mb_strlen($value) > RecordRepository::MAX_VALUE_LENGTH) {
            $this->addFlash('error', sprintf('Enter a test value of up to %d characters.', RecordRepository::MAX_VALUE_LENGTH));
        } else {
            $this->records->add($customerId, $value);
        }

        return $this->redirectToRoute('admin_customers_view', ['customerId' => $customerId], Response::HTTP_SEE_OTHER);
    }
}
