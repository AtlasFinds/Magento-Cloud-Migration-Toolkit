<?php
/**
 * Deterministic Fictional Data Seeder for Magento Open Source.
 *
 * Uses Magento 2 Service Contracts to seed categories, simple products,
 * stock quantities, customers, and historical orders in an idempotent manner.
 */

declare(strict_types=1);

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterfaceFactory;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterfaceFactory;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Api\Data\RegionInterfaceFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Store\Model\StoreManagerInterface;

require '/var/www/html/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();

/** @var State $appState */
$appState = $om->get(State::class);
try {
    $appState->setAreaCode(Area::AREA_ADMINHTML);
} catch (\Throwable) {
    // Area code already set.
}

/** @var StoreManagerInterface $storeManager */
$storeManager = $om->get(StoreManagerInterface::class);
$store = $storeManager->getStore();
$websiteId = (int) $store->getWebsiteId();
$rootCategoryId = (int) $store->getRootCategoryId();

/** @var CategoryInterfaceFactory $categoryFactory */
$categoryFactory = $om->get(CategoryInterfaceFactory::class);
/** @var CategoryRepositoryInterface $categoryRepo */
$categoryRepo = $om->get(CategoryRepositoryInterface::class);
/** @var ProductInterfaceFactory $productFactory */
$productFactory = $om->get(ProductInterfaceFactory::class);
/** @var ProductRepositoryInterface $productRepo */
$productRepo = $om->get(ProductRepositoryInterface::class);
/** @var StockRegistryInterface $stockRegistry */
$stockRegistry = $om->get(StockRegistryInterface::class);
/** @var CustomerInterfaceFactory $customerFactory */
$customerFactory = $om->get(CustomerInterfaceFactory::class);
/** @var CustomerRepositoryInterface $customerRepo */
$customerRepo = $om->get(CustomerRepositoryInterface::class);
/** @var AddressInterfaceFactory $addressFactory */
$addressFactory = $om->get(AddressInterfaceFactory::class);
/** @var RegionInterfaceFactory $regionFactory */
$regionFactory = $om->get(RegionInterfaceFactory::class);
/** @var CartManagementInterface $cartManagement */
$cartManagement = $om->get(CartManagementInterface::class);
/** @var CartRepositoryInterface $cartRepo */
$cartRepo = $om->get(CartRepositoryInterface::class);
/** @var OrderRepositoryInterface $orderRepo */
$orderRepo = $om->get(OrderRepositoryInterface::class);
/** @var SearchCriteriaBuilder $searchCriteriaBuilder */
$searchCriteriaBuilder = $om->get(SearchCriteriaBuilder::class);

