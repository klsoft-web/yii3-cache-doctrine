# YII3-CACHE-DOCTRINE

The package provides the [PSR-16](https://www.php-fig.org/psr/psr-16/) cache using the [Doctrine ORM](https://www.doctrine-project.org/).

## Requirement

 - PHP 8.2 or higher.

## Installation

```bash
composer require klsoft/yii3-cache-doctrine
```

## How to use

### 1. [Configure](https://github.com/klsoft-web/yii3-doctrine?tab=readme-ov-file#1-configure-the-entitymanagerinterface) the EntityManagerInterface.

### 2. Use the Doctrine console command to create or update the database schema.

Create the database schema:

```bash
APP_ENV=dev ./yii doctrine:orm:schema-tool:create
```

Update the database schema:

```bash
APP_ENV=dev ./yii doctrine:orm:schema-tool:update --force 
```


### 3. Configure the CacheInterface.


```php
use Yiisoft\Cache\CacheInterface; 
use Yiisoft\Cache\Cache; 
use Doctrine\ORM\EntityManagerInterface;  
use Klsoft\Yii3CacheDoctrine\DoctrineCache;

return [
    // ...
    CacheInterface::class => static function (ContainerInterface $container) {  
        return new Cache(new DoctrineCache($container->get(EntityManagerInterface::class)));  
    },
];
```

### 4. Cache the data.

Example:

```php
namespace MyNamespace;

use Yiisoft\Cache\CacheInterface;

final class ProductRepository implements ProductRepositoryInterface
{
    private const TOP_PRODUCTS = 'top_poroducts';

    public function __construct(
        private CacheInterface $cache,
        private int            $cacheDuration)
    {
    }

    public function getTopProducts(int $numberOfTopProducts): array
    {
        return $this->cache->getOrSet(
            ProductRepository::TOP_PRODUCTS,
            function () use ($numberOfTopProducts) {
                return $this->getTopProductsFromDb($numberOfTopProducts);
            },
            $this->cacheDuration);
    }
}
```
