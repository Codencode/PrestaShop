<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Sell\Customer;

use PrestaShop\PrestaShop\Core\Domain\Customer\Command\MergeCustomersCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerMergePostCommitException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergeCandidate;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\SearchCustomers;
use PrestaShop\PrestaShop\Core\Domain\Customer\QueryResult\CustomerMergePreview;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class CustomerMergeController extends PrestaShopAdminController
{
    private const PERMISSIONS = "is_granted('read', 'AdminCustomers') && is_granted('update', 'AdminCustomers') && is_granted('delete', 'AdminCustomers')";
    private const SESSION_KEY = 'customer_merge_preview';
    private const INTO_CURRENT = 'into_current';
    private const INTO_OTHER = 'into_other';

    #[AdminSecurity(self::PERMISSIONS, redirectRoute: 'admin_customers_index')]
    #[DemoRestricted(redirectRoute: 'admin_customers_index')]
    public function selectAction(int $customerId): Response
    {
        $shopConstraint = $this->getShopContext()->getShopConstraint();
        try {
            /** @var array<string, int|string|bool> $customer */
            $customer = $this->dispatchQuery(new GetCustomerMergeCandidate($customerId, $shopConstraint));
        } catch (CustomerException $exception) {
            $this->addFlash('error', $this->getMergeError($exception));

            return $this->redirectToRoute('admin_customers_index');
        }

        return $this->render('@PrestaShop/Admin/Sell/Customer/Merge/select.html.twig', [
            'layoutTitle' => $this->trans('Merge customer accounts', [], 'Admin.Orderscustomers.Feature'),
            'customer' => $customer,
            'shopName' => $this->getShopContext()->getName(),
        ]);
    }

    #[AdminSecurity(self::PERMISSIONS, redirectRoute: 'admin_customers_index')]
    #[DemoRestricted(redirectRoute: 'admin_customers_index')]
    public function searchAction(int $customerId, Request $request): Response
    {
        $shopConstraint = $this->getShopContext()->getShopConstraint();
        try {
            $this->dispatchQuery(new GetCustomerMergeCandidate($customerId, $shopConstraint));
        } catch (CustomerException) {
            return new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->render('@PrestaShop/Admin/Sell/Customer/Merge/search_results.html.twig', [
            'candidates' => $this->findCandidates(trim($request->query->getString('customer_search')), $customerId, $shopConstraint),
        ], new Response(headers: ['Cache-Control' => 'no-store, private']));
    }

    #[AdminSecurity(self::PERMISSIONS, redirectRoute: 'admin_customers_index')]
    #[DemoRestricted(redirectRoute: 'admin_customers_index')]
    public function previewAction(int $customerId, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('customer-merge-preview-' . $customerId, $request->request->getString('merge_token'))) {
            throw $this->createAccessDeniedException();
        }

        $request->getSession()->remove(self::SESSION_KEY);
        $otherId = $request->request->getInt('other_customer_id');
        $direction = $request->request->getString('direction');
        if ($otherId <= 0 || !in_array($direction, [self::INTO_OTHER, self::INTO_CURRENT], true)) {
            $this->addFlash('error', $this->trans('Select a customer and a merge direction.', [], 'Admin.Orderscustomers.Notification'));

            return $this->redirectToSelection($customerId);
        }

        $keepCurrentCustomer = self::INTO_CURRENT === $direction;
        [$sourceId, $targetId] = $keepCurrentCustomer ? [$otherId, $customerId] : [$customerId, $otherId];
        $shopConstraint = $this->getShopContext()->getShopConstraint();
        try {
            /** @var CustomerMergePreview $preview */
            $preview = $this->dispatchQuery(new GetCustomerMergePreview($sourceId, $targetId, $shopConstraint));
        } catch (CustomerException $exception) {
            $this->addFlash('error', $this->getMergeError($exception));

            return $this->redirectToSelection($customerId);
        }

        $previewId = null;
        if ($preview->canMerge()) {
            // The confirmation POST references this preview by ID. Execution uses the ordered pair and token from the session.
            $previewId = bin2hex(random_bytes(16));
            $request->getSession()->set(self::SESSION_KEY, [
                'id' => $previewId,
                'customerId' => $customerId,
                'sourceId' => $sourceId,
                'targetId' => $targetId,
                'shopId' => (int) $preview->getSourceCustomer()['id_shop'],
                'employeeId' => $this->getCurrentEmployeeId(),
                'token' => $preview->getValidationToken(),
            ]);
        }

        return $this->render('@PrestaShop/Admin/Sell/Customer/Merge/preview.html.twig', [
            'layoutTitle' => $this->trans('Review customer merge', [], 'Admin.Orderscustomers.Feature'),
            'preview' => $preview,
            'previewId' => $previewId,
            'customerId' => $customerId,
            'otherId' => $otherId,
            'reverseDirection' => $keepCurrentCustomer ? self::INTO_OTHER : self::INTO_CURRENT,
            'shopName' => $this->getShopContext()->getName(),
        ]);
    }

    #[AdminSecurity(self::PERMISSIONS, redirectRoute: 'admin_customers_index')]
    #[DemoRestricted(redirectRoute: 'admin_customers_index')]
    public function mergeAction(int $customerId, string $previewId, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('customer-merge-' . $previewId, $request->request->getString('merge_token'))) {
            throw $this->createAccessDeniedException();
        }

        /** @var array{id: string, customerId: int, sourceId: int, targetId: int, shopId: int, employeeId: int, token: string}|null $preview */
        $preview = $request->getSession()->get(self::SESSION_KEY);
        $employeeId = $this->getCurrentEmployeeId();
        $shopId = $this->getShopContext()->getShopConstraint()->getShopId()?->getValue();
        if (null === $preview || $previewId !== $preview['id'] || $customerId !== $preview['customerId']
            || $employeeId !== $preview['employeeId'] || $shopId !== $preview['shopId']) {
            $this->addFlash('error', $this->trans('Generate a new customer merge preview before proceeding.', [], 'Admin.Orderscustomers.Notification'));

            return $this->redirectToSelection($customerId);
        }

        $request->getSession()->remove(self::SESSION_KEY);
        foreach (['confirm_delete', 'confirm_links', 'confirm_modules', 'confirm_concurrency'] as $confirmation) {
            if ('1' !== $request->request->getString($confirmation)) {
                $this->addFlash('error', $this->trans('All confirmations are required. Generate a new preview to continue.', [], 'Admin.Orderscustomers.Notification'));

                return $this->redirectToSelection($customerId);
            }
        }

        try {
            $this->dispatchCommand(new MergeCustomersCommand(
                $preview['sourceId'],
                $preview['targetId'],
                ShopConstraint::shop($preview['shopId']),
                $preview['token'],
                $employeeId,
            ));
            $this->addFlash('success', $this->trans('Customer #%source% was merged into customer #%target%.', [
                '%source%' => $preview['sourceId'],
                '%target%' => $preview['targetId'],
            ], 'Admin.Orderscustomers.Notification'));
        } catch (CustomerMergePostCommitException) {
            $this->addFlash('warning', $this->trans('The customers were merged, but cache cleanup or logging failed. Check the destination customer.', [], 'Admin.Orderscustomers.Notification'));
        } catch (CustomerException $exception) {
            $this->addFlash('error', $this->getMergeError($exception));

            return $this->redirectToSelection($customerId);
        } catch (Throwable) {
            $this->addFlash('error', $this->trans('The merge could not be confirmed. Check both customer accounts before trying again.', [], 'Admin.Orderscustomers.Notification'));

            return $this->redirectToRoute('admin_customers_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('admin_customers_view', ['customerId' => $preview['targetId']], Response::HTTP_SEE_OTHER);
    }

    private function redirectToSelection(int $customerId): RedirectResponse
    {
        return $this->redirectToRoute('admin_customers_merge_select', ['customerId' => $customerId], Response::HTTP_SEE_OTHER);
    }

    private function getCurrentEmployeeId(): int
    {
        $employee = $this->getEmployeeContext()->getEmployee();
        if (null === $employee) {
            throw $this->createAccessDeniedException();
        }

        return $employee->getId();
    }

    private function findCandidates(string $search, int $customerId, ShopConstraint $shopConstraint): array
    {
        if ('' === $search) {
            return [];
        }

        if (ctype_digit($search)) {
            $candidateId = (int) $search;
            if ($candidateId <= 0 || $candidateId === $customerId) {
                return [];
            }

            try {
                return [$this->dispatchQuery(new GetCustomerMergeCandidate($candidateId, $shopConstraint))];
            } catch (CustomerException) {
                return [];
            }
        }

        /** @var array<int, array<string, mixed>> $matches */
        $matches = $this->dispatchQuery(new SearchCustomers([$search], $shopConstraint));
        $shopId = $shopConstraint->getShopId()?->getValue();

        return array_filter($matches, static fn (array $match): bool => (int) $match['id_customer'] !== $customerId
            && (int) $match['id_shop'] === $shopId
            && !(bool) $match['deleted']);
    }

    private function getMergeError(CustomerException $exception): string
    {
        $code = $exception instanceof CustomerMergeConstraintException ? $exception->getCode() : null;

        return match ($code) {
            CustomerMergeConstraintException::SAME_CUSTOMER => $this->trans('Select two different customers.', [], 'Admin.Orderscustomers.Notification'),
            CustomerMergeConstraintException::SINGLE_SHOP_REQUIRED, CustomerMergeConstraintException::SHOP_CONTEXT_MISMATCH => $this->trans('Select the shop of both customers before merging their accounts.', [], 'Admin.Orderscustomers.Notification'),
            CustomerMergeConstraintException::CUSTOMER_SHOP_MISMATCH, CustomerMergeConstraintException::DELETED_CUSTOMER => $this->trans('Both customers must exist in the selected shop.', [], 'Admin.Orderscustomers.Notification'),
            CustomerMergeConstraintException::SHARED_CUSTOMERS => $this->trans('Customer accounts cannot be merged in a shop group that shares customers.', [], 'Admin.Orderscustomers.Notification'),
            CustomerMergeConstraintException::INVALID_TARGET_SECURE_KEY => $this->trans('The destination customer has no usable security key.', [], 'Admin.Orderscustomers.Notification'),
            CustomerMergeConstraintException::STALE_PREVIEW, CustomerMergeConstraintException::BLOCKED_PREVIEW => $this->trans('The customer merge preview is no longer valid. Generate a new preview before proceeding.', [], 'Admin.Orderscustomers.Notification'),
            default => $this->trans('Could not merge these customer accounts. Check that both customers are available and try again.', [], 'Admin.Orderscustomers.Notification'),
        };
    }
}
