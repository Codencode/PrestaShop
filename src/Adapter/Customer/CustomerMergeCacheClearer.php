<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer;

use Cart;
use CartRule;
use Customer;
use PrestaShop\PrestaShop\Adapter\CacheManager;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use SpecificPrice;

/**
 * Invalidates the legacy caches bypassed by direct customer relation updates.
 */
final class CustomerMergeCacheClearer
{
    public function __construct(private readonly CacheManager $cacheManager)
    {
    }

    public function clear(CustomerId $sourceCustomerId, CustomerId $targetCustomerId): void
    {
        Customer::resetStaticCache();
        foreach ([$sourceCustomerId->getValue(), $targetCustomerId->getValue()] as $customerId) {
            Customer::resetAddressCache($customerId);
            $this->cacheManager->clean('objectmodel_Customer_' . $customerId . '_*');
            $this->cacheManager->clean('Customer::customerIdExistsStatic' . $customerId);
            $this->cacheManager->clean('Customer::isBanned_' . $customerId);
            $this->cacheManager->clean('Customer::checkPassword' . $customerId . '-*');
        }
        foreach (['Address', 'Cart', 'CartRule', 'CustomerThread', 'Guest', 'Message', 'Order', 'OrderReturn', 'OrderSlip', 'SpecificPrice'] as $class) {
            $this->cacheManager->clean('objectmodel_' . $class . '_*');
        }
        $this->cacheManager->clean('Address::initialize_*');
        $this->cacheManager->clean('Cart::getDiscountsCustomer_*');
        $this->cacheManager->clean('getContextualValue_*');
        Cart::resetStaticCache();
        CartRule::resetStaticCache();
        SpecificPrice::flushCache();
    }
}
