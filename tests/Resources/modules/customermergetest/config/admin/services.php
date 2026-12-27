<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

use PrestaShop\Module\CustomerMergeTest\Controller\RecordController;
use PrestaShop\Module\CustomerMergeTest\RecordRepository;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $modulePath = dirname(__DIR__, 2);
    require_once $modulePath . '/src/RecordRepository.php';
    require_once $modulePath . '/src/Controller/RecordController.php';

    $services = $container->services();
    $services->set(RecordRepository::class)
        ->file($modulePath . '/src/RecordRepository.php')
        ->args([service('doctrine.dbal.default_connection'), param('database_prefix')]);

    $services->set(RecordController::class)
        ->file($modulePath . '/src/Controller/RecordController.php')
        ->autowire()
        ->autoconfigure()
        ->public()
        ->tag('controller.service_arguments');
};
