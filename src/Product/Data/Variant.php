<?php

declare(strict_types=1);

namespace CraftCms\Shopify\Product\Data;

use CraftCms\Cms\Component\Component;
use CraftCms\Cms\Support\Json;
use CraftCms\Shopify\Api\Api;
use CraftCms\Shopify\Helpers\Metafield as MetafieldHelper;
use DateTime;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Override;

/**
 * A product variant synced from Shopify.
 *
 * Variants aren’t elements. The Shopify API object’s fields, such as `title`, `sku` and `price`, can be read as
 * properties, from the variant’s {@see self::getData() data}.
 *
 * @property array $data
 * @property array $metafields
 * @property-read string|null $title
 * @property-read string|null $sku
 * @property-read string|null $price
 */
class Variant extends Component
{
    public ?int $id = null;

    /**
     * @var string|null The Shopify GID of the variant (e.g. "gid://shopify/ProductVariant/123456789").
     */
    public ?string $shopifyGid = null;

    /**
     * @var string|null The numeric Shopify ID of the variant (last segment of the GID).
     */
    public ?string $shopifyId = null;

    public ?string $type = null;

    public ?string $parentId = null;

    public ?DateTime $dateCreated = null;

    public ?DateTime $dateUpdated = null;

    public ?string $uid = null;

    /**
     * @see self::getData()
     * @see self::setData()
     */
    private array $_data = [];

    /**
     * @see self::getMetafields()
     * @see self::setMetafields()
     */
    private ?array $_metafields = null;

    #[Override]
    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->_data)) {
            return $this->_data[$name];
        }

        return parent::__get($name);
    }

    /**
     * Lets `isset()`, `array_column()` and Twig’s `column` filter read the Shopify fields.
     */
    #[Override]
    public function __isset(string $name): bool
    {
        if (array_key_exists($name, $this->_data)) {
            return $this->_data[$name] !== null;
        }

        return parent::__isset($name);
    }

    #[Override]
    public function __call($method, $parameters)
    {
        if (array_key_exists($method, $this->_data)) {
            return $this->_data[$method];
        }

        return parent::__call($method, $parameters);
    }

    /**
     * Keeps the array and JSON form the same as Shopify 8’s variant model.
     */
    #[Override]
    public function fields(): array
    {
        return [
            ...Arr::except(parent::fields(), ['errors']),
            'data' => 'data',
            'metafields' => 'metafields',
        ];
    }

    public function setData(string|array|null $data): void
    {
        if (is_string($data)) {
            $data = Json::decodeIfJson($data);
        }

        $this->_data = is_array($data) ? $data : [];
    }

    public function getData(): array
    {
        return $this->_data;
    }

    /**
     * @param  string|array  $value  A list-shaped array of `{key, value}` objects, or a JSON-encoded string of the same.
     *
     * @throws InvalidArgumentException if the value is not a list-shaped array or JSON string of one.
     */
    public function setMetafields(string|array $value): void
    {
        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException('setMetafields() expects a list-shaped array of {key, value} objects or a JSON-encoded string of the same.');
        }

        $this->_metafields = MetafieldHelper::normalizeToMap($value);
    }

    public function getMetafields(): array
    {
        if (! $this->shopifyGid) {
            return [];
        }

        if ($this->_metafields === null) {
            $this->setMetafields(app(Api::class)->getShopifyDataByType('Metafield', $this->shopifyGid)->all());
        }

        return $this->_metafields ?? [];
    }
}
