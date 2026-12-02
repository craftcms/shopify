<?php

declare(strict_types=1);

use CraftCms\Shopify\Helpers\ShopifyHelper;

/*
 * The shop domain comes from the settings form and the OAuth callback, and the plugin sends the access token to it,
 * so anything that isn't a myshopify.com or myshopify.io host must be rejected.
 */
it('normalizes Shopify shop domains', function (string $input, string $expected) {
    expect(ShopifyHelper::sanitizeShopDomain($input))->toBe($expected);
})->with([
    'bare name' => ['my-store', 'my-store.myshopify.com'],
    'single character' => ['a', 'a.myshopify.com'],
    'myshopify.com' => ['my-store.myshopify.com', 'my-store.myshopify.com'],
    'myshopify.io' => ['my-store.myshopify.io', 'my-store.myshopify.io'],
    'https URL' => ['https://my-store.myshopify.com', 'my-store.myshopify.com'],
    'http URL' => ['http://my-store.myshopify.com', 'my-store.myshopify.com'],
    'mixed case and whitespace' => ['  My-Store.MyShopify.Com  ', 'my-store.myshopify.com'],
]);

it('rejects other domains', function (string $input) {
    expect(ShopifyHelper::sanitizeShopDomain($input))->toBeNull();
})->with([
    'other host' => ['example.com'],
    'empty' => [''],
    'whitespace' => ['   '],
    'path' => ['my-store.myshopify.com/../admin'],
    'query string' => ['my-store.myshopify.com?evil=1'],
    'leading hyphen' => ['-my-store.myshopify.com'],
    'dot in the store name' => ['evil.com.myshopify.com'],
    'lookalike' => ['myshopify.com.evil.com'],
]);

/*
 * Signatures were computed outside the plugin, as Shopify does: hash_hmac('sha256', <sorted query string with
 * urlencode()d values and no hmac>, 'test_secret_shhh').
 */
it('validates the HMAC Shopify adds to OAuth redirects', function (array $params, string $secret, bool $valid) {
    expect(ShopifyHelper::validateHmac($params, $secret))->toBe($valid);
})->with([
    'valid' => [['shop' => 'my-shop.myshopify.com', 'timestamp' => '1700000000', 'code' => 'abc123', 'hmac' => 'a681bb12141c571821e74c45d3a83388cbac98af2d498c97c4a782c3af8a31af'], 'test_secret_shhh', true],
    'any parameter order' => [['timestamp' => '1700000000', 'hmac' => 'a681bb12141c571821e74c45d3a83388cbac98af2d498c97c4a782c3af8a31af', 'code' => 'abc123', 'shop' => 'my-shop.myshopify.com'], 'test_secret_shhh', true],
    'tampered parameter' => [['shop' => 'my-shop.myshopify.com', 'timestamp' => '1700000000', 'code' => 'tampered-code', 'hmac' => 'a681bb12141c571821e74c45d3a83388cbac98af2d498c97c4a782c3af8a31af'], 'test_secret_shhh', false],
    'wrong secret' => [['shop' => 'my-shop.myshopify.com', 'timestamp' => '1700000000', 'code' => 'abc123', 'hmac' => 'a681bb12141c571821e74c45d3a83388cbac98af2d498c97c4a782c3af8a31af'], 'another-secret', false],
    'no hmac' => [['shop' => 'my-shop.myshopify.com'], 'test_secret_shhh', false],
    'garbage hmac' => [['shop' => 'my-shop.myshopify.com', 'hmac' => 'not-a-real-signature'], 'test_secret_shhh', false],
    'array value' => [['ids' => ['1', '2'], 'shop' => 'my-shop.myshopify.com', 'hmac' => '89ef6f86296cd4a979fc7c17d7d6f915a89aa2216cf430723a5f9ca131435285'], 'test_secret_shhh', true],
    'only the hmac' => [['hmac' => '82783bf294739b92ae7e7be2ff20a30ec2cd80cb8a2536916644268572182039'], 'test_secret_shhh', true],
    'space as +' => [['shop' => 'my-shop.myshopify.com', 'state' => 'foo bar', 'hmac' => '218d30f535682d6c49b473bcaef52bba0748f6d55645cbb470b36d0991521615'], 'test_secret_shhh', true],
    'space as %20' => [['shop' => 'my-shop.myshopify.com', 'state' => 'foo bar', 'hmac' => 'e466c63f23328c630405d39eb7b0840046472e586d3aea536324a70d878430ed'], 'test_secret_shhh', false],
    '& and = in a value' => [['shop' => 'my-shop.myshopify.com', 'state' => 'a&b=c', 'hmac' => '8b3daf029726ca3702e44cfc269b32e306ce678d20b806319ac3375e91ff08e5'], 'test_secret_shhh', true],
    '% in a value' => [['shop' => 'my-shop.myshopify.com', 'state' => '100%', 'hmac' => '40d8975574763e4a0b04b8b0bf355f6346818e2c136a902487188abd37516975'], 'test_secret_shhh', true],
    'multibyte value' => [['shop' => 'my-shop.myshopify.com', 'state' => 'café', 'hmac' => '4e447001ed0870f3526076eb709599631f3b79b0c5fe72b1c3de99eda821bc0b'], 'test_secret_shhh', true],
]);
