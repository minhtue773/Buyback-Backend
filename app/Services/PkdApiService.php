<?php

namespace App\Services;

use App\Exceptions\InvalidPkdDeviceSelectionException;
use App\Exceptions\PkdMockDataUnavailableException;
use JsonException;

class PkdApiService
{
    /**
     * @return array<string, mixed>
     *
     * @throws PkdMockDataUnavailableException
     */
    public function catalog(): array
    {
        $data = $this->readJsonFile((string) config('services.pkd.mock_catalog_path'));
        $catalog = $data['bg'] ?? null;

        if (! is_array($catalog) || ! isset($catalog['sp'], $catalog['tab'], $data['anh'])
            || ! is_array($catalog['sp']) || ! array_is_list($catalog['sp'])
            || ! is_array($catalog['tab']) || ! array_is_list($catalog['tab'])
            || ! is_array($data['anh'])) {
            throw new PkdMockDataUnavailableException;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PkdMockDataUnavailableException
     */
    public function tradeInRules(): array
    {
        $data = $this->readJsonFile((string) config('services.pkd.mock_trade_in_rules_path'));
        $rules = $data['tc'] ?? null;

        if (! is_array($rules)
            || ! $this->isList($rules['may'] ?? null)
            || ! $this->hasListAt($rules, ['ipad', 'dong'])
            || ! $this->hasListAt($rules, ['macbook', 'dong'])
            || ! $this->hasListAt($rules, ['cu', 'dong'])
            || ! $this->hasListAt($rules, ['moi', 'dong'])) {
            throw new PkdMockDataUnavailableException;
        }

        return $data;
    }

    /**
     * @return array{
     *     quoted_price: int,
     *     pkd_device_id: string,
     *     device_name: string,
     *     storage: string,
     *     color: string,
     *     device_snapshot: array<string, mixed>,
     *     quote_snapshot: array<string, mixed>
     * }
     *
     * @throws InvalidPkdDeviceSelectionException
     * @throws PkdMockDataUnavailableException
     */
    public function quote(string $deviceId, string $storage, string $color): array
    {
        $catalog = $this->catalog();
        $product = collect($catalog['bg']['sp'])->firstWhere('id', $deviceId);

        if (! is_array($product)) {
            throw new InvalidPkdDeviceSelectionException;
        }

        $variants = $product['bien'] ?? [];

        if (! is_array($variants) || ! array_is_list($variants)) {
            throw new PkdMockDataUnavailableException;
        }

        $selectedPrice = null;
        $isOtherCode = $color === 'Các mã khác';
        $otherCodeExists = false;
        $storagePrices = [];

        foreach ($variants as $variant) {
            if (! is_array($variant) || ! is_array($variant['gia'] ?? null)) {
                throw new PkdMockDataUnavailableException;
            }

            $isOtherVariant = (bool) ($variant['khac'] ?? false);
            $variantLabel = $this->variantLabel($variant['thuoc'] ?? []);

            if ($isOtherVariant) {
                $otherCodeExists = true;
            }

            foreach ($variant['gia'] as $priceRow) {
                if (! is_array($priceRow) || ! isset($priceRow['nhan'], $priceRow['gia'])) {
                    throw new PkdMockDataUnavailableException;
                }

                if ($priceRow['nhan'] !== $storage || ! is_numeric($priceRow['gia'])) {
                    continue;
                }

                $price = (int) $priceRow['gia'];

                if (! $isOtherVariant) {
                    $storagePrices[] = $price;
                }

                if (! $isOtherVariant && $variantLabel === $color) {
                    $selectedPrice = [
                        'variant_label' => $variantLabel,
                        'price' => $price,
                        'note' => $priceRow['chu'] ?? null,
                    ];
                }
            }
        }

        if ($isOtherCode && $otherCodeExists && $storagePrices !== []) {
            $selectedPrice = [
                'variant_label' => 'Các mã khác',
                'price' => max($storagePrices),
                'note' => null,
            ];
        }

        if (! is_array($selectedPrice) || $selectedPrice['price'] <= 0) {
            throw new InvalidPkdDeviceSelectionException;
        }

        $deviceName = $product['ten'] ?? null;

        if (! is_string($deviceName) || $deviceName === '') {
            throw new PkdMockDataUnavailableException;
        }

        $retrievedAt = now();

        return [
            'quoted_price' => $selectedPrice['price'],
            'pkd_device_id' => $deviceId,
            'device_name' => $deviceName,
            'storage' => $storage,
            'color' => $color,
            'device_snapshot' => [
                'product' => $product,
                'selection' => [
                    'storage' => $storage,
                    'color' => $color,
                    'status' => $product['tinhTrang'] ?? null,
                ],
            ],
            'quote_snapshot' => [
                'quoted_price' => $selectedPrice['price'],
                'currency' => 'VND',
                'source' => 'pkd_mock_catalog',
                'source_updated_at' => $catalog['bg']['capNhat'] ?? null,
                'retrieved_at' => $retrievedAt->toIso8601String(),
                'selected_price' => $selectedPrice,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PkdMockDataUnavailableException
     */
    private function readJsonFile(string $path): array
    {
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new PkdMockDataUnavailableException;
        }

        $contents = file_get_contents($path);

        if (! is_string($contents)) {
            throw new PkdMockDataUnavailableException;
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new PkdMockDataUnavailableException;
        }

        if (! is_array($data)) {
            throw new PkdMockDataUnavailableException;
        }

        return $data;
    }

    private function isList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    private function variantLabel(mixed $labels): string
    {
        if (! is_array($labels)) {
            throw new PkdMockDataUnavailableException;
        }

        $labels = array_values(array_filter($labels, fn (mixed $label): bool => is_string($label) && trim($label) !== ''));

        return $labels === [] ? 'Mặc định' : implode(' · ', $labels);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $path
     */
    private function hasListAt(array $data, array $path): bool
    {
        foreach ($path as $segment) {
            if (! is_array($data) || ! array_key_exists($segment, $data)) {
                return false;
            }

            $data = $data[$segment];
        }

        return $this->isList($data);
    }
}
