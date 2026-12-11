<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Improve\Design;

use Exception;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\BulkDeleteImageTypeCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\CancelThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\DeleteImagesFromTypeCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\DeleteImageTypeCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsBatchCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\StartThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageTypeNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ImageDomain;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Query\GetImageTypeForEditing;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult\EditableImageType;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject\ImageTypeId;
use PrestaShop\PrestaShop\Core\Form\FormHandlerInterface as ConfigurationFormHandlerInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\ImageTypeFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings\DeleteImageTypeType;
use PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings\RegenerateThumbnailsType;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Responsible for Image Settings actions in Back Office
 */
class ImageSettingsController extends PrestaShopAdminController
{
    /**
     * Displays image settings listing page.
     *
     * @param Request $request
     * @param ImageTypeFilters $filters
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))")]
    public function indexAction(
        Request $request,
        ImageTypeFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.image_type')]
        GridFactoryInterface $imageTypeGridFactory,
        #[Autowire(service: 'prestashop.admin.image_settings.form_handler')]
        ConfigurationFormHandlerInterface $configFormHandler
    ): Response {
        // Get image type grid
        $imageTypeGrid = $imageTypeGridFactory->getGrid($filters);

        // Create form for deleting image type if needed (in modal)
        $deleteForm = $this->createForm(DeleteImageTypeType::class);

        // Create form to set some image settings
        $configForm = $configFormHandler->getForm();

        // Create form to regenerate thumbnails
        $regenThumbnailsForm = $this->createForm(RegenerateThumbnailsType::class);

        return $this->render('@PrestaShop/Admin/Improve/Design/ImageSettings/index.html.twig', [
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'imageTypeGrid' => $this->presentGrid($imageTypeGrid),
            'enableSidebar' => true,
            'deleteImageTypeForm' => $deleteForm->createView(),
            'layoutHeaderToolbarBtn' => [
                'add' => [
                    'href' => $this->generateUrl('admin_image_settings_create'),
                    'desc' => $this->trans('Add new image type', [], 'Admin.Design.Feature'),
                    'icon' => 'add_circle_outline',
                ],
            ],
            'configForm' => $configForm->createView(),
            'regenThumbnailsForm' => $regenThumbnailsForm->createView(),
        ]);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))")]
    public function saveSettingsAction(
        Request $request,
        #[Autowire(service: 'prestashop.admin.image_settings.form_handler')]
        ConfigurationFormHandlerInterface $configFormHandler
    ): Response {
        try {
            // Create form to set some image settings
            $configForm = $configFormHandler->getForm();
            $configForm->handleRequest($request);

            if ($configForm->isSubmitted()) {
                if ($configForm->isValid()) {
                    $configFormHandler->save($configForm->getData());
                    $this->addFlash('success', $this->trans('The settings have been successfully updated.', [], 'Admin.Notifications.Success'));
                } else {
                    $this->addFlashFormErrors($configForm);
                }
            }
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_image_settings_index');
    }

    /**
     * Show "Add new" image type form and handles its submit.
     *
     * @param Request $request
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute: 'admin_image_settings_index')]
    public function createAction(
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.image_type_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.image_type_form_handler')]
        FormHandlerInterface $formHandler,
    ): Response {
        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        try {
            $handleResult = $formHandler->handle($form);

            if ($handleResult->isSubmitted() && $handleResult->isValid()) {
                $this->addFlash('success', $this->trans('Successful creation', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_image_settings_index');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->render('@PrestaShop/Admin/Improve/Design/ImageSettings/ImageType/create.html.twig', [
            'form' => $form->createView(),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans('Add new', [], 'Admin.Actions'),
        ]);
    }

    /**
     * Displays image type for edit and handles its submit.
     *
     * @param int $imageTypeId
     * @param Request $request
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_image_settings_index')]
    public function editAction(
        int $imageTypeId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.image_type_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.image_type_form_handler')]
        FormHandlerInterface $formHandler,
    ): Response {
        try {
            /** @var EditableImageType $editableImageType */
            $editableImageType = $this->dispatchQuery(new GetImageTypeForEditing($imageTypeId));
            $form = $formBuilder->getFormFor($imageTypeId);
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_image_settings_index');
        }

        try {
            $form->handleRequest($request);

            $result = $formHandler->handleFor($imageTypeId, $form);

            if ($result->isSubmitted() && $result->isValid()) {
                $this->addFlash('success', $this->trans('Update successful', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_image_settings_index');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());

            if ($e instanceof ImageTypeNotFoundException) {
                return $this->redirectToRoute('admin_image_settings_index');
            }
        }

        return $this->render('@PrestaShop/Admin/Improve/Design/ImageSettings/ImageType/edit.html.twig', [
            'form' => $form->createView(),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans('Edit: %value%', ['%value%' => $editableImageType->getName()], 'Admin.Actions'),
        ]);
    }

    /**
     * Delete image type.
     *
     * @param int $imageTypeId
     *
     * @return RedirectResponse
     */
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_image_settings_index')]
    public function deleteAction(Request $request, int $imageTypeId): RedirectResponse
    {
        try {
            $deleteForm = $this->createForm(DeleteImageTypeType::class);
            $deleteForm->handleRequest($request);

            // If we need to delete images files too
            if ($deleteForm->get('delete_images_files_too')->getNormData()) {
                $this->dispatchCommand(new DeleteImagesFromTypeCommand($imageTypeId));
            }

            // Delete image type
            $this->dispatchCommand(new DeleteImageTypeCommand($imageTypeId));
            $this->addFlash('success', $this->trans('Successful deletion', [], 'Admin.Notifications.Success'));
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_image_settings_index');
    }

    /**
     * Deletes image type in bulk action
     *
     * @param Request $request
     *
     * @return RedirectResponse
     */
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_image_settings_index')]
    public function bulkDeleteAction(Request $request): RedirectResponse
    {
        $ids = $this->getBulkIdsFromRequest($request);

        try {
            $this->dispatchCommand(new BulkDeleteImageTypeCommand($ids));

            $this->addFlash(
                'success',
                $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success')
            );
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_image_settings_index');
    }

    /**
     * Collects IDs from request.
     *
     * @param Request $request
     *
     * @return array
     */
    private function getBulkIdsFromRequest(Request $request): array
    {
        $ids = $request->request->all('image_type_bulk');

        return array_map('intval', $ids);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function startThumbnailRegenerationAction(
        Request $request,
        EmployeeContext $employeeContext,
        ShopContext $shopContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }
        $data = $request->request->all();
        if (!$this->isThumbnailIdentifier($data['requestId'] ?? null)) {
            return $this->thumbnailInvalidRequest();
        }
        $form = $this->createForm(RegenerateThumbnailsType::class);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            return $this->thumbnailErrorResponse($errors ?: [$this->trans('Invalid form data.', [], 'Admin.Notifications.Error')], 0, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->thumbnailCommandResponse(new StartThumbnailRegenerationCommand(
            $data['requestId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
            (string) $form->get('image')->getData(),
            (int) $form->get('image-type')->getData(),
            (bool) $form->get('erase-previous-images')->getData(),
            $shopContext->getShopConstraint(),
            $shopContext->getId(),
        ), $logger);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function regenerateThumbnailsBatchAction(
        Request $request,
        EmployeeContext $employeeContext,
        ShopContext $shopContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }
        $data = $request->request->all();
        $sequence = filter_var($data['sequence'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $limit = filter_var($data['limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if (!$this->isThumbnailIdentifier($data['runId'] ?? null) || $sequence === false || $limit === false) {
            return $this->thumbnailInvalidRequest();
        }

        return $this->thumbnailCommandResponse(new RegenerateThumbnailsBatchCommand(
            $data['runId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
            $sequence,
            $limit,
            $shopContext->getShopConstraint(),
            $shopContext->getId(),
        ), $logger);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function cancelThumbnailRegenerationAction(
        Request $request,
        EmployeeContext $employeeContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }
        $data = $request->request->all();
        if (!$this->isThumbnailIdentifier($data['runId'] ?? null)) {
            return $this->thumbnailInvalidRequest();
        }

        return $this->thumbnailCommandResponse(new CancelThumbnailRegenerationCommand(
            $data['runId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
        ), $logger);
    }

    private function thumbnailRequestError(Request $request): ?JsonResponse
    {
        // DemoRestricted redirects to HTML; use the existing JSON-action pattern instead.
        if ($this->isDemoModeEnabled()) {
            return $this->thumbnailErrorResponse([$this->trans('This functionality has been disabled.', [], 'Admin.Notifications.Error')], RegenerateThumbnailsException::PROCESS_FORBIDDEN, Response::HTTP_FORBIDDEN);
        }
        $token = $request->request->all()['_token'] ?? null;
        if (!is_string($token) || !$this->isCsrfTokenValid('thumbnail_regeneration', $token)) {
            return $this->thumbnailErrorResponse([$this->trans('Invalid security token', [], 'Admin.Notifications.Error')], RegenerateThumbnailsException::PROCESS_FORBIDDEN, Response::HTTP_FORBIDDEN);
        }

        return null;
    }

    private function isThumbnailIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1;
    }

    private function thumbnailInvalidRequest(): JsonResponse
    {
        return $this->thumbnailErrorResponse([$this->trans('Invalid request.', [], 'Admin.Notifications.Error')], 0, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param string[] $errors
     */
    private function thumbnailErrorResponse(array $errors, int $code, int $status, ?string $cancellableRunId = null): JsonResponse
    {
        $data = ['status' => 'failed', 'errorCode' => $code, 'errors' => $errors];
        if ($cancellableRunId !== null) {
            $data['cancellableRunId'] = $cancellableRunId;
        }

        return new JsonResponse($data, $status);
    }

    private function thumbnailCommandResponse(object $command, LoggerInterface $logger): JsonResponse
    {
        try {
            $state = $this->dispatchCommand($command)->toArray();
            if ($state['status'] === 'failed') {
                $logger->error('Thumbnail regeneration failed.', ['runId' => $state['runId'], 'errors' => $state['errors']]);
                $state['errors'] = [$this->thumbnailErrorMessage($state['errorCode'], $state['phase'] ?? null)];

                return new JsonResponse($state, $this->thumbnailErrorStatus($state['errorCode']));
            }

            return new JsonResponse($state);
        } catch (RegenerateThumbnailsException $e) {
            $code = $e->getCode();
            $logger->error('Thumbnail regeneration request failed.', ['exception' => $e]);

            $cancellableRunId = $command instanceof StartThumbnailRegenerationCommand
                && $code === RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING
                ? $e->getCancellableRunId()
                : null;

            return $this->thumbnailErrorResponse([$this->thumbnailErrorMessage($code)], $code, $this->thumbnailErrorStatus($code), $cancellableRunId);
        } catch (Throwable $e) {
            $logger->error('Unexpected thumbnail regeneration error.', ['exception' => $e]);

            return $this->thumbnailErrorResponse([$this->thumbnailErrorMessage(0)], 0, Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function thumbnailErrorStatus(int $code): int
    {
        return match ($code) {
            RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING,
            RegenerateThumbnailsException::INVALID_SEQUENCE,
            RegenerateThumbnailsException::PROCESS_INTERRUPTED,
            RegenerateThumbnailsException::CONTEXT_CHANGED => Response::HTTP_CONFLICT,
            RegenerateThumbnailsException::PROCESS_NOT_FOUND => Response::HTTP_GONE,
            RegenerateThumbnailsException::PROCESS_FORBIDDEN => Response::HTTP_FORBIDDEN,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
    }

    private function thumbnailErrorMessage(int $code, ?string $phase = null): string
    {
        return match ($code) {
            RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING => $this->trans('Another thumbnail regeneration is already running.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_NOT_FOUND => $this->trans('The thumbnail regeneration has expired or is no longer available. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_FORBIDDEN => $this->trans('Access denied.', [], 'Admin.Notifications.Error'),
            RegenerateThumbnailsException::INVALID_SEQUENCE => $this->trans('The thumbnail regeneration request is out of sequence. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_INTERRUPTED => $this->trans('The previous thumbnail batch was interrupted. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::CONTEXT_CHANGED => $this->trans('The shop context or image settings have changed. Start a new regeneration.', [], 'Admin.Design.Notification'),
            default => match ($phase) {
                'prepare' => $this->trans('An error occurred while preparing images for thumbnail regeneration. See the log files for details.', [], 'Admin.Design.Notification'),
                'delete_root', 'delete_products' => $this->trans('An error occurred while deleting previous thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
                'generate' => $this->trans('An error occurred while generating thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
                'watermark' => $this->trans('An error occurred while applying watermarks. See the log files for details.', [], 'Admin.Design.Notification'),
                'placeholders' => $this->trans('An error occurred while generating placeholder images. See the log files for details.', [], 'Admin.Design.Notification'),
                default => $this->trans('An error occurred while regenerating thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
            },
        };
    }

    /**
     * Regenerate thumbnails.
     *
     * @param Request $request
     *
     * @return RedirectResponse
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_image_settings_index')]
    public function regenerateThumbnailsAction(Request $request): RedirectResponse
    {
        try {
            $regenThumbnailsForm = $this->createForm(RegenerateThumbnailsType::class);
            $regenThumbnailsForm->handleRequest($request);
            if (!$regenThumbnailsForm->isSubmitted() || !$regenThumbnailsForm->isValid()) {
                $this->addFlashFormErrors($regenThumbnailsForm, true);

                return $this->redirectToRoute('admin_image_settings_index');
            }

            $rawImageTypeId = (int) $regenThumbnailsForm->get('image-type')->getData();
            $imageTypeId = 0 !== $rawImageTypeId ? (new ImageTypeId($rawImageTypeId))->getValue() : 0;
            $imageDomain = ImageDomain::from((string) $regenThumbnailsForm->get('image')->getData());
            $this->dispatchCommand(new RegenerateThumbnailsCommand(
                $imageDomain->value,
                $imageTypeId,
                $regenThumbnailsForm->get('erase-previous-images')->getData()
            ));
            $this->addFlash('success', $this->trans('The thumbnails were successfully regenerated.', [], 'Admin.Notifications.Success'));
        } catch (Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_image_settings_index');
    }
}