$fixturesDir = '/opt/fixtures/data';
$catalogData = json_decode((string) file_get_contents($fixturesDir . '/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
$customersData = json_decode((string) file_get_contents($fixturesDir . '/customers.json'), true, 512, JSON_THROW_ON_ERROR);
$ordersData = json_decode((string) file_get_contents($fixturesDir . '/orders.json'), true, 512, JSON_THROW_ON_ERROR);

echo "[seed-store] Seeding categories...\n";
$categoryIdByCode = [];
$categoryCollection = $om->create(\Magento\Catalog\Model\ResourceModel\Category\Collection::class);
$categoryCollection->addAttributeToSelect(['name', 'url_key']);
$existingCategoriesByUrlKey = [];
foreach ($categoryCollection as $existingCat) {
    $urlKey = (string) $existingCat->getData('url_key');
    if ($urlKey !== '') {
        $existingCategoriesByUrlKey[$urlKey] = (int) $existingCat->getId();
    }
}

foreach ($catalogData['categories'] as $catDef) {
    $urlKey = $catDef['url_key'];
    if (isset($existingCategoriesByUrlKey[$urlKey])) {
        $categoryIdByCode[$catDef['code']] = $existingCategoriesByUrlKey[$urlKey];
        echo "  - Category '{$catDef['name']}' already exists (ID {$categoryIdByCode[$catDef['code']]})\n";
        continue;
    }

    $category = $categoryFactory->create();
    $category->setName($catDef['name']);
    $category->setIsActive(true);
    $category->setIncludeInMenu(true);
    $category->setParentId($rootCategoryId);
    $category->setCustomAttribute('url_key', $urlKey);
    $savedCategory = $categoryRepo->save($category);
    $categoryIdByCode[$catDef['code']] = (int) $savedCategory->getId();
    echo "  + Created category '{$catDef['name']}' (ID {$categoryIdByCode[$catDef['code']]})\n";
}

echo "[seed-store] Seeding products & inventory...\n";
foreach ($catalogData['products'] as $prodDef) {
    try {
        $existing = $productRepo->get($prodDef['sku']);
        echo "  - Product {$prodDef['sku']} already exists (ID {$existing->getId()})\n";
        continue;
    } catch (NoSuchEntityException) {
        // Proceed to create.
    }

    $product = $productFactory->create();
    $product->setSku($prodDef['sku']);
    $product->setName($prodDef['name']);
    $product->setAttributeSetId(4);
    $product->setTypeId(Type::TYPE_SIMPLE);
    $product->setPrice((float) $prodDef['price']);
    $product->setWeight((float) $prodDef['weight']);
    $product->setStatus(Status::STATUS_ENABLED);
    $product->setVisibility(Visibility::VISIBILITY_BOTH);
    $product->setCustomAttribute('tax_class_id', 2);
    $product->setExtensionAttributes($product->getExtensionAttributes());
    $product->setWebsiteIds([$websiteId]);

    $catId = $categoryIdByCode[$prodDef['category']] ?? null;
    if ($catId !== null) {
        $product->setCategoryIds([$catId]);
    }

    $savedProduct = $productRepo->save($product);

    $stockItem = $stockRegistry->getStockItemBySku($prodDef['sku']);
    $stockItem->setQty((float) $prodDef['qty']);
    $stockItem->setIsInStock(true);
    $stockItem->setManageStock(true);
    $stockRegistry->updateStockItemBySku($prodDef['sku'], $stockItem);

    echo "  + Created product {$prodDef['sku']} (ID {$savedProduct->getId()}, qty {$prodDef['qty']})\n";
}

echo "[seed-store] Reindexing inventory & stock so products are salable before order placement...\n";
/** @var \Magento\Framework\Indexer\IndexerRegistry $indexerRegistry */
$indexerRegistry = $om->get(\Magento\Framework\Indexer\IndexerRegistry::class);
foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price', 'catalog_product_attribute'] as $indexerId) {
    try {
        $indexerRegistry->get($indexerId)->reindexAll();
    } catch (\Throwable $e) {
        echo "  ! Indexer {$indexerId} warning: {$e->getMessage()}\n";
    }
}

echo "[seed-store] Seeding customers...\n";
$customersByEmail = [];
foreach ($customersData as $custDef) {
    try {
        $customer = $customerRepo->get($custDef['email'], $websiteId);
        $customersByEmail[$custDef['email']] = $customer;
        echo "  - Customer {$custDef['email']} already exists (ID {$customer->getId()})\n";
        continue;
    } catch (NoSuchEntityException) {
        // Proceed to create.
    }

    $region = $regionFactory->create();
    $region->setRegion($custDef['region']);
    $region->setRegionId((int) $custDef['region_id']);

    $address = $addressFactory->create();
    $address->setFirstname($custDef['firstname']);
    $address->setLastname($custDef['lastname']);
    $address->setStreet([$custDef['street']]);
    $address->setCity($custDef['city']);
    $address->setRegion($region);
    $address->setRegionId((int) $custDef['region_id']);
    $address->setPostcode($custDef['postcode']);
    $address->setCountryId($custDef['country_id']);
    $address->setTelephone($custDef['telephone']);
    $address->setIsDefaultBilling(true);
    $address->setIsDefaultShipping(true);

    $customer = $customerFactory->create();
    $customer->setWebsiteId($websiteId);
    $customer->setStoreId((int) $store->getId());
    $customer->setEmail($custDef['email']);
    $customer->setFirstname($custDef['firstname']);
    $customer->setLastname($custDef['lastname']);
    $customer->setAddresses([$address]);

    $savedCustomer = $customerRepo->save($customer, 'DemoPass123!');
    $customersByEmail[$custDef['email']] = $savedCustomer;
    echo "  + Created customer {$custDef['email']} (ID {$savedCustomer->getId()})\n";
}

echo "[seed-store] Seeding orders...\n";
$existingOrders = $orderRepo->getList($searchCriteriaBuilder->create());
if ($existingOrders->getTotalCount() >= count($ordersData)) {
    echo "  - {$existingOrders->getTotalCount()} orders already exist; skipping order creation.\n";
} else {
    foreach ($ordersData as $orderDef) {
        $email = $orderDef['customer_email'];
        $customer = $customersByEmail[$email] ?? null;
        if ($customer === null) {
            continue;
        }

        $cartId = $cartManagement->createEmptyCartForCustomer((int) $customer->getId());
        /** @var \Magento\Quote\Model\Quote $quote */
        $quote = $cartRepo->get($cartId);
        $quote->setStore($store);
        $quote->setCurrency();

        foreach ($orderDef['items'] as $itemDef) {
            $product = $productRepo->get($itemDef['sku'], false, (int) $store->getId(), true);
            $quote->addProduct($product, (float) $itemDef['qty']);
        }

        $addresses = $customer->getAddresses();
        $defaultAddr = $addresses[0];

        $quote->getBillingAddress()->importCustomerAddressData($defaultAddr);
        $shippingAddress = $quote->getShippingAddress();
        $shippingAddress->importCustomerAddressData($defaultAddr);
        $shippingAddress->setCollectShippingRates(true);
        $shippingAddress->collectShippingRates();
        $shippingAddress->setShippingMethod('flatrate_flatrate');

        /** @var Rate $rate */
        $rate = $om->create(Rate::class);
        $rate->setCode('flatrate_flatrate')->setPrice(5.00);
        $shippingAddress->addShippingRate($rate);

        $quote->setPaymentMethod('checkmo');
        $quote->setInventoryProcessed(false);
        $quote->getPayment()->importData(['method' => 'checkmo']);
        $quote->collectTotals();
        $cartRepo->save($quote);

        $orderId = $cartManagement->placeOrder($quote->getId());
        echo "  + Placed order #{$orderId} ({$orderDef['reference']}) for {$email}\n";
    }
}

echo "[seed-store] Fictional data seeding completed.\n";
